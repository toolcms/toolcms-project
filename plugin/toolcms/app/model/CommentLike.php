<?php

namespace plugin\toolcms\app\model;

use support\Model;
use plugin\toolcms\app\model\User as User;


class CommentLike extends Model
{
    protected $table = 'toolcms_comment_likes';

    protected $fillable = ['user_id', 'comment_id', 'article_id', 'model_key'];

    // Related user
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    // Related comment
    public function comment()
    {
        return $this->belongsTo(Comment::class);
    }
}
