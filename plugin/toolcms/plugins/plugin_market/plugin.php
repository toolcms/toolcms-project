<?php

use plugin\toolcms\plugins\plugin_market\App;

return [
    'name' => 'plugin_market',
    'title' => '本地应用',
    'description' => '扫描 plugin/ 根目录下与 toolcms 同级的本地 Webman 应用，安装统一使用 TOOLCMS 主库。',
    'author' => 'TOOLCMS',
    'version' => '1.0.0',
    'icon' => 'layui-icon-app',
    'plugin' => App::class,
    'builtin' => true,
    'hooks' => [],
    'settings' => [],
    'admin' => [
        [
            'title' => '本地应用',
            'view' => 'index',
            'action' => 'pageIndex',
            'weight' => 30,
        ],
    ],
];
