<?php

/**
 * Standalone TOOLCMS admin menu.
 *
 * The static section only contains fixed TOOLCMS pages; enabled plugins that
 * provide settings pages are appended dynamically by AdminMenu::tree() under
 * the top-level "Plugin Settings" group, which is hidden entirely when no
 * plugin has settings.
 */
return [
    [
        'title' => '数据面板',
        'key' => 'dashboard',
        'icon' => 'layui-icon-home',
        'permission' => 'dashboard',
        'href' => '/app/toolcms/admin/dashboard/index',
    ],
    [
        'title' => '内容管理',
        'key' => 'content',
        'icon' => 'layui-icon-read',
        'children' => [
		    ['title' => '分类管理', 'key' => 'content.category', 'icon' => 'layui-icon-list', 'permission' => 'content.category', 'href' => '/app/toolcms/admin/category/index'],
            ['title' => '文章管理', 'key' => 'content.article', 'icon' => 'layui-icon-file', 'permission' => 'content.article', 'href' => '/app/toolcms/admin/article/index'],
			['title' => '单页管理', 'key' => 'content.page', 'icon' => 'layui-icon-file-b', 'permission' => 'content.page', 'href' => '/app/toolcms/admin/page/index'],
            ['title' => '标签管理', 'key' => 'content.tag', 'icon' => 'layui-icon-note', 'permission' => 'content.tag', 'href' => '/app/toolcms/admin/tag/index'],
            ['title' => '评论管理', 'key' => 'content.comment', 'icon' => 'layui-icon-dialogue', 'permission' => 'content.comment', 'href' => '/app/toolcms/admin/comment/index'],
            ['title' => '附件管理', 'key' => 'content.attachment', 'icon' => 'layui-icon-folder', 'permission' => 'content.attachment', 'href' => '/app/toolcms/admin/attachment/index'],
        ],
    ],
    [
        'title' => '用户权限',
        'key' => 'user',
        'icon' => 'layui-icon-user',
        'children' => [
            ['title' => '用户管理', 'key' => 'user.member', 'icon' => 'layui-icon-group', 'permission' => 'user.member', 'href' => '/app/toolcms/admin/user/index'],
            ['title' => '角色权限', 'key' => 'user.role', 'icon' => 'layui-icon-auz', 'permission' => 'user.role', 'href' => '/app/toolcms/admin/role/index'],
        ],
    ],
    [
        'title' => '扩展管理',
        'key' => 'extension',
        'icon' => 'layui-icon-component',
        'children' => [
            ['title' => '插件管理', 'key' => 'system.plugin', 'icon' => 'layui-icon-app', 'permission' => 'system.plugin', 'href' => '/app/toolcms/admin/plugins/index'],
            ['title' => '主题管理', 'key' => 'appearance.theme', 'icon' => 'layui-icon-template', 'permission' => 'appearance.theme', 'href' => '/app/toolcms/admin/themes/index'],
        ],
    ],
    [
        'title' => '系统设置',
        'key' => 'system',
        'icon' => 'layui-icon-set',
        'children' => [
            ['title' => '站点设置', 'key' => 'system.setting', 'icon' => 'layui-icon-location', 'permission' => 'system.setting', 'href' => '/app/toolcms/admin/setting/index'],
            ['title' => '页面 TDK', 'key' => 'system.seo_tdk', 'icon' => 'layui-icon-search', 'permission' => 'system.setting', 'href' => '/app/toolcms/admin/setting/tdk'],
            ['title' => '菜单管理', 'key' => 'system.menu', 'icon' => 'layui-icon-menu-fill', 'permission' => 'system.menu', 'href' => '/app/toolcms/admin/menu-order/index'],
            ['title' => '字段设置', 'key' => 'appearance.field', 'icon' => 'layui-icon-form', 'permission' => 'appearance.field', 'href' => '/app/toolcms/admin/field/index'],
            ['title' => '全局字段', 'key' => 'appearance.field.global', 'icon' => 'layui-icon-set', 'permission' => 'appearance.field', 'href' => '/app/toolcms/admin/field/global'],
            ['title' => '模型管理', 'key' => 'content.model', 'icon' => 'layui-icon-template-1', 'permission' => 'content.model', 'href' => '/app/toolcms/admin/model/index'],			
			['title' => '系统清理', 'key' => 'system.cache', 'icon' => 'layui-icon-refresh', 'permission' => 'system.cache', 'href' => '/app/toolcms/admin/cache/index'],
        ],
    ],
];
