<?php

namespace plugin\toolcms\app\model;

use plugin\toolcms\app\admin\service\ModelService;
use plugin\toolcms\app\model\User as User;
use support\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Comment extends Model
{
    protected $table = 'toolcms_comments';

    protected $fillable = [
        'content',
        'user_id',
        'article_id',
        'model_key',
        'parent_id',
        'status',
        'likes',
        'created_at',
        'updated_at'
    ];

    // 关联用户
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    // 关联内容（按 model_key 指向对应模型的内容表）
    public function article()
    {
        $key = (string)($this->model_key ?: ModelService::DEFAULT_KEY);
        $related = (new ContentRecord())->setTable(ModelService::contentTable($key));
        return new BelongsTo($related->newQuery(), $this, 'article_id', 'id', 'article');
    }

    // 关联父评论
    public function parent()
    {
        return $this->belongsTo(Comment::class, 'parent_id');
    }

    // 关联子评论
    public function replies()
    {
        return $this->hasMany(Comment::class, 'parent_id')->where('status', 1)->orderBy('id', 'desc');
    }

    // 关联点赞
    public function commentLikes()
    {
        return $this->hasMany(CommentLike::class);
    }

    // 是否已点赞
    public function isLikedBy($userId)
    {
        return $this->commentLikes()->where('user_id', $userId)->exists();
    }
}
