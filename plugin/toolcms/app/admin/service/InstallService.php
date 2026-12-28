<?php

namespace plugin\toolcms\app\admin\service;

use PDO;
use PDOException;
use RuntimeException;
use support\Db;
use Throwable;

/**
 * 独立安装：写入项目全局数据库配置、导入 TOOLCMS 表、创建管理员。
 *
 * 不使用 ORM 写入，因为安装前默认连接可能还指向旧库；整个安装过程使用一份临时 PDO。
 */
class InstallService
{
    public static function isInstalled(): bool
    {
        try {
            if (!Db::connection()->getSchemaBuilder()->hasTable('toolcms_users')) {
                return false;
            }
            return Db::connection()->table('toolcms_users')->count() > 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * 测试连接；数据库不存在时自动创建。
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
