<?php

namespace plugin\toolcms\app\admin\controller;

use plugin\toolcms\app\model\Article;
use plugin\toolcms\app\model\ContentRecord;
use plugin\toolcms\app\model\Category;
use plugin\toolcms\app\model\ContentCategory;
use plugin\toolcms\app\model\Tag;
use plugin\toolcms\app\admin\service\FieldService;
use plugin\toolcms\app\admin\service\ModelService;
use plugin\toolcms\app\service\ContentBinding;
use plugin\toolcms\app\service\Hook;
use plugin\toolcms\app\model\User;
use support\Db;
use support\Request;
use support\Response;

// Correct path; adjust according to the actual situation.

class ArticleController
{
    /**
     * Model context corresponding to the current route.
     */
    private function context(?string $modelKey = null): array
    {
        $key = trim((string) ($modelKey ?? ''));
        if ($key === '') {
            $key = ModelService::DEFAULT_KEY;
        }
        $model = ModelService::get($key);
        if (!$model) {
            return [];
        }
        $key = (string) $model['key'];
        return [
            'key' => $key,
            'name' => (string) ($model['name'] ?? $key),
            'is_default' => (int) ($model['is_default'] ?? 0) === 1,
            'content_table' => (string) ($model['content_table'] ?? ''),
            'category_table' => (string) ($model['category_table'] ?? ''),
            'content_object' => ModelService::contentObject($key),
            'category_object' => ModelService::categoryObject($key),
            'admin_base' => $key === ModelService::DEFAULT_KEY
                ? '/app/toolcms/admin/article'
                : '/app/toolcms/admin/content/' . $key,
            'category_base' => $key === ModelService::DEFAULT_KEY
                ? '/app/toolcms/admin/category'
                : '/app/toolcms/admin/category/' . $key,
        ];
    }

    private function isDefaultContext(array $ctx): bool
    {
        return (bool) ($ctx['is_default'] ?? false);
    }

    /**
     * Article list.
     * @param Request $request
     * @return Response
     */
    public function index(Request $request, ?string $model = null): Response
    {
        $ctx = $this->context($model);
        if (!$ctx) {
            return redirect('/app/toolcms/admin/model/index');
        }
        if ($request->expectsJson()) {
            return $this->getList($request, $model);
        }
        $categories = ContentCategory::forModel($ctx['key'])->newQuery()
            ->orderBy('sort', 'desc')->select(['id', 'name', 'parent_id'])->get();
        $tags = Tag::orderBy('sort', 'desc')->select(['id', 'name'])->get();
        $authors = User::orderBy('id', 'desc')->select(['id', 'username'])->get();
        return view('article/index', [
            'categories' => $categories,
            'categoryOptions' => ContentCategory::treeOptions($categories),
            'tags' => $tags,
            'authors' => $authors,
            'listFields' => FieldService::listFieldsMeta($ctx['content_object']),
            'nativeList' => FieldService::nativeListStatus($ctx['content_object']),
            'modelKey' => $ctx['key'],
            'modelName' => $ctx['name'],
            'contentObject' => $ctx['content_object'],
            'categoryObject' => $ctx['category_object'],
            'adminBase' => $ctx['admin_base'],
            'categoryBase' => $ctx['category_base'],
            'isDefaultModel' => $ctx['is_default'],
        ]);
    }

    /**
     * Add-article page.
     * @param Request $request
     * @return Response
     */
    public function add(Request $request, ?string $model = null): Response
    {
        $ctx = $this->context($model);
        if (!$ctx) {
            return redirect('/app/toolcms/admin/model/index');
        }
        $categories = ContentCategory::forModel($ctx['key'])->newQuery()
            ->where('status', 1)->orderBy('sort', 'desc')->get();
        $tags = Tag::where('status', 1)->orderBy('sort', 'desc')->get();
        $authors = User::orderBy('id', 'desc')->select(['id', 'username'])->get();

        return view('article/add', [
            'categories' => $categories,
            'categoryOptions' => ContentCategory::treeOptions($categories),
            'tags' => $tags,
            'authors' => $authors,
            'fieldGroups' => FieldService::renderGroupedForm($ctx['content_object'], 0),
            'fieldScript' => FieldService::renderScript($ctx['content_object']),
            'pluginFormHtml' => Hook::filter('toolcms.admin.article.form', '', null, 'add'),
            'modelKey' => $ctx['key'],
            'modelName' => $ctx['name'],
            'contentObject' => $ctx['content_object'],
            'categoryObject' => $ctx['category_object'],
            'adminBase' => $ctx['admin_base'],
            'categoryBase' => $ctx['category_base'],
            'isDefaultModel' => $ctx['is_default'],
        ]);
    }

