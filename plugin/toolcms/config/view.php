<?php

use plugin\toolcms\app\service\BladeTemplate;

return [
    // Built-in Blade-compatible engine for the plugin (no third-party dependency; the plugin directory no longer ships vendor)
    'handler' => BladeTemplate::class,
    'options' => [
        // Template file extension
        'view_suffix' => 'blade.php',
        // Template cache directory
        'cache_path' => runtime_path() . '/views/',
    ]
];
