<?php

namespace plugin\toolcms\app\admin\controller;

use plugin\toolcms\app\admin\service\FieldService;
use plugin\toolcms\app\model\Article;
use plugin\toolcms\app\model\Page;
use plugin\toolcms\app\service\ContentBinding;
use plugin\toolcms\app\service\Hook;
use support\Request;
use support\Response;

/**
 * Single-page management: independent pages such as About Us and Contact.
 */
class PageController
{
    /**
     * Single-page list.
     * @param Request $request
     * @return Response
     */
    public function index(Request $request): Response
    {
        // layui table fetches data via GET; here both JSON and ordinary-page requests are supported.
        if ($request->expectsJson() || $request->get('page') || $request->get('limit')) {
            return $this->getList($request);
        }
        return view('page/index', [
            'listFields' => FieldService::listFieldsMeta('page'),
            'nativeList' => FieldService::nativeListStatus('page'),
        ]);
    }

    /**
     * Add a single page.
     * @param Request $request
     * @return Response
     */
    public function add(Request $request): Response
    {
        $page = new Page();
        $page->status = 1;
        $page->type = 1;
        $page->sort = 0;
        $page->title = '';
        $page->slug = '';
        $page->theme = '';
        $page->domain = '';
        $page->content = '';
        $page->summary = '';
        $page->seo_title = '';
        $page->seo_keywords = '';
        $page->seo_description = '';

        return view('page/edit', [
            'page' => $page,
            'isNew' => true,
            'fieldHtml' => FieldService::renderForm('page', 0),
            'fieldScript' => FieldService::renderScript('page'),
        ]);
    }

    /**
     * Save a page.
     * @param Request $request
     * @return Response
     */
    public function save(Request $request): Response
    {
        $data = $request->post();

        // Apply defaults/fill rules on creation; required items are validated uniformly by the "required" switch in field management.
        $data = FieldService::applyDefaults('page', $data, 0);

        if ($msg = FieldService::validate('page', $data, false)) {
            return json(['code' => 1, 'msg' => $msg]);
        }

        $data['summary'] = FieldService::excerpt((string)($data['summary'] ?? ''), 200);
        if ($data['summary'] === '') {
            $data['summary'] = FieldService::excerpt((string)$data['content'], 200);
        }

        $data['slug'] = $this->makeSlug((string) ($data['slug'] ?? ''), (string) $data['title'], 0, false);
        if ($msg = FieldService::validateUnique('page', $data, 0)) {
            return json(['code' => 1, 'msg' => $msg]);
        }
        $data['slug'] = $this->makeSlug($data['slug'], (string) $data['title'], 0, true);
        $data['status'] = isset($data['status']) ? (int) $data['status'] : 1;
        $data['sort'] = (int) ($data['sort'] ?? 0);
        $data['type'] = (int) ($data['type'] ?? 1);
        $data['seo_title'] = (string) ($data['seo_title'] ?? '');
        $data['seo_keywords'] = (string) ($data['seo_keywords'] ?? '');
        $data['seo_description'] = (string) ($data['seo_description'] ?? '');
        $data['theme'] = ContentBinding::theme($data['theme'] ?? '');
        $data['domain'] = ContentBinding::domain($data['domain'] ?? '');

        try {
            $page = new Page();
            $this->fill($page, $data);
            $page->save();

            FieldService::save('page', (int) $page->id, $data);
            Hook::listen('toolcms.admin.page.saved', $page, false);

            return json(['code' => 0, 'msg' => '添加成功', 'data' => $page]);
        } catch (\Throwable $e) {
            return json(['code' => 1, 'msg' => '添加失败: ' . $e->getMessage()]);
        }
    }

    /**
     * Edit-page page.
     * @param Request $request
     * @param int $id
     * @return Response
     */
    public function edit(Request $request, int $id): Response
    {
        $page = Page::find($id);
        if (!$page) {
            return redirect('/app/toolcms/admin/page/index');
        }

        return view('page/edit', [
            'page' => $page,
            'isNew' => false,
            'fieldHtml' => FieldService::renderForm('page', (int) $page->id),
            'fieldScript' => FieldService::renderScript('page'),
        ]);
    }