    /**
     * Save an article.
     * @param Request $request
     * @return Response
     */
    public function save(Request $request, ?string $model = null): Response
    {
        $ctx = $this->context($model);
        if (!$ctx) {
            return json(['code' => 1, 'msg' => '模型不存在']);
        }
        $object = $ctx['content_object'];
        $data = $request->post();

        // Required-field validation is uniformly executed by FieldService::validate according to the "required" switch in field management.
        $data['title'] = (string)($data['title'] ?? '');
        $data['content'] = (string)($data['content'] ?? '');
        $data['category_id'] = (int)($data['category_id'] ?? 0);

        // On creating a record, fill empty fields with field defaults / fill rules.
        $data = FieldService::applyDefaults($object, $data, 0);

        if ($msg = FieldService::validate($object, $data, false)) {
            return json(['code' => 1, 'msg' => $msg]);
        }

        // Collapse the summary into one line, strip English punctuation, and cut to a length equivalent to 200 Chinese characters.
        $data['summary'] = FieldService::excerpt((string)($data['summary'] ?? ''), 200);
        if ($data['summary'] === '') {
            $data['summary'] = FieldService::excerpt((string)$data['content'], 200);
        }

        // Handle default values.
        $data['user_id'] = (int)($data['user_id'] ?? 0);
        $data['views'] = !isset($data['views']) || $data['views'] === '' ? 0 : (int)$data['views'];
        $data['likes'] = !isset($data['likes']) || $data['likes'] === '' ? 0 : (int)$data['likes'];
        $data['is_top'] = $data['is_top'] ?? 0;
        $data['is_recommend'] = $data['is_recommend'] ?? 0;
        $data['status'] = $data['status'] ?? 1;
        $data['sort'] = $data['sort'] ?? 0;
        $data['seo_title'] = $data['seo_title'] ?? '';
        $data['seo_keywords'] = $data['seo_keywords'] ?? '';
        $data['seo_description'] = $data['seo_description'] ?? '';
        $data['type'] = $data['type'] ?? 1; // Defaults to Markdown format.
        $data['theme'] = ContentBinding::theme($data['theme'] ?? '');
        $data['domain'] = ContentBinding::domain($data['domain'] ?? '');

        // Generate the article slug: leave empty to use the title; append a suffix automatically on duplicate.
        // First validate uniqueness of the "original slug"; when the unique switch is on, do not append -2 before passing.
        $data['slug'] = $this->slugBase((string) ($data['slug'] ?? ''), (string) $data['title']);

        if ($msg = FieldService::validateUnique($object, $data, 0)) {
            return json(['code' => 1, 'msg' => $msg]);
        }

        $data['slug'] = $this->makeSlug($ctx['key'], $data['slug'], (string) $data['title']);

        try {
            $article = ContentRecord::forModel($ctx['key']);
            $article->setTable($ctx['content_table']);
            foreach ($data as $key => $value) {
                if (in_array($key, [
                    'title',
                    'slug',
                    'theme',
                    'domain',
                    'content',
                    'summary',
                    'thumb',
                    'category_id',
                    'tags',
                    'views',
                    'likes',
                    'is_top',
                    'is_recommend',
                    'status',
                    'sort',
                    'seo_title',
                    'seo_keywords',
                    'seo_description',
                    'user_id',
                    'type',
                    'created_at',
                    'updated_at'
                ])) {
                    if (in_array($key, ['created_at', 'updated_at'], true) && $value === '') {
                        continue;
                    }
                    $article->$key = $value;
                }
            }
            if (!empty($data['created_at']) || !empty($data['updated_at'])) {
                $article->timestamps = false;
            }

            $article->save();

            // Handle tag relations (space-separated in the input; unknown tags are created automatically).
            $this->syncTags($article, (string) ($data['tags'] ?? ''), $ctx['key']);

            // Save fields: model content fields are real columns; FieldService updates the current content table.
            FieldService::save($object, (int) $article->id, $data);

            // Plugin hook: article created (can be used for static generation, search-engine push, review workflow).
            Hook::listen('toolcms.admin.article.saved', $article, false);

            return json(['code' => 0, 'msg' => '添加成功', 'data' => $article]);
        } catch (\Exception $e) {
            return json(['code' => 1, 'msg' => '添加失败: ' . $e->getMessage()]);
        }
    }

