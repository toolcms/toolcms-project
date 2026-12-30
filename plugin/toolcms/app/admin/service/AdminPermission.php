<?php

namespace plugin\toolcms\app\admin\service;

/**
 * Admin permission definitions.
 *
 * Two layers:
 *   Menu-access permissions: decide which admin modules can be entered (Dashboard, Content, Users, Extensions, System);
 *   Execution permissions: decide whether, after entering a module, one can create, edit, delete, move, copy, or upload images/files.
 * Menus, route middleware and the role settings page share the same set of keys.
 */
class AdminPermission
{
    public const ALL = '*';

    public static function groups(): array
    {
        $contentItems = [
            'content.article' => '文章管理',
            'content.category' => '分类管理',
            'content.tag' => '标签管理',
            'content.page' => '单页管理',
            'content.comment' => '评论管理',
            'content.attachment' => '附件管理',
        ];
        $modelGroups = [];
        foreach (ModelService::enabled() as $model) {
            if ((int)($model['is_default'] ?? 0) === 1) {
                continue;
            }
            $key = (string)($model['key'] ?? '');
            $name = (string)($model['name'] ?? $key);
            if ($key === '') {
                continue;
            }
            $groupTitle = str_ends_with($name, '模型') ? $name : $name . '模型';
            $modelGroups['model.' . $key] = [
                'label' => $groupTitle,
                'items' => [
                    'content.' . $key . '.category' => $name . '分类',
                    'content.' . $key => $name . '内容',
                ],
            ];
        }

        $groups = [
            'dashboard' => [
                'label' => '工作台',
                'items' => [
                    'dashboard' => '工作台',
                ],
            ],
            'content' => [
                'label' => '内容',
                'items' => $contentItems,
            ],
        ];
        $groups += $modelGroups;
        $groups += [
            'user' => [
                'label' => '用户与权限',
                'items' => [
                    'user.member' => '用户管理',
                    'user.role' => '角色权限',
                ],
            ],
            'extension' => [
                'label' => '扩展管理',
                'items' => [
                    'system.plugin' => '插件管理',
                    'appearance.theme' => '主题管理',
                ],
            ],
            'system' => [
                'label' => '系统',
                'items' => [
                    'system.setting' => '站点设置',
                    'system.cache' => '系统清理',
                    'system.menu' => '菜单管理',
                    'appearance.field' => '字段管理',
                    'content.model' => '模型管理',
                ],
            ],
            'action' => [
                'label' => '管理权限',
                'items' => [
                    'action.create' => '新增',
                    'action.edit' => '编辑',
                    'action.delete' => '删除',
                    'action.move' => '移动',
                    'action.copy' => '复制',
                    'action.upload' => '上传图片/文件',
                ],
            ],
        ];
        return $groups;
    }

    public static function items(): array
    {
        $items = [];
        foreach (static::groups() as $group) {
            $items += $group['items'];
        }
        return $items;
    }

    public static function labels(): array
    {
        $labels = [];
        foreach (static::groups() as $groupKey => $group) {
            foreach ($group['items'] as $permission => $label) {
                $labels[$permission] = $groupKey === 'action' ? '管理权限：' . $label : $label;
            }
        }
        return $labels;
    }

    public static function isValid(string $permission): bool
    {
        return $permission === self::ALL || isset(static::items()[$permission]);
    }
}
