<?php

return [
    'enable' => true,
    // 生产默认关闭调试；排查问题时可启动前设置 WEBMAN_DEBUG=1
    'debug' => getenv('WEBMAN_DEBUG') === '1',
    'name' => 'TOOLCMS',
    'description' => '文章、分类、标签、评论、单页管理，字段管理（全局/分类/内容/单页/标签/评论/用户 7 类对象、25 种类型），会员资料仅开放固定白名单字段',
    'author' => 'Jason',
    'version' => '1.1.0'
];