    /**
     * Edit-article page.
     * @param Request $request
     * @param int $id
     * @return Response
     */
    public function edit(Request $request, ?string $model = null, ?int $id = null): Response
    {
        if ($id === null) {
            $id = (int) $model;
            $model = null;
        }
        $ctx = $this->context($model);
        if (!$ctx) {
            return redirect('/app/toolcms/admin/model/index');
        }
        $article = ContentRecord::forModel($ctx['key'])->newQuery()->where('id', $id)->first();
        if (!$article) {
            return redirect($ctx['admin_base'] . '/index');
        }

        $categories = ContentCategory::forModel($ctx['key'])->newQuery()
            ->where('status', 1)->orderBy('sort', 'desc')->get();
        $tags = Tag::where('status', 1)->orderBy('sort', 'desc')->get();
        $authors = User::orderBy('id', 'desc')->select(['id', 'username'])->get();

        // Get the tag IDs associated with the article.
        $articleTags = $article->tags()->pluck('toolcms_tags.id')->toArray();

        return view('article/edit', [
            'article' => $article,
            'categories' => $categories,
            'categoryOptions' => ContentCategory::treeOptions($categories),
            'tags' => $tags,
            'authors' => $authors,
            'articleTags' => $articleTags,
            'tagText' => $articleTags ? Tag::whereIn('id', $articleTags)->pluck('name')->implode(' ') : '',
            'fieldGroups' => FieldService::renderGroupedForm($ctx['content_object'], (int) $article->id),
            'fieldScript' => FieldService::renderScript($ctx['content_object']),
            'pluginFormHtml' => Hook::filter('toolcms.admin.article.form', '', $article, 'edit'),
            'modelKey' => $ctx['key'],
            'modelName' => $ctx['name'],
            'contentObject' => $ctx['content_object'],
            'categoryObject' => $ctx['category_object'],
            'adminBase' => $ctx['admin_base'],
            'categoryBase' => $ctx['category_base'],
            'isDefaultModel' => $ctx['is_default'],
        ]);
    }

