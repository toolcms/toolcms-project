<?php

namespace plugin\toolcms\app\admin\service;

use plugin\toolcms\app\model\Article;
use plugin\toolcms\app\model\Field;
use plugin\toolcms\app\model\FieldValue;
use plugin\toolcms\app\service\Hook;
use plugin\toolcms\app\service\PinyinHelper;
use support\Db;

/**
 * 字段：读取、渲染表单、保存取值
 *
 * 约定：
 * - 表单控件统一使用 f_{字段标识} 作为 name
 * - 多值字段（多选/多图/多文件/多项文本）以 JSON 数组存进 toolcms_field_values.value
 * - 渲染出的控件由 renderScript() 的统一脚本初始化，页面提交前需调用 window.ToolcmsFields.sync()
 */
class FieldService
{
    /**
     * 某对象的启用字段
     * @param string $object
     * @return Field[]
     */
    public static function fields(string $object): array
    {
        if ($object === '') {
            return [];
        }
        return array_values(array_filter(Field::where('object', $object)
            ->where('status', 1)
            ->orderBy('sort')
            ->orderBy('id')
            ->get()
            ->all(), function (Field $field) {
                return !$field->isTableColumn() || $field->option('model_column', false);
            }));
    }

    /**
     * 某对象的全部字段（含停用）
     * @param string $object
     * @return Field[]
     */
    public static function allFields(string $object): array
    {
        return array_values(array_filter(Field::where('object', $object)
            ->orderBy('sort')
            ->orderBy('id')
            ->get()
            ->all(), function (Field $field) {
                return !$field->isTableColumn() || $field->option('model_column', false);
            }));
    }

    /**
     * 某对象启用中的全部字段（含原生表字段的显示记录）
     *
     * 表单只渲染自定义字段，但唯一校验、默认值填充和列表展示
     * 需要把 title、slug、views 这类原生表字段也算进来。
     *
     * @param string $object
     * @return Field[]
     */
    public static function activeFields(string $object): array
    {
        if ($object === '') {
            return [];
        }
        return Field::where('object', $object)
            ->where('status', 1)
            ->orderBy('sort')
            ->orderBy('id')
            ->get()
            ->all();
    }

    /**
     * 在后台列表中展示的字段
     *
     * @param string $object
     * @return Field[]
     */
    public static function listFields(string $object): array
    {
        if ($object === '' || $object === 'global') {
            return [];
        }
        return array_values(array_filter(static::activeFields($object), function (Field $field) {
            return (bool)$field->option('list', false);
        }));
    }

    /**
     * 列表字段的精简信息，传给列表页拼表头
     *
     * @param string $object
     * @return array<int, array>
     */
    public static function listFieldsMeta(string $object): array
    {
        $fixed = static::fixedListFields($object);
        $rows = [];
        foreach (static::listFields($object) as $field) {
            $rows[] = [
                'name' => (string)$field->name,
                'label' => (string)$field->label !== '' ? (string)$field->label : (string)$field->name,
                'type' => (string)$field->type,
                'fixed' => $field->isTableColumn() && in_array((string)$field->name, $fixed, true),
            ];
        }
        return $rows;
    }

    /**
     * 各对象后台列表里原本就固定展示的原生字段
     *
     * 这些字段即使还没有 toolcms_fields 影子记录，也应默认视为“列表显示”；
     * 自定义字段或不在列表里的原生字段默认为隐藏。
     *
     * @param string $object
     * @return array<int, string>
     */
    public static function fixedListFields(string $object): array
    {
        if (ModelService::isContentObject($object)) {
            return ['id', 'title', 'category_id', 'tags', 'user_id', 'is_top', 'is_recommend', 'status', 'views', 'created_at'];
        }
        if (ModelService::isCategoryObject($object)) {
            return ['id', 'name', 'slug', 'sort', 'status', 'created_at'];
        }
        $map = [
            'tag' => ['id', 'name', 'slug', 'count', 'sort', 'status', 'created_at'],
            'comment' => ['id', 'user_id', 'article_id', 'content', 'created_at', 'status'],
            'page' => ['id', 'title', 'slug', 'type', 'sort', 'status', 'updated_at'],
            'user' => ['id', 'username', 'nickname', 'email', 'mobile', 'status', 'last_time', 'created_at'],
        ];
        return $map[$object] ?? [];
    }

    /**
     * 原生字段在新增/编辑表单里的显示状态
     *
     * 没有保存过字段配置的原生字段默认展示；字段被禁用或标记 hidden 后才隐藏。
     *
     * @param string $object
     * @return array<string, int>
     */
    public static function nativeFormStatus(string $object): array
    {
        $status = [];
        $metas = [];
        try {
            $metas = Field::where('object', $object)->get()->keyBy('name')->all();
        } catch (\Throwable $e) {
            $metas = [];
        }
        foreach (static::tableColumns($object) as $column) {
            $name = (string)$column['name'];
            $meta = $metas[$name] ?? null;
            if ($meta && ($meta->isTableColumn())) {
                $status[$name] = ((int)$meta->status === 1 && !(bool)$meta->option('hidden', false)) ? 1 : 0;
                continue;
            }
            $status[$name] = 1;
        }
        return $status;
    }

    /**
     * 原生字段在新增/编辑表单里的必填状态
     *
     * 有字段配置时以「必填」开关为准，没有配置时按数据库列是否可为空判断。
     *
     * @param string $object
     * @return array<string, int>
     */
    public static function nativeFormRequired(string $object): array
    {
        $required = [];
        $metas = [];
        try {
            $metas = Field::where('object', $object)->get()->keyBy('name')->all();
        } catch (\Throwable $e) {
            $metas = [];
        }
        foreach (static::tableColumns($object) as $column) {
            $name = (string)$column['name'];
            $meta = $metas[$name] ?? null;
            $isMeta = $meta && $meta->isTableColumn();
            $type = $isMeta ? (string)$meta->type : (string)($column['type'] ?? '');
            if ($type === 'switch') {
                $required[$name] = 0;
                continue;
            }
            if ($isMeta && ((int)$meta->status !== 1 || (bool)$meta->option('hidden', false))) {
                $required[$name] = 0;
                continue;
            }
            $required[$name] = $isMeta ? (int)$meta->required : (int)($column['required'] ?? 0);
        }
        return $required;
    }

    /**
     * 新增/编辑表单里各字段的排序映射
     *
     * 键名和表单控件名一致：原生字段用列名，自定义字段用 f_ 前缀。
     *
     * @param string $object
     * @return array<string, int>
     */
    public static function formSortMap(string $object): array
    {
        $map = [];
        $metas = [];
        try {
            $metas = Field::where('object', $object)->get()->keyBy('name')->all();
        } catch (\Throwable $e) {
            $metas = [];
        }
        foreach (static::tableColumns($object) as $column) {
            $name = (string)$column['name'];
            $meta = $metas[$name] ?? null;
            $map[$name] = $meta && $meta->isTableColumn() ? (int)$meta->sort : (int)$column['sort'];
        }
        foreach (static::fields($object) as $field) {
            $map['f_' . $field->name] = (int)$field->sort;
        }
        return $map;
    }

    /**
     * 原生字段的列表显示状态
     *
     * 有影子记录时以 options.list 为准；没有影子记录时按固定表头默认值判断。
     *
     * @param string $object
     * @return array<string, int>
     */
    public static function nativeListStatus(string $object): array
    {
        $fixed = static::fixedListFields($object);
        $status = [];
        $metas = [];
        try {
            $metas = Field::where('object', $object)->get()->keyBy('name')->all();
        } catch (\Throwable $e) {
            $metas = [];
        }

        foreach (static::tableColumns($object) as $column) {
            $name = (string)$column['name'];
            $meta = $metas[$name] ?? null;
            if ($meta && $meta->isTableColumn()) {
                if ((int)$meta->status === 0 || (bool)$meta->option('hidden', false)) {
                    $status[$name] = 0;
                    continue;
                }
                $status[$name] = (int)$meta->option('list', in_array($name, $fixed, true));
                continue;
            }
            $status[$name] = in_array($name, $fixed, true) ? 1 : 0;
        }
        return $status;
    }

