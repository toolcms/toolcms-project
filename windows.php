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
| 单实例：再次运行 windows.php 视为「重启」
|--------------------------------------------------------------------------
| Webman 在 Windows 下是一棵进程树（windows.php → start.php → start_webman.php → worker）。
| 之前直接再运行一次 windows.php 会变成两棵树并存：旧 worker 仍占着 8787，新代码根本接不到
| 请求，后台改完「主应用」「插件开关」看起来就永远不生效。
| 这里记住上一棵树的 supervisor PID，启动前先把它整棵树结束掉，再拉起新的一棵。
| 注意只能逐个 taskkill /F /PID，不能用 /T：从后台「重启 Webman」触发时，本进程是旧树的孙进程，
| /T 会把正在启动的自己一起带走。
*/
if (DIRECTORY_SEPARATOR === '\\' && PHP_SAPI === 'cli') {
    $supervisorPidFile = __DIR__ . DIRECTORY_SEPARATOR . 'runtime/windows/supervisor.pid';
    if (!is_dir(dirname($supervisorPidFile))) {
        @mkdir(dirname($supervisorPidFile), 0777, true);
    }

    // 一次拿到全部 php 进程的 父子关系 + 命令行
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

    // 认领旧树：优先用 pidfile，缺失时按「子进程命令行含本项目目录」判断，不会波及其他 webman 项目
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
        // 等旧实例彻底退场：进程没了、监听端口也释放了，再起新的一棵。
        // 否则新旧监听套接字会在 8787 上打架，浏览器连上去就是「打不开 / 一直转圈」。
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
