<?php

namespace plugin\toolcms\app\model;

use plugin\toolcms\app\admin\service\ModelService;
use support\Db;
use support\Model;

/**
 * @property integer $id 主键(主键)
 * @property string $name 标签名称
 * @property string $slug 标签别名
 * @property string $description 标签描述
 * @property integer $count 文章数量
 * @property integer $status 状态 0隐藏 1显示
 * @property integer $sort 排序值
 * @property string $created_at 创建时间
 * @property string $updated_at 更新时间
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
     * 标签前台链接：/{标签前缀}/{key}/；应用模式下加 /app/toolcms 前缀。
     *
     * key 由 routing.tag_key 决定：
     *   slug（默认）/ id / name；对应项缺失时按 slug → id → 参数页的顺序回退，
     *   保证只要标签存在就有一个可访问的规范地址。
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
            // 名称里带 / 无法落在单段路径中，回退到别名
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
     * 可批量赋值的属性
     *
     * @var array
     */
    protected $fillable = [
        'name', 'slug', 'description', 'count', 'status', 'sort', 'created_at', 'updated_at'
    ];

    /**
     * 前台可见标签：标签启用，且至少关联一篇前台可见内容。
     *
     * 内容按模型分表，标签关联表带 model_key，因此这里逐模型检查，
     * 不再只查默认文章表，否则只挂在新模型内容上的标签会被误判为 404。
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
     * 给标签集合补上跨模型的可见内容数，供模板的 articles_count 使用。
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
     * 与标签关联的文章
     */
    public function articles()
    {
        return $this->belongsToMany(Article::class, 'toolcms_article_tag', 'tag_id', 'article_id');
    }
} 