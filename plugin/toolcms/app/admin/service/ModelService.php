<?php

namespace plugin\toolcms\app\admin\service;

use plugin\toolcms\app\model\ContentCategory;
use support\Db;

/**
 * Content model registry.
 *
 * Each model has its own content table and category table:
 * - The default article model keeps using toolcms_articles / toolcms_categories, preserving old data and URLs;
 * - Other models use toolcms_{key} / toolcms_{key}_categories;
 * - Category slugs are globally unique in toolcms_category_index and are used to resolve a category URL back to its owning model.
 */
class ModelService
{
    public const DEFAULT_KEY = 'article';

    /**
     * Fixed field objects; excludes model content/category objects.
     */
    public static function baseObjects(): array
    {
        return [
            'global' => '全局',
            'category' => '分类',
            'article' => '文章',
            'page' => '单页',
            'tag' => '标签',
            'comment' => '评论',
            'user' => '用户',
        ];
    }

    /**
     * Model registry; when tables are not yet created, fall back to the built-in article model to avoid errors during installation.
     */
    public static function all(bool $onlyEnabled = false): array
    {
        $fallback = [static::defaultRow()];
        try {
            $query = Db::connection('mysql')->table('toolcms_models');
            if ($onlyEnabled) {
                $query->where('status', 1);
            }
            $rows = $query->orderBy('is_default', 'desc')->orderBy('sort')->orderBy('id')->get()->all();
            if ($rows) {
                return array_map(static fn($row) => (array) $row, $rows);
            }
        } catch (\Throwable $e) {
            return $fallback;
        }
        return $fallback;
    }

    public static function enabled(): array
    {
        return static::all(true);
    }

    public static function get(string $key): ?array
    {
        $key = trim($key);
        if ($key === '') {
            return null;
        }
        foreach (static::all() as $model) {
            if ((string) ($model['key'] ?? '') === $key) {
                return $model;
            }
        }
        return $key === self::DEFAULT_KEY ? static::defaultRow() : null;
    }

    public static function defaultRow(): array
    {
        return [
            'id' => 0,
            'key' => self::DEFAULT_KEY,
            'name' => '文章',
            'content_table' => 'toolcms_articles',
            'category_table' => 'toolcms_categories',
            'is_default' => 1,
            'status' => 1,
            'sort' => 0,
            'icon' => 'layui-icon-file',
            'list_template' => '',
            'detail_template' => '',
            'category_template' => '',
            'config' => '',
        ];
    }

    public static function defaultModel(): array
    {
        foreach (static::all() as $model) {
            if ((int) ($model['is_default'] ?? 0) === 1) {
                return $model;
            }
        }
        return static::defaultRow();
    }

    public static function isDefault(string $key): bool
    {
        $model = static::get($key);
        return $model && (int) ($model['is_default'] ?? 0) === 1;
    }

    public static function contentTable(string $key): string
    {
        $model = static::get($key);
        return (string) ($model['content_table'] ?? '');
    }

    public static function categoryTable(string $key): string
    {
        $model = static::get($key);
        return (string) ($model['category_table'] ?? '');
    }

    public static function contentObject(string $key): string
    {
        return $key === self::DEFAULT_KEY ? 'article' : 'content:' . $key;
    }

    public static function categoryObject(string $key): string
    {
        return $key === self::DEFAULT_KEY ? 'category' : 'category:' . $key;
    }

    public static function isContentObject(string $object): bool
    {
        return $object === 'article'
            || (str_starts_with($object, 'content:') && static::get(substr($object, 8)) !== null);
    }

    public static function isCategoryObject(string $object): bool
    {
        return $object === 'category'
            || (str_starts_with($object, 'category:') && static::get(substr($object, 9)) !== null);
    }

    public static function modelFromObject(string $object): ?string
    {
        if ($object === 'article' || $object === 'category') {
            return self::DEFAULT_KEY;
        }
        if (str_starts_with($object, 'content:')) {
            $key = substr($object, 8);
            return static::get($key) ? $key : null;
        }
        if (str_starts_with($object, 'category:')) {
            $key = substr($object, 9);
            return static::get($key) ? $key : null;
        }
        return null;
    }

    public static function objectLabel(string $object): string
    {
        $key = static::modelFromObject($object);
        if ($key !== null) {
            $model = static::get($key) ?? static::defaultRow();
            $name = (string) ($model['name'] ?? '内容');
            return $object === 'category' || str_starts_with($object, 'category:') ? $name . '分类' : $name;
        }
        return static::baseObjects()[$object] ?? $object;
    }