    /**
     * Update an article.
     * @param Request $request
     * @param int $id
     * @return Response
     */
    public function update(Request $request, ?string $model = null, ?int $id = null): Response
    {
        if ($id === null) {
            $id = (int) $model;
            $model = null;
        }
        $ctx = $this->context($model);
        if (!$ctx) {
            return json(['code' => 1, 'msg' => '模型不存在']);
        }
        $object = $ctx['content_object'];
        $article = ContentRecord::forModel($ctx['key'])->newQuery()->where('id', $id)->first();
        if (!$article) {
            return json(['code' => 1, 'msg' => '内容不存在']);
        }

        $data = $request->post();

        // Required-field validation is uniformly executed by FieldService::validate according to the "required" switch in field management.
        $native = FieldService::nativeFormStatus($object);

        $data['title'] = (string)($data['title'] ?? $article->title);
        $data['content'] = (string)($data['content'] ?? $article->content);
        $data['category_id'] = (int)($data['category_id'] ?? $article->category_id);

        // Collapse the summary into one line, strip English punctuation, and cut to a length equivalent to 200 Chinese characters.
        if (!($native['summary'] ?? 1) && !array_key_exists('summary', $data)) {
            $data['summary'] = (string)$article->summary;
        } else {
            $data['summary'] = FieldService::excerpt((string)($data['summary'] ?? ''), 200);
            if ($data['summary'] === '') {
                $data['summary'] = FieldService::excerpt((string)$data['content'], 200);
            }
        }

        if (!($native['views'] ?? 1) && !array_key_exists('views', $data)) {
            $data['views'] = (int)$article->views;
        }
        if (!($native['likes'] ?? 1) && !array_key_exists('likes', $data)) {
            $data['likes'] = (int)$article->likes;
        }
        if (!($native['theme'] ?? 1) && !array_key_exists('theme', $data)) {
            $data['theme'] = (string)$article->theme;
        } else {
            $data['theme'] = ContentBinding::theme($data['theme'] ?? '');
        }
        if (!($native['domain'] ?? 1) && !array_key_exists('domain', $data)) {
            $data['domain'] = (string)$article->domain;
        } else {
            $data['domain'] = ContentBinding::domain($data['domain'] ?? '');
        }

        if ($msg = FieldService::validate($object, $data, false)) {
            return json(['code' => 1, 'msg' => $msg]);
        }

        // Generate the article slug: leave empty to use the title; append a suffix automatically on duplicate.
        // Validate the original slug first; when the unique switch is on, report duplicate directly instead of auto-appending a number.
        if (!($native['slug'] ?? 1) && !array_key_exists('slug', $data)) {
            $data['slug'] = (string)$article->slug;
        } else {
            $data['slug'] = $this->slugBase((string) ($data['slug'] ?? ''), (string) $data['title'], (int) $id);
        }

        if ($msg = FieldService::validateUnique($object, $data, (int)$id)) {
            return json(['code' => 1, 'msg' => $msg]);
        }

        $data['slug'] = $this->makeSlug($ctx['key'], $data['slug'], (string) $data['title'], (int) $id);

        // When the publisher is left empty, keep the original author.
        $data['user_id'] = (int)($data['user_id'] ?? 0) ?: (int)$article->user_id;

        // Update article.
        foreach ($data as $key => $value) {
            if (in_array($key, [
                'title',
                'slug',
                'theme',
                'domain',
                'content',
                'summary',
                'thumb',
                'category_id',
                'tags',
                'views',
                'likes',
                'is_top',
                'is_recommend',
                'status',
                'sort',
                'seo_title',
                'seo_keywords',
                'seo_description',
                'user_id',
                'type',
                'created_at',
                'updated_at'
            ])) {
                if (in_array($key, ['created_at', 'updated_at'], true) && $value === '') {
                    continue;
                }
                $article->$key = $value;
            }
        }
        if (!empty($data['created_at']) || !empty($data['updated_at'])) {
            $article->timestamps = false;
        }

        $article->save();

        // Handle tag relations (space-separated in the input; unknown tags are created automatically).
        if (isset($data['tags'])) {
            $this->syncTags($article, (string) $data['tags'], $ctx['key']);
        }

        // Save fields: model content fields are real columns.
        FieldService::save($object, (int) $id, $data);

        // Plugin hook: article updated.
        Hook::listen('toolcms.admin.article.saved', $article, true);

        return json(['code' => 0, 'msg' => '更新成功']);
    }

