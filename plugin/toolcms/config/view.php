<?php

use plugin\toolcms\app\service\BladeTemplate;

return [
    // 插件内置的 Blade 兼容引擎（无第三方依赖，插件目录不再需要 vendor）
    'handler' => BladeTemplate::class,
    'options' => [
        // 模板文件扩展名
        'view_suffix' => 'blade.php',
        // 模板缓存目录
        'cache_path' => runtime_path() . '/views/',
    ]
];