    /**
     * 给列表数据附带“列表显示”字段的值
     *
     * 原生表字段直接取行数据；自定义字段从 toolcms_field_values 批量读取。
     *
     * @param string $object
     * @param array $rows
     * @return array
     */
    public static function attachListValues(string $object, array $rows): array
    {
        $fields = static::listFields($object);
        if (!$fields || !$rows) {
            return $rows;
        }

        $customFields = [];
        foreach ($fields as $field) {
            if (!$field->isTableColumn()) {
                $customFields[(int)$field->id] = $field;
            }
        }

        $ids = [];
        foreach ($rows as $row) {
            $id = is_object($row) ? (int)($row->id ?? 0) : (int)($row['id'] ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        $ids = array_values(array_unique($ids));

        $rawValues = [];
        if ($customFields && $ids) {
            $values = FieldValue::where('object', $object)
                ->whereIn('field_id', array_keys($customFields))
                ->whereIn('object_id', $ids)
                ->get();
            foreach ($values as $value) {
                $rawValues[(int)$value->object_id][(int)$value->field_id] = (string)$value->value;
            }
        }

        foreach ($rows as &$row) {
            $id = is_object($row) ? (int)($row->id ?? 0) : (int)($row['id'] ?? 0);
            foreach ($fields as $field) {
                $key = 'field_' . $field->name;
                if ($field->isTableColumn()) {
                    $value = is_object($row) ? ($row->{$field->name} ?? '') : ($row[$field->name] ?? '');
                    $display = static::formatListValue($field, $value);
                } else {
                    $raw = $rawValues[$id][(int)$field->id] ?? null;
                    $display = static::formatListValue($field, static::decode($field, $raw));
                }
                if (is_object($row)) {
                    $row->$key = $display;
                } else {
                    $row[$key] = $display;
                }
            }
        }
        unset($row);
        return $rows;
    }

    /**
     * 列表里的字段值转成一行短文本
     */
    protected static function formatListValue(Field $field, $value): string
    {
        if ((string)$field->type === 'password') {
            return '••••••';
        }
        if (is_array($value)) {
            $items = [];
            foreach ($value as $item) {
                if (is_array($item)) {
                    $item = json_encode($item, JSON_UNESCAPED_UNICODE);
                }
                $item = trim((string)$item);
                if ($item !== '') {
                    $items[] = $item;
                }
            }
            $value = implode('、', $items);
        }
        $value = strip_tags((string)$value);
        $value = preg_replace('/[\x{3000}\s]+/u', ' ', $value);
        $value = trim((string)$value);
        if ($value === '') {
            return '—';
        }
        if (mb_strlen($value) > 80) {
            $value = mb_substr($value, 0, 80) . '…';
        }
        return $value;
    }

    /**
     * 唯一字段校验
     *
     * 原生表字段直接查真实表；自定义字段查 toolcms_field_values。
     *
     * @param string $object
     * @param array $post
     * @param int $objectId 编辑时排除当前记录
     * @return string|null
     */
    public static function validateUnique(string $object, array $post, int $objectId = 0): ?string
    {
        foreach (static::activeFields($object) as $field) {
            if (!(bool)$field->option('unique', false)) {
                continue;
            }

            $isModelColumn = static::isModelColumn($field);
            $key = $field->isTableColumn() && !$isModelColumn ? (string)$field->name : 'f_' . $field->name;
            $raw = $post[$key] ?? '';
            $value = $field->isTableColumn() && !$isModelColumn ? trim((string)$raw) : static::normalize($field, $raw);
            if (trim((string)$value) === '') {
                continue;
            }

            if ($field->isTableColumn()) {
                $table = static::objectTable($object);
                if ($table === '') {
                    continue;
                }
                $query = Db::connection('mysql')->table($table)->where($field->name, $value);
                if ($objectId > 0) {
                    $query->where('id', '<>', $objectId);
                }
                if ($query->exists()) {
                    return '「' . $field->label . '」已存在相同的值，请更换';
                }
                continue;
            }

            $query = FieldValue::where('field_id', (int)$field->id)
                ->where('object', $object)
                ->where('value', $value);
            if ($objectId > 0) {
                $query->where('object_id', '<>', $objectId);
            }
            if ($query->exists()) {
                return '「' . $field->label . '」已存在相同的值，请更换';
            }
        }
        return null;
    }

    /**
     * 新增记录时，把空字段按默认值 / 填充规则补上
     *
     * 规则示例：
     * - {content:50}      截取内容前 50 个字符
     * - {random:20}       随机 20 个字母数字
     * - {number:100-500}  100 到 500 之间的随机整数
     * - {views:100-500}   浏览量随机值（number 的别名）
     * - {pinyin:title}    标题拼音别名
     * - {excerpt:200}     内容整理成一行并截取 200 个汉字等值的长度
     *
     * 不含规则花括号时按普通默认值处理。
     *
     * @param string $object
     * @param array $post
     * @param int $objectId
     * @return array
     */
    public static function applyDefaults(string $object, array $post, int $objectId = 0): array
    {
        foreach (static::activeFields($object) as $field) {
            $isModelColumn = static::isModelColumn($field);
            $key = $field->isTableColumn() && !$isModelColumn ? (string)$field->name : 'f_' . $field->name;
            if (!array_key_exists($key, $post)) {
                $post[$key] = '';
            }
            if (!static::isEmptyValue($post[$key] ?? '')) {
                continue;
            }
            $default = trim((string)($field->default_value ?? ''));
            if ($default === '') {
                continue;
            }
            $value = static::evaluateDefault($default, $post, $objectId);
            if ($value !== '') {
                $post[$key] = $value;
            }
        }
        return $post;
    }

    /**
     * 判断一个值是否为空：空字符串、空数组、空 JSON 数组
     */
    protected static function isEmptyValue($value): bool
    {
        if (is_array($value)) {
            foreach ($value as $item) {
                if (trim((string)$item) !== '') {
                    return false;
                }
            }
            return true;
        }
        $value = trim((string)$value);
        return $value === '' || $value === '[]' || $value === 'null';
    }

    /**
     * 默认值里是否包含动态填充规则
     *
     * @param string|null $default
     * @return bool
     */
    public static function hasDefaultRule(?string $default): bool
    {
        return (bool)preg_match('/\{[a-zA-Z_][a-zA-Z0-9_]*(?::[^}]*)?\}/', (string)$default);
    }

    /**
     * 执行默认值里的填充规则
     *
     * @param string $default
     * @param array $post
     * @param int $objectId
     * @return string
     */
    protected static function evaluateDefault(string $default, array $post, int $objectId = 0): string
    {
        if (!static::hasDefaultRule($default)) {
            return $default;
        }

        return (string)preg_replace_callback('/\{([a-zA-Z_][a-zA-Z0-9_]*)(?::([^}]*))?\}/u', function ($match) use ($post, $objectId) {
            $name = strtolower((string)$match[1]);
            $arg = trim((string)($match[2] ?? ''));
            $title = (string)($post['title'] ?? $post['name'] ?? '');
            $content = (string)($post['content'] ?? '');
            $summary = (string)($post['summary'] ?? '');

            switch ($name) {
                case 'title':
                    return $title;
                case 'name':
                    return (string)($post['name'] ?? $title);
                case 'content':
                    $limit = $arg !== '' ? max(1, (int)$arg) : 50;
                    return mb_substr(static::plainText($content), 0, $limit);
                case 'summary':
                    return $summary;
                case 'excerpt':
                    $limit = $arg !== '' ? max(1, (int)$arg) : 200;
                    return static::excerpt($content !== '' ? $content : $summary, $limit);
                case 'random':
                    $length = $arg !== '' ? max(1, min(64, (int)$arg)) : 20;
                    return static::randomString($length);
                case 'number':
                case 'views':
                    if (preg_match('/^\s*(\d+)\s*-\s*(\d+)\s*$/', $arg, $range)) {
                        $min = (int)$range[1];
                        $max = (int)$range[2];
                        if ($min > $max) {
                            [$min, $max] = [$max, $min];
                        }
                        return (string)random_int($min, $max);
                    }
                    if ($name === 'views') {
                        return (string)($post['views'] ?? '');
                    }
                    return (string)random_int(0, 100);
                case 'pinyin':
                case 'alias':
                    $source = $arg !== '' ? (string)($post[$arg] ?? '') : $title;
                    return PinyinHelper::slug($source !== '' ? $source : $title);
                case 'slug':
                    $value = (string)($post['slug'] ?? '');
                    return $value !== '' ? $value : PinyinHelper::slug($title);
                case 'id':
                    return $objectId > 0 ? (string)$objectId : '';
                case 'date':
                    return date('Y-m-d');
                case 'datetime':
                    return date('Y-m-d H:i:s');
                default:
                    return (string)$match[0];
            }
        }, $default);
    }

    /**
     * 随机字母数字串
     */
    protected static function randomString(int $length): string
    {
        $chars = 'abcdefghijklmnopqrstuvwxyz0123456789';
        $max = strlen($chars) - 1;
        $result = '';
        for ($i = 0; $i < $length; $i++) {
            $result .= $chars[random_int(0, $max)];
        }
        return $result;
    }

    /**
     * HTML / Markdown 文本转单行纯文本，并去掉英文标点
     */
    public static function plainText(string $text): string
    {
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[\x{3000}\s]+/u', ' ', $text);
        // 英文标点：保留汉字、字母、数字与中文标点
        $text = preg_replace('/[!"#$%&\'()*+,.\/:;<=>?@\[\\\\\]^_`{|}~-]+/u', '', (string)$text);
        $text = trim((string)$text);
        return preg_replace('/ {2,}/u', ' ', $text);
    }

    /**
     * 摘要截取：中文按 1 个宽度，英文/数字按 0.5 个宽度
     *
     * 200 个汉字约等于 400 个英文字符。
     */
    public static function excerpt(string $text, int $limit = 200): string
    {
        $text = static::plainText($text);
        if ($text === '') {
            return '';
        }
        $limit = max(1, $limit);
        $width = 0.0;
        $result = '';
        foreach (mb_str_split($text) as $char) {
            $isCjk = preg_match('/[\x{3400}-\x{4DBF}\x{4E00}-\x{9FFF}\x{F900}-\x{FAFF}]/u', $char);
            $charWidth = $isCjk ? 1.0 : 0.5;
            if ($width + $charWidth > $limit) {
                break;
            }
            $result .= $char;
            $width += $charWidth;
        }
        return trim($result);
    }

    /**
     * 前台用户中心允许用户自行编辑的字段类型，其余类型在前台只读展示
     * @return array
     */
    public static function frontendEditableTypes(): array
    {
        return ['text', 'textarea', 'number', 'color', 'datetime', 'switch', 'slider', 'radio', 'checkbox', 'select'];
    }

    /**
     * 前台用户中心要展示的启用字段（frontend > 0）
     * @param string $object
     * @return Field[]
     */
    public static function frontendFields(string $object): array
    {
        return array_values(array_filter(static::fields($object), function (Field $field) {
            return (int)$field->frontend > 0;
        }));
    }

    /**
     * 该字段是否允许前台用户编辑：frontend >= 2 且类型在前台支持范围内
     * @param Field $field
     * @return bool
     */
    public static function frontendEditable(Field $field): bool
    {
        return (int)$field->frontend >= 2
            && in_array((string)$field->type, static::frontendEditableTypes(), true);
    }

    /**
     * 读取某对象的全部字段值，按字段标识索引
     * @param string $object
     * @param int $objectId
     * @return array
     */
    public static function values(string $object, int $objectId): array
    {
        $fields = static::fields($object);
        if (!$fields) {
            return [];
        }
        if (static::isModelObject($object)) {
            $table = static::objectTable($object);
            $row = $objectId > 0 && $table !== ''
                ? Db::connection('mysql')->table($table)->where('id', $objectId)->first()
                : null;
            $result = [];
            foreach ($fields as $field) {
                $raw = $row ? ($row->{$field->name} ?? null) : null;
                $result[$field->name] = static::decode($field, $raw === null ? null : (string) $raw);
            }
            return $result;
        }
        $rows = FieldValue::where('object', $object)->where('object_id', $objectId)->get();
        $raw = [];
        foreach ($rows as $row) {
            $raw[(int)$row->field_id] = (string)$row->value;
        }
        $result = [];
        foreach ($fields as $field) {
            $result[$field->name] = static::decode($field, $raw[(int)$field->id] ?? null);
        }
        return $result;
    }

    /**
     * 读取单个字段值
     * @param string $object
     * @param int $objectId
     * @param string $name
     * @param mixed $default
     * @return mixed
     */
    public static function value(string $object, int $objectId, string $name, $default = null)
    {
        $field = Field::where('object', $object)->where('name', $name)->first();
        if (!$field) {
            return $default;
        }
        if (static::isModelObject($object)) {
            $table = static::objectTable($object);
            if ($table !== '' && $objectId > 0) {
                $row = Db::connection('mysql')->table($table)->where('id', $objectId)->first();
                if ($row) {
                    return static::decode($field, isset($row->{$name}) ? (string) $row->{$name} : null);
                }
            }
            return static::decode($field, null);
        }
        $row = FieldValue::where('field_id', $field->id)->where('object_id', $objectId)->first();
        return static::decode($field, $row ? (string)$row->value : null);
    }

    /**
     * 原始字符串转成展示值
     * @param Field $field
     * @param string|null $raw
     * @return mixed
     */
    public static function decode(Field $field, ?string $raw)
    {
        if ($raw === null || $raw === '') {
            $default = (string)($field->default_value ?? '');
            if ($default === '') {
                return $field->isMultiple() ? [] : '';
            }
            // 动态填充规则在表单里保持空白，保存时才计算，避免把规则文本当成值
            if (static::hasDefaultRule($default)) {
                return $field->isMultiple() ? [] : '';
            }
            $raw = $default;
        }
        if ($field->isMultiple()) {
            $data = json_decode($raw, true);
            if (is_array($data)) {
                $items = array_values($data);
                if ($field->type === 'textarray') {
                    $items = static::collapseRepeatedTextArray($items);
                }
                return $items;
            }
            return [$raw];
        }
        $data = json_decode($raw, true);
        if (is_array($data)) {
            return $data ? (string)reset($data) : '';
        }
        return (string)$raw;
    }

    /**
     * 多项文本框曾因表单重复收集出现 A,B,C,A,B,C 的重复数据；
     * 这里只处理“完整重复一半”的数组，避免正常重复值被误删。
     */
    protected static function collapseRepeatedTextArray(array $items): array
    {
        $count = count($items);
        while ($count >= 2 && $count % 2 === 0) {
            $half = (int)($count / 2);
            if (array_slice($items, 0, $half) !== array_slice($items, $half)) {
                break;
            }
            $items = array_slice($items, 0, $half);
            $count = $half;
        }
        return array_values($items);
    }

    /**
     * 表单提交值规整为存储字符串
     * @param Field $field
     * @param mixed $raw
     * @return string
     */
    public static function normalize(Field $field, $raw): string
    {
        if ($field->type === 'switch') {
            if (is_array($raw)) {
                $raw = end($raw);
            }
            return in_array($raw, ['1', 1, true, 'true', 'on', 'yes'], true) ? '1' : '0';
        }
        if ($field->isMultiple()) {
            if (!is_array($raw)) {
                $raw = trim((string)$raw);
                if ($raw === '') {
                    return '';
                }
                $decoded = json_decode($raw, true);
                $raw = is_array($decoded) ? $decoded : [$raw];
            }
            $clean = [];
            foreach ($raw as $item) {
                if (is_array($item)) {
                    $item = json_encode($item, JSON_UNESCAPED_UNICODE);
                }
                $item = trim((string)$item);
                if ($item !== '') {
                    $clean[] = $item;
                }
            }
            if ($field->type === 'textarray') {
                $clean = static::collapseRepeatedTextArray($clean);
            }
            return $clean ? json_encode(array_values($clean), JSON_UNESCAPED_UNICODE) : '';
        }
        if (is_array($raw)) {
            $raw = (string)reset($raw);
        }
        return trim((string)$raw);
    }

    /**
     * 保存字段值
     * @param string $object
     * @param int $objectId
     * @param array $post
     */
    public static function save(string $object, int $objectId, array $post): void
    {
        if (static::isModelObject($object)) {
            $table = static::objectTable($object);
            if ($table === '' || $objectId <= 0) {
                return;
            }
            $payload = [];
            foreach (static::fields($object) as $field) {
                $key = 'f_' . $field->name;
                if (!array_key_exists($key, $post)) {
                    continue;
                }
                $payload[$field->name] = static::normalize($field, $post[$key]);
            }
            if ($payload) {
                Db::connection('mysql')->table($table)->where('id', $objectId)->update($payload);
            }
            return;
        }
        foreach (static::fields($object) as $field) {
            $key = 'f_' . $field->name;
            if (!array_key_exists($key, $post)) {
                continue;
            }
            $value = static::normalize($field, $post[$key]);
            FieldValue::updateOrCreate(
                ['field_id' => (int)$field->id, 'object_id' => $objectId],
                ['object' => $object, 'value' => $value, 'updated_at' => date('Y-m-d H:i:s')]
            );
        }
    }

    /**
     * 校验必填项
     *
     * 自定义字段使用 f_ 前缀提交；原生表字段直接使用列名提交。
     * 原生字段的必填开关存在 toolcms_fields 影子记录里，没有记录时按数据库列本身是否可为空判断。
     *
     * @param string $object
     * @param array $post
     * @param bool $allowMissing 提交中未出现的字段是否跳过校验（接口部分更新时使用）
     * @return string|null 错误消息
     */
    public static function validate(string $object, array $post, bool $allowMissing = true): ?string
    {
        foreach (static::fields($object) as $field) {
            if (!$field->required) {
                continue;
            }
            $key = 'f_' . $field->name;
            $value = $post[$key] ?? '';
            if (is_array($value)) {
                $value = implode('', $value);
            }
            if (trim((string)$value) === '' && $field->type !== 'switch') {
                return '「' . $field->label . '」不能为空';
            }
        }

        if ($object === 'global' || $object === '') {
            return null;
        }

        $metas = [];
        if ($object !== '') {
            try {
                $metas = Field::where('object', $object)->get()->keyBy('name')->all();
            } catch (\Throwable $e) {
                $metas = [];
            }
        }

        foreach (static::tableColumns($object) as $column) {
            $name = (string)($column['name'] ?? '');
            if ($name === '') {
                continue;
            }
            if ($allowMissing && !array_key_exists($name, $post)) {
                continue;
            }
            $meta = $metas[$name] ?? null;
            $isMeta = $meta && $meta->isTableColumn();
            if ($meta && static::isModelColumn($meta)) {
                // 模型自定义字段走 f_ 前缀，已在上面的自定义字段循环中校验。
                continue;
            }
            $status = $isMeta ? ((int)$meta->status === 1 && !(bool)$meta->option('hidden', false) ? 1 : 0) : 1;
            if (!$status) {
                continue;
            }
            $required = $isMeta ? (int)$meta->required : (int)($column['required'] ?? 0);
            if (!$required) {
                continue;
            }
            $type = $isMeta ? (string)$meta->type : (string)($column['type'] ?? '');
            if ($type === 'switch') {
                continue;
            }
            $value = $post[$name] ?? '';
            if (is_array($value)) {
                $value = implode('', $value);
            }
            if (trim((string)$value) === '') {
                $label = $isMeta && (string)$meta->label !== '' ? (string)$meta->label : (string)($column['label'] ?? $name);
                return '「' . $label . '」不能为空';
            }
        }

        return null;
    }

    /**
     * 删除对象时清理字段值
     * @param string $object
     * @param int $objectId
     */
    public static function purge(string $object, int $objectId): void
    {
        if (static::isModelObject($object)) {
            return;
        }
        FieldValue::where('object', $object)->where('object_id', $objectId)->delete();
    }

    /**
     * 字段分组名称
     */
    public static function groupName(Field $field): string
    {
        $group = trim((string)$field->option('group', ''));
        return $group !== '' ? $group : '默认组';
    }

    /**
     * 某对象已使用过的字段分组名称，默认组排在最前
     *
     * @param string $object
     * @return string[]
     */
    public static function groupNames(string $object): array
    {
        $names = ['默认组'];
        foreach (static::allFields($object) as $field) {
            $name = static::groupName($field);
            if (!in_array($name, $names, true)) {
                $names[] = $name;
            }
        }
        return $names;
    }

    /**
     * 按分组读取字段，默认组排在最前
     *
     * @param string $object
     * @return array<string, Field[]>
     */
    public static function groupedFields(string $object): array
    {
        $groups = [];
        foreach (static::fields($object) as $field) {
            $group = static::groupName($field);
            $groups[$group][] = $field;
        }
        if (isset($groups['默认组'])) {
            $default = $groups['默认组'];
            unset($groups['默认组']);
            $groups = ['默认组' => $default] + $groups;
        }
        return $groups;
    }

    /**
     * 按分组生成表单，返回 [组名 => HTML]
     *
     * @param string $object
     * @param int $objectId
     * @param array|null $values
     * @return array<string, string>
     */
    public static function renderGroupedForm(string $object, int $objectId, ?array $values = null): array
    {
        $groups = static::groupedFields($object);
        if (!$groups) {
            return [];
        }
        $values = $values ?? static::values($object, $objectId);
        $result = [];
        foreach ($groups as $group => $fields) {
            $html = '';
            foreach ($fields as $field) {
                $html .= static::renderItem($field, $values[$field->name] ?? null);
            }
            $result[$group] = $html;
        }
        return $result;
    }

    /**
     * 对象对应的数据表
     */
    public static function objectTable(string $object): string
    {
        return ModelService::objectTable($object);
    }

    public static function isModelObject(string $object): bool
    {
        return ModelService::isContentObject($object) || ModelService::isCategoryObject($object);
    }

    public static function isModelColumn(Field $field): bool
    {
        return $field->isTableColumn() && (bool) $field->option('model_column', false);
    }

    public static function coreColumns(string $object): array
    {
        if (ModelService::isContentObject($object)) {
            return [
                'id', 'title', 'slug', 'content', 'summary', 'thumb', 'category_id', 'tags',
                'views', 'likes', 'is_top', 'is_recommend', 'status', 'sort', 'seo_title',
                'seo_keywords', 'seo_description', 'theme', 'domain', 'created_at', 'updated_at',
                'user_id', 'type',
            ];
        }
        if (ModelService::isCategoryObject($object)) {
            return [
                'id', 'name', 'slug', 'parent_id', 'description', 'thumb', 'sort', 'status',
                'seo_title', 'seo_keywords', 'seo_description', 'theme', 'domain', 'created_at', 'updated_at',
            ];
        }
        return [];
    }

    /**
     * 给模型内容/分类表增加真实字段列。
     */
    public static function addModelColumn(string $object, string $name, string $type, string $default = '', string $label = '', array $options = []): void
    {
        if (!static::isModelObject($object)) {
            throw new \RuntimeException('当前对象不是模型内容或模型分类');
        }
        $table = static::objectTable($object);
        if ($table === '') {
            throw new \RuntimeException('对象数据表不存在');
        }
        if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,63}$/', $name)) {
            throw new \RuntimeException('字段标识只能使用字母、数字、下划线，且必须以字母开头');
        }
        if (in_array($name, static::coreColumns($object), true)) {
            throw new \RuntimeException('字段标识与系统字段重名：' . $name);
        }
        foreach (static::tableColumns($object) as $column) {
            if ((string) $column['name'] === $name) {
                throw new \RuntimeException('数据库中已存在同名字段：' . $name);
            }
        }

        $sqlType = static::columnSqlType($type);
        $defaultSql = '';
        if ($type === 'switch') {
            $defaultSql = ' DEFAULT ' . (in_array($default, ['1', 1, 'true', 'on'], true) ? '1' : '0');
        } elseif ($default !== '' && !static::hasDefaultRule($default)) {
            $defaultSql = ' DEFAULT ' . Db::connection('mysql')->getPdo()->quote($default);
        }
        $comment = str_replace("'", "''", $label !== '' ? $label : $name);
        $sql = "ALTER TABLE `{$table}` ADD COLUMN `{$name}` {$sqlType} NULL{$defaultSql} COMMENT '{$comment}'";
        if ($type === 'switch') {
            $sql = "ALTER TABLE `{$table}` ADD COLUMN `{$name}` tinyint(1) NOT NULL DEFAULT 0 COMMENT '{$comment}'";
        }
        Db::connection('mysql')->statement($sql);

        if ((bool) ($options['unique'] ?? false)) {
            $index = 'uk_' . $name;
            if (strlen($index) > 64) {
                $index = 'uk_' . substr(md5($name), 0, 12);
            }
            try {
                Db::connection('mysql')->statement("ALTER TABLE `{$table}` ADD UNIQUE INDEX `{$index}` (`{$name}`)");
            } catch (\Throwable $e) {
            }
        }
    }

