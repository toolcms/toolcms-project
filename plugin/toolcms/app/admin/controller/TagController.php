<?php

namespace plugin\toolcms\app\admin\controller;

use plugin\toolcms\app\model\Tag;
use plugin\toolcms\app\admin\service\FieldService;
use support\Request;
use support\Response;

class TagController 
{
    /**
     * Tag list page.
     * @param Request $request
     * @return Response
     */
    public function index(Request $request): Response
    {
        if ($request->expectsJson()) {
            return $this->getList($request);
        }
        return view('tag/index', [
            'listFields' => FieldService::listFieldsMeta('tag'),
            'nativeList' => FieldService::nativeListStatus('tag'),
        ]);
    }
    
    /**
     * Get tag list data.
     * @param Request $request
     * @return Response
     */
    public function getList(Request $request): Response
    {
        $page = $request->input('page', 1);
        $limit = $request->input('limit', 10);
        $name = $request->input('name', '');
        
        $query = Tag::orderBy('sort', 'asc')->orderBy('id', 'desc');
        
        if (!empty($name)) {
            $query->where('name', 'like', "%$name%");
        }
        
        $count = $query->count();
        $list = $query->offset(($page - 1) * $limit)->limit($limit)->get();
        
        // Add cross-model content counts.
        Tag::applyContentCounts($list);
        foreach ($list as $tag) {
            $tag->article_count = (int) ($tag->articles_count ?? 0);
        }

        $rows = FieldService::attachListValues('tag', $list->toArray());

        return json(['code' => 0, 'count' => $count, 'data' => $rows, 'msg' => '获取成功']);
    }
    
    /**
     * Add-tag page.
     * @param Request $request
     * @return Response
     */
    public function add(Request $request): Response
    {
        return view('tag/edit', [
            'fieldHtml' => FieldService::renderForm('tag', 0),
            'fieldScript' => FieldService::renderScript('tag')
        ]);
    }
    
    /**
     * Edit-tag page.
     * @param Request $request
     * @param int $id
     * @return Response
     */
    public function edit(Request $request, int $id): Response
    {
        $tag = Tag::find($id);
        if (!$tag) {
            return json(['code' => 1, 'msg' => '标签不存在']);
        }
        
        return view('tag/edit', [
            'tag' => $tag,
            'fieldHtml' => FieldService::renderForm('tag', (int) $tag->id),
            'fieldScript' => FieldService::renderScript('tag')
        ]);
    }
    
    /**
     * Save a tag.
     * @param Request $request
     * @return Response
     */
    public function save(Request $request): Response
    {
        $id = $request->input('id', 0);
        $data = $request->post();
        
        if (empty($data['name'])) {
            return json(['code' => 1, 'msg' => '标签名称不能为空']);
        }

        $isCreate = (int)$id <= 0;
        if ($isCreate) {
            $data = FieldService::applyDefaults('tag', $data, 0);
        }

        // If no slug is filled in, first generate the base pinyin slug; only after the uniqueness check passes decide whether to append a suffix.
        $autoSlug = empty($data['slug']);
        if ($autoSlug) {
            $data['slug'] = $this->generateSlug($data['name'], (int)$id, false);
        }

        if ($msg = FieldService::validate('tag', $data)) {
            return json(['code' => 1, 'msg' => $msg]);
        }
        if ($msg = FieldService::validateUnique('tag', $data, (int)$id)) {
            return json(['code' => 1, 'msg' => $msg]);
        }
        if ($autoSlug) {
            $data['slug'] = $this->generateSlug($data['name'], (int)$id, true);
        }

        if ($id > 0) {
            $tag = Tag::find($id);
            if (!$tag) {
                return json(['code' => 1, 'msg' => '标签不存在']);
            }

            foreach (['created_at', 'updated_at'] as $timeKey) {
                if (isset($data[$timeKey]) && $data[$timeKey] === '') {
                    unset($data[$timeKey]);
                }
            }
            if (!empty($data['created_at']) || !empty($data['updated_at'])) {
                $tag->timestamps = false;
            }

            $tag->fill($data);
            $tag->save();

            FieldService::save('tag', (int) $tag->id, $data);

            return json(['code' => 0, 'msg' => '更新成功']);
        }

        foreach (['created_at', 'updated_at'] as $timeKey) {
            if (isset($data[$timeKey]) && $data[$timeKey] === '') {
                unset($data[$timeKey]);
            }
        }
        $tag = new Tag();
        if (!empty($data['created_at']) || !empty($data['updated_at'])) {
            $tag->timestamps = false;
        }
        $tag->fill($data);
        $tag->save();
        FieldService::save('tag', (int) $tag->id, $data);
        return json(['code' => 0, 'msg' => '添加成功']);
    }
    