    /**
     * Delete (supports single and bulk).
     * @param Request $request
     * @return Response
     */
    public function delete(Request $request, ?string $model = null): Response
    {
        $ctx = $this->context($model);
        if (!$ctx) {
            return json(['code' => 1, 'msg' => '模型不存在']);
        }
        $ids = $request->post('id');
        if (!$ids) {
            return json(['code' => 1, 'msg' => '参数错误']);
        }
        $idsArr = array_filter(array_unique(array_map('intval', is_array($ids) ? $ids : explode(',', $ids))));
        if (!$idsArr) {
            return json(['code' => 1, 'msg' => '参数错误']);
        }
        $idsArr = array_values($idsArr);
        $modelKey = $ctx['key'];

        // Bulk delete does not fire model events, so the tag pivot table must be cleaned manually.
        $tagIds = Db::table('toolcms_article_tag')
            ->where('model_key', $modelKey)
            ->whereIn('article_id', $idsArr)
            ->pluck('tag_id')->all();
        $count = ContentRecord::forModel($modelKey)->newQuery()->whereIn('id', $idsArr)->delete();
        Db::table('toolcms_article_tag')
            ->where('model_key', $modelKey)
            ->whereIn('article_id', $idsArr)
            ->delete();

        // Clean the field values of these articles.
        foreach ($idsArr as $delId) {
            FieldService::purge($ctx['content_object'], (int) $delId);
        }

        // When a tag has no remaining articles it is deleted automatically; while articles remain, sync the count field.
        $removedTags = 0;
        foreach (array_unique(array_map('intval', $tagIds)) as $tagId) {
            $left = Db::table('toolcms_article_tag')->where('tag_id', $tagId)->count();
            if ($left === 0) {
                Tag::where('id', $tagId)->delete();
                FieldService::purge('tag', (int) $tagId);
                $removedTags++;
            } else {
                Tag::where('id', $tagId)->update(['count' => $left]);
            }
        }

        // Comments, likes and view history are cleaned together by model and content ID, preventing data mixing between different models sharing the same ID.
        Db::table('toolcms_comments')->where('model_key', $modelKey)->whereIn('article_id', $idsArr)->delete();
        Db::table('toolcms_comment_likes')->where('model_key', $modelKey)->whereIn('article_id', $idsArr)->delete();
        Db::table('toolcms_user_likes')->where('model_key', $modelKey)->whereIn('article_id', $idsArr)->delete();
        Db::table('toolcms_user_histories')->where('model_key', $modelKey)->whereIn('article_id', $idsArr)->delete();

        // Plugin hook: article deleted (can be used to clear statistics caches or jump records).
        Hook::listen('toolcms.admin.article.deleted', $idsArr);

        return json([
            'code' => 0,
            'msg' => $removedTags > 0 ? "删除成功，同时清理了 {$removedTags} 个没有文章的空标签" : '删除成功',
            'count' => $count,
            'tags_removed' => $removedTags,
        ]);
    }

    /**
     * Move articles to another category (supports single and bulk).
     * @param Request $request
     * @return Response
     */
    public function move(Request $request, ?string $model = null): Response
    {
        $ctx = $this->context($model);
        if (!$ctx) {
            return json(['code' => 1, 'msg' => '模型不存在']);
        }
        $ids = $request->post('id');
        if (!$ids) {
            return json(['code' => 1, 'msg' => '请选择要移动的内容']);
        }
        $idsArr = array_values(array_filter(array_unique(array_map('intval', is_array($ids) ? $ids : explode(',', $ids)))));
        if (!$idsArr) {
            return json(['code' => 1, 'msg' => '请选择要移动的内容']);
        }

        $categoryId = (int)$request->post('category_id', 0);
        if ($categoryId <= 0) {
            return json(['code' => 1, 'msg' => '请选择目标分类']);
        }
        $target = ContentCategory::forModel($ctx['key'])->newQuery()->where('id', $categoryId)->first();
        if (!$target) {
            return json(['code' => 1, 'msg' => '目标分类不存在']);
        }

        $articles = ContentRecord::forModel($ctx['key'])->newQuery()
            ->whereIn('id', $idsArr)->get(['id', 'category_id']);
        if ($articles->isEmpty()) {
            return json(['code' => 1, 'msg' => '内容不存在或已被删除']);
        }

        $updated = ContentRecord::forModel($ctx['key'])->newQuery()
            ->whereIn('id', $idsArr)->update(['category_id' => $categoryId]);
        // MySQL may return 0 for an update where "category unchanged"; fall back to the actual existing content count.
        $moved = $updated > 0 ? $updated : $articles->count();
        if ($moved <= 0) {
            return json(['code' => 1, 'msg' => '移动失败，请重试']);
        }

        $targetCount = ContentRecord::forModel($ctx['key'])->newQuery()->where('category_id', $categoryId)->count();
        $fromCounts = [];
        foreach ($articles->pluck('category_id')->unique() as $fromId) {
            $fromId = (int)$fromId;
            if ($fromId !== $categoryId) {
                $fromCounts[$fromId] = ContentRecord::forModel($ctx['key'])->newQuery()->where('category_id', $fromId)->count();
            }
        }

        return json([
            'code' => 0,
            'msg' => '已移动 ' . $moved . ' 条内容到「' . $target->name . '」',
            'moved' => $moved,
            'category_id' => $categoryId,
            'category_name' => $target->name,
            'target_count' => $targetCount,
            'from_counts' => $fromCounts,
        ]);
    }

