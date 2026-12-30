<?php

return [
    'enable' => true,
    // Debug is disabled by default in production; to troubleshoot, set WEBMAN_DEBUG=1 before starting
    'debug' => getenv('WEBMAN_DEBUG') === '1',
    'name' => 'TOOLCMS',
    // Full title shown in the admin browser tab; the short name is reserved for the sidebar logo.
    'admin_title' => 'TOOLCMS 内容管理系统',
    'description' => '文章、分类、标签、评论、单页管理，字段管理（全局/分类/内容/单页/标签/评论/用户 7 类对象、25 种类型），会员资料仅开放固定白名单字段',
    'author' => 'Jason',
    'version' => '1.1.0'
];
