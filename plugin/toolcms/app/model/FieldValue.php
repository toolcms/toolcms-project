<?php

namespace plugin\toolcms\app\model;

use support\Model;

/**
 * Field value
 *
 * @property int $id
 * @property int $field_id
 * @property string $object
 * @property int $object_id
 * @property string|null $value Field value; multi-value/multi-column stored as JSON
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
     * The table only has updated_at, no created_at
     * @var bool
     */
    public $timestamps = false;

    /**
     * @var array
     */
    protected $fillable = ['field_id', 'object', 'object_id', 'value', 'updated_at'];
}

