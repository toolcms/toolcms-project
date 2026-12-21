<?php

namespace plugin\toolcms\app\model;

use plugin\toolcms\app\admin\service\ModelService;
use support\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use plugin\toolcms\app\model\User as User;

class UserHistory extends Model
{
    protected $table = 'toolcms_user_histories';

    protected $fillable = ['user_id', 'article_id', 'model_key'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function article()
    {
        $key = (string)($this->model_key ?: ModelService::DEFAULT_KEY);
        $related = (new ContentRecord())->setTable(ModelService::contentTable($key));
        return new BelongsTo($related->newQuery(), $this, 'article_id', 'id', 'article');
    }
}
