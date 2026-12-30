<?php

namespace plugin\toolcms\app\admin\controller;

use plugin\toolcms\app\model\Comment;
use plugin\toolcms\app\admin\service\FieldService;
use support\Request;
use support\Response;

class CommentController
{
    public function index(Request $request): Response
    {
        if ($request->expectsJson()) {
            return $this->getList($request);
        }
        // Get all categories.
        $comments = Comment::orderBy('id', 'desc')->get();

        return view('comment/index', [
            'comments' => $comments,
            'listFields' => FieldService::listFieldsMeta('comment'),
            'nativeList' => FieldService::nativeListStatus('comment'),
        ]);
    }

    public function getList(Request $request): Response
    {
        $page = $request->input('page', 1);
        $limit = $request->input('limit', 10);
        $article_id = $request->input('article_id', 0);
        $user_id = $request->input('user_id', 0);
        $keyword = $request->input('keyword', '');
        $export = $request->input('export', 0);

        $query = Comment::with(['user', 'article'])
            ->orderBy('id', 'desc');

        if ($article_id > 0) {
            $query->where('article_id', $article_id);
        }
        if ($user_id > 0) {
            $query->where('user_id', $user_id);
        }
        if ($keyword) {
            $query->where('content', 'like', "%{$keyword}%");
        }

        $count = $query->count();

        if ($export) {
            $list = $query->get();
            return json(['code' => 0, 'data' => FieldService::attachListValues('comment', $list->toArray()), 'title' => '评论列表']);
        }

        $list = $query->offset(($page - 1) * $limit)
            ->limit($limit)
            ->get();
        $rows = FieldService::attachListValues('comment', $list->toArray());
        return json(['code' => 0, 'count' => $count, 'data' => $rows, 'msg' => '获取成功']);
    }

    public function create(Request $request): Response
    {
        return view('comment/create');
    }

    public function store(Request $request): Response
    {
        $data = FieldService::applyDefaults('comment', $request->all(), 0);
        if ($msg = FieldService::validate('comment', $data)) {
            return json(['code' => 1, 'msg' => $msg]);
        }
        if ($msg = FieldService::validateUnique('comment', $data, 0)) {
            return json(['code' => 1, 'msg' => $msg]);
        }
        $comment = new Comment();
        $comment->fill($data)->save();
        FieldService::save('comment', (int)$comment->id, $data);
        return json(['code' => 0, 'msg' => '添加成功']);
    }

    public function edit(Request $request, $id): Response
    {
        $comment = Comment::find($id);
        $articles = \plugin\toolcms\app\model\Article::all();
        $users = \plugin\toolcms\app\model\User::orderBy('id', 'desc')->get(['id', 'username']);
        return view('comment/edit', [
            'comment' => $comment,
            'articles' => $articles,
            'users' => $users,
            'fieldHtml' => FieldService::renderForm('comment', (int) ($comment->id ?? 0)),
            'fieldScript' => FieldService::renderScript('comment')
        ]);
    }

    public function update(Request $request, $id): Response
    {
        $comment = Comment::find($id);
        $data = $request->all();
        if ($msg = FieldService::validate('comment', $data)) {
            return json(['code' => 1, 'msg' => $msg]);
        }
        if ($msg = FieldService::validateUnique('comment', $data, (int)$id)) {
            return json(['code' => 1, 'msg' => $msg]);
        }
        foreach (['created_at', 'updated_at'] as $timeKey) {
            if (isset($data[$timeKey]) && $data[$timeKey] === '') {
                unset($data[$timeKey]);
            }
        }
        if (!empty($data['created_at']) || !empty($data['updated_at'])) {
            $comment->timestamps = false;
        }
        $comment->fill($data)->save();
        FieldService::save('comment', (int) $comment->id, $data);
        return json(['code' => 0, 'msg' => '更新成功']);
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
        $count = Comment::whereIn('id', $idsArr)->delete();

        foreach (array_map('intval', $idsArr) as $delId) {
            FieldService::purge('comment', $delId);
        }

        return json(['code' => 0, 'msg' => '删除成功', 'count' => $count]);
    }

    public function audit(Request $request): Response
    {
        $id = $request->input('id');
        $status = $request->input('status', 1);
        $comment = Comment::find($id);
        if (!$comment) {
            return json(['code' => 1, 'msg' => '评论不存在']);
        }
        $comment->status = $status;
        $comment->save();
        return json(['code' => 0, 'msg' => '操作成功']);
    }
}
