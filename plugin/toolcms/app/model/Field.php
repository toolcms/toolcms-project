<?php

namespace plugin\toolcms\app\model;

use plugin\toolcms\app\admin\service\FieldType;
use support\Model;

/**
 * 字段定义
 *
 * @property int $id
 * @property string $object 作用对象：global/category/article/tag/comment/user
 * @property string $name 字段标识
 * @property string $label 字段名称
 * @property string $type 字段类型
 * @property string|null $options 配置项 JSON
 * @property string|null $default_value 默认值
 * @property string|null $tip 填写提示
 * @property int $required 是否必填
 * @property int $sort 排序
 * @property int $status 1 启用 0 停用
 * @property int $frontend 前台用户中心：0 不显示 1 只读 2 可编辑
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
     * 是否是“原生表字段”的显示信息记录
     *
     * 原生表字段不新增物理列，只把名称/分组/排序等展示信息寄存在 toolcms_fields 中，
     * 通过 options.table_column 标记，避免出现在自定义字段表单里重复渲染。
     *
     * @return bool
     */
    public function isTableColumn(): bool
    {
        return (bool)$this->option('table_column', false);
    }

    /**
     * 前台用户中心是否展示
     * @return bool
     */
    public function showInFrontend(): bool
    {
        return (int)$this->frontend > 0;
    }

    /**
     * 前台用户中心是否允许用户自行编辑
     * @return bool
     */
    public function editableInFrontend(): bool
    {
        return (int)$this->frontend >= 2;
    }

    /**
     * 解析配置项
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
     * 读取单个配置项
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
     * 选项列表（单选框/多选框/列表框/穿梭框）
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
     * 是否多值字段（多选类）
     * @return bool
     */
    public function isMultiple(): bool
    {
        $type = (string)$this->type;
        if (in_array($type, ['checkbox', 'transfer', 'textarray'], true)) {
            return true;
        }
        // 固定多值类型（用户/角色/栏目/文章穿梭框/数据树形多选等）
        if (FieldType::isMultipleByType($type)) {
            return true;
        }
        return (bool)$this->option('multiple', false);
    }
}

