<?php

namespace plugin\toolcms\app\model;

use support\Model;

/**
 * 字段值
 *
 * @property int $id
 * @property int $field_id
 * @property string $object
 * @property int $object_id
 * @property string|null $value 字段值，多值/多列以 JSON 存储
 * @property string|null $updated_at
 */
class FieldValue extends Model
{
    /**
     * @var string
     */
    protected $connection = 'mysql';

    /**
     * @var string
     */
    protected $table = 'toolcms_field_values';

    /**
     * @var string
     */
    protected $primaryKey = 'id';

    /**
     * 表里只有 updated_at，没有 created_at
     * @var bool
     */
    public $timestamps = false;

    /**
     * @var array
     */
    protected $fillable = ['field_id', 'object', 'object_id', 'value', 'updated_at'];
}

