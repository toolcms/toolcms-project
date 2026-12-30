<?php

namespace plugin\toolcms\app\admin\service;

use PDO;
use PDOException;
use RuntimeException;
use support\Db;
use support\Log;
use Throwable;
use Webman\Http\Response;

/**
 * Standalone installation: write the project's global database configuration, import TOOLCMS tables, and create the administrator.
 *
 * ORM writes are not used because the default connection before installation may still point to the old database; the whole installation uses a temporary PDO connection.
 */
class InstallService
{
    /** Schema is present and at least one administrator exists. */
    public const STATE_INSTALLED = 'installed';

    /** The database/schema is missing or empty: a fresh installation is allowed. */
    public const STATE_NOT_INSTALLED = 'missing';

    /** The default connection failed (MySQL down, bad credentials, timeout, ...). */
    public const STATE_DB_ERROR = 'db_error';

    /**
     * Resolve the installation state.
     *
     * Unlike isInstalled(), a connectivity/credential failure is kept distinct
     * from "not installed" so runtime auth middleware can answer 503 instead of
     * redirecting an already-installed site to the installer. A missing database
     * or table is still reported as NOT_INSTALLED because the installer creates
     * the database and schema on a fresh deployment.
     */
    public static function state(): string
    {
        try {
            $connection = Db::connection();
            if (!$connection->getSchemaBuilder()->hasTable('toolcms_users')) {
                return self::STATE_NOT_INSTALLED;
            }
            return $connection->table('toolcms_users')->count() > 0
                ? self::STATE_INSTALLED
                : self::STATE_NOT_INSTALLED;
        } catch (Throwable $e) {
            if (self::isMissingSchemaError($e)) {
                return self::STATE_NOT_INSTALLED;
            }
            self::logStateError($e);
            return self::STATE_DB_ERROR;
        }
    }

    /**
     * Backward-compatible boolean: true only when the site is fully installed.
     */
    public static function isInstalled(): bool
    {
        return self::state() === self::STATE_INSTALLED;
    }

    /**
     * Whether the failure means the target database/schema does not exist yet
     * (fresh install) rather than the MySQL server being unreachable or
     * rejecting credentials. Walks the exception chain because the ORM wraps
     * the original PDOException.
     */
    private static function isMissingSchemaError(Throwable $e): bool
    {
        $cursor = $e;
        while ($cursor !== null) {
            $sqlState = $cursor->getCode();
            if (is_string($sqlState) && $sqlState === '42S02') {
                return true;
            }

            $message = (string) $cursor->getMessage();
            if (preg_match('/unknown database/i', $message)
                || preg_match('/unknown table/i', $message)
                || preg_match('/base table or view not found/i', $message)
                || preg_match("/table[^\n]{0,120}doesn'?t exist/i", $message)) {
                return true;
            }

            // MySQL native error codes carried in errorInfo[1] for PDOException.
            if ($cursor instanceof PDOException && isset($cursor->errorInfo[1])) {
                $nativeCode = (int) $cursor->errorInfo[1];
                if (in_array($nativeCode, [1049, 1146], true)) {
                    return true;
                }
            }

            $cursor = $cursor->getPrevious();
        }

        return false;
    }

    private static function logStateError(Throwable $e): void
    {
        try {
            Log::error('TOOLCMS install state check failed: ' . $e->getMessage());
        } catch (Throwable $ignored) {
            // Logging must never mask the resolved state.
        }
    }

    /**
     * No-store redirect to the installer, used only when the schema is truly
     * missing. The no-store header prevents a browser or proxy from caching the
     * 302 across a restart window.
     */
    public static function redirectToInstall(): Response
    {
        return redirect('/app/toolcms/admin/install')
            ->withHeader('Cache-Control', 'no-store');
    }