    /**
     * Update a page.
     * @param Request $request
     * @param int $id
     * @return Response
     */
    public function update(Request $request, int $id): Response
    {
        $page = Page::find($id);
        if (!$page) {
            return json(['code' => 1, 'msg' => '单页不存在']);
        }

        $data = $request->post();
        // Required items are validated uniformly by the "required" switch in field management.
        if ($msg = FieldService::validate('page', $data, false)) {
            return json(['code' => 1, 'msg' => $msg]);
        }

        $data['summary'] = FieldService::excerpt((string)($data['summary'] ?? ''), 200);
        if ($data['summary'] === '') {
            $data['summary'] = FieldService::excerpt((string)$data['content'], 200);
        }

        $data['slug'] = $this->makeSlug((string) ($data['slug'] ?? ''), (string) $data['title'], (int) $id, false);
        if ($msg = FieldService::validateUnique('page', $data, (int)$id)) {
            return json(['code' => 1, 'msg' => $msg]);
        }
        $data['slug'] = $this->makeSlug($data['slug'], (string) $data['title'], (int) $id, true);
        $data['status'] = isset($data['status']) ? (int) $data['status'] : 1;
        $data['sort'] = (int) ($data['sort'] ?? 0);
        $data['type'] = (int) ($data['type'] ?? 1);
        $data['seo_title'] = (string) ($data['seo_title'] ?? '');
        $data['seo_keywords'] = (string) ($data['seo_keywords'] ?? '');
        $data['seo_description'] = (string) ($data['seo_description'] ?? '');
        $data['theme'] = array_key_exists('theme', $data)
            ? ContentBinding::theme($data['theme'])
            : (string) $page->theme;
        $data['domain'] = array_key_exists('domain', $data)
            ? ContentBinding::domain($data['domain'])
            : (string) $page->domain;

        try {
            $this->fill($page, $data);
            $page->save();

            FieldService::save('page', (int) $id, $data);
            Hook::listen('toolcms.admin.page.saved', $page, true);

            return json(['code' => 0, 'msg' => '更新成功']);
        } catch (\Throwable $e) {
            return json(['code' => 1, 'msg' => '更新失败: ' . $e->getMessage()]);
        }
    }

    /**
     * Delete pages (supports single and bulk).
     * @param Request $request
     * @return Response
     */
    public function delete(Request $request): Response
    {
        $ids = $request->post('id');
        if (!$ids) {
            return json(['code' => 1, 'msg' => '参数错误']);
        }
        $idsArr = array_filter(array_unique(array_map('intval', is_array($ids) ? $ids : explode(',', $ids))));
        if (!$idsArr) {
            return json(['code' => 1, 'msg' => '参数错误']);
        }
        $idsArr = array_values($idsArr);

        $count = Page::whereIn('id', $idsArr)->delete();
        foreach ($idsArr as $delId) {
            FieldService::purge('page', (int) $delId);
        }
        Hook::listen('toolcms.admin.page.deleted', $idsArr);

        return json(['code' => 0, 'msg' => '删除成功', 'count' => $count]);
    }

    /**
     * Change page status.
     * @param Request $request
     * @return Response
     */
    public function changeStatus(Request $request): Response
    {
        $id = (int) $request->post('id');
        $field = (string) $request->post('field', 'status');
        $value = (int) $request->post('value', 0);

        if (!in_array($field, ['status'], true)) {
            return json(['code' => 1, 'msg' => '不允许的操作']);
        }

        $page = Page::find($id);
        if (!$page) {
            return json(['code' => 1, 'msg' => '单页不存在']);
        }

        $page->$field = $value;
        $page->save();

        return json(['code' => 0, 'msg' => '操作成功']);
    }

