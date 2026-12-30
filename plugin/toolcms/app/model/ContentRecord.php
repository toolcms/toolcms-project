<?php

namespace plugin\toolcms\app\model;

use plugin\toolcms\app\admin\service\ModelService;
use plugin\toolcms\app\service\ContentBinding;
use support\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Generic content record.
 *
 * Each model uses an independent table, so content IDs can each start from 1.
 * The model context is reverse-resolved from the table name and does not depend on request-level global state, avoiding cross-request leakage in the long-running Webman process.
 */
class ContentRecord extends Model
{
    protected $connection = 'mysql';

    protected $table = 'toolcms_articles';

    protected $primaryKey = 'id';

    public function modelKey(): ?string
    {
        return ModelService::keyForContentTable($this->getTable());
    }

    public function categoryTable(): string
    {
        $key = $this->modelKey();
        return $key ? ModelService::categoryTable($key) : 'toolcms_categories';
    }

    public static function forModel(string $modelKey): self
    {
        $table = ModelService::contentTable($modelKey);
        $record = new self();
        if ($table !== '') {
            $record->setTable($table);
        }
        return $record;
    }

    public function category()
    {
        $related = new ContentCategory();
        $related->setTable($this->categoryTable());
        return new BelongsTo($related->newQuery(), $this, 'category_id', 'id', 'category');
    }

    public function tags()
    {
        $modelKey = $this->modelKey() ?: ModelService::DEFAULT_KEY;
        return $this->belongsToMany(Tag::class, 'toolcms_article_tag', 'article_id', 'tag_id')
            ->wherePivot('model_key', $modelKey);
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function scopeVisible($query)
    {
        return $query->where('status', 1)
            ->where(function ($q) {
                $q->whereNull('category_id')
                    ->orWhere('category_id', 0)
                    ->orWhereHas('category', function ($categoryQuery) {
                        $categoryQuery->where('status', 1);
                    });
            });
    }

    /**
     * Front-end content URL: /{categoryPrefix}/{categoryAlias}/{contentAlias}{suffix}
     * Category slugs are globally unique, so the URL needs no model prefix.
     */
    public function link(): string
    {
        $key = ($this->slug ?? '') !== '' ? $this->slug : (string) $this->id;
        $routing = (array) config('plugin.toolcms.routing', []);
        $prefix = trim((string) ($routing['category_prefix'] ?? ''), '/');
        $base = $prefix !== '' ? '/' . rawurlencode($prefix) : '';
        $suffix = (string) ($routing['article_suffix'] ?? '.html');
        $inCategory = (bool) ($routing['article_in_category'] ?? true);
        $category = $this->category;
        if (!$category && (int) ($this->category_id ?? 0) > 0) {
            $category = (new ContentCategory())->setTable($this->categoryTable())
                ->newQuery()->where('id', (int) $this->category_id)->first();
            if ($category) {
                $this->setRelation('category', $category);
            }
        }
        $catKey = $category ? $category->routeKey() : '';
        if ($inCategory && $catKey !== '') {
            $url = toolcms_front_url($base . '/' . rawurlencode($catKey) . '/' . rawurlencode($key) . $suffix);
        } elseif (!$inCategory) {
            $url = toolcms_front_url($base . '/' . rawurlencode($key) . $suffix);
        } else {
            $url = '/app/toolcms/article/' . rawurlencode($key) . '.html';
        }

        $domain = (string) ($this->domain ?? '');
        if (!ContentBinding::hasDomain($domain) && $category) {
            $domain = ContentBinding::origin((string) ($category->domain ?? ''));
        }
        return ContentBinding::url($domain, $url);
    }
}