    /**
     * Objects available to field management: fixed objects plus the content/category objects of every non-default model.
     */
    public static function fieldObjects(): array
    {
        $objects = static::baseObjects();
        foreach (static::all(true) as $model) {
            $key = (string) ($model['key'] ?? '');
            if ($key === '' || (int) ($model['is_default'] ?? 0) === 1) {
                continue;
            }
            $name = (string) ($model['name'] ?? $key);
            $objects['content:' . $key] = $name;
            $objects['category:' . $key] = $name . '分类';
        }
        return $objects;
    }

    public static function objectTable(string $object): string
    {
        if ($object === 'article') {
            return static::contentTable(self::DEFAULT_KEY);
        }
        if ($object === 'category') {
            return static::categoryTable(self::DEFAULT_KEY);
        }
        if (str_starts_with($object, 'content:')) {
            return static::contentTable(substr($object, 8));
        }
        if (str_starts_with($object, 'category:')) {
            return static::categoryTable(substr($object, 9));
        }
        $tables = [
            'page' => 'toolcms_pages',
            'tag' => 'toolcms_tags',
            'comment' => 'toolcms_comments',
            'user' => 'toolcms_users',
        ];
        return $tables[$object] ?? '';
    }

    /**
     * Reverse-look up the model key from a content table; used by Eloquent dynamic models to auto-detect their owning model.
     */
    public static function keyForContentTable(string $table): ?string
    {
        foreach (static::all() as $model) {
            if ((string) ($model['content_table'] ?? '') === $table) {
                return (string) $model['key'];
            }
        }
        return $table === 'toolcms_articles' ? self::DEFAULT_KEY : null;
    }

    public static function keyForCategoryTable(string $table): ?string
    {
        foreach (static::all() as $model) {
            if ((string) ($model['category_table'] ?? '') === $table) {
                return (string) $model['key'];
            }
        }
        return $table === 'toolcms_categories' ? self::DEFAULT_KEY : null;
    }

    /**
     * Find a category via its global category slug and automatically switch to that model's category table.
     */
    public static function findCategoryBySlug(string $slug): ?ContentCategory
    {
        $slug = trim($slug);
        if ($slug === '') {
            return null;
        }
        try {
            $row = Db::connection('mysql')->table('toolcms_category_index')
                ->where('slug', $slug)
                ->where('status', 1)
                ->first();
        } catch (\Throwable $e) {
            $row = null;
        }
        $modelKey = $row ? (string) $row->model_key : self::DEFAULT_KEY;
        $categoryId = $row ? (int) $row->category_id : 0;
        $model = static::get($modelKey);
        if (!$model || (int) ($model['status'] ?? 0) !== 1) {
            return null;
        }
        $table = static::categoryTable($modelKey);
        if ($table === '') {
            return null;
        }
        $category = (new ContentCategory())->setTable($table);
        $query = $category->newQuery()->where('slug', $slug)->where('status', 1);
        if ($categoryId > 0) {
            $query->where('id', $categoryId);
        }
        /** @var ContentCategory|null $found */
        $found = $query->first();
        return $found;
    }

    /**
     * Whether a category slug is available (globally).
     */
    public static function categorySlugAvailable(string $slug, string $modelKey, int $categoryId = 0): bool
    {
        $slug = trim($slug);
        if ($slug === '') {
            return true;
        }
        try {
            $row = Db::connection('mysql')->table('toolcms_category_index')->where('slug', $slug)->first();
        } catch (\Throwable $e) {
            return true;
        }
        if (!$row) {
            return true;
        }
        return (string) $row->model_key === $modelKey && (int) $row->category_id === $categoryId;
    }

