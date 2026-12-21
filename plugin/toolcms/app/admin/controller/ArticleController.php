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

// 正确路径，根据实际情况调整

class ArticleController
{
    /**
     * 当前路由对应的模型上下文。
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
     * 文章列表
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
     * 添加文章页面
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
     * 保存文章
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

        // 必填校验统一由 FieldService::validate 按字段管理里的「必填」开关执行
        $data['title'] = (string)($data['title'] ?? '');
        $data['content'] = (string)($data['content'] ?? '');
        $data['category_id'] = (int)($data['category_id'] ?? 0);

        // 新增记录时，空字段按字段默认值 / 填充规则补全
        $data = FieldService::applyDefaults($object, $data, 0);

        if ($msg = FieldService::validate($object, $data, false)) {
            return json(['code' => 1, 'msg' => $msg]);
        }

        // 摘要统一成一行、去掉英文标点，长度按中文 200 字等值截取
        $data['summary'] = FieldService::excerpt((string)($data['summary'] ?? ''), 200);
        if ($data['summary'] === '') {
            $data['summary'] = FieldService::excerpt((string)$data['content'], 200);
        }

        // 处理默认值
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
        $data['type'] = $data['type'] ?? 1; // 默认是Markdown格式
        $data['theme'] = ContentBinding::theme($data['theme'] ?? '');
        $data['domain'] = ContentBinding::domain($data['domain'] ?? '');

        // 生成文章别名：留空则用标题，重名自动加后缀
        // 先校验“原始别名”是否唯一；开了唯一开关时不能先加 -2 再放行。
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

            // 处理标签关联关系（输入框空格分隔，未知标签自动创建）
            $this->syncTags($article, (string) ($data['tags'] ?? ''), $ctx['key']);

            // 保存字段：模型内容字段是真实列，FieldService 会更新当前内容表
            FieldService::save($object, (int) $article->id, $data);

            // 插件钩子：新增文章（可用于静态化、搜索引擎推送、审核流转）
            Hook::listen('toolcms.admin.article.saved', $article, false);

            return json(['code' => 0, 'msg' => '添加成功', 'data' => $article]);
        } catch (\Exception $e) {
            return json(['code' => 1, 'msg' => '添加失败: ' . $e->getMessage()]);
        }
    }

    /**
     * 编辑文章页面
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

        // 获取文章关联的标签ID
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
     * 更新文章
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

        // 必填校验统一由 FieldService::validate 按字段管理里的「必填」开关执行
        $native = FieldService::nativeFormStatus($object);

        $data['title'] = (string)($data['title'] ?? $article->title);
        $data['content'] = (string)($data['content'] ?? $article->content);
        $data['category_id'] = (int)($data['category_id'] ?? $article->category_id);

        // 摘要统一成一行、去掉英文标点，长度按中文 200 字等值截取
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

        // 生成文章别名：留空则用标题，重名自动加后缀
        // 先校验原始别名，开了唯一开关时直接提示重名，不再自动加数字。
        if (!($native['slug'] ?? 1) && !array_key_exists('slug', $data)) {
            $data['slug'] = (string)$article->slug;
        } else {
            $data['slug'] = $this->slugBase((string) ($data['slug'] ?? ''), (string) $data['title'], (int) $id);
        }

        if ($msg = FieldService::validateUnique($object, $data, (int)$id)) {
            return json(['code' => 1, 'msg' => $msg]);
        }

        $data['slug'] = $this->makeSlug($ctx['key'], $data['slug'], (string) $data['title'], (int) $id);

        // 发布者留空时保持原作者
        $data['user_id'] = (int)($data['user_id'] ?? 0) ?: (int)$article->user_id;

        // 更新文章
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

        // 处理标签关联关系（输入框空格分隔，未知标签自动创建）
        if (isset($data['tags'])) {
            $this->syncTags($article, (string) $data['tags'], $ctx['key']);
        }

        // 保存字段：模型内容字段是真实列
        FieldService::save($object, (int) $id, $data);

        // 插件钩子：更新文章
        Hook::listen('toolcms.admin.article.saved', $article, true);

        return json(['code' => 0, 'msg' => '更新成功']);
    }

    /**
     * 删除（支持单个和批量）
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

        // 批量 delete 不触发模型事件，标签中间表要手动清理
        $tagIds = Db::table('toolcms_article_tag')
            ->where('model_key', $modelKey)
            ->whereIn('article_id', $idsArr)
            ->pluck('tag_id')->all();
        $count = ContentRecord::forModel($modelKey)->newQuery()->whereIn('id', $idsArr)->delete();
        Db::table('toolcms_article_tag')
            ->where('model_key', $modelKey)
            ->whereIn('article_id', $idsArr)
            ->delete();

        // 清理这些文章的字段值
        foreach ($idsArr as $delId) {
            FieldService::purge($ctx['content_object'], (int) $delId);
        }

        // 标签没有剩余文章时自动删除，还有文章时同步 count 字段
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

        // 评论、点赞、浏览历史按模型和内容 ID 一起清理，避免不同模型的同 ID 互相串数据。
        Db::table('toolcms_comments')->where('model_key', $modelKey)->whereIn('article_id', $idsArr)->delete();
        Db::table('toolcms_comment_likes')->where('model_key', $modelKey)->whereIn('article_id', $idsArr)->delete();
        Db::table('toolcms_user_likes')->where('model_key', $modelKey)->whereIn('article_id', $idsArr)->delete();
        Db::table('toolcms_user_histories')->where('model_key', $modelKey)->whereIn('article_id', $idsArr)->delete();

        // 插件钩子：删除文章（可用于清理统计缓存、跳转记录）
        Hook::listen('toolcms.admin.article.deleted', $idsArr);

        return json([
            'code' => 0,
            'msg' => $removedTags > 0 ? "删除成功，同时清理了 {$removedTags} 个没有文章的空标签" : '删除成功',
            'count' => $count,
            'tags_removed' => $removedTags,
        ]);
    }

    /**
     * 移动文章到其他分类（支持单个和批量）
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
        // MySQL 对「分类未变化」的更新可能返回 0，按实际存在的内容数兜底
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
     * 修改文章状态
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

        // 只允许修改特定字段
        if (!in_array($field, ['status', 'is_top', 'is_recommend'])) {
            return json(['code' => 1, 'msg' => '不允许的操作']);
        }

        $article->$field = $value;
        $article->save();

        return json(['code' => 0, 'msg' => '操作成功']);
    }

    /**
     * 获取文章列表数据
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
            // tags 是文章表里的旧文本列，同时又是标签关联名；
            // 一起 select 会让 Eloquent 把关联属性当成字符串，列表里的 tags->map() 会报错。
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
     * 按空格/逗号拆分的标签文本同步关联，不存在的标签自动创建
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

        // 标签中间表按模型隔离，不能只用 tags()->sync()，否则不同模型的内容 ID 会互相覆盖。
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
     * 把输入/标题格式化成基础别名，不处理重复后缀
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
            // 纯数字别名会和文章 ID 混淆，统一加前缀
            $s = 'article-' . $s;
        }
        return $s;
    }

    /**
     * 生成唯一文章别名，留空时用标题生成，纯中文标题会保留中文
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
     * 别名是否已被当前模型的其他内容占用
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

