<?php

namespace plugin\toolcms\app\admin\service;

/**
 * Admin menu order.
 *
 * Only the ordering of menu keys is saved, not the database; the file lives at
 * plugin/toolcms/config/menu_order.json, and deleting it restores the default order.
 */
class MenuOrder
{
    protected const MAX_ITEMS = 200;

    public static function file(): string
    {
        return base_path() . '/plugin/toolcms/config/menu_order.json';
    }

    /**
     * @return array{version:int,top:array<int,string>,children:array<string,array<int,string>>}
     */
    public static function load(): array
    {
        $file = self::file();
        $empty = ['version' => 1, 'top' => [], 'children' => []];
        if (!is_file($file)) {
            return $empty;
        }

        $data = json_decode((string)@file_get_contents($file), true);
        if (!is_array($data)) {
            return $empty;
        }

        return self::normalize($data);
    }

    /**
     * Save the order file. Returns [success, message].
     *
     * @return array{0:bool,1:string}
     */
    public static function save(array $input): array
    {
        $order = self::normalize($input);
        if ($order['top'] === [] && $order['children'] === []) {
            return [false, '没有可保存的菜单顺序'];
        }

        $file = self::file();
        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return [false, '无法创建 config 目录，请检查目录权限'];
        }

        $json = json_encode($order, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if ($json === false) {
            return [false, '菜单顺序编码失败'];
        }

        $tmp = $file . '.tmp.' . getmypid();
        if (@file_put_contents($tmp, $json . PHP_EOL) === false) {
            return [false, '无法写入菜单顺序文件，请检查 config 目录权限'];
        }
        if (!@rename($tmp, $file)) {
            @unlink($tmp);
            return [false, '保存菜单顺序失败，请稍后重试'];
        }

        clearstatcache(true, $file);
        return [true, '菜单顺序已保存，刷新后台后生效'];
    }

    /**
     * @return array{0:bool,1:string}
     */
    public static function reset(): array
    {
        $file = self::file();
        if (is_file($file) && !@unlink($file)) {
            return [false, '删除 menu_order.json 失败，请检查文件权限'];
        }
        clearstatcache(true, $file);
        return [true, '已恢复默认菜单顺序，刷新后台后生效'];
    }

    /**
     * Reorder the menu tree according to the saved order; newly appeared, unregistered menus keep their original relative order and are appended at the end.
     */
    public static function apply(array $items): array
    {
        $order = self::load();
        return self::sortLevel($items, (array)($order['top'] ?? []), $order);
    }

    /**
     * Recursively reorder top-level menus and submenus.
     */
    protected static function sortLevel(array $items, array $keys, array $order): array
    {
        $map = [];
        $extra = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $key = trim((string)($item['key'] ?? ''));
            if ($key !== '' && !isset($map[$key])) {
                $map[$key] = $item;
            } else {
                $extra[] = $item;
            }
        }

        $result = [];
        foreach ($keys as $key) {
            if (isset($map[$key])) {
                $result[] = self::sortChildren($map[$key], $order);
                unset($map[$key]);
            }
        }
        foreach ($map as $item) {
            $result[] = self::sortChildren($item, $order);
        }
        foreach ($extra as $item) {
            $result[] = self::sortChildren($item, $order);
        }
        return $result;
    }

    protected static function sortChildren(array $item, array $order): array
    {
        $key = trim((string)($item['key'] ?? ''));
        $children = (array)($item['children'] ?? []);
        if ($children) {
            $childOrder = $key !== '' ? (array)($order['children'][$key] ?? []) : [];
            $item['children'] = self::sortLevel($children, $childOrder, $order);
        }
        return $item;
    }

    /**
     * Keep only valid keys; drop empty values, duplicates and over-deep data.
     *
     * @return array{version:int,top:array<int,string>,children:array<string,array<int,string>>}
     */
    protected static function normalize(array $input): array
    {
        $top = self::keys($input['top'] ?? []);
        $children = [];
        foreach ((array)($input['children'] ?? []) as $parent => $keys) {
            if (!is_string($parent) || !self::isKey($parent)) {
                continue;
            }
            $list = self::keys($keys);
            if ($list !== []) {
                $children[$parent] = $list;
            }
        }

        return [
            'version' => 1,
            'top' => $top,
            'children' => $children,
        ];
    }

    /**
     * @return array<int,string>
     */
    protected static function keys(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $result = [];
        foreach ($value as $key) {
            if (!is_string($key) || !self::isKey($key) || isset($result[$key])) {
                continue;
            }
            $result[$key] = true;
            if (count($result) >= self::MAX_ITEMS) {
                break;
            }
        }
        return array_keys($result);
    }

    protected static function isKey(string $key): bool
    {
        return strlen($key) <= 120
            && strlen($key) >= 1
            && preg_match('/^[a-zA-Z0-9_.:-]+$/', $key) === 1;
    }
}
