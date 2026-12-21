<?php

namespace plugin\toolcms\app\model;

/**
 * 默认文章模型。
 *
 * 继承通用内容记录后，文章仍然使用 toolcms_articles，
 * 但分类、标签、链接等能力已经改为按模型表动态解析。
 */
class Article extends ContentRecord
{
    protected $table = 'toolcms_articles';
}