    public static function dropModelColumn(string $object, string $name): void
    {
        if (!static::isModelObject($object)) {
            throw new \RuntimeException('当前对象不是模型内容或模型分类');
        }
        if (in_array($name, static::coreColumns($object), true)) {
            throw new \RuntimeException('系统字段不能删除：' . $name);
        }
        $table = static::objectTable($object);
        if ($table === '' || !preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,63}$/', $name)) {
            throw new \RuntimeException('字段标识不正确');
        }
        Db::connection('mysql')->statement("ALTER TABLE `{$table}` DROP COLUMN `{$name}`");
    }

    protected static function columnSqlType(string $type): string
    {
        return match ($type) {
            'textarea' => 'text',
            'editor', 'textarray', 'checkbox', 'transfer', 'image', 'file', 'album', 'video' => 'longtext',
            'number', 'slider', 'rate' => 'decimal(12,2)',
            'datetime' => 'datetime',
            'switch' => 'tinyint(1) NOT NULL DEFAULT 0',
            default => 'varchar(255)',
        };
    }

    /**
     * 对象数据表的原生字段，用于字段管理页展示与复制
     *
     * @return array<int, array>
     */
    public static function tableColumns(string $object): array
    {
        $table = static::objectTable($object);
        if ($table === '') {
            return [];
        }
        $columns = [];
        $index = 0;
        try {
            $rows = Db::connection('mysql')->select("SHOW FULL COLUMNS FROM `{$table}`");
        } catch (\Throwable $e) {
            return [];
        }
        foreach ($rows as $row) {
            $data = (array)$row;
            $name = (string)($data['Field'] ?? '');
            if ($name === '') {
                continue;
            }
            $type = static::mapColumnType((string)($data['Type'] ?? ''));
            $columns[] = [
                'id' => 'table:' . $name,
                'name' => $name,
                'label' => trim((string)($data['Comment'] ?? '')) ?: $name,
                'type' => $type,
                'type_label' => '表字段 · ' . (string)($data['Type'] ?? ''),
                'options' => '',
                'required' => (($data['Null'] ?? '') === 'NO' && ($data['Default'] ?? null) === null
                    && !str_contains((string)($data['Extra'] ?? ''), 'auto_increment')) ? 1 : 0,
                'sort' => 1000 + $index,
                'status' => 1,
                'frontend' => 0,
                'group' => '默认组',
                'source' => 'table',
                'is_table' => 1,
            ];
            $index++;
        }
        return $columns;
    }

    /**
     * MySQL 字段类型转 TOOLCMS 字段类型
     */
    protected static function mapColumnType(string $type): string
    {
        $type = strtolower($type);
        if ($type === 'tinyint(1)') {
            return 'switch';
        }
        if (str_contains($type, 'int') || str_contains($type, 'decimal') || str_contains($type, 'numeric')
            || str_contains($type, 'float') || str_contains($type, 'double')) {
            return 'number';
        }
        if (str_contains($type, 'datetime') || str_contains($type, 'timestamp')
            || str_contains($type, 'date') || str_contains($type, 'time')) {
            return 'datetime';
        }
        if (str_contains($type, 'text') || str_contains($type, 'json')) {
            return 'textarea';
        }
        return 'text';
    }

    /**
     * 生成表单控件区域
     * @param string $object
     * @param int $objectId
     * @param array|null $values
     * @param array $options ['title' => '字段信息']
     * @return string
     */
    public static function renderForm(string $object, int $objectId, ?array $values = null, array $options = []): string
    {
        $groups = static::groupedFields($object);
        if (!$groups) {
            return '';
        }
        $values = $values ?? static::values($object, $objectId);
        $title = (string)($options['title'] ?? '字段信息');
        // 字段里可能使用编辑器插件；资源只输出一次，文章页头部已输出时会自动跳过
        $editorAssets = EditorManager::assetsHtml();

        if (count($groups) > 1) {
            $html = $editorAssets . '<div class="layui-tab layui-tab-brief toolcms-field-tabs" lay-filter="toolcms-fields-' . static::e($object) . '">'
                . '<ul class="layui-tab-title">';
            $first = true;
            foreach ($groups as $group => $fields) {
                $html .= '<li class="' . ($first ? 'layui-this' : '') . '">' . static::e($group) . '</li>';
                $first = false;
            }
            $html .= '</ul><div class="layui-tab-content">';
            $first = true;
            foreach ($groups as $group => $fields) {
                $html .= '<div class="layui-tab-item ' . ($first ? 'layui-show' : '') . '">';
                foreach ($fields as $field) {
                    $html .= static::renderItem($field, $values[$field->name] ?? null);
                }
                $html .= '</div>';
                $first = false;
            }
            $html .= '</div></div>';
            return $html;
        }

        $fields = reset($groups);
        $html = $editorAssets . '<div class="layui-form-item">'
            . '<blockquote class="layui-elem-quote" style="margin:0 15px 10px 0;padding:6px 12px;">'
            . static::e($title) . '</blockquote>'
            . '</div>';
        foreach ($fields as $field) {
            $html .= static::renderItem($field, $values[$field->name] ?? null);
        }
        return $html;
    }

    /**
     * 生成单个字段的 layui 表单项
     * @param Field $field
     * @param mixed $value
     * @return string
     */
    public static function renderItem(Field $field, $value): string
    {
        $label = static::e($field->label);
        $required = $field->required ? ' <span style="color:#ff5722;">*</span>' : '';
        $tip = trim((string)$field->tip);
        $tipHtml = $tip !== '' ? '<div class="layui-word-aux" style="margin-top:4px;">' . static::e($tip) . '</div>' : '';
        return '<div class="layui-form-item" data-toolcms-field="' . static::e($field->name) . '" data-toolcms-type="' . static::e($field->type) . '" data-toolcms-sort="' . (int)$field->sort . '">'
            . '<label class="layui-form-label">' . $label . $required . '</label>'
            . '<div class="layui-input-block">' . static::renderControl($field, $value) . $tipHtml . '</div>'
            . '</div>';
    }

    /**
     * 字段标识转换成 HTML id
     * @param string $name
     * @return string
     */
    protected static function inputId(string $name): string
    {
        return 'f_' . preg_replace('/[^a-zA-Z0-9_]/', '_', $name);
    }

    /**
     * 按类型渲染控件
     * @param Field $field
     * @param mixed $value
     * @return string
     */
    public static function renderControl(Field $field, $value): string
    {
        $type = (string)$field->type;
        $name = 'f_' . $field->name;
        $id = static::inputId($field->name);

        switch ($type) {
            case 'text':
                return '<input type="text" name="' . static::e($name) . '" id="' . $id . '" value="' . static::e($value) . '" autocomplete="off" class="layui-input">';

            case 'textarea':
                return '<textarea name="' . static::e($name) . '" id="' . $id . '" class="layui-textarea" rows="4">' . static::e($value) . '</textarea>';

            case 'password':
                return '<input type="password" name="' . static::e($name) . '" id="' . $id . '" value="' . static::e($value) . '" autocomplete="new-password" class="layui-input">';

            case 'icon':
                return '<input type="text" name="' . static::e($name) . '" id="' . $id . '" value="' . static::e($value) . '" autocomplete="off" class="layui-input" placeholder="如 layui-icon-home">'
                    . '<div class="layui-word-aux" style="margin-top:4px;">填写 Layui 图标类名，前台模板可直接放到 class 中</div>';

            case 'editor':
            case 'kindeditor':
                return EditorManager::renderField($field, (string)$value);

            case 'datetime':
                return '<input type="text" name="' . static::e($name) . '" id="' . $id . '" value="' . static::e($value) . '" readonly autocomplete="off" class="layui-input" data-toolcms="datetime">';

            case 'number':
                $min = $field->option('min', '');
                $max = $field->option('max', '');
                $step = $field->option('step', '');
                return '<input type="number" name="' . static::e($name) . '" id="' . $id . '" value="' . static::e($value) . '" autocomplete="off" class="layui-input"'
                    . ($min !== '' ? ' min="' . static::e($min) . '"' : '')
                    . ($max !== '' ? ' max="' . static::e($max) . '"' : '')
                    . ($step !== '' ? ' step="' . static::e($step) . '"' : '') . '>';

            case 'switch':
                $checked = in_array($value, ['1', 1, true], true) ? ' checked' : '';
                $hidden = in_array($value, ['1', 1, true], true) ? '1' : '0';
                return '<input type="hidden" name="' . static::e($name) . '" id="' . $id . '" value="' . $hidden . '">'
                    . '<input type="checkbox" value="1" lay-skin="switch" lay-text="是|否" lay-filter="toolcms-field-switch" data-target="' . $id . '"' . $checked . '>';

            case 'color':
                $color = (string)($value !== '' ? $value : '#1e9fff');
                return '<input type="text" name="' . static::e($name) . '" id="' . $id . '" value="' . static::e($color) . '" autocomplete="off" class="layui-input" data-toolcms="color">';

            case 'slider':
                $min = $field->option('min', 0);
                $max = $field->option('max', 100);
                $step = $field->option('step', 1);
                $current = $value === '' || $value === null ? (int)$min : $value;
                return '<input type="hidden" name="' . static::e($name) . '" id="' . $id . '" value="' . static::e($current) . '">'
                    . '<div id="' . $id . '_slider" data-toolcms="slider" data-target="' . $id . '" data-min="' . static::e($min) . '" data-max="' . static::e($max) . '" data-step="' . static::e($step) . '" data-value="' . static::e($current) . '"></div>';

            case 'rate':
                $max = (int)$field->option('max', 5);
                $max = max(1, min(10, $max));
                $current = (int)$value;
                $current = max(0, min($max, $current));
                return '<input type="hidden" name="' . static::e($name) . '" id="' . $id . '" value="' . $current . '">'
                    . '<div id="' . $id . '_rate" data-toolcms="rate" data-target="' . $id . '" data-max="' . $max . '" data-value="' . $current . '"></div>';

            case 'textarray':
                return static::renderTextArray($field, (array)$value, $id, $name);

            case 'radio':
                return static::renderRadios($field, (string)$value, $name);

            case 'checkbox':
                return static::renderChecks($field, (array)$value, $id, $name);

            case 'select':
                return static::renderSelect($field, (string)$value, $name, $id);

            case 'transfer':
                return static::renderTransfer($field, (array)$value, $id, $name, static::choiceData($field));

            case 'image':
            case 'file':
                return static::renderUpload($field, (array)$value, $id, $name);

            case 'article':
            case 'article_radio':
            case 'article_checkbox':
            case 'article_select':
            case 'article_transfer':
            case 'article_unlimit':
            case 'article_tree':
                return static::renderRelation($field, $value, $id, $name, static::articleOptions($field), 'article');

            case 'data':
            case 'data_radio':
            case 'data_checkbox':
            case 'data_select':
            case 'data_transfer':
                return static::renderRelation($field, $value, $id, $name, static::dataOptions($field), 'data');

            case 'user':
            case 'user_select':
            case 'user_checkbox':
                return static::renderRelation($field, $value, $id, $name, static::tableOptions('toolcms_users', 'username'), 'user');

            case 'role_select':
            case 'role_checkbox':
                return static::renderRelation($field, $value, $id, $name, static::tableOptions('toolcms_roles', 'name'), 'role');

            case 'channel_select':
            case 'channel_checkbox':
                return static::renderRelation($field, $value, $id, $name, static::tableOptions('toolcms_categories', 'name'), 'channel');

            case 'data_cascade':
            case 'data_linkage':
                return static::renderCascade($field, (array)$value, $id, $name);

            case 'data_tree':
            case 'data_tree_select':
                return static::renderTree($field, (array)$value, $id, $name);

            default:
                return '<input type="text" name="' . static::e($name) . '" id="' . $id . '" value="' . static::e($value) . '" class="layui-input">';
        }
    }

    /**
     * 多项文本框
     */
    protected static function renderTextArray(Field $field, array $value, string $id, string $name): string
    {
        $columns = (int)$field->option('columns', 3);
        $columns = max(1, min(6, $columns));
        $colClass = $columns === 1 ? 'layui-col-md12' : ($columns === 6 ? 'layui-col-md2' : 'layui-col-md' . (12 / $columns));
        $items = array_values($value);
        $count = max(count($items), $columns);
        $html = '<div class="layui-row layui-col-space5" data-toolcms="textarray">';
        for ($i = 0; $i < $count; $i++) {
            $html .= '<div class="' . $colClass . '"><input type="text" name="' . static::e($name) . '[]" value="' . static::e($items[$i] ?? '') . '" class="layui-input"></div>';
        }
        $html .= '</div>';
        return $html;
    }

    /**
     * 单选框
     */
    protected static function renderRadios(Field $field, string $value, string $name): string
    {
        $html = '';
        foreach ($field->choices() as $choice) {
            $checked = (string)$choice['value'] === $value ? ' checked' : '';
            $html .= '<input type="radio" name="' . static::e($name) . '" value="' . static::e($choice['value']) . '" title="' . static::e($choice['label']) . '"' . $checked . '>';
        }
        return $html !== '' ? $html : '<span class="layui-word-aux">未配置选项</span>';
    }

    /**
     * 多选框（hidden 存 JSON，勾选变化由脚本同步）
     */
    protected static function renderChecks(Field $field, array $value, string $id, string $name): string
    {
        $html = '<input type="hidden" name="' . static::e($name) . '" id="' . $id . '" value="' . static::e(json_encode(array_values($value), JSON_UNESCAPED_UNICODE)) . '">';
        $html .= '<div class="layui-form">';
        foreach ($field->choices() as $choice) {
            $checked = in_array((string)$choice['value'], $value, true) ? ' checked' : '';
            $html .= '<input type="checkbox" value="' . static::e($choice['value']) . '" title="' . static::e($choice['label']) . '" lay-skin="primary" lay-filter="toolcms-field-multi" data-target="' . $id . '"' . $checked . '>';
        }
        $html .= '</div>';
        return $html;
    }

    /**
     * 下拉列表框
     */
    protected static function renderSelect(Field $field, string $value, string $name, string $id): string
    {
        $html = '<select name="' . static::e($name) . '" id="' . $id . '"><option value="">请选择</option>';
        foreach ($field->choices() as $choice) {
            $selected = (string)$choice['value'] === $value ? ' selected' : '';
            $html .= '<option value="' . static::e($choice['value']) . '"' . $selected . '>' . static::e($choice['label']) . '</option>';
        }
        $html .= '</select>';
        return $html;
    }

    /**
     * 穿梭框
     */
    protected static function renderTransfer(Field $field, array $value, string $id, string $name, array $data): string
    {
        return '<input type="hidden" name="' . static::e($name) . '" id="' . $id . '" value="' . static::e(json_encode($value, JSON_UNESCAPED_UNICODE)) . '">'
            . '<div id="' . $id . '_transfer" data-toolcms="transfer" data-target="' . $id . '" data-data="' . static::e(json_encode($data, JSON_UNESCAPED_UNICODE)) . '" data-selected="' . static::e(json_encode($value, JSON_UNESCAPED_UNICODE)) . '"></div>';
    }

    /**
     * 图片/文件上传
     */
    protected static function renderUpload(Field $field, array $value, string $id, string $name): string
    {
        $multiple = (bool)$field->option('multiple', false) || $field->isMultiple();
        $type = $field->type === 'image' ? 'image' : 'file';
        $stored = json_encode($value, JSON_UNESCAPED_UNICODE);
        $extra = '';
        try {
            $extra = (string)Hook::filter('toolcms.admin.upload.extra', '', $field, $type, $id, $name, $multiple);
        } catch (\Throwable $e) {
            $extra = '';
        }
        $html = '<div class="layui-upload" data-toolcms="' . $type . '" data-target="' . $id . '" data-multiple="' . ($multiple ? 1 : 0) . '">'
            . '<input type="hidden" name="' . static::e($name) . '" id="' . $id . '" value="' . static::e($stored) . '">'
            . '<div class="layui-upload-list" id="' . $id . '_list">' . static::renderUploadPreview($type, $value) . '</div>'
            . '<button type="button" class="layui-btn layui-btn-sm layui-btn-normal toolcms-upload-btn"><i class="layui-icon layui-icon-upload"></i> 上传' . ($type === 'image' ? '图片' : '文件') . '</button>'
            . $extra
            . '</div>';
        return $html;
    }

    /**
     * 上传控件里的已上传列表
     */
    protected static function renderUploadPreview(string $type, array $value): string
    {
        $html = '';
        foreach ($value as $item) {
            $item = (string)$item;
            if ($item === '') {
                continue;
            }
            if ($type === 'image') {
                $html .= '<img src="' . static::e($item) . '" style="height:70px;max-width:140px;object-fit:cover;border:1px solid #e6e6e6;border-radius:4px;margin-right:6px;" class="toolcms-upload-item">';
            } else {
                $html .= '<div class="layui-word-aux toolcms-upload-item" style="margin:2px 0;">' . static::e(basename(parse_url($item, PHP_URL_PATH) ?: $item)) . '</div>';
            }
        }
        return $html;
    }

    /**
     * 文章/数据关系字段：按类型渲染 radio / checkbox / select / transfer
     */
    protected static function renderRelation(Field $field, $value, string $id, string $name, array $options, string $source): string
    {
        $type = (string)$field->type;
        $suffix = str_replace($source . '_', '', $type);
        $multiple = $field->isMultiple();

        if ($suffix === 'radio') {
            $current = is_array($value) ? (string)reset($value) : (string)$value;
            $html = '';
            foreach ($options as $option) {
                $checked = (string)$option['value'] === $current ? ' checked' : '';
                $html .= '<input type="radio" name="' . static::e($name) . '" value="' . static::e($option['value']) . '" title="' . static::e($option['label']) . '"' . $checked . '>';
            }
            return $html !== '' ? $html : '<span class="layui-word-aux">没有可选数据</span>';
        }

        if ($suffix === 'checkbox') {
            $values = is_array($value) ? array_map('strval', $value) : ($value !== '' ? [(string)$value] : []);
            $html = '<input type="hidden" name="' . static::e($name) . '" id="' . $id . '" value="' . static::e(json_encode($values, JSON_UNESCAPED_UNICODE)) . '">';
            $html .= '<div class="layui-form">';
            foreach ($options as $option) {
                $checked = in_array((string)$option['value'], $values, true) ? ' checked' : '';
                $html .= '<input type="checkbox" value="' . static::e($option['value']) . '" title="' . static::e($option['label']) . '" lay-skin="primary" lay-filter="toolcms-field-multi" data-target="' . $id . '"' . $checked . '>';
            }
            $html .= '</div>';
            return $html;
        }

        if ($suffix === 'select') {
            if ($multiple) {
                return static::renderTransfer($field, is_array($value) ? $value : [], $id, $name, $options);
            }
            $current = is_array($value) ? (string)reset($value) : (string)$value;
            $html = '<select name="' . static::e($name) . '" id="' . $id . '"><option value="">请选择</option>';
            foreach ($options as $option) {
                $selected = (string)$option['value'] === $current ? ' selected' : '';
                $html .= '<option value="' . static::e($option['value']) . '"' . $selected . '>' . static::e($option['label']) . '</option>';
            }
            $html .= '</select>';
            return $html;
        }

        // article / data：默认用穿梭框，单选时用下拉
        if ($multiple) {
            return static::renderTransfer($field, is_array($value) ? $value : [], $id, $name, $options);
        }
        $current = is_array($value) ? (string)reset($value) : (string)$value;
        $html = '<select name="' . static::e($name) . '" id="' . $id . '"><option value="">请选择</option>';
        foreach ($options as $option) {
            $selected = (string)$option['value'] === $current ? ' selected' : '';
            $html .= '<option value="' . static::e($option['value']) . '"' . $selected . '>' . static::e($option['label']) . '</option>';
        }
        $html .= '</select>';
        return $html;
    }

    /**
     * 级联选择
     */
    protected static function renderCascade(Field $field, array $value, string $id, string $name): string
    {
        $source = (array)$field->option('source', []);
        $levels = (int)$field->option('levels', 2);
        $levels = max(2, min(5, $levels));
        return '<input type="hidden" name="' . static::e($name) . '" id="' . $id . '" value="' . static::e(json_encode(array_values($value), JSON_UNESCAPED_UNICODE)) . '">'
            . '<div data-toolcms="cascade" data-target="' . $id . '"'
            . ' data-table="' . static::e((string)($source['table'] ?? '')) . '"'
            . ' data-value="' . static::e((string)($source['value'] ?? 'id')) . '"'
            . ' data-label="' . static::e((string)($source['label'] ?? 'name')) . '"'
            . ' data-parent="' . static::e((string)($source['parent'] ?? 'parent_id')) . '"'
            . ' data-levels="' . $levels . '"'
            . ' data-selected="' . static::e(json_encode(array_values($value), JSON_UNESCAPED_UNICODE)) . '"></div>';
    }

    /**
     * 树形多选
     */
    protected static function renderTree(Field $field, array $value, string $id, string $name): string
    {
        $options = static::dataOptions($field, true);
        $html = '<input type="hidden" name="' . static::e($name) . '" id="' . $id . '" value="' . static::e(json_encode(array_values($value), JSON_UNESCAPED_UNICODE)) . '">';
        $html .= '<div class="layui-form">' . static::renderTreeItems($options, $value, $id, 0) . '</div>';
        return $html;
    }

    /**
     * 递归渲染树形选项
     */
    protected static function renderTreeItems(array $nodes, array $value, string $id, int $depth): string
    {
        $html = '';
        foreach ($nodes as $node) {
            $checked = in_array((string)$node['value'], $value, true) ? ' checked' : '';
            $html .= '<div style="margin-left:' . ($depth * 20) . 'px;margin-bottom:4px;">'
                . '<input type="checkbox" value="' . static::e($node['value']) . '" title="' . static::e($node['label']) . '" lay-skin="primary" lay-filter="toolcms-field-multi" data-target="' . $id . '"' . $checked . '>'
                . '</div>';
            if (!empty($node['children'])) {
                $html .= static::renderTreeItems($node['children'], $value, $id, $depth + 1);
            }
        }
        return $html;
    }

    /**
     * 固定选项转穿梭框数据
     */
    protected static function choiceData(Field $field): array
    {
        $data = [];
        foreach ($field->choices() as $choice) {
            $data[] = ['value' => $choice['value'], 'title' => $choice['label']];
        }
        return $data;
    }

    /**
     * 固定数据表候选（用户、角色、栏目等内置类型用）
     * @param string $table
     * @param string $labelField
     * @param string $valueField
     * @return array
     */
    protected static function tableOptions(string $table, string $labelField = 'name', string $valueField = 'id'): array
    {
        try {
            $rows = Db::connection('mysql')->table($table)->limit(500)->get([$valueField, $labelField]);
        } catch (\Throwable $e) {
            return [];
        }
        $data = [];
        foreach ($rows as $row) {
            $value = (string)($row->$valueField ?? '');
            $label = (string)($row->$labelField ?? '');
            if ($value === '') {
                continue;
            }
            if ($label === '') {
                $label = $value;
            }
            $data[] = ['value' => $value, 'label' => $label, 'title' => $label];
        }
        return $data;
    }

    /**
     * 文章候选（可按分类限制）
     */
    protected static function articleOptions(Field $field): array
    {
        $categoryIds = (array)$field->option('category_ids', []);
        $query = Article::query();
        if ($categoryIds) {
            $query->whereIn('category_id', $categoryIds);
        }
        $list = $query->orderByDesc('id')->limit(500)->get(['id', 'title']);
        $data = [];
        foreach ($list as $article) {
            $data[] = ['value' => (string)$article->id, 'label' => (string)$article->title, 'title' => (string)$article->title];
        }
        return $data;
    }

    /**
     * 数据库表候选
     * @param Field $field
     * @param bool $asTree 是否按 parent 字段构建树
     * @return array
     */
    public static function dataOptions(Field $field, bool $asTree = false): array
    {
        $source = (array)$field->option('source', []);
        $table = static::safeName((string)($source['table'] ?? ''));
        if ($table === '') {
            return [];
        }
        $valueField = static::safeName((string)($source['value'] ?? 'id'));
        $labelField = static::safeName((string)($source['label'] ?? 'name'));
        $parentField = static::safeName((string)($source['parent'] ?? 'parent_id'));
        $columns = [$valueField, $labelField];
        if ($parentField !== '' && $parentField !== $valueField) {
            $columns[] = $parentField;
        }
        try {
            $rows = Db::connection('mysql')->table($table)->limit(2000)->get($columns);
        } catch (\Throwable $e) {
            return [];
        }
        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'value' => (string)($row->$valueField ?? ''),
                'label' => (string)($row->$labelField ?? ''),
                'parent' => $parentField !== '' ? (string)($row->$parentField ?? '0') : '0',
            ];
        }
        if (!$asTree) {
            $data = [];
            foreach ($items as $item) {
                $data[] = ['value' => $item['value'], 'label' => $item['label'], 'title' => $item['label']];
            }
            return $data;
        }
        return static::buildTree($items);
    }

    /**
     * 扁平列表构建树
     */
    protected static function buildTree(array $items, string $parent = '0', int $depth = 0): array
    {
        $tree = [];
        if ($depth > 10) {
            return $tree;
        }
        foreach ($items as $item) {
            if ($item['parent'] === $parent || ($parent === '0' && $item['parent'] === '')) {
                $node = ['value' => $item['value'], 'label' => $item['label'], 'title' => $item['label'], 'children' => static::buildTree($items, $item['value'], $depth + 1)];
                $tree[] = $node;
            }
        }
        return $tree;
    }

    /**
     * 表名/字段名白名单
     */
    public static function safeName(string $name): string
    {
        return preg_match('/^[a-zA-Z0-9_]+$/', $name) ? $name : '';
    }

    /**
     * 统一初始化脚本
     * @return string
     */
    public static function renderScript(string $object = ''): string
    {
        $order = [];
        if ($object !== '') {
            $order = static::formSortMap($object);
        }
        $orderJson = json_encode($order, JSON_UNESCAPED_UNICODE);
        if ($orderJson === false || $orderJson === '') {
            $orderJson = '{}';
        }
        return '<script>window.TOOLCMS_FORM_ORDER = ' . $orderJson . ';</script>' . <<<'JS'
<script>
layui.use(['form', 'jquery', 'laydate', 'colorpicker', 'slider', 'rate', 'transfer', 'upload'], function () {
    var form = layui.form;
    var $ = layui.jquery;
    var laydate = layui.laydate;
    var colorpicker = layui.colorpicker;
    var slider = layui.slider;
    var rate = layui.rate;
    var transfer = layui.transfer;
    var upload = layui.upload;

    function applyFieldOrder() {
        var order = window.TOOLCMS_FORM_ORDER || {};
        var items = document.querySelectorAll('.layui-form-item');
        for (var i = 0; i < items.length; i++) {
            var input = items[i].querySelector('input[name], select[name], textarea[name]');
            if (!input) { continue; }
            if (order[input.name] !== undefined) {
                items[i].setAttribute('data-toolcms-sort', order[input.name]);
            }
        }
        var containers = document.querySelectorAll('.main-container, .layui-tab-item');
        for (var c = 0; c < containers.length; c++) {
            var children = [];
            for (var j = 0; j < containers[c].children.length; j++) {
                var child = containers[c].children[j];
                if (child.classList && child.classList.contains('layui-form-item') && child.hasAttribute('data-toolcms-sort')) {
                    children.push(child);
                }
            }
            if (children.length < 2) { continue; }
            children.sort(function (a, b) {
                return parseInt(a.getAttribute('data-toolcms-sort') || '0', 10) - parseInt(b.getAttribute('data-toolcms-sort') || '0', 10);
            });
            for (var k = 0; k < children.length; k++) {
                containers[c].appendChild(children[k]);
            }
        }
    }

    applyFieldOrder();
    window.ToolcmsFieldOrder = applyFieldOrder;

    function syncMulti(targetId) {
        var target = document.getElementById(targetId);
        if (!target) { return; }
        var boxes = document.querySelectorAll('input[type=checkbox][data-target="' + targetId + '"]');
        var values = [];
        for (var i = 0; i < boxes.length; i++) {
            if (boxes[i].checked) { values.push(boxes[i].value); }
        }
        target.value = JSON.stringify(values);
    }

    // 日期
    var dates = document.querySelectorAll('[data-toolcms="datetime"]');
    for (var i = 0; i < dates.length; i++) {
        laydate.render({elem: dates[i], type: 'datetime'});
    }

    // 颜色
    var colors = document.querySelectorAll('[data-toolcms="color"]');
    for (var j = 0; j < colors.length; j++) {
        (function (input) {
            var id = input.id + '_color';
            var holder = document.createElement('div');
            holder.id = id;
            input.parentNode.insertBefore(holder, input);
            input.style.display = 'none';
            colorpicker.render({
                elem: '#' + id,
                color: input.value || '#1e9fff',
                format: 'hex',
                done: function (color) {
                    input.value = color;
                    input.style.display = 'none';
                }
            });
        })(colors[j]);
    }

    // 滑块
    var sliders = document.querySelectorAll('[data-toolcms="slider"]');
    for (var k = 0; k < sliders.length; k++) {
        (function (el) {
            slider.render({
                elem: '#' + el.id,
                min: parseInt(el.dataset.min || '0'),
                max: parseInt(el.dataset.max || '100'),
                step: parseInt(el.dataset.step || '1'),
                value: parseInt(el.dataset.value || '0'),
                change: function (value) {
                    var target = document.getElementById(el.dataset.target);
                    if (target) { target.value = value; }
                }
            });
        })(sliders[k]);
    }

    // 评分
    var rates = document.querySelectorAll('[data-toolcms="rate"]');
    for (var r = 0; r < rates.length; r++) {
        (function (el) {
            rate.render({
                elem: '#' + el.id,
                length: parseInt(el.dataset.max || '5'),
                value: parseInt(el.dataset.value || '0'),
                choose: function (value) {
                    var target = document.getElementById(el.dataset.target);
                    if (target) { target.value = value; }
                }
            });
        })(rates[r]);
    }

    // 穿梭框
    var transfers = document.querySelectorAll('[data-toolcms="transfer"]');
    for (var m = 0; m < transfers.length; m++) {
        (function (el) {
            var data = [];
            var selected = [];
            try { data = JSON.parse(el.dataset.data || '[]'); } catch (e) { data = []; }
            try { selected = JSON.parse(el.dataset.selected || '[]'); } catch (e) { selected = []; }
            transfer.render({
                elem: '#' + el.id,
                data: data,
                value: selected,
                title: ['可选', '已选'],
                id: el.id,
                width: 200,
                height: 220
            });
        })(transfers[m]);
    }

    // 上传
    var uploads = document.querySelectorAll('[data-toolcms="image"], [data-toolcms="file"]');
    for (var n = 0; n < uploads.length; n++) {
        (function (el) {
            var target = document.getElementById(el.dataset.target);
            var list = document.getElementById(el.dataset.target + '_list');
            var multiple = el.dataset.multiple === '1';
            var isImage = el.dataset.toolcms === 'image';
            function readValue() {
                try { return JSON.parse(target.value || '[]'); } catch (e) { return target.value ? [target.value] : []; }
            }
            function writeValue(values) {
                target.value = multiple ? JSON.stringify(values) : JSON.stringify(values.slice(0, 1));
                renderList(values);
            }
            function renderList(values) {
                if (!list) { return; }
                list.innerHTML = '';
                for (var p = 0; p < values.length; p++) {
                    var url = values[p];
                    var node;
                    if (isImage) {
                        node = document.createElement('img');
                        node.src = url;
                        node.style.cssText = 'height:70px;max-width:140px;object-fit:cover;border:1px solid #e6e6e6;border-radius:4px;margin-right:6px;';
                    } else {
                        node = document.createElement('div');
                        node.style.cssText = 'margin:2px 0;';
                        node.className = 'layui-word-aux';
                        node.textContent = url.split('/').pop();
                    }
                    (function (value, element) {
                        element.style.cursor = 'pointer';
                        element.title = '点击移除';
                        element.addEventListener('click', function () {
                            var current = readValue();
                            current.splice(current.indexOf(value), 1);
                            writeValue(current);
                        });
                    })(url, node);
                    list.appendChild(node);
                }
            }
            upload.render({
                elem: el.querySelector('.toolcms-upload-btn'),
                url: isImage ? '/app/toolcms/admin/upload/image' : '/app/toolcms/admin/upload/file',
                accept: isImage ? 'images' : 'file',
                multiple: multiple,
                done: function (res) {
                    if (!res) { return; }
                    var urls = res.urls || (res.url ? [res.url] : []);
                    if (!urls.length) { return; }
                    var current = readValue();
                    for (var u = 0; u < urls.length; u++) { current.push(urls[u]); }
                    writeValue(current);
                }
            });
        })(uploads[n]);
    }

    // 级联
    var cascades = document.querySelectorAll('[data-toolcms="cascade"]');
    for (var c = 0; c < cascades.length; c++) {
        (function (el) {
            var target = document.getElementById(el.dataset.target);
            var selected = [];
            try { selected = JSON.parse(el.dataset.selected || '[]'); } catch (e) { selected = []; }
            var levels = parseInt(el.dataset.levels || '2');
            function build(index, parentValue) {
                if (index >= levels) { return; }
                var select = document.createElement('select');
                select.className = 'layui-input';
                select.style.marginRight = '8px';
                select.style.marginBottom = '6px';
                select.style.maxWidth = '240px';
                el.appendChild(select);
                $.get('/app/toolcms/admin/field/options', {
                    table: el.dataset.table, value: el.dataset.value, label: el.dataset.label,
                    parent: el.dataset.parent, pid: parentValue
                }, function (res) {
                    var html = '<option value="">请选择</option>';
                    var list = (res && res.data) ? res.data : [];
                    for (var i = 0; i < list.length; i++) {
                        var chosen = selected[index] === String(list[i].value) ? ' selected' : '';
                        html += '<option value="' + list[i].value + '"' + chosen + '>' + list[i].label + '</option>';
                    }
                    select.innerHTML = html;
                    form.render('select');
                    select.addEventListener('change', function () {
                        while (select.nextSibling) { el.removeChild(select.nextSibling); }
                        var chain = [];
                        var all = el.querySelectorAll('select');
                        for (var s = 0; s < all.length; s++) { chain.push(all[s].value); }
                        target.value = JSON.stringify(chain.filter(function (v) { return v !== ''; }));
                        if (select.value !== '') { build(index + 1, select.value); }
                    });
                });
            }
            build(0, '0');
        })(cascades[c]);
    }

    form.on('switch(toolcms-field-switch)', function (data) {
        var target = document.getElementById(data.elem.dataset.target);
        if (target) { target.value = data.elem.checked ? '1' : '0'; }
    });

    form.on('checkbox(toolcms-field-multi)', function (data) {
        syncMulti(data.elem.dataset.target);
    });

    window.ToolcmsFields = {
        sync: function () {
            var list = document.querySelectorAll('[data-toolcms="transfer"]');
            for (var i = 0; i < list.length; i++) {
                var picked = transfer.getData(list[i].id) || [];
                var values = [];
                for (var j = 0; j < picked.length; j++) { values.push(String(picked[j].value)); }
                var target = document.getElementById(list[i].dataset.target);
                if (target) { target.value = JSON.stringify(values); }
            }
            var boxes = document.querySelectorAll('input[type=checkbox][data-target]');
            for (var k = 0; k < boxes.length; k++) { syncMulti(boxes[k].dataset.target); }
            if (window.ToolcmsEditor && typeof window.ToolcmsEditor.syncAll === 'function') {
                window.ToolcmsEditor.syncAll();
            }
        }
    };
});
</script>
JS;
    }

    /**
     * HTML 转义
     */
    protected static function e($value): string
    {
        if (is_array($value)) {
            $value = json_encode($value, JSON_UNESCAPED_UNICODE);
        }
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

