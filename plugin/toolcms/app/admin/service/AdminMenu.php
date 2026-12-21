<?php

namespace plugin\toolcms\app\admin\service;

class AdminMenu
{
    public static function tree(): array
    {
        return static::buildTree(true);
    }

    /**
     * 不做权限过滤的完整菜单树，供「系统设置 → 菜单管理」排序使用。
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
        // 扩展管理只保留 builtin 系统入口；普通插件的页面在「插件配置」。
        // 停用后的插件菜单立即消失，不再出现点进去只提示“插件未启用”的死入口。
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

        // 已启用的非默认模型各自成为一个一级菜单：产品模型 → 产品分类 / 产品内容。
        // 默认文章模型继续使用静态「内容管理」，避免两套入口混在同一组。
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

        // 与 toolcms 同级的本地应用：只挂已安装且启用的应用菜单。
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
