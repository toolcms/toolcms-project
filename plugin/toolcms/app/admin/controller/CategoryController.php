<?php

namespace plugin\toolcms\app\admin\controller;

use plugin\toolcms\app\admin\service\FieldService;
use plugin\toolcms\app\admin\service\ModelService;
use plugin\toolcms\app\model\ContentCategory;
use plugin\toolcms\app\service\ContentBinding;
use support\Request;
use support\Response;

class CategoryController
{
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
            'content_object' => ModelService::contentObject($key),
            'category_object' => ModelService::categoryObject($key),
            'admin_base' => $key === ModelService::DEFAULT_KEY
                ? '/app/toolcms/admin/category'
                : '/app/toolcms/admin/category/' . $key,
            'content_base' => $key === ModelService::DEFAULT_KEY
                ? '/app/toolcms/admin/article'
                : '/app/toolcms/admin/content/' . $key,
        ];
    }

    /**
     * Category list.
     */
    public function index(Request $request, ?string $model = null): Response
    {
        $ctx = $this->context($model);
        if (!$ctx) {
            return redirect('/app/toolcms/admin/model/index');
        }
        if ($request->expectsJson()) {
            $keyword = $request->get('keyword', '');
            $category = ContentCategory::forModel($ctx['key']);
            $query = $category->newQuery();
            if ($keyword) {
                $query->where('name', 'like', "%{$keyword}%");
            }
            $selectColumns = ['id', 'parent_id', 'name', 'slug', 'sort', 'status', 'created_at', 'theme', 'domain'];
            foreach (FieldService::listFields($ctx['category_object']) as $field) {
                if ($field->isTableColumn()) {
                    $selectColumns[] = (string)$field->name;
                }
            }
            $categories = $query->select(array_values(array_unique($selectColumns)))
                ->withCount('articles')
                ->withCount(['articles as articles_published_count' => function ($q) {
                    $q->where('status', 1);
                }])
                ->orderBy('sort', 'desc')
                ->get();
            $rows = FieldService::attachListValues($ctx['category_object'], $categories->toArray());
            return json([
                'code' => 0,
                'msg' => 'success',
                'data' => $rows,
                'modelKey' => $ctx['key'],
                'modelName' => $ctx['name'],
                'adminBase' => $ctx['admin_base'],
            ]);
        }

        $categories = ContentCategory::forModel($ctx['key'])->newQuery()->orderBy('sort', 'desc')->get();

        return view('category/index', [
            'categories' => $categories,
            'listFields' => FieldService::listFieldsMeta($ctx['category_object']),
            'nativeList' => FieldService::nativeListStatus($ctx['category_object']),
            'modelKey' => $ctx['key'],
            'modelName' => $ctx['name'],
            'categoryObject' => $ctx['category_object'],
            'adminBase' => $ctx['admin_base'],
            'contentBase' => $ctx['content_base'],
            'isDefaultModel' => $ctx['is_default'],
        ]);
    }

    /**
     * Add-category page.
     */
    public function add(Request $request, ?string $model = null): Response
    {
        $ctx = $this->context($model);
        if (!$ctx) {
            return redirect('/app/toolcms/admin/model/index');
        }
        $category = ContentCategory::forModel($ctx['key']);
        $categories = $category->newQuery()->orderBy('sort', 'desc')->get();

        return view('category/add', [
            'categories' => $categories,
            'categoryOptions' => ContentCategory::treeOptions($categories),
            'fieldHtml' => FieldService::renderForm($ctx['category_object'], 0),
            'fieldScript' => FieldService::renderScript($ctx['category_object']),
            'modelKey' => $ctx['key'],
            'modelName' => $ctx['name'],
            'categoryObject' => $ctx['category_object'],
            'adminBase' => $ctx['admin_base'],
            'contentBase' => $ctx['content_base'],
        ]);
    }

    /**
     * Save category.
     */
    public function save(Request $request, ?string $model = null): Response
    {
        $ctx = $this->context($model);
        if (!$ctx) {
            return json(['code' => 1, 'msg' => '模型不存在']);
        }
        $object = $ctx['category_object'];
        $data = $request->post();

        if (empty($data['name'])) {
            return json(['code' => 1, 'msg' => '分类名称不能为空']);
        }

        $data = FieldService::applyDefaults($object, $data, 0);

        $autoSlug = empty($data['slug']);
        if ($autoSlug) {
            $data['slug'] = $this->generateSlug($ctx['key'], $data['name'], 0, true);
        }
        if (!$this->globalSlugAvailable($ctx['key'], (string) $data['slug'], 0)) {
            return json(['code' => 1, 'msg' => '分类别名「' . $data['slug'] . '」已被其他模型分类占用，请更换']);
        }
        if ($msg = FieldService::validate($object, $data)) {
            return json(['code' => 1, 'msg' => $msg]);
        }
        if ($msg = FieldService::validateUnique($object, $data, 0)) {
            return json(['code' => 1, 'msg' => $msg]);
        }

        $data['parent_id'] = $data['parent_id'] ?? 0;
        $data['status'] = $data['status'] ?? 1;
        $data['sort'] = $data['sort'] ?? 0;
        $data['theme'] = ContentBinding::theme($data['theme'] ?? '');
        $data['domain'] = ContentBinding::domain($data['domain'] ?? '');

        $category = ContentCategory::forModel($ctx['key']);
        foreach ($data as $key => $value) {
            if (in_array($key, [
                'name', 'slug', 'theme', 'domain', 'parent_id', 'description', 'thumb', 'status',
                'sort', 'seo_title', 'seo_keywords', 'seo_description', 'created_at', 'updated_at',
            ])) {
                if (in_array($key, ['created_at', 'updated_at'], true) && $value === '') {
                    continue;
                }
                $category->$key = $value;
            }
        }
        if (!empty($data['created_at']) || !empty($data['updated_at'])) {
            $category->timestamps = false;
        }

        $category->save();
        ModelService::syncCategory($category);

        FieldService::save($object, (int) $category->id, $data);

        return json(['code' => 0, 'msg' => '添加成功', 'data' => $category]);
    }

    /**
     * Edit-category page.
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
        $category = ContentCategory::forModel($ctx['key'])->newQuery()->where('id', $id)->first();
        if (!$category) {
            return redirect($ctx['admin_base'] . '/index');
        }

        $categories = ContentCategory::forModel($ctx['key'])->newQuery()->orderBy('sort', 'desc')->get();

        return view('category/edit', [
            'category' => $category,
            'categories' => $categories,
            'categoryOptions' => ContentCategory::treeOptions($categories, $id),
            'fieldHtml' => FieldService::renderForm($ctx['category_object'], (int) $category->id),
            'fieldScript' => FieldService::renderScript($ctx['category_object']),
            'modelKey' => $ctx['key'],
            'modelName' => $ctx['name'],
            'categoryObject' => $ctx['category_object'],
            'adminBase' => $ctx['admin_base'],
            'contentBase' => $ctx['content_base'],
        ]);
    }

    /**
     * Update category.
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
        $object = $ctx['category_object'];
        $category = ContentCategory::forModel($ctx['key'])->newQuery()->where('id', $id)->first();
        if (!$category) {
            return json(['code' => 1, 'msg' => '分类不存在']);
        }

        $data = $request->post();
        if (empty($data['name'])) {
            return json(['code' => 1, 'msg' => '分类名称不能为空']);
        }
        if (isset($data['parent_id']) && $data['parent_id'] == $id) {
            return json(['code' => 1, 'msg' => '不能将自己设为自己的父级']);
        }

        $autoSlug = empty($data['slug']);
        if ($autoSlug) {
            $data['slug'] = $this->generateSlug($ctx['key'], $data['name'], (int)$id, true);
        }
        if (!$this->globalSlugAvailable($ctx['key'], (string) $data['slug'], (int)$id)) {
            return json(['code' => 1, 'msg' => '分类别名「' . $data['slug'] . '」已被其他模型分类占用，请更换']);
        }
        $data['theme'] = array_key_exists('theme', $data)
            ? ContentBinding::theme($data['theme'])
            : (string) $category->theme;
        $data['domain'] = array_key_exists('domain', $data)
            ? ContentBinding::domain($data['domain'])
            : (string) $category->domain;

        if ($msg = FieldService::validate($object, $data)) {
            return json(['code' => 1, 'msg' => $msg]);
        }
        if ($msg = FieldService::validateUnique($object, $data, (int)$id)) {
            return json(['code' => 1, 'msg' => $msg]);
        }

        foreach ($data as $key => $value) {
            if (in_array($key, [
                'name', 'slug', 'theme', 'domain', 'parent_id', 'description', 'thumb', 'status',
                'sort', 'seo_title', 'seo_keywords', 'seo_description', 'created_at', 'updated_at',
            ])) {
                if (in_array($key, ['created_at', 'updated_at'], true) && $value === '') {
                    continue;
                }
                $category->$key = $value;
            }
        }
        if (!empty($data['created_at']) || !empty($data['updated_at'])) {
            $category->timestamps = false;
        }

        $category->save();
        ModelService::syncCategory($category);

        FieldService::save($object, (int) $id, $data);

        return json(['code' => 0, 'msg' => '更新成功']);
    }

    /**
     * Delete (supports single and bulk).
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
        $idsArr = array_values(array_filter(array_map('intval', is_array($ids) ? $ids : explode(',', $ids))));
        if (!$idsArr) {
            return json(['code' => 1, 'msg' => '参数错误']);
        }
        $category = ContentCategory::forModel($ctx['key']);
        foreach ($idsArr as $id) {
            $row = $category->newQuery()->where('id', $id)->first();
            if (!$row) {
                continue;
            }
            $childCount = $category->newQuery()->where('parent_id', $id)->count();
            if ($childCount > 0) {
                return json(['code' => 1, 'msg' => "「{$row->name}」下还有 {$childCount} 个子分类，请先删除子分类"]);
            }
            $articleCount = $row->articles()->count();
            if ($articleCount > 0) {
                $hiddenCount = $row->articles()->where('status', 0)->count();
                $msg = "「{$row->name}」下还有 {$articleCount} 条内容";
                if ($hiddenCount > 0) {
                    $msg .= "（其中 {$hiddenCount} 条为隐藏状态）";
                }
                return json(['code' => 1, 'msg' => $msg . '，请先删除这些内容']);
            }
        }
        $count = $category->newQuery()->whereIn('id', $idsArr)->delete();
        foreach ($idsArr as $delId) {
            ModelService::removeCategory($ctx['key'], (int) $delId);
            FieldService::purge($ctx['category_object'], (int) $delId);
        }

        return json(['code' => 0, 'msg' => '删除成功', 'count' => $count]);
    }

    /**
     * Change category status.
     */
    public function changeStatus(Request $request, ?string $model = null): Response
    {
        $ctx = $this->context($model);
        if (!$ctx) {
            return json(['code' => 1, 'msg' => '模型不存在']);
        }
        $id = (int) $request->post('id');
        $status = (int) $request->post('status', 0) ? 1 : 0;
        $category = ContentCategory::forModel($ctx['key'])->newQuery()->where('id', $id)->first();
        if (!$category) {
            return json(['code' => 1, 'msg' => '分类不存在']);
        }
        $category->status = $status;
        $category->save();
        ModelService::syncCategory($category);
        return json(['code' => 0, 'msg' => '操作成功']);
    }

    private function globalSlugAvailable(string $modelKey, string $slug, int $ignoreId = 0): bool
    {
        if ($slug === '') {
            return false;
        }
        return ModelService::categorySlugAvailable($slug, $modelKey, $ignoreId);
    }

    /**
     * Generate a pinyin slug; under multiple models it must be globally unique.
     */
    private function generateSlug(string $modelKey, string $name, int $ignoreId = 0, bool $appendSuffix = true): string
    {
        $slug = \plugin\toolcms\app\service\PinyinHelper::slug($name);
        if ($slug === '') {
            $slug = 'category-' . time();
        }
        if (!$appendSuffix) {
            return $slug;
        }

        $base = $slug;
        $count = 1;
        while (!$this->globalSlugAvailable($modelKey, $slug, $ignoreId)) {
            $slug = $base . '-' . $count++;
        }
        return $slug;
    }
}