    /**
     * Change article status.
     * @param Request $request
     * @return Response
     */
    public function changeStatus(Request $request, ?string $model = null): Response
    {
        $ctx = $this->context($model);
        if (!$ctx) {
            return json(['code' => 1, 'msg' => '模型不存在']);
        }
        $id = $request->post('id');
        $field = $request->post('field', 'status');
        $value = $request->post('value', 0);

        $article = ContentRecord::forModel($ctx['key'])->newQuery()->where('id', $id)->first();
        if (!$article) {
            return json(['code' => 1, 'msg' => '内容不存在']);
        }

        // Only specific fields are allowed to be modified.
        if (!in_array($field, ['status', 'is_top', 'is_recommend'])) {
            return json(['code' => 1, 'msg' => '不允许的操作']);
        }

        $article->$field = $value;
        $article->save();

        return json(['code' => 0, 'msg' => '操作成功']);
    }

    /**
     * Get article list data.
     * @param Request $request
     * @return Response
     */
    public function getList(Request $request, ?string $model = null): Response
    {
        $ctx = $this->context($model);
        if (!$ctx) {
            return json(['code' => 1, 'msg' => '模型不存在', 'count' => 0, 'data' => []]);
        }
        $page = $request->get('page', 1);
        $limit = $request->get('limit', 10);
        $keyword = $request->get('keyword', '');
        $categoryId = $request->get('category_id', '');
        $tagId = $request->get('tag_id', '');
        $authorId = $request->get('author_id', '');
        $export = $request->get('export', 0);
        $query = ContentRecord::forModel($ctx['key'])->newQuery();
        if ($keyword) {
            $query->where(function ($q) use ($keyword) {
                $q->where('title', 'like', "%{$keyword}%")
                    ->orWhere('content', 'like', "%{$keyword}%");
            });
        }
        if ($categoryId) {
            $query->where('category_id', $categoryId);
        }
        if ($tagId) {
            $query->whereHas('tags', function ($q) use ($tagId) {
                $q->where('toolcms_tags.id', $tagId);
            });
        }
        if ($authorId) {
            $query->where('user_id', $authorId);
        }
        $selectColumns = ['id', 'title', 'slug', 'category_id', 'user_id', 'is_top', 'is_recommend', 'status', 'views', 'created_at', 'theme', 'domain'];
        foreach (FieldService::listFields($ctx['content_object']) as $field) {
            // tags is both the legacy text column in the article table and the tag-relation name;
            // Selecting together makes Eloquent treat the relation attribute as a string, so tags->map() in the list throws.
            if ($field->isTableColumn() && (string)$field->name !== 'tags') {
                $selectColumns[] = (string)$field->name;
            }
        }
        $selectColumns = array_values(array_unique($selectColumns));
        $articles = $query->select($selectColumns)
            ->with([
                'category',
                'tags:id,name',
                'user:id,username'
            ])
            ->orderBy('id', 'desc')
            ->paginate($limit, ['*'], 'page', $page);
        $articlesData = [];
        foreach ($articles->items() as $article) {
            $articleData = $article->toArray();
            $articleData['category_name'] = $article->category ? $article->category->name : '未分类';
            $articleData['is_top_text'] = $article->is_top ? '是' : '否';
            $articleData['is_recommend_text'] = $article->is_recommend ? '是' : '否';
            $articleData['status_text'] = $article->status ? '显示' : '隐藏';
            $articleData['url'] = $article->link();
            $articleData['tags'] = [];
            if ($article->tags) {
                $articleData['tags'] = $article->tags->map(function ($tag) {
                    return ['id' => $tag->id, 'name' => $tag->name];
                })->toArray();
            }
            $articleData['author_name'] = $article->user ? $article->user->username : '';
            $articlesData[] = $articleData;
        }
        $articlesData = FieldService::attachListValues($ctx['content_object'], $articlesData);
        $categories = ContentCategory::forModel($ctx['key'])->newQuery()->orderBy('sort', 'desc')->get();
        $tags = Tag::orderBy('sort', 'desc')->get();
        $authors = User::orderBy('id', 'desc')->get();
        return json([
            'code' => 0,
            'msg' => 'success',
            'count' => $articles->total(),
            'data' => $articlesData,
            'categories' => $categories,
            'tags' => $tags,
            'authors' => $authors,
            'modelKey' => $ctx['key'],
            'modelName' => $ctx['name'],
            'adminBase' => $ctx['admin_base'],
        ]);
    }

