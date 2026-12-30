<?php

namespace plugin\toolcms\app\admin\service;

class AdminMenu
{
    public static function tree(): array
    {
        return static::buildTree(true);
    }

    /**
     * Complete menu tree without permission filtering, used by "System Settings -> Menu Management" for ordering.
     */
    public static function rawTree(): array
    {
        return static::buildTree(false);
    }

    protected static function buildTree(bool $checkPermission): array
    {
        $menus = (array)config('plugin.toolcms.admin_menu', []);
        $pluginMenu = PluginService::settingsMenu();
        if ($pluginMenu) {
            $systemIndex = null;
            foreach ($menus as $index => $item) {
                if ((string)($item['key'] ?? '') === 'system') {
                    $systemIndex = $index;
                    break;
                }
            }
            if ($systemIndex === null) {
                $menus[] = $pluginMenu;
            } else {
                array_splice($menus, $systemIndex, 0, [$pluginMenu]);
            }
        }
        // Extension management keeps only the builtin system entry; ordinary plugin pages live under "Plugin Configuration".
        // A disabled plugin's menu disappears immediately, avoiding dead entries that only show "plugin not enabled" when clicked.
        $pluginAdminMenus = PluginService::adminMenus();
        if ($pluginAdminMenus) {
            $hasExtension = false;
            foreach ($menus as &$menu) {
                if ((string)($menu['key'] ?? '') !== 'extension') {
                    continue;
                }
                $hasExtension = true;
                $children = (array)($menu['children'] ?? []);
                $pos = count($children);
                foreach ($children as $index => $child) {
                    if ((string)($child['key'] ?? '') === 'appearance.theme') {
                        $pos = $index;
                        break;
                    }
                }
                array_splice($children, $pos, 0, $pluginAdminMenus);
                $menu['children'] = $children;
                break;
            }
            unset($menu);
            if (!$hasExtension) {
                $menus[] = [
                    'title' => '扩展管理',
                    'key' => 'extension',
                    'icon' => 'layui-icon-component',
                    'children' => $pluginAdminMenus,
                ];
            }
        }

        // Each enabled non-default model becomes a top-level menu: Product model -> Product categories / Product content.
        // The default article model keeps using the static "Content Management" entry to avoid two sets of entries mixed in the same group.
        $modelGroups = [];
        foreach (ModelService::enabled() as $model) {
            if ((int)($model['is_default'] ?? 0) === 1) {
                continue;
            }
            $key = (string)($model['key'] ?? '');
            if ($key === '') {
                continue;
            }
            $name = (string)($model['name'] ?? $key);
            $groupTitle = str_ends_with($name, '模型') ? $name : $name . '模型';
            $icon = (string)($model['icon'] ?? '');
            $modelGroups[] = [
                'title' => $groupTitle,
                'key' => 'model.' . $key,
                'icon' => $icon !== '' ? $icon : 'layui-icon-template-1',
                'children' => [
                    [
                        'title' => $name . '分类',
                        'key' => 'content.' . $key . '.category',
                        'icon' => 'layui-icon-list',
                        'permission' => 'content.' . $key . '.category',
                        'href' => '/app/toolcms/admin/category/' . $key . '/index',
                    ],
                    [
                        'title' => $name . '内容',
                        'key' => 'content.' . $key,
                        'icon' => 'layui-icon-file',
                        'permission' => 'content.' . $key,
                        'href' => '/app/toolcms/admin/content/' . $key . '/index',
                    ],
                ],
            ];
        }
        if ($modelGroups) {
            $contentIndex = null;
            foreach ($menus as $index => $menu) {
                if ((string)($menu['key'] ?? '') === 'content') {
                    $contentIndex = $index;
                    break;
                }
            }
            $insertAt = $contentIndex === null ? count($menus) : $contentIndex + 1;
            array_splice($menus, $insertAt, 0, $modelGroups);
        }

        // Local apps sibling to toolcms: mount menus only for installed and enabled apps.
        $localAppMenus = LocalApps::menuGroups();
        if ($localAppMenus) {
            $menus = array_merge($menus, $localAppMenus);
        }

        $menus = MenuOrder::apply($menus);

        $nextId = 1;
        return static::build($menus, 0, $nextId, $checkPermission);
    }

    protected static function build(array $items, int $pid, int &$nextId, bool $checkPermission = true): array
    {
        $result = [];
        foreach ($items as $item) {
            $permission = (string)($item['permission'] ?? '');
            if ($checkPermission && $permission !== '' && !AdminAuth::can($permission)) {
                continue;
            }
            $children = static::build((array)($item['children'] ?? []), 0, $nextId, $checkPermission);
            if (!empty($item['children']) && !$children) {
                continue;
            }
            $id = $nextId++;
            $node = [
                'id' => $id,
                'pid' => $pid,
                'title' => (string)($item['title'] ?? ''),
                'name' => (string)($item['title'] ?? ''),
                'value' => $id,
                'type' => $children ? 0 : 1,
                'href' => (string)($item['href'] ?? ''),
                'icon' => static::icon((string)($item['icon'] ?? '')),
                'status' => 1,
                'sort' => (int)($item['sort'] ?? 0),
                'key' => (string)($item['key'] ?? ''),
                'permission' => $permission,
                'openType' => (string)($item['openType'] ?? ''),
            ];
            if ($children) {
                $children = static::reparent($children, $id);
                $node['children'] = $children;
            }
            $result[] = $node;
        }
        return $result;
    }

    protected static function reparent(array $items, int $pid): array
    {
        foreach ($items as &$item) {
            $item['pid'] = $pid;
            if (!empty($item['children'])) {
                $item['children'] = static::reparent($item['children'], (int)$item['id']);
            }
        }
        return $items;
    }

    public static function icon(string $icon): string
    {
        if ($icon === '') {
            return '';
        }
        return str_starts_with($icon, 'layui-icon') ? 'layui-icon ' . $icon : $icon;
    }
}
