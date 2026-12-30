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

    // Related user
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    // Related content (points to the corresponding model's content table via model_key)
    public function article()
    {
        $key = (string)($this->model_key ?: ModelService::DEFAULT_KEY);
        $related = (new ContentRecord())->setTable(ModelService::contentTable($key));
        return new BelongsTo($related->newQuery(), $this, 'article_id', 'id', 'article');
    }

    // Related parent comment
    public function parent()
    {
        return $this->belongsTo(Comment::class, 'parent_id');
    }

    // Related child comments
    public function replies()
    {
        return $this->hasMany(Comment::class, 'parent_id')->where('status', 1)->orderBy('id', 'desc');
    }

    // Related likes
    public function commentLikes()
    {
        return $this->hasMany(CommentLike::class);
    }

    // Whether the current user has liked it
    public function isLikedBy($userId)
    {
        return $this->commentLikes()->where('user_id', $userId)->exists();
    }
}