    /**
     * Sync tag relations from text split by spaces/commas; non-existent tags are created automatically.
     */
    private function syncTags(ContentRecord $article, string $raw, string $modelKey): void
    {
        $names = preg_split('/[\s,，、；;]+/u', trim($raw)) ?: [];
        $ids = [];
        foreach ($names as $name) {
            $name = trim($name);
            if ($name === '' || mb_strlen($name) > 50) {
                continue;
            }
            $tag = Tag::where('name', $name)->first();
            if (!$tag) {
                $slugBase = mb_strtolower($name);
                $slug = preg_replace('/[^\p{Han}\p{L}\p{N}_-]+/u', '-', $slugBase) ?: '';
                $slug = trim((string) $slug, '-_');
                if ($slug === '' || ctype_digit($slug)) {
                    $slug = 'tag-' . substr(md5($name), 0, 8);
                }
                $base = $slug;
                $n = 2;
                while (Tag::where('slug', $slug)->exists()) {
                    $slug = $base . '-' . $n++;
                }
                $tag = new Tag();
                $tag->name = $name;
                $tag->slug = $slug;
                $tag->status = 1;
                $tag->sort = 0;
                $tag->count = 0;
                $tag->save();
            }
            $ids[] = (int) $tag->id;
        }

        // The tag pivot table is isolated by model; tags()->sync() alone cannot be used, otherwise content IDs of different models overwrite each other.
        Db::table('toolcms_article_tag')
            ->where('model_key', $modelKey)
            ->where('article_id', (int) $article->id)
            ->delete();
        foreach (array_values(array_unique($ids)) as $tagId) {
            Db::table('toolcms_article_tag')->insert([
                'model_key' => $modelKey,
                'article_id' => (int) $article->id,
                'tag_id' => $tagId,
            ]);
        }
    }

    /**
     * Format input/title into a basic slug without handling duplicate suffixes.
     */
    private function slugBase(string $raw, string $title, int $ignoreId = 0): string
    {
        $s = trim($raw) !== '' ? trim($raw) : trim($title);
        $s = mb_strtolower($s);
        $s = preg_replace('/[\x{3000}\s]+/u', '-', $s);
        $s = preg_replace('/[^\p{Han}\p{L}\p{N}_-]+/u', '', $s);
        $s = preg_replace('/-{2,}/', '-', (string) $s);
        $s = trim((string) $s, '-_');
        if ($s === '') {
            $s = 'article-' . ($ignoreId ?: time());
        } elseif (ctype_digit($s)) {
            // A purely numeric slug would be confused with the article ID; always add a prefix.
            $s = 'article-' . $s;
        }
        return $s;
    }

    /**
     * Generate a unique article slug; when empty, generate from the title; purely Chinese titles keep the Chinese characters.
     */
    private function makeSlug(string $modelKey, string $raw, string $title, int $ignoreId = 0): string
    {
        $s = $this->slugBase($raw, $title, $ignoreId);
        $base = $s;
        $n = 2;
        while ($this->slugExists($modelKey, $s, $ignoreId)) {
            $s = $base . '-' . $n++;
        }
        return $s;
    }

    /**
     * Whether the slug is already taken by other content of the current model.
     */
    private function slugExists(string $modelKey, string $slug, int $ignoreId = 0): bool
    {
        $query = ContentRecord::forModel($modelKey)->newQuery()->where('slug', $slug);
        if ($ignoreId > 0) {
            $query->where('id', '<>', $ignoreId);
        }
        return $query->exists();
    }
}

