<?php

namespace plugin\toolcms\api;

use support\Db;
use Throwable;

/**
 * TOOLCMS standalone installation lifecycle.
 *
 * The admin menu is maintained by TOOLCMS itself: fixed items live in config/admin_menu.php,
 * and enabled plugins with settings pages have their "Plugin Settings" group generated dynamically by AdminMenu.
 */
class Install
{
    protected static string $connection = 'mysql';

    public static function install($version): void
    {
        static::installSql();
        static::markUninstalled(false);
    }

    public static function uninstall($version): void
    {
        static::markUninstalled(true);
        static::cleanTables();
    }

    public static function update($from_version, $to_version, $context = null): void
    {
        $updateFile = __DIR__ . '/../update.php';
        if (is_file($updateFile)) {
            include $updateFile;
        }
    }

    public static function beforeUpdate($from_version, $to_version): array
    {
        return [];
    }

    public static function getMenus(): array
    {
        return [];
    }

    public static function dedupeMenus(): void
    {
    }

    public static function removeUnnecessaryMenus($previous_menus): void
    {
    }

    protected static function markUninstalled(bool $uninstalled): void
    {
        try {
            $file = base_path() . '/plugin/.local-state.json';
            $data = [];
            if (is_file($file)) {
                $data = json_decode((string)@file_get_contents($file), true) ?: [];
            }
            $list = $data['uninstalled'] ?? [];
            if (!is_array($list)) {
                $list = [];
            }
            if ($uninstalled) {
                $list['toolcms'] = true;
            } else {
                unset($list['toolcms']);
            }
            $data['uninstalled'] = $list;
            $data['updated_at'] = date('Y-m-d H:i:s');
            @file_put_contents($file, json_encode($data, JSON_UNESCAPED_UNICODE));
        } catch (Throwable $e) {
        }
    }

    protected static function installSql(): void
    {
        static::importSql(__DIR__ . '/../install.sql');
    }

    protected static function cleanTables(): void
    {
        try {
            $rows = Db::connection(static::$connection)->select("SHOW TABLES LIKE 'toolcms\\_%'");
        } catch (Throwable $e) {
            return;
        }
        foreach ((array)$rows as $row) {
            $values = array_values((array)$row);
            $table = (string)($values[0] ?? '');
            if (!preg_match('/^toolcms_[A-Za-z0-9_]+$/', $table)) {
                continue;
            }
            try {
                Db::connection(static::$connection)->statement("DROP TABLE IF EXISTS `$table`");
            } catch (Throwable $e) {
            }
        }
    }

    public static function importSql(string $mysqlDumpFile): void
    {
        if (!is_file($mysqlDumpFile)) {
            return;
        }
        foreach (explode(';', (string)file_get_contents($mysqlDumpFile)) as $sql) {
            $sql = trim($sql);
            if ($sql === '') {
                continue;
            }
            try {
                Db::connection(static::$connection)->statement($sql);
            } catch (Throwable $e) {
            }
        }
    }
}
