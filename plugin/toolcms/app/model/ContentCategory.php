<?php

namespace plugin\toolcms\app\model;

use plugin\toolcms\app\admin\service\ModelService;
use plugin\toolcms\app\service\ContentBinding;
use support\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Generic category record. Each model has its own category table, and category IDs each start from 1.
 * Category slugs are globally unique via toolcms_category_index.
 */
class ContentCategory extends Model
{
    protected $connection = 'mysql';

    protected $table = 'toolcms_categories';

    protected $primaryKey = 'id';

    protected static function booted(): void
    {
        static::saved(function (ContentCategory $category) {
            ModelService::syncCategory($category);
        });
        static::deleted(function (ContentCategory $category) {
            $modelKey = $category->modelKey();
            if ($modelKey !== null) {
                ModelService::removeCategory($modelKey, (int) $category->id);
            }
        });
    }

    public function modelKey(): ?string
    {
        return ModelService::keyForCategoryTable($this->getTable());
    }

    public function contentTable(): string
    {
        $key = $this->modelKey();
        return $key ? ModelService::contentTable($key) : 'toolcms_articles';
    }

    public static function forModel(string $modelKey): self
    {
        $table = ModelService::categoryTable($modelKey);
        $category = new self();
        if ($table !== '') {
            $category->setTable($table);
        }
        return $category;
    }

    public function articles()
    {
        $related = new ContentRecord();
        $related->setTable($this->contentTable());
        return new HasMany($related->newQuery(), $this, 'category_id', 'id', 'articles');
    }

    public function parent()
    {
        $related = (new static())->setTable($this->getTable());
        return new BelongsTo($related->newQuery(), $this, 'parent_id', 'id', 'parent');
    }

    public function children()
    {
        $related = (new static())->setTable($this->getTable());
        return new HasMany($related->newQuery(), $this, 'parent_id', 'id', 'children');
    }

    public function link(): string
    {
        $key = $this->routeKey();
        if ($key !== '') {
            $prefix = trim((string) config('plugin.toolcms.routing.category_prefix', ''), '/');
            $url = toolcms_front_url(($prefix !== '' ? '/' . rawurlencode($prefix) : '') . '/' . rawurlencode($key) . '/');
            return ContentBinding::url((string) ($this->domain ?? ''), $url);
        }
        return '/app/toolcms/list?category_id=' . $this->id;
    }

    /**
     * Category IDs repeat across models, so category URLs must use slug; only legacy data without a slug falls back to ID.
     */
    public function routeKey(): string
    {
        $slug = trim((string) ($this->slug ?? ''));
        if ($slug !== '') {
            return $slug;
        }
        return $this->id ? (string) $this->id : '';
    }

    public static function treeOptions(iterable $categories, int $excludeId = 0): array
    {
        $grouped = [];
        foreach ($categories as $category) {
            $grouped[(int) $category->parent_id][] = $category;
        }

        $excluded = [];
        if ($excludeId) {
            $stack = [$excludeId];
            while ($stack) {
                $id = array_pop($stack);
                $excluded[$id] = true;
                foreach ($grouped[$id] ?? [] as $child) {
                    $stack[] = (int) $child->id;
                }
            }
        }

        $result = [];
        $traverse = function (int $parentId, int $depth) use (&$traverse, &$result, $grouped, $excluded) {
            foreach ($grouped[$parentId] ?? [] as $category) {
                if (isset($excluded[(int) $category->id])) {
                    continue;
                }
                $result[] = [
                    'id' => (int) $category->id,
                    'name' => $category->name,
                    'depth' => $depth,
                ];
                $traverse((int) $category->id, $depth + 1);
            }
        };
        $traverse(0, 0);

        return $result;
    }
}
