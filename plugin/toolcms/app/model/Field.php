<?php

namespace plugin\toolcms\app\model;

use plugin\toolcms\app\admin\service\FieldType;
use support\Model;

/**
 * Field definition
 *
 * @property int $id
 * @property string $object Target object: global/category/article/tag/comment/user
 * @property string $name Field key
 * @property string $label Field label
 * @property string $type Field type
 * @property string|null $options Options JSON
 * @property string|null $default_value Default value
 * @property string|null $tip Fill-in hint
 * @property int $required Whether required
 * @property int $sort Sort order
 * @property int $status 1 enabled 0 disabled
 * @property int $frontend Front-end user center: 0 hidden 1 read-only 2 editable
 * @property string|null $created_at
 * @property string|null $updated_at
 */
class Field extends Model
{
    /**
     * @var string
     */
    protected $connection = 'mysql';

    /**
     * @var string
     */
    protected $table = 'toolcms_fields';

    /**
     * @var string
     */
    protected $primaryKey = 'id';

    /**
     * @var bool
     */
    public $timestamps = true;

    /**
     * @var array
     */
    protected $fillable = [
        'object', 'name', 'label', 'type', 'options',
        'default_value', 'tip', 'required', 'sort', 'status', 'frontend',
    ];

    /**
     * Whether this is a display-info record for a "native table field"
     *
     * Native table fields add no physical column; only display info such as name/group/sort is stored in toolcms_fields,
     * marked via options.table_column, so they are not rendered again in the custom-field form.
     *
     * @return bool
     */
    public function isTableColumn(): bool
    {
        return (bool)$this->option('table_column', false);
    }

    /**
     * Whether the front-end user center displays this field
     * @return bool
     */
    public function showInFrontend(): bool
    {
        return (int)$this->frontend > 0;
    }

    /**
     * Whether the front-end user center allows users to edit this field themselves
     * @return bool
     */
    public function editableInFrontend(): bool
    {
        return (int)$this->frontend >= 2;
    }

    /**
     * Parse the config item
     * @return array
     */
    public function optionsArray(): array
    {
        if (empty($this->options)) {
            return [];
        }
        $data = json_decode((string)$this->options, true);
        return is_array($data) ? $data : [];
    }

    /**
     * Read a single config item
     * @param string $key
     * @param mixed $default
     * @return mixed
     */
    public function option(string $key, $default = null)
    {
        $options = $this->optionsArray();
        return $options[$key] ?? $default;
    }

    /**
     * Option list (radio/checkbox/select/transfer)
     * @return array [['label' => '', 'value' => ''], ...]
     */
    public function choices(): array
    {
        $choices = $this->option('choices', []);
        if (!is_array($choices)) {
            return [];
        }
        $result = [];
        foreach ($choices as $choice) {
            if (!is_array($choice)) {
                continue;
            }
            $label = (string)($choice['label'] ?? '');
            $value = (string)($choice['value'] ?? '');
            if ($label === '' && $value === '') {
                continue;
            }
            $result[] = ['label' => $label !== '' ? $label : $value, 'value' => $value !== '' ? $value : $label];
        }
        return $result;
    }

    /**
     * Whether it is a multi-value field (multi-select types)
     * @return bool
     */
    public function isMultiple(): bool
    {
        $type = (string)$this->type;
        if (in_array($type, ['checkbox', 'transfer', 'textarray'], true)) {
            return true;
        }
        // Fixed multi-value types (user/role/column/article transfer boxes, data-tree multi-select, etc.)
        if (FieldType::isMultipleByType($type)) {
            return true;
        }
        return (bool)$this->option('multiple', false);
    }
}

