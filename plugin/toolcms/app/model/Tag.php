<?php

namespace plugin\toolcms\app\model;

use plugin\toolcms\app\admin\service\ModelService;
use support\Db;
use support\Model;

/**
 * @property integer $id Primary key (primary key)
 * @property string $name Tag name
 * @property string $slug Tag alias
 * @property string $description Tag description
 * @property integer $count Number of articles
 * @property integer $status Status 0 hidden 1 visible
 * @property integer $sort Sort value
 * @property string $created_at Created time
 * @property string $updated_at Updated time
 */
class Tag extends Model
{
    /**
     * @var string
     */
    protected $connection = 'mysql';

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'toolcms_tags';

    /**
     * The primary key associated with the table.
     *
     * @var string
     */
    protected $primaryKey = 'id';

    /**
     * Front-end tag URL: /{tagPrefix}/{key}/; in app mode the /app/toolcms prefix is added.
     *
     * key is determined by routing.tag_key:
     *   slug (default) / id / name; when a corresponding item is missing it falls back in the order slug -> id -> parameter page,
     *   ensuring that as long as the tag exists it has an accessible canonical URL.
     * @return string
     */
    public function link(): string
    {
        $prefix = trim((string) config('plugin.toolcms.routing.tag_prefix', 'tags'), '/');
        $mode = (string) config('plugin.toolcms.routing.tag_key', 'slug');
        $base = '/' . ($prefix !== '' ? rawurlencode($prefix) . '/' : '');

        if ($mode === 'id' && $this->id) {
            return toolcms_front_url($base . (int) $this->id . '/');
        }

        if ($mode === 'name') {
            $name = trim((string) ($this->name ?? ''));
            // A name containing "/" cannot live in a single path segment; fall back to the alias
            if ($name !== '' && strpos($name, '/') === false) {
                return toolcms_front_url($base . rawurlencode($name) . '/');
            }
        }

        $slug = trim((string) ($this->slug ?? ''));
        if ($slug !== '') {
            return toolcms_front_url($base . rawurlencode($slug) . '/');
        }

        if ($this->id) {
            return toolcms_front_url($base . (int) $this->id . '/');
        }

        return '/app/toolcms/list?tag_id=' . $this->id;
    }

    /**
     * Mass-assignable attributes
     *
     * @var array
     */
    protected $fillable = [
        'name', 'slug', 'description', 'count', 'status', 'sort', 'created_at', 'updated_at'
    ];

    /**
     * Front-end visible tags: the tag is enabled and associated with at least one front-end visible piece of content.
     *
     * Content is split into per-model tables and the tag-association table carries model_key, so this checks model by model;
     * it no longer queries only the default article table, otherwise tags attached solely to new-model content are misjudged as 404.
     *
     * @param \support\Model|\Illuminate\Database\Eloquent\Builder $query
     * @return mixed
     */
    public function scopeVisible($query)
    {
        return $query->where('status', 1)
            ->where(function ($existsQuery) {
                $hasModel = false;
                foreach (ModelService::enabled() as $model) {
                    $modelKey = (string) ($model['key'] ?? '');
                    $contentTable = (string) ($model['content_table'] ?? '');
                    $categoryTable = (string) ($model['category_table'] ?? '');
                    if ($modelKey === '' || $contentTable === '' || !ModelService::tableExists($contentTable)) {
                        continue;
                    }
                    $hasCategory = $categoryTable !== '' && ModelService::tableExists($categoryTable);
                    $existsQuery->orWhereExists(function ($sub) use ($modelKey, $contentTable, $categoryTable, $hasCategory) {
                        $sub->selectRaw('1')
                            ->from('toolcms_article_tag as tag_pivot')
                            ->join($contentTable . ' as tagged_content', function ($join) use ($modelKey) {
                                $join->on('tagged_content.id', '=', 'tag_pivot.article_id');
                                $join->where('tag_pivot.model_key', '=', $modelKey);
                            })
                            ->whereColumn('tag_pivot.tag_id', 'toolcms_tags.id')
                            ->where('tagged_content.status', 1);
                        if ($hasCategory) {
                            $sub->where(function ($categoryQuery) use ($categoryTable) {
                                $categoryQuery->whereNull('tagged_content.category_id')
                                    ->orWhere('tagged_content.category_id', 0)
                                    ->orWhereExists(function ($cat) use ($categoryTable) {
                                        $cat->selectRaw('1')
                                            ->from($categoryTable . ' as tagged_category')
                                            ->whereColumn('tagged_category.id', 'tagged_content.category_id')
                                            ->where('tagged_category.status', 1);
                                    });
                            });
                        }
                    });
                    $hasModel = true;
                }
                if (!$hasModel) {
                    $existsQuery->whereRaw('1 = 1');
                }
            });
    }

    /**
     * Add cross-model visible content counts to a tag collection, for the template's articles_count.
     *
     * @param iterable $tags
     */
    public static function applyContentCounts(iterable $tags): void
    {
        $ids = [];
        $list = [];
        foreach ($tags as $tag) {
            $id = (int) ($tag->id ?? 0);
            if ($id <= 0) {
                continue;
            }
            $ids[$id] = $id;
            $list[] = $tag;
            $tag->articles_count = 0;
        }
        if (!$ids) {
            return;
        }

        $counts = array_fill_keys($ids, 0);
        foreach (ModelService::enabled() as $model) {
            $modelKey = (string) ($model['key'] ?? '');
            $contentTable = (string) ($model['content_table'] ?? '');
            $categoryTable = (string) ($model['category_table'] ?? '');
            if ($modelKey === '' || $contentTable === '' || !ModelService::tableExists($contentTable)) {
                continue;
            }
            $hasCategory = $categoryTable !== '' && ModelService::tableExists($categoryTable);
            $rows = Db::connection('mysql')->table('toolcms_article_tag as tag_pivot')
                ->join($contentTable . ' as tagged_content', function ($join) use ($modelKey) {
                    $join->on('tagged_content.id', '=', 'tag_pivot.article_id');
                    $join->where('tag_pivot.model_key', '=', $modelKey);
                })
                ->where('tag_pivot.model_key', $modelKey)
                ->whereIn('tag_pivot.tag_id', $ids)
                ->where('tagged_content.status', 1)
                ->when($hasCategory, function ($query) use ($categoryTable) {
                    $query->where(function ($categoryQuery) use ($categoryTable) {
                        $categoryQuery->whereNull('tagged_content.category_id')
                            ->orWhere('tagged_content.category_id', 0)
                            ->orWhereExists(function ($cat) use ($categoryTable) {
                                $cat->selectRaw('1')
                                    ->from($categoryTable . ' as tagged_category')
                                    ->whereColumn('tagged_category.id', 'tagged_content.category_id')
                                    ->where('tagged_category.status', 1);
                            });
                    });
                })
                ->selectRaw('tag_pivot.tag_id, COUNT(*) as aggregate')
                ->groupBy('tag_pivot.tag_id')
                ->get();
            foreach ($rows as $row) {
                $tagId = (int) ($row->tag_id ?? 0);
                if (isset($counts[$tagId])) {
                    $counts[$tagId] += (int) ($row->aggregate ?? 0);
                }
            }
        }

        foreach ($list as $tag) {
            $tag->articles_count = $counts[(int) ($tag->id ?? 0)] ?? 0;
        }
    }

    /**
     * Articles associated with the tag
     */
    public function articles()
    {
        return $this->belongsToMany(Article::class, 'toolcms_article_tag', 'tag_id', 'article_id');
    }
} 