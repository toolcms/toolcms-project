<?php
/**
 * Start file for windows
 */
chdir(__DIR__);
require_once __DIR__ . '/vendor/autoload.php';

use Dotenv\Dotenv;
use support\App;
use Workerman\Worker;

ini_set('display_errors', 'on');
error_reporting(E_ALL);

if (class_exists('Dotenv\Dotenv') && file_exists(base_path() . '/.env')) {
    if (method_exists('Dotenv\Dotenv', 'createUnsafeImmutable')) {
        Dotenv::createUnsafeImmutable(base_path())->load();
    } else {
        Dotenv::createMutable(base_path())->load();
    }
}

/*
|--------------------------------------------------------------------------
| Single instance: running windows.php again is treated as a "restart"
|--------------------------------------------------------------------------
| On Windows, Webman runs as a process tree (windows.php -> start.php -> start_webman.php -> worker).
| Previously, running windows.php again spawned two coexisting trees: the old worker kept holding
| port 8787, so the new code never received requests and changes made in the admin panel
| ("main app" / "plugin switches") appeared to never take effect.
| Here we remember the supervisor PID of the previous tree, terminate that whole tree before
| starting, and then launch a fresh one.
| Note: kill processes one by one with taskkill /F /PID; do NOT use /T. When triggered from the
| admin "Restart Webman" action, this process is a grandchild of the old tree, and /T would also
| kill the very process that is starting up.
*/
if (DIRECTORY_SEPARATOR === '\\' && PHP_SAPI === 'cli') {
    $supervisorPidFile = __DIR__ . DIRECTORY_SEPARATOR . 'runtime/windows/supervisor.pid';
    if (!is_dir(dirname($supervisorPidFile))) {
        @mkdir(dirname($supervisorPidFile), 0777, true);
    }

    // Fetch parent/child relationships and command lines of all php processes in one pass
    $psList = <<<'PS'
powershell -NoProfile -Command "Get-CimInstance Win32_Process -Filter \"Name='php.exe'\" | ForEach-Object { '' + $_.ProcessId + ':' + $_.ParentProcessId + ':' + $_.CommandLine }"
PS;
    $rows = [];
    foreach (preg_split('/\R/', (string)@shell_exec($psList)) as $line) {
        $line = trim($line);
        if ($line === '' || substr_count($line, ':') < 2) {
            continue;
        }
        [$rowPid, $rowPpid, $rowCmd] = explode(':', $line, 3);
        $rows[(int)$rowPid] = ['ppid' => (int)$rowPpid, 'cmd' => $rowCmd];
    }

    // Claim the old tree: prefer the pidfile; if missing, match by "a child command line contains this project directory", so other webman projects are not affected
    $supervisors = [];
    $previousPid = is_file($supervisorPidFile) ? (int)trim((string)file_get_contents($supervisorPidFile)) : 0;
    if ($previousPid > 0 && isset($rows[$previousPid]) && stripos($rows[$previousPid]['cmd'], 'windows.php') !== false) {
        $supervisors[] = $previousPid;
    } else {
        foreach ($rows as $rowPid => $row) {
            if (stripos($row['cmd'], 'windows.php') === false) {
                continue;
            }
            foreach ($rows as $childPid => $child) {
                if ($child['ppid'] === $rowPid && stripos($child['cmd'], basename(__DIR__)) !== false) {
                    $supervisors[] = $rowPid;
                    break;
                }
            }
        }
    }

    $targets = [];
    $collect = static function (int $pid) use (&$collect, &$targets, $rows): void {
        foreach ($rows as $childPid => $child) {
            if ($child['ppid'] === $pid && !isset($targets[$childPid])) {
                $targets[$childPid] = true;
                $collect($childPid);
            }
        }
    };
    foreach ($supervisors as $rowPid) {
        if ($rowPid !== getmypid()) {
            $targets[$rowPid] = true;
            $collect($rowPid);
        }
    }
    unset($targets[getmypid()]);

    foreach (array_keys($targets) as $rowPid) {
        @shell_exec('taskkill /F /PID ' . $rowPid . ' 2>NUL');
    }

    if ($targets) {
        // Wait until the old instance fully exits: its processes are gone and the listening port is
        // released, then start the new tree. Otherwise the old and new listening sockets fight over
        // 8787, and the browser shows "can't connect / keeps spinning".
        $listenPort = 8787;
        $serverConfigFile = __DIR__ . DIRECTORY_SEPARATOR . 'config/server.php';
        if (is_file($serverConfigFile)) {
            $serverConfig = require $serverConfigFile;
            if (!empty($serverConfig['listen']) && preg_match('~:(\d+)~', (string)$serverConfig['listen'], $portMatch)) {
                $listenPort = (int)$portMatch[1];
            }
        }
        $psWait = <<<'PS'
powershell -NoProfile -Command "$deadline = (Get-Date).AddSeconds(20); while ((Get-Date) -lt $deadline) { $listen = @(Get-NetTCPConnection -LocalPort PORT -State Listen -ErrorAction SilentlyContinue); $alive = @(Get-CimInstance Win32_Process -Filter \"Name='php.exe'\" | Where-Object { $_.ProcessId -ne SELF_PID -and $_.CommandLine -like '*PROJECT_DIR*' }); if ($listen.Count -eq 0 -and $alive.Count -eq 0) { break }; Start-Sleep -Milliseconds 400 }"
PS;
        @shell_exec(str_replace(
            ['PORT', 'SELF_PID', 'PROJECT_DIR'],
            [$listenPort, getmypid(), basename(__DIR__)],
            $psWait
        ));
    }
    @file_put_contents($supervisorPidFile, (string)getmypid());
}