    /**
     * Page-list JSON.
     * @param Request $request
     * @return Response
     */
    public function getList(Request $request): Response
    {
        $page = max(1, (int) $request->get('page', 1));
        $limit = max(1, min(100, (int) $request->get('limit', 10)));
        $keyword = trim((string) $request->get('keyword', ''));
        $status = $request->get('status', '');

        $query = Page::query();
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword) {
                $q->where('title', 'like', "%{$keyword}%")
                    ->orWhere('slug', 'like', "%{$keyword}%")
                    ->orWhere('content', 'like', "%{$keyword}%");
            });
        }
        if ($status !== '' && $status !== null) {
            $query->where('status', (int) $status);
        }

        $pages = $query->orderBy('sort', 'desc')
            ->orderBy('id', 'desc')
            ->paginate($limit, ['*'], 'page', $page);

        $rows = [];
        foreach ($pages->items() as $item) {
            $row = $item->toArray();
            $row['url'] = $item->link();
            $row['status_text'] = $item->status ? '显示' : '隐藏';
            $row['type_text'] = (int) $item->type === 2 ? 'HTML' : 'Markdown';
            $rows[] = $row;
        }
        $rows = FieldService::attachListValues('page', $rows);

        return json([
            'code' => 0,
            'msg' => 'success',
            'count' => $pages->total(),
            'data' => $rows,
        ]);
    }

    /**
     * Fill in the fields allowed to be written.
     * @param Page $page
     * @param array $data
     * @return void
     */
    private function fill(Page $page, array $data): void
    {
        if (!empty($data['created_at']) || !empty($data['updated_at'])) {
            $page->timestamps = false;
        }
        foreach ([
            'title', 'slug', 'theme', 'domain', 'content', 'summary', 'status', 'sort',
            'seo_title', 'seo_keywords', 'seo_description', 'type',
            'created_at', 'updated_at',
        ] as $key) {
            if (array_key_exists($key, $data)) {
                if (in_array($key, ['created_at', 'updated_at'], true) && $data[$key] === '') {
                    continue;
                }
                $page->$key = $data[$key];
            }
        }
    }

    /**
     * Generate a unique page slug; when empty, generate from the title.
     * @param string $raw
     * @param string $title
     * @param int $ignoreId
     * @return string
     */
    private function makeSlug(string $raw, string $title, int $ignoreId = 0, bool $appendSuffix = true): string
    {
        $s = trim($raw) !== '' ? trim($raw) : trim($title);
        $s = mb_strtolower($s);
        $s = preg_replace('/[\x{3000}\s]+/u', '-', $s);
        $s = preg_replace('/[^\p{Han}\p{L}\p{N}_-]+/u', '', (string) $s);
        $s = preg_replace('/-{2,}/', '-', (string) $s);
        $s = trim((string) $s, '-_');
        if ($s === '') {
            $s = 'page-' . ($ignoreId ?: time());
        } elseif (ctype_digit($s)) {
            $s = 'page-' . $s;
        }

        // Without a suffix, these paths are occupied by fixed front-end routes, avoiding pages that cannot be opened.
        if (in_array($s, ['search', 'tags', 'author', 'page', 'list', 'article'], true)) {
            $s .= '-page';
        }

        if (!$appendSuffix) {
            return $s;
        }

        $base = $s;
        $n = 2;
        while ($this->slugExists($s, $ignoreId)) {
            $s = $base . '-' . $n++;
        }
        return $s;
    }

    /**
     * Whether a page slug is taken by a page or article; paths at the same level under the same suffix overwrite each other.
     * @param string $slug
     * @param int $ignoreId
     * @return bool
     */
    private function slugExists(string $slug, int $ignoreId = 0): bool
    {
        $query = Page::where('slug', $slug);
        if ($ignoreId > 0) {
            $query->where('id', '<>', $ignoreId);
        }
        if ($query->exists()) {
            return true;
        }

        return Article::where('slug', $slug)->exists();
    }
}
