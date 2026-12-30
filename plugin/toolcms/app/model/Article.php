<?php

namespace plugin\toolcms\app\model;

/**
 * Default article model.
 *
 * After extending the generic content record, articles still use toolcms_articles,
 * but category, tag and link capabilities are now resolved dynamically from per-model tables.
 */
class Article extends ContentRecord
{
    protected $table = 'toolcms_articles';
}