    /**
     * Update a tag.
     * @param Request $request
     * @param int $id
     * @return Response
     */
    public function update(Request $request, int $id): Response
    {
        $data = $request->post();
        
        if (empty($data['name'])) {
            return json(['code' => 1, 'msg' => '标签名称不能为空']);
        }
        
        $tag = Tag::find($id);
        if (!$tag) {
            return json(['code' => 1, 'msg' => '标签不存在']);
        }
        
        // If no slug is filled in, first generate the base pinyin slug; only after the uniqueness check passes decide whether to append a suffix.
        $autoSlug = empty($data['slug']);
        if ($autoSlug) {
            $data['slug'] = $this->generateSlug($data['name'], (int)$id, false);
        }

        if ($msg = FieldService::validate('tag', $data)) {
            return json(['code' => 1, 'msg' => $msg]);
        }
        if ($msg = FieldService::validateUnique('tag', $data, (int)$id)) {
            return json(['code' => 1, 'msg' => $msg]);
        }
        if ($autoSlug) {
            $data['slug'] = $this->generateSlug($data['name'], (int)$id, true);
        }

        foreach (['created_at', 'updated_at'] as $timeKey) {
            if (isset($data[$timeKey]) && $data[$timeKey] === '') {
                unset($data[$timeKey]);
            }
        }
        if (!empty($data['created_at']) || !empty($data['updated_at'])) {
            $tag->timestamps = false;
        }

        $tag->fill($data);
        $tag->save();

        FieldService::save('tag', (int) $tag->id, $data);

        return json(['code' => 0, 'msg' => '更新成功']);
    }
    
    /**
     * Change tag status.
     * @param Request $request
     * @return Response
     */
    public function status(Request $request): Response
    {
        $id = $request->input('id', 0);
        $status = $request->input('status', 0);
        
        if (empty($id)) {
            return json(['code' => 1, 'msg' => '参数错误']);
        }
        
        $tag = Tag::find($id);
        if (!$tag) {
            return json(['code' => 1, 'msg' => '标签不存在']);
        }
        
        $tag->status = $status;
        $tag->save();
        
        return json(['code' => 0, 'msg' => '操作成功']);
    }
    
    /**
     * Change tag status.
     * @param Request $request
     * @return Response
     */
    public function changeStatus(Request $request): Response
    {
        return $this->status($request);
    }
    
    /**
     * Delete (supports single and bulk).
     * @param Request $request
     * @return Response
     */
    public function delete(Request $request): Response
    {
        $ids = $request->post('id');
        if (!$ids) {
            return json(['code' => 1, 'msg' => '参数错误']);
        }
        $idsArr = is_array($ids) ? $ids : explode(',', $ids);
        // Check whether articles are associated.
        $usedTags = Tag::whereIn('id', $idsArr)
            ->whereHas('articles')
            ->pluck('name')
            ->toArray();
        if (!empty($usedTags)) {
            return json([
                'code' => 1,
                'msg' => '标签 [' . implode(',', $usedTags) . '] 已被关联，不能删除'
            ]);
        }
        $count = Tag::whereIn('id', $idsArr)->delete();

        // Clean field values.
        foreach (array_map('intval', $idsArr) as $delId) {
            FieldService::purge('tag', $delId);
        }

        return json(['code' => 0, 'msg' => '删除成功', 'count' => $count]);
    }
    
    /**
     * Bulk-delete tags.
     * @param Request $request
     * @return Response
     */
    public function batchRemove(Request $request): Response
    {
        $ids = $request->input('ids', []);
        
        if (empty($ids)) {
            return json(['code' => 1, 'msg' => '参数错误']);
        }
        
        // Check whether any tag is already associated.
        $usedTags = Tag::whereIn('id', $ids)
            ->whereHas('articles')
            ->pluck('name')
            ->toArray();
        
        if (!empty($usedTags)) {
            return json([
                'code' => 1, 
                'msg' => '标签 [' . implode(',', $usedTags) . '] 已被关联，不能删除'
            ]);
        }
        
        Tag::whereIn('id', $ids)->delete();

        // Clean field values.
        foreach (array_map('intval', $ids) as $delId) {
            FieldService::purge('tag', $delId);
        }

        return json(['code' => 0, 'msg' => '批量删除成功']);
    }
    
    /**
     * Generate a pinyin slug for a tag from its name.
     * @param string $name
     * @param int $ignoreId
     * @return string
     */
    private function generateSlug(string $name, int $ignoreId = 0, bool $appendSuffix = true): string
    {
        $slug = \plugin\toolcms\app\service\PinyinHelper::slug($name);
        if ($slug === '') {
            $slug = 'tag-' . time();
        }
        if (!$appendSuffix) {
            return $slug;
        }
        $base = $slug;
        $count = 1;
        while (Tag::where('slug', $slug)->when($ignoreId > 0, function ($query) use ($ignoreId) {
            $query->where('id', '<>', $ignoreId);
        })->exists()) {
            $slug = $base . '-' . $count++;
        }

        return $slug;
    }
}