App::loadAllConfig(['route']);

$errorReporting = config('app.error_reporting');
if (isset($errorReporting)) {
    error_reporting($errorReporting);
}

$runtimeProcessPath = runtime_path() . DIRECTORY_SEPARATOR . '/windows';
$paths = [
    $runtimeProcessPath,
    runtime_path('logs'),
    runtime_path('views')
];
foreach ($paths as $path) {
    if (!is_dir($path)) {
        mkdir($path, 0777, true);
    }
}

$processFiles = [];
if (config('server.listen')) {
    $processFiles[] = __DIR__ . DIRECTORY_SEPARATOR . 'start.php';
}
foreach (config('process', []) as $processName => $config) {
    $processFiles[] = write_process_file($runtimeProcessPath, $processName, '');
}

foreach (config('plugin', []) as $firm => $projects) {
    foreach ($projects as $name => $project) {
        if (!is_array($project)) {
            continue;
        }
        foreach ($project['process'] ?? [] as $processName => $config) {
            $processFiles[] = write_process_file($runtimeProcessPath, $processName, "$firm.$name");
        }
    }
    foreach ($projects['process'] ?? [] as $processName => $config) {
        $processFiles[] = write_process_file($runtimeProcessPath, $processName, $firm);
    }
}

function write_process_file($runtimeProcessPath, $processName, $firm): string
{
    $processParam = $firm ? "plugin.$firm.$processName" : $processName;
    $configParam = $firm ? "config('plugin.$firm.process')['$processName']" : "config('process')['$processName']";
    $fileContent = <<<EOF
<?php
require_once __DIR__ . '/../../vendor/autoload.php';

use Workerman\Worker;
use Workerman\Connection\TcpConnection;
use Webman\Config;
use support\App;

ini_set('display_errors', 'on');
error_reporting(E_ALL);

if (is_callable('opcache_reset')) {
    opcache_reset();
}

if (!\$appConfigFile = config_path('app.php')) {
    throw new RuntimeException('Config file not found: app.php');
}
\$appConfig = require \$appConfigFile;
if (\$timezone = \$appConfig['default_timezone'] ?? '') {
    date_default_timezone_set(\$timezone);
}

App::loadAllConfig(['route']);

worker_start('$processParam', $configParam);

if (DIRECTORY_SEPARATOR != "/") {
    Worker::\$logFile = config('server')['log_file'] ?? Worker::\$logFile;
    TcpConnection::\$defaultMaxPackageSize = config('server')['max_package_size'] ?? 10*1024*1024;
}

Worker::runAll();

EOF;
    $processFile = $runtimeProcessPath . DIRECTORY_SEPARATOR . "start_$processParam.php";
    file_put_contents($processFile, $fileContent);
    return $processFile;
}

if ($monitorConfig = config('process.monitor.constructor')) {
    $monitorHandler = config('process.monitor.handler');
    $monitor = new $monitorHandler(...array_values($monitorConfig));
}

function popen_processes($processFiles)
{
    $cmd = '"' . PHP_BINARY . '" ' . implode(' ', $processFiles);
    $descriptorspec = [STDIN, STDOUT, STDOUT];
    $resource = proc_open($cmd, $descriptorspec, $pipes, null, null, ['bypass_shell' => true]);
    if (!$resource) {
        exit("Can not execute $cmd\r\n");
    }
    return $resource;
}

$resource = popen_processes($processFiles);
echo "\r\n";
while (1) {
    sleep(1);
    if (!empty($monitor) && $monitor->checkAllFilesChange()) {
        $status = proc_get_status($resource);
        $pid = $status['pid'];
        shell_exec("taskkill /F /T /PID $pid");
        proc_close($resource);
        $resource = popen_processes($processFiles);
    }
}