    /**
     * Self-contained 503 response for runtime database failures. JSON for
     * AJAX/non-GET clients, a neutral paper-white HTML page for browser
     * navigation. The parameter is intentionally untyped so both the Webman
     * request and the support\Request subclass can be passed.
     */
    public static function databaseUnavailable($request): Response
    {
        $message = '数据库连接失败，请确认 MySQL 服务已启动、数据库账号与密码配置正确，然后刷新页面重试。';

        if ($request->method() !== 'GET' || $request->expectsJson()) {
            return response(
                json_encode(['code' => 503, 'msg' => $message], JSON_UNESCAPED_UNICODE),
                503,
                [
                    'Content-Type' => 'application/json; charset=utf-8',
                    'Cache-Control' => 'no-store',
                ]
            );
        }

        $html = '<!doctype html><html lang="zh-CN"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
            . '<meta name="robots" content="noindex">'
            . '<title>数据库连接失败</title>'
            . '<style>'
            . 'body{margin:0;background:#f6f6f2;color:#1f2329;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Microsoft YaHei",sans-serif;}'
            . '.wrap{max-width:560px;margin:12vh auto;padding:0 24px;text-align:center;}'
            . '.mark{width:44px;height:44px;margin:0 auto 20px;border:1px solid #d8d6cc;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:20px;color:#8a8778;font-variant-numeric:tabular-nums;}'
            . 'h1{font-size:20px;font-weight:600;margin:0 0 12px;}'
            . 'p{font-size:14px;line-height:1.9;color:#6b695e;margin:0 0 24px;}'
            . 'button{height:38px;padding:0 22px;border:1px solid #1f2329;border-radius:6px;background:#1f2329;color:#f6f6f2;font-size:14px;cursor:pointer;}'
            . 'button:hover{background:#33372f;}'
            . '</style></head><body><div class="wrap">'
            . '<div class="mark">!</div>'
            . '<h1>数据库连接失败</h1>'
            . '<p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '<br>若刚重启过服务器，请先确认 MySQL 已启动，再刷新本页。</p>'
            . '<button type="button" onclick="location.reload()">刷新重试</button>'
            . '</div></body></html>';

        return response($html, 503, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * Test the connection; create the database automatically when it does not exist.
     */
    public static function connect(array $config, bool $createDatabase = true): PDO
    {
        $host = trim((string)($config['host'] ?? ''));
        $port = (int)($config['port'] ?? 3306);
        $database = trim((string)($config['database'] ?? ''));
        $username = trim((string)($config['username'] ?? ''));
        $password = (string)($config['password'] ?? '');
        if ($host === '' || $database === '' || $username === '') {
            throw new RuntimeException('请完整填写数据库地址、库名和账号');
        }
        if (!preg_match('/^[A-Za-z0-9_$-]{1,64}$/', $database)
            || in_array(strtolower($database), ['mysql', 'information_schema', 'performance_schema', 'sys'], true)) {
            throw new RuntimeException('数据库名不合法：需为 1-64 位字母、数字、下划线、短横线等，且不能使用系统库名');
        }
        $dsn = "mysql:host={$host};port={$port};charset=utf8mb4";
        $pdo = new PDO($dsn, $username, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        if ($createDatabase) {
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$database}` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
        }
        $pdo->exec("USE `{$database}`");
        return $pdo;
    }

    public static function writeConfig(array $config): void
    {
        $host = trim((string)$config['host']);
        $port = (int)$config['port'];
        $database = trim((string)$config['database']);
        $username = trim((string)$config['username']);
        $password = (string)$config['password'];

        $databaseConfig = "<?php\nreturn  [\n"
            . "    'default' => 'mysql',\n"
            . "    'connections' => [\n"
            . "        'mysql' => [\n"
            . "            'driver'      => 'mysql',\n"
            . "            'host'        => " . var_export($host, true) . ",\n"
            . "            'port'        => " . var_export((string)$port, true) . ",\n"
            . "            'database'    => " . var_export($database, true) . ",\n"
            . "            'username'    => " . var_export($username, true) . ",\n"
            . "            'password'    => " . var_export($password, true) . ",\n"
            . "            'charset'     => 'utf8mb4',\n"
            . "            'collation'   => 'utf8mb4_general_ci',\n"
            . "            'prefix'      => '',\n"
            . "            'strict'      => true,\n"
            . "            'engine'      => null,\n"
            . "            'options'   => [\n"
            . "                PDO::ATTR_EMULATE_PREPARES => false,\n"
            . "            ],\n"
            . "            'pool' => [\n"
            . "                'max_connections' => 5,\n"
            . "                'min_connections' => 1,\n"
            . "                'wait_timeout' => 3,\n"
            . "                'idle_timeout' => 60,\n"
            . "                'heartbeat_interval' => 50,\n"
            . "            ],\n"
            . "        ],\n"
            . "    ],\n"
            . "];\n";

        $ormConfig = "<?php\n\nreturn [\n"
            . "    'default' => 'mysql',\n"
            . "    'connections' => [\n"
            . "        'mysql' => [\n"
            . "            'type' => 'mysql',\n"
            . "            'hostname' => " . var_export($host, true) . ",\n"
            . "            'database' => " . var_export($database, true) . ",\n"
            . "            'username' => " . var_export($username, true) . ",\n"
            . "            'password' => " . var_export($password, true) . ",\n"
            . "            'hostport' => " . var_export((string)$port, true) . ",\n"
            . "            'params' => [\n"
            . "                \\PDO::ATTR_TIMEOUT => 3,\n"
            . "            ],\n"
            . "            'charset' => 'utf8mb4',\n"
            . "            'prefix' => '',\n"
            . "            'break_reconnect' => true,\n"
            . "            'pool' => [\n"
            . "                'max_connections' => 5,\n"
            . "                'min_connections' => 1,\n"
            . "                'wait_timeout' => 3,\n"
            . "                'idle_timeout' => 60,\n"
            . "                'heartbeat_interval' => 50,\n"
            . "            ],\n"
            . "        ],\n"
            . "    ],\n"
            . "    'paginator' => '',\n"
            . "];\n";

        foreach ([
            base_path() . '/config/database.php' => $databaseConfig,
            base_path() . '/config/think-orm.php' => $ormConfig,
        ] as $file => $content) {
            if (@file_put_contents($file, $content) === false) {
                throw new RuntimeException('写入配置文件失败：' . $file);
            }
        }
    }

    public static function runSql(PDO $pdo, string $file): void
    {
        if (!is_file($file)) {
            throw new RuntimeException('安装 SQL 不存在：' . $file);
        }
        $sql = (string)file_get_contents($file);
        $sql = preg_replace('/\/\*.*?\*\//s', '', $sql);
        $lines = preg_split('/\r\n|\r|\n/', $sql);
        $clean = [];
        foreach ($lines as $line) {
            if (str_starts_with(ltrim($line), '--')) {
                continue;
            }
            $clean[] = $line;
        }
        foreach (explode(';', implode("\n", $clean)) as $statement) {
            $statement = trim($statement);
            if ($statement === '' || str_starts_with($statement, 'SET ')) {
                continue;
            }
            $pdo->exec($statement);
        }
    }

    public static function createAdmin(PDO $pdo, string $username, string $password, string $nickname): void
    {
        $username = trim($username);
        $nickname = trim($nickname) ?: $username;
        if ($username === '') {
            throw new RuntimeException('管理员账号不能为空');
        }
        if (mb_strlen($password) < 6) {
            throw new RuntimeException('管理员密码至少 6 位');
        }
        $exists = $pdo->prepare('SELECT id FROM toolcms_users WHERE username = ? LIMIT 1');
        $exists->execute([$username]);
        if ($exists->fetch()) {
            throw new RuntimeException('账号已存在');
        }
        $now = date('Y-m-d H:i:s');
        $role = $pdo->prepare('INSERT INTO toolcms_roles (name, description, permissions, status, created_at, updated_at) VALUES (?, ?, ?, 1, ?, ?)');
        $role->execute(['超级管理员', '拥有全部后台权限', '*', $now, $now]);
        $roleId = (int)$pdo->lastInsertId();

        $admin = $pdo->prepare('INSERT INTO toolcms_users (username, password, nickname, status, join_time, created_at, updated_at) VALUES (?, ?, ?, 1, ?, ?, ?)');
        $admin->execute([$username, password_hash($password, PASSWORD_DEFAULT), $nickname, $now, $now, $now]);
        $userId = (int)$pdo->lastInsertId();

        $pivot = $pdo->prepare('INSERT INTO toolcms_user_roles (user_id, role_id) VALUES (?, ?)');
        $pivot->execute([$userId, $roleId]);
    }
}