    /**
     * Write a category into the global slug index; called after a category is saved/deleted.
     */
    public static function syncCategory(ContentCategory $category): void
    {
        $modelKey = $category->modelKey();
        $table = $category->getTable();
        if ($modelKey === null || $table === '') {
            return;
        }
        $id = (int) $category->id;
        if ($id <= 0) {
            return;
        }
        $slug = trim((string) ($category->slug ?? ''));
        try {
            Db::connection('mysql')->table('toolcms_category_index')
                ->where('model_key', $modelKey)
                ->where('category_id', $id)
                ->delete();
            if ($slug === '') {
                return;
            }
            Db::connection('mysql')->table('toolcms_category_index')->insert([
                'slug' => $slug,
                'model_key' => $modelKey,
                'category_id' => $id,
                'name' => (string) ($category->name ?? ''),
                'status' => (int) ($category->status ?? 1) ? 1 : 0,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            // Unique-index conflicts are shown as friendly prompts by the controller before saving; silently ignore here so category saving does not fail entirely due to index sync.
        }
    }

    public static function removeCategory(string $modelKey, int $categoryId): void
    {
        try {
            Db::connection('mysql')->table('toolcms_category_index')
                ->where('model_key', $modelKey)
                ->where('category_id', $categoryId)
                ->delete();
        } catch (\Throwable $e) {
        }
    }

    /**
     * Rebuild the category slug index for a model.
     */
    public static function rebuildCategoryIndex(string $modelKey): void
    {
        $table = static::categoryTable($modelKey);
        if ($table === '') {
            return;
        }
        try {
            Db::connection('mysql')->table('toolcms_category_index')->where('model_key', $modelKey)->delete();
            $rows = Db::connection('mysql')->table($table)->where('status', 1)->get();
            foreach ($rows as $row) {
                $slug = trim((string) ($row->slug ?? ''));
                if ($slug === '') {
                    continue;
                }
                Db::connection('mysql')->table('toolcms_category_index')->insert([
                    'slug' => $slug,
                    'model_key' => $modelKey,
                    'category_id' => (int) $row->id,
                    'name' => (string) ($row->name ?? ''),
                    'status' => (int) ($row->status ?? 1) ? 1 : 0,
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            }
        } catch (\Throwable $e) {
        }
    }

    public static function rebuildAllCategoryIndexes(): void
    {
        foreach (static::all() as $model) {
            static::rebuildCategoryIndex((string) $model['key']);
        }
    }

    /**
     * Create a model: create its content table and category table and write to the registry.
     *
     * @return array{0:bool,1:string,2:array}
     */
    public static function create(string $key, string $name, array $extra = []): array
    {
        $key = strtolower(trim($key));
        $name = trim($name);
        if (!preg_match('/^[a-z][a-z0-9_]{1,23}$/', $key)) {
            return [false, '模型标识只能使用小写字母、数字、下划线，且必须以字母开头（2–24 个字符）', []];
        }
        if (in_array($key, ['article', 'category', 'global', 'page', 'tag', 'comment', 'user', 'model', 'models', 'field', 'fields', 'admin', 'api'], true)) {
            return [false, '模型标识「' . $key . '」是系统保留字，请更换', []];
        }
        if ($name === '') {
            return [false, '模型名称不能为空', []];
        }
        if (static::get($key)) {
            return [false, '模型标识已存在', []];
        }

        $contentTable = 'toolcms_' . $key;
        $categoryTable = 'toolcms_' . $key . '_categories';
        if (static::tableExists($contentTable) || static::tableExists($categoryTable)) {
            return [false, '目标数据表已存在，请更换模型标识', []];
        }

        try {
            static::createContentTable($contentTable, $name);
            static::createCategoryTable($categoryTable, $name . '分类');
            Db::connection('mysql')->table('toolcms_models')->insert([
                'key' => $key,
                'name' => $name,
                'content_table' => $contentTable,
                'category_table' => $categoryTable,
                'is_default' => 0,
                'status' => 1,
                'sort' => (int) ($extra['sort'] ?? 0),
                'icon' => (string) ($extra['icon'] ?? 'layui-icon-file'),
                'list_template' => (string) ($extra['list_template'] ?? ''),
                'detail_template' => (string) ($extra['detail_template'] ?? ''),
                'category_template' => (string) ($extra['category_template'] ?? ''),
                'config' => (string) ($extra['config'] ?? ''),
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            try {
                Db::connection('mysql')->statement('DROP TABLE IF EXISTS `' . $contentTable . '`');
                Db::connection('mysql')->statement('DROP TABLE IF EXISTS `' . $categoryTable . '`');
            } catch (\Throwable $dropError) {
            }
            return [false, '创建模型失败：' . $e->getMessage(), []];
        }

        return [true, '创建成功', static::get($key) ?? []];
    }

    public static function update(string $key, array $data): bool
    {
        $model = static::get($key);
        if (!$model) {
            return false;
        }
        $payload = [];
        foreach (['name', 'status', 'sort', 'icon', 'list_template', 'detail_template', 'category_template', 'config'] as $field) {
            if (array_key_exists($field, $data)) {
                $payload[$field] = $data[$field];
            }
        }
        if ((int) ($model['is_default'] ?? 0) === 1) {
            $payload['status'] = 1;
        }
        if ($payload) {
            $payload['updated_at'] = date('Y-m-d H:i:s');
            Db::connection('mysql')->table('toolcms_models')->where('key', $key)->update($payload);
        }
        return true;
    }

    public static function tableExists(string $table): bool
    {
        try {
            $rows = Db::connection('mysql')->select(
                "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?",
                [$table]
            );
            return (bool) $rows;
        } catch (\Throwable $e) {
            return false;
        }
    }

    protected static function createContentTable(string $table, string $label): void
    {
        $comment = str_replace("'", "''", $label);
        $sql = "CREATE TABLE `{$table}` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL COMMENT '标题',
  `slug` varchar(180) NULL DEFAULT NULL COMMENT '内容别名(URL)',
  `content` longtext NOT NULL COMMENT '内容',
  `summary` varchar(500) NULL DEFAULT NULL COMMENT '摘要',
  `thumb` varchar(255) NULL DEFAULT NULL COMMENT '缩略图',
  `category_id` int NOT NULL DEFAULT 0 COMMENT '分类ID',
  `tags` varchar(255) NULL DEFAULT NULL COMMENT '标签',
  `views` int NOT NULL DEFAULT 0 COMMENT '浏览量',
  `likes` int NOT NULL DEFAULT 0 COMMENT '点赞数',
  `is_top` tinyint(1) NOT NULL DEFAULT 0 COMMENT '是否置顶',
  `is_recommend` tinyint(1) NOT NULL DEFAULT 0 COMMENT '是否推荐',
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '状态 0隐藏 1显示',
  `sort` int NOT NULL DEFAULT 0 COMMENT '排序值',
  `seo_title` varchar(255) NULL DEFAULT NULL COMMENT 'SEO标题',
  `seo_keywords` varchar(255) NULL DEFAULT NULL COMMENT 'SEO关键词',
  `seo_description` varchar(500) NULL DEFAULT NULL COMMENT 'SEO描述',
  `theme` varchar(120) NULL DEFAULT NULL COMMENT '内容模板，留空跟随主题默认',
  `domain` varchar(255) NULL DEFAULT NULL COMMENT '绑定域名或URL，留空跟随站点',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `user_id` int NOT NULL DEFAULT 0 COMMENT '发布者ID',
  `type` tinyint(1) NOT NULL DEFAULT 1 COMMENT '内容类型，1 markdown，2 html',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_slug` (`slug`),
  KEY `category_id` (`category_id`),
  KEY `status` (`status`),
  KEY `is_top` (`is_top`),
  KEY `is_recommend` (`is_recommend`),
  KEY `user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='{$comment}内容表'";
        Db::connection('mysql')->statement($sql);
    }

    protected static function createCategoryTable(string $table, string $label): void
    {
        $comment = str_replace("'", "''", $label);
        $sql = "CREATE TABLE `{$table}` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL COMMENT '分类名称',
  `slug` varchar(100) NULL DEFAULT NULL COMMENT '分类别名',
  `parent_id` int NOT NULL DEFAULT 0 COMMENT '父级ID',
  `description` varchar(500) NULL DEFAULT NULL COMMENT '分类描述',
  `thumb` varchar(255) NULL DEFAULT NULL COMMENT '缩略图',
  `sort` int NOT NULL DEFAULT 0 COMMENT '排序值',
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '状态 0隐藏 1显示',
  `seo_title` varchar(255) NULL DEFAULT NULL COMMENT 'SEO标题',
  `seo_keywords` varchar(255) NULL DEFAULT NULL COMMENT 'SEO关键词',
  `seo_description` varchar(500) NULL DEFAULT NULL COMMENT 'SEO描述',
  `theme` varchar(120) NULL DEFAULT NULL COMMENT '栏目模板，留空跟随主题默认',
  `domain` varchar(255) NULL DEFAULT NULL COMMENT '绑定域名或URL，留空跟随站点',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`),
  UNIQUE KEY `name` (`name`),
  KEY `parent_id` (`parent_id`),
  KEY `status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='{$comment}'";
        Db::connection('mysql')->statement($sql);
    }
}
