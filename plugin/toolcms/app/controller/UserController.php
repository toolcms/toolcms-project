<?php

namespace plugin\toolcms\app\controller;

use support\Request;
use plugin\toolcms\app\model\Article;
use plugin\toolcms\app\model\UserLike;
use plugin\toolcms\app\model\CommentLike;
use plugin\toolcms\app\model\Comment;
use plugin\toolcms\app\model\UserHistory;

class UserController
{
    public function likes(Request $request)
    {
        $user = $this->member();
        if (!$user) {
            return redirect('/app/toolcms/member/login');
        }
        $page = $request->get('page', 1);
        $perPage = 10;

        $articles = UserLike::where('user_id', $user['id'])
            ->whereHas('article', function ($query) {
                $query->visible();
            })
            ->with(['article' => function ($query) {
                $query->select('id', 'title', 'slug', 'category_id', 'created_at');
            }])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage, ['*'], 'page', $page);

        $pageUrl = '/app/toolcms/member/likes?page=(:num)';

        $paginator = new \plugin\toolcms\app\service\Paginator(
            $articles->total(),
            $perPage,
            $page,
            $pageUrl
        );
        $paginator->setPreviousText('上一页')->setNextText('下一页');

        return view('member/like', [
            'articles' => $articles,
            'user' => $user,
            'active' => 'likes',
            'paginator' => $paginator,
            'siteName' => (string)(config('plugin.toolcms.app.name') ?: 'TOOLCMS'),
        ]);
    }

    public function history(Request $request)
    {
        $user = $this->member();
        if (!$user) {
            return redirect('/app/toolcms/member/login');
        }
        $page = $request->get('page', 1);
        $perPage = 12;

        $articles = UserHistory::where('user_id', $user['id'])
            ->whereHas('article', function ($query) {
                $query->visible();
            })
            ->with(['article' => function ($query) {
                $query->select('id', 'title', 'slug', 'category_id', 'created_at');
            }])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage, ['*'], 'page', $page);

        $pageUrl = '/app/toolcms/member/history?page=(:num)';

        $paginator = new \plugin\toolcms\app\service\Paginator(
            $articles->total(),
            $perPage,
            $page,
            $pageUrl
        );
        $paginator->setPreviousText('上一页')->setNextText('下一页');

        return view('member/history', [
            'articles' => $articles,
            'user' => $user,
            'active' => 'history',
            'paginator' => $paginator,
            'siteName' => (string)(config('plugin.toolcms.app.name') ?: 'TOOLCMS'),
        ]);
    }

    public function commented(Request $request)
    {
        $user = $this->member();
        if (!$user) {
            return redirect('/app/toolcms/member/login');
        }
        $page = $request->get('page', 1);
        $perPage = 10;

        // First fetch the latest comment ID for each article.
        $latestCommentIds = \plugin\toolcms\app\model\Comment::where('user_id', $user['id'])
            ->selectRaw('MAX(id) as latest_id, model_key, article_id')
            ->groupBy('model_key', 'article_id')
            ->pluck('latest_id');

        // Then fetch the details of those latest comments.
        $articles = \plugin\toolcms\app\model\Comment::whereIn('id', $latestCommentIds)
            ->where('status', 1)
            ->whereHas('article', function ($query) {
                $query->visible();
            })
            ->with(['article' => function ($query) {
                $query->select('id', 'title', 'slug', 'category_id', 'created_at');
            }])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage, ['*'], 'page', $page);

        $pageUrl = '/app/toolcms/member/commented?page=(:num)';

        $paginator = new \plugin\toolcms\app\service\Paginator(
            $articles->total(),
            $perPage,
            $page,
            $pageUrl
        );
        $paginator->setPreviousText('上一页')->setNextText('下一页');

        return view('member/commented', [
            'articles' => $articles,
            'user' => $user,
            'active' => 'commented',
            'paginator' => $paginator,
            'siteName' => (string)(config('plugin.toolcms.app.name') ?: 'TOOLCMS'),
        ]);
    }
    // User likes/unlikes an article.
    public function favorite(Request $request)
    {
        $user = $this->member();
        if (!$user) {
            return json(['code' => 401, 'msg' => '请先登录']);
        }
        $articleId = (int)$request->input('article_id'); // Content ID
        $modelKey = trim((string)$request->input('model_key', 'article')) ?: 'article';
        $userId = $user['id']; // User ID

        $like = UserLike::where('user_id', $userId)
            ->where('model_key', $modelKey)
            ->where('article_id', $articleId)
            ->first();  // Look up whether it already exists.

        if ($like) {
            $like->delete(); // Delete it if it already exists.
        } else {
            UserLike::create([ // Create it if it does not exist.
                'user_id' => $userId,
                'model_key' => $modelKey,
                'article_id' => $articleId,
            ]);
        }
        return json(['code' => 0, 'msg' => '操作成功']);
    }
    
    // Like a comment.
    public function likeComment(Request $request)
    {
        $user = $this->member();
        if (!$user) {
            return json(['code' => 401, 'msg' => '请先登录']);
        }
        $commentId = $request->input('comment_id');
        $article_id = (int)$request->input('article_id');
        $modelKey = trim((string)$request->input('model_key', 'article')) ?: 'article';
        $userId = $user['id'];

        $like = CommentLike::where('user_id', $userId)
            ->where('comment_id', $commentId)
            ->first();

        $comment = Comment::find($commentId);
        if (!$comment) {
            return json(['code' => 1, 'msg' => '评论不存在']);
        }
        
        if ($like) {
            $like->delete();
            $comment->decrement('likes');
            return json(['code' => 0, 'msg' => '取消点赞成功', 'data' => ['liked' => false, 'likes_count' => $comment->likes]]);
        }

        CommentLike::create([
            'user_id' => $userId,
            'model_key' => $modelKey,
            'article_id' => $article_id,
            'comment_id' => $commentId
        ]);
        $comment->increment('likes');
        return json(['code' => 0, 'msg' => '点赞成功', 'data' => ['liked' => true, 'likes_count' => $comment->likes]]);
    }

    protected function member(): ?array
    {
        $user = session('user');
        return is_array($user) && !empty($user['id']) ? $user : null;
    }
}
