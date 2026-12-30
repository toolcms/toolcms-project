<?php

namespace plugin\toolcms\app\admin\controller;

use plugin\toolcms\app\model\Field;
use plugin\toolcms\app\model\Category;
use plugin\toolcms\app\admin\service\FieldService;
use plugin\toolcms\app\admin\service\FieldType;
use plugin\toolcms\app\admin\service\EditorManager;
use support\Db;
use support\Request;
use support\Response;

/**
 * Field management.
 */
class FieldController
{
    /**
     * Field list page / list data.
     * @param Request $request
     * @return Response
     */
    public function index(Request $request): Response
    {
        if ($request->expectsJson()) {
            return $this->getList($request);
        }
        $object = (string)$request->input('object', 'article');
        if (!array_key_exists($object, FieldType::objects())) {
            $object = 'article';
        }
        $groups = FieldService::groupNames($object);
        $group = trim((string)$request->input('group', ''));
        if ($group === '' || !in_array($group, $groups, true)) {
            $group = '默认组';
        }
        $groupsByObject = [];
        foreach (array_keys(FieldType::objects()) as $objectKey) {
            $groupsByObject[$objectKey] = FieldService::groupNames($objectKey);
        }
        return view('field/index', [
            'objects' => FieldType::objects(),
            'currentObject' => $object,
            'groups' => $groups,
            'currentGroup' => $group,
            'groupsByObject' => $groupsByObject,
        ]);
    }

    /**
     * List data.
     * @param Request $request
     * @return Response
     */
    public function getList(Request $request): Response
    {
        $object = (string)$request->input('object', 'article');
        $label = trim((string)$request->input('label', ''));
        $group = trim((string)$request->input('group', ''));

        $allFields = Field::where('object', $object)->orderBy('sort')->orderBy('id')->get()->all();
        $customFields = [];
        $tableMeta = [];
        foreach ($allFields as $field) {
            if ($field->isTableColumn()) {
                $tableMeta[(string)$field->name] = $field;
            } else {
                $customFields[] = $field;
            }
        }

        $objects = FieldType::objects();
        $rows = [];
        foreach ($customFields as $field) {
            if ($label !== '' && mb_stripos((string)$field->label, $label) === false
                && mb_stripos((string)$field->name, $label) === false) {
                continue;
            }
            $field->type_label = FieldType::label((string)$field->type);
            $field->object_label = $objects[$field->object] ?? $field->object;
            $field->group = FieldService::groupName($field);
            $field->source = 'field';
            $field->is_table = 0;
            $field->unique = (int)$field->option('unique', false);
            $field->list = (int)$field->option('list', false);
            unset($field->options);
            if ($group !== '' && (string)$field->group !== $group) {
                continue;
            }
            $rows[] = $field;
        }

        // Native table fields: the identifier comes from the real database column and cannot be renamed; display information such as name/group/sort/status
        // Can be saved into the table_column shadow record in toolcms_fields. Deletion only removes it from the field list.
        foreach (FieldService::tableColumns($object) as $column) {
            $meta = $tableMeta[(string)$column['name']] ?? null;
            if ($meta && (bool)$meta->option('hidden', false)) {
                continue;
            }
            $item = $column;
            $item['object'] = $object;
            if ($meta) {
                $options = $meta->optionsArray();
                $item['label'] = (string)$meta->label;
                $item['type'] = (string)$meta->type;
                $item['required'] = (int)$meta->required;
                $item['sort'] = (int)$meta->sort;
                $item['status'] = (int)$meta->status;
                $item['frontend'] = (int)$meta->frontend;
                $item['group'] = FieldService::groupName($meta);
                $item['tip'] = (string)($meta->tip ?? '');
                $item['default_value'] = (string)($meta->default_value ?? '');
                $item['unique'] = (int)$meta->option('unique', false);
                $item['list'] = (int)$meta->option('list', in_array((string)$column['name'], FieldService::fixedListFields($object), true));
                $item['type_label'] = $column['type_label'] . ' / ' . FieldType::label((string)$meta->type);
                $item['meta_id'] = (int)$meta->id;
                unset($item['options']);
            }
            $item['group'] = (string)($item['group'] ?? '默认组');
            if ($group !== '' && $item['group'] !== $group) {
                continue;
            }
            $item['unique'] = (int)($item['unique'] ?? 0);
            $item['list'] = (int)($item['list'] ?? (in_array((string)$item['name'], FieldService::fixedListFields($object), true) ? 1 : 0));
            if ($label !== '' && mb_stripos((string)$item['label'], $label) === false
                && mb_stripos((string)$item['name'], $label) === false) {
                continue;
            }
            $rows[] = $item;
        }

        // Sort by field sort value; on ties custom fields come first.
        usort($rows, function ($a, $b) {
            $sa = is_object($a) ? (int)$a->sort : (int)($a['sort'] ?? 0);
            $sb = is_object($b) ? (int)$b->sort : (int)($b['sort'] ?? 0);
            if ($sa === $sb) {
                return 0;
            }
            return $sa <=> $sb;
        });

        // Layui table pagination: page/limit are submitted by the table component, and the back end returns only the current page.
        $total = count($rows);
        $page = max(1, (int)$request->input('page', 1));
        $limit = (int)$request->input('limit', 10);
        if (!in_array($limit, [10, 20, 30, 40, 50, 100], true)) {
            $limit = 10;
        }
        $offset = ($page - 1) * $limit;
        $rows = array_slice($rows, $offset, $limit);

        return json(['code' => 0, 'count' => $total, 'data' => $rows, 'msg' => '获取成功']);
    }

    /**
     * Add-field page.
     * @param Request $request
     * @return Response
     */
    public function add(Request $request): Response
    {
        $object = (string)$request->input('object', 'article');
        if (!array_key_exists($object, FieldType::objects())) {
            $object = 'article';
        }
        return view('field/edit', [
            'field' => null,
            'object' => $object,
            'objects' => FieldType::objects(),
            'types' => FieldType::grouped(),
            'groups' => FieldService::groupNames($object),
            'categoryOptions' => Category::orderBy('sort', 'desc')->get(['id', 'name', 'parent_id']),
        ]);
    }

    /**
     * Edit-field page.
     * @param Request $request
     * @param int $id
     * @return Response
     */
    public function edit(Request $request, int $id): Response
    {
        $field = Field::find($id);
        if (!$field) {
            return redirect('/app/toolcms/admin/field/index');
        }
        return view('field/edit', [
            'field' => $field,
            'object' => $field->object,
            'objects' => FieldType::objects(),
            'types' => FieldType::grouped(),
            'groups' => FieldService::groupNames($field->object),
            'categoryOptions' => Category::orderBy('sort', 'desc')->get(['id', 'name', 'parent_id']),
        ]);
    }

    /**
     * Save (create or update).
     * @param Request $request
     * @return Response
     */
    public function save(Request $request): Response
    {
        if (strtoupper($request->method()) === 'GET') {
            return redirect('/app/toolcms/admin/field/index');
        }

        $id = (int)$request->input('id', 0);
        $object = (string)$request->input('object', 'article');
        $objects = FieldType::objects();
        if (!array_key_exists($object, $objects)) {
            return json(['code' => 1, 'msg' => '作用对象不正确']);
        }

        $label = trim((string)$request->input('label', ''));
        $name = trim((string)$request->input('name', ''));
        $type = (string)$request->input('type', 'text');

        if ($label === '') {
            return json(['code' => 1, 'msg' => '字段名称不能为空']);
        }
        if ($name === '') {
            return json(['code' => 1, 'msg' => '字段标识不能为空']);
        }
        if (!preg_match('/^[a-zA-Z0-9_]{1,64}$/', $name)) {
            return json(['code' => 1, 'msg' => '字段标识只能使用字母、数字、下划线']);
        }
        if (!array_key_exists($type, FieldType::all())) {
            return json(['code' => 1, 'msg' => '字段类型不存在']);
        }
        if ($type === 'editor' && !EditorManager::hasEditors()) {
            return json(['code' => 1, 'msg' => '请先安装并启用一个编辑器插件']);
        }
        $editorName = trim((string)$request->input('editor', ''));
        $editors = EditorManager::editors();
        if ($type === 'editor' && $editorName !== '' && !isset($editors[$editorName])) {
            return json(['code' => 1, 'msg' => '选择的编辑器插件未启用']);
        }

        // Identifiers are unique within the same object.
        $exists = Field::where('object', $object)->where('name', $name)->when($id > 0, function ($query) use ($id) {
            $query->where('id', '<>', $id);
        })->exists();
        if ($exists) {
            return json(['code' => 1, 'msg' => '同一对象下字段标识不能重复']);
        }

        $options = $this->buildOptions($type, $request);
        $options['unique'] = $object !== 'global' && (int)$request->input('unique', 0) ? 1 : 0;
        $options['list'] = $object !== 'global' && (int)$request->input('list', 0) ? 1 : 0;
        $group = trim((string)$request->input('group', ''));
        $options['group'] = $group !== '' ? $group : '默认组';

        if ($id === 0 && FieldService::isModelObject($object)) {
            $options['table_column'] = true;
            $options['model_column'] = true;
        }

        $data = [
            'object' => $object,
            'name' => $name,
            'label' => $label,
            'type' => $type,
            'options' => json_encode($options, JSON_UNESCAPED_UNICODE),
            'default_value' => (string)$request->input('default_value', ''),
            'tip' => (string)$request->input('tip', ''),
            'required' => (int)$request->input('required', 0) ? 1 : 0,
            'sort' => (int)$request->input('sort', 0),
            'status' => (int)$request->input('status', 1) ? 1 : 0,
            'frontend' => max(0, min(2, (int)$request->input('frontend', 0))),
        ];

        if ($id > 0) {
            $field = Field::find($id);
            if (!$field) {
                return json(['code' => 1, 'msg' => '字段不存在']);
            }
            $oldObject = $field->object;
            $field->fill($data);
            $field->save();
            if ($oldObject !== $object) {
                // The target object changed, so old values are invalid.
                \plugin\toolcms\app\model\FieldValue::where('field_id', $field->id)->delete();
            }
            return json(['code' => 0, 'msg' => '更新成功']);
        }

        if ($id === 0 && FieldService::isModelObject($object)) {
            try {
                FieldService::addModelColumn(
                    $object,
                    $name,
                    $type,
                    (string)$request->input('default_value', ''),
                    $label,
                    $options
                );
            } catch (\Throwable $e) {
                return json(['code' => 1, 'msg' => '创建字段列失败：' . $e->getMessage()]);
            }
        }

        Field::create($data);
        return json(['code' => 0, 'msg' => '添加成功']);
    }

    /**
     * Assemble the configuration items from the form into JSON.
     * @param string $type
     * @param Request $request
     * @return array
     */
    private function buildOptions(string $type, Request $request): array
    {
        $options = [];
        $info = FieldType::all()[$type] ?? [];
        $allowed = (array)($info['options'] ?? []);

        if (in_array('choices', $allowed, true)) {
            $labels = (array)$request->post('choice_label', []);
            $values = (array)$request->post('choice_value', []);
            $choices = [];
            foreach ($labels as $index => $choiceLabel) {
                $choiceLabel = trim((string)$choiceLabel);
                $choiceValue = trim((string)($values[$index] ?? ''));
                if ($choiceLabel === '' && $choiceValue === '') {
                    continue;
                }
                $choices[] = [
                    'label' => $choiceLabel !== '' ? $choiceLabel : $choiceValue,
                    'value' => $choiceValue !== '' ? $choiceValue : $choiceLabel,
                ];
            }
            $options['choices'] = $choices;
        }

        if (in_array('columns', $allowed, true)) {
            $options['columns'] = max(1, min(6, (int)$request->input('columns', 3)));
        }

        if (in_array('minmax', $allowed, true)) {
            $options['min'] = $request->input('min', '');
            $options['max'] = $request->input('max', '');
            $options['step'] = $request->input('step', '');
        }

        if (in_array('ext', $allowed, true)) {
            $options['ext'] = trim((string)$request->input('ext', ''));
        }

        if (in_array('multiple', $allowed, true)) {
            $options['multiple'] = (int)$request->input('multiple', 0) ? 1 : 0;
        }

        if (in_array('editor', $allowed, true)) {
            $options['editor'] = trim((string)$request->input('editor', ''));
        }

        if (in_array('source_article', $allowed, true)) {
            $categoryIds = (array)$request->post('category_ids', []);
            $clean = [];
            foreach ($categoryIds as $categoryId) {
                $categoryId = (int)$categoryId;
                if ($categoryId > 0) {
                    $clean[] = $categoryId;
                }
            }
            $options['category_ids'] = $clean;
        }

        if (in_array('source', $allowed, true) || in_array('levels', $allowed, true)) {
            $options['source'] = [
                'table' => FieldService::safeName((string)$request->input('source_table', '')),
                'value' => FieldService::safeName((string)$request->input('source_value', 'id')),
                'label' => FieldService::safeName((string)$request->input('source_label', 'name')),
                'parent' => FieldService::safeName((string)$request->input('source_parent', '')),
            ];
        }

        if (in_array('levels', $allowed, true)) {
            $options['levels'] = max(2, min(5, (int)$request->input('levels', 2)));
        }

        return $options;
    }

    /**
     * Edit display information of a native table field.
     *
     * The field identifier comes from the real database column and cannot be renamed; the name, group, type (form display type),
     * sort order and status are stored in the table_column shadow record in toolcms_fields.
     *
     * @param Request $request
     * @return Response
     */
    public function editTable(Request $request): Response
    {
        $object = (string)$request->input('object', 'article');
        $name = trim((string)$request->input('name', ''));
        if (!array_key_exists($object, FieldType::objects()) || $name === '') {
            return redirect('/app/toolcms/admin/field/index');
        }

        $column = $this->findTableColumn($object, $name);
        if (!$column) {
            return redirect('/app/toolcms/admin/field/index?object=' . urlencode($object));
        }

        $field = $this->findTableShadow($object, $name);
        if (!$field) {
            $field = new Field();
            $field->fill([
                'object' => $object,
                'name' => $name,
                'label' => (string)$column['label'],
                'type' => (string)$column['type'],
                'options' => '{}',
                'required' => (int)$column['required'],
                'sort' => (int)$column['sort'],
                'status' => 1,
                'frontend' => 0,
            ]);
        }

        return view('field/edit', [
            'field' => $field,
            'object' => $object,
            'objects' => FieldType::objects(),
            'types' => FieldType::grouped(),
            'groups' => FieldService::groupNames($object),
            'categoryOptions' => Category::orderBy('sort', 'desc')->get(['id', 'name', 'parent_id']),
            'tableMode' => true,
            'tableColumn' => $column,
            'listDefault' => in_array($name, FieldService::fixedListFields($object), true) ? 1 : 0,
            'uniqueDefault' => 0,
            'saveUrl' => '/app/toolcms/admin/field/saveTable',
        ]);
    }

    /**
     * Save display information of a native table field.
     * @param Request $request
     * @return Response
     */
    public function saveTable(Request $request): Response
    {
        if (strtoupper($request->method()) === 'GET') {
            return json(['code' => 1, 'msg' => '请求方式不正确']);
        }

        $object = (string)$request->input('object', 'article');
        $name = trim((string)$request->input('name', ''));
        if (!array_key_exists($object, FieldType::objects())) {
            return json(['code' => 1, 'msg' => '作用对象不正确']);
        }
        $column = $this->findTableColumn($object, $name);
        if (!$column) {
            return json(['code' => 1, 'msg' => '数据库字段不存在，字段标识不能修改']);
        }

        $label = trim((string)$request->input('label', ''));
        $type = (string)$request->input('type', 'text');
        if ($label === '') {
            return json(['code' => 1, 'msg' => '字段名称不能为空']);
        }
        if (!array_key_exists($type, FieldType::all())) {
            return json(['code' => 1, 'msg' => '字段类型不存在']);
        }

        $field = $this->findTableShadow($object, $name);
        if (!$field) {
            // If a custom field with the same name already exists under the same object, no shadow record can be created again.
            if (Field::where('object', $object)->where('name', $name)->exists()) {
                return json(['code' => 1, 'msg' => '同一对象下已存在同名字段']);
            }
            $field = new Field();
            $field->object = $object;
            $field->name = $name;
        }

        $options = $this->buildOptions($type, $request);
        $options['table_column'] = true;
        $options['model_column'] = (bool)($field->optionsArray()['model_column'] ?? false);
        $options['unique'] = (int)$request->input('unique', 0) ? 1 : 0;
        $options['list'] = (int)$request->input('list', 0) ? 1 : 0;
        $group = trim((string)$request->input('group', ''));
        $options['group'] = $group !== '' ? $group : '默认组';

        $field->fill([
            'label' => $label,
            'type' => $type,
            'options' => json_encode($options, JSON_UNESCAPED_UNICODE),
            'default_value' => (string)$request->input('default_value', ''),
            'tip' => (string)$request->input('tip', ''),
            'required' => (int)$request->input('required', 0) ? 1 : 0,
            'sort' => (int)$request->input('sort', 0),
            'status' => (int)$request->input('status', 1) ? 1 : 0,
            'frontend' => max(0, min(2, (int)$request->input('frontend', 0))),
        ]);
        $field->save();

        return json(['code' => 0, 'msg' => '字段信息更新成功']);
    }

    /**
     * Drag-and-drop sorting of the field list.
     *
     * The front end submits the ordered list of field keys for the current order, and the back end writes sort back as consecutive numbers starting at 1000.
     * When a native table field has no shadow record yet, a table_column record is added before saving the order.
     *
     * @param Request $request
     * @return Response
     */
    public function sort(Request $request): Response
    {
        if (strtoupper($request->method()) === 'GET') {
            return json(['code' => 1, 'msg' => '请求方式不正确']);
        }

        $object = (string)$request->input('object', 'article');
        if (!array_key_exists($object, FieldType::objects())) {
            return json(['code' => 1, 'msg' => '作用对象不正确']);
        }

        $items = $request->input('items', []);
        if (is_string($items)) {
            $items = json_decode($items, true);
        }
        if (!is_array($items) || !$items) {
            return json(['code' => 1, 'msg' => '排序数据不能为空']);
        }

        $position = 0;
        foreach ($items as $item) {
            if (!is_array($item)) {
                return json(['code' => 1, 'msg' => '排序数据格式不正确']);
            }
            $key = (string)($item['key'] ?? '');
            $sort = 1000 + $position++;

            if (strpos($key, 'table:') === 0) {
                $name = substr($key, 6);
                $column = $this->findTableColumn($object, $name);
                if (!$column) {
                    return json(['code' => 1, 'msg' => '数据库字段不存在：' . $name]);
                }

                $field = $this->findTableShadow($object, $name);
                if (!$field) {
                    if (Field::where('object', $object)->where('name', $name)->exists()) {
                        return json(['code' => 1, 'msg' => '同一对象下已存在同名字段：' . $name]);
                    }
                    $field = new Field();
                    $field->fill([
                        'object' => $object,
                        'name' => $name,
                        'label' => (string)$column['label'],
                        'type' => (string)$column['type'],
                        'options' => json_encode(['table_column' => true, 'group' => '默认组'], JSON_UNESCAPED_UNICODE),
                        'required' => (int)$column['required'],
                        'sort' => $sort,
                        'status' => 1,
                        'frontend' => 0,
                    ]);
                } else {
                    $field->sort = $sort;
                }
                $field->save();
                continue;
            }

            $id = (int)$key;
            if ($id <= 0) {
                return json(['code' => 1, 'msg' => '字段不存在：' . $key]);
            }
            $field = Field::where('object', $object)->where('id', $id)->first();
            if (!$field || $field->isTableColumn()) {
                return json(['code' => 1, 'msg' => '字段不存在或不可排序：' . $id]);
            }
            $field->sort = $sort;
            $field->save();
        }

        return json(['code' => 0, 'msg' => '排序已保存']);
    }

    /**
     * Remove a native table field from the field list.
     *
     * This only hides the display record in field management; it does not run ALTER TABLE / DROP COLUMN,
     * avoiding accidental deletion of native columns the program depends on, such as title/content.
     *
     * @param Request $request
     * @return Response
     */
    public function deleteTable(Request $request): Response
    {
        if (strtoupper($request->method()) === 'GET') {
            return json(['code' => 1, 'msg' => '请求方式不正确']);
        }

        $object = (string)$request->input('object', 'article');
        $names = $request->post('names', $request->input('name', []));
        if (!is_array($names)) {
            $names = [$names];
        }
        $names = array_values(array_unique(array_filter(array_map('trim', array_map('strval', $names)))));
        if (!array_key_exists($object, FieldType::objects()) || !$names) {
            return json(['code' => 1, 'msg' => '请选择要移除的字段']);
        }

        $removed = 0;
        foreach ($names as $name) {
            $column = $this->findTableColumn($object, $name);
            if (!$column) {
                continue;
            }
            $field = $this->findTableShadow($object, $name);
            if (!$field) {
                if (Field::where('object', $object)->where('name', $name)->exists()) {
                    continue;
                }
                $field = new Field();
                $field->object = $object;
                $field->name = $name;
                $field->label = (string)$column['label'];
                $field->type = (string)$column['type'];
                $field->required = (int)$column['required'];
                $field->sort = (int)$column['sort'];
                $field->frontend = 0;
            }
            $options = $field->optionsArray();
            $options['table_column'] = true;
            $options['hidden'] = true;
            $options['group'] = FieldService::groupName($field);
            $field->options = json_encode($options, JSON_UNESCAPED_UNICODE);
            $field->status = 0;
            $field->save();
            $removed++;
        }

        if (!$removed) {
            return json(['code' => 1, 'msg' => '没有可移除的原生表字段']);
        }
        return json(['code' => 0, 'msg' => '已从字段列表移除 ' . $removed . ' 个原生表字段（数据库列保留）']);
    }

    /**
     * Find a native table field by object and field identifier.
     * @return array|null
     */
    private function findTableColumn(string $object, string $name): ?array
    {
        foreach (FieldService::tableColumns($object) as $column) {
            if ((string)$column['name'] === $name) {
                return $column;
            }
        }
        return null;
    }

    /**
     * Find the display-information shadow record of a native table field.
     */
    private function findTableShadow(string $object, string $name): ?Field
    {
        $fields = Field::where('object', $object)->where('name', $name)->get();
        foreach ($fields as $field) {
            if ($field->isTableColumn()) {
                return $field;
            }
        }
        return null;
    }

    /**
     * Bulk-copy fields: after selecting fields, append a unified suffix and place them into a custom field group.
     * @param Request $request
     * @return Response
     */
    public function copy(Request $request): Response
    {
        if (strtoupper($request->method()) === 'GET') {
            return json(['code' => 1, 'msg' => '请求方式不正确']);
        }

        $object = (string)$request->input('object', 'article');
        if (!array_key_exists($object, FieldType::objects())) {
            return json(['code' => 1, 'msg' => '作用对象不正确']);
        }

        $ids = $request->post('ids', []);
        if (!is_array($ids)) {
            $ids = [$ids];
        }
        if (!$ids) {
            return json(['code' => 1, 'msg' => '请先勾选要复制的字段']);
        }

        $suffix = trim((string)$request->post('suffix', ''));
        if ($suffix === '' || !preg_match('/^[a-zA-Z0-9_]{1,32}$/', $suffix)) {
            return json(['code' => 1, 'msg' => '后缀只能使用字母、数字、下划线，且不能为空']);
        }

        $group = trim((string)$request->post('group', ''));
        if ($group === '') {
            return json(['code' => 1, 'msg' => '请填写新字段组名称']);
        }
        if (mb_strlen($group) > 50) {
            return json(['code' => 1, 'msg' => '字段组名称不能超过 50 个字']);
        }

        $columns = [];
        foreach (FieldService::tableColumns($object) as $column) {
            $columns[$column['name']] = $column;
        }

        // Field identifiers that already exist under the same object (including custom fields, shadow records of table fields, and real table fields).
        $existingNames = [];
        foreach (Field::where('object', $object)->get(['name']) as $existingField) {
            $existingNames[(string)$existingField->name] = true;
        }
        foreach ($columns as $name => $_column) {
            $existingNames[(string)$name] = true;
        }

        $items = [];
        $targetNames = [];
        $conflictNames = [];
        $skipped = 0;
        foreach ($ids as $raw) {
            $raw = (string)$raw;
            if (str_starts_with($raw, 'table:')) {
                $name = substr($raw, 6);
                if (!isset($columns[$name])) {
                    $skipped++;
                    continue;
                }
                $source = $columns[$name];
                $options = ['source_table' => $object];
                $sourceLabel = (string)$source['label'];
                $type = (string)$source['type'];
                $defaultValue = '';
                $tip = '';
                $required = (int)$source['required'];
                $sort = (int)$source['sort'];
                $status = 1;
                $frontend = 0;
            } else {
                $field = Field::find((int)$raw);
                if (!$field || $field->object !== $object) {
                    $skipped++;
                    continue;
                }
                $name = (string)$field->name;
                $options = $field->optionsArray();
                $sourceLabel = (string)$field->label;
                $type = (string)$field->type;
                $defaultValue = (string)($field->default_value ?? '');
                $tip = (string)($field->tip ?? '');
                $required = (int)$field->required;
                $sort = (int)$field->sort;
                $status = (int)$field->status;
                $frontend = (int)$field->frontend;
            }

            $newName = $name . $suffix;
            if (strlen($newName) > 64) {
                return json([
                    'code' => 1,
                    'msg' => '字段「' . $sourceLabel . '」复制后标识超过 64 个字符，无法复制。请缩短后缀。',
                ]);
            }

            // The target identifier already exists, or the identifiers of multiple copied fields selected this time collide after copying; both are treated as name conflicts.
            if (isset($existingNames[$newName]) || isset($targetNames[$newName])) {
                $conflictNames[$newName] = true;
            }

            $targetNames[$newName] = true;
            $options['group'] = $group;
            $label = $sourceLabel . '（' . $group . '）';
            if (mb_strlen($label) > 100) {
                $label = mb_substr($label, 0, 100);
            }

            $items[] = [
                'name' => $newName,
                'label' => $label,
                'type' => $type,
                'options' => $options,
                'default_value' => $defaultValue,
                'tip' => $tip,
                'required' => $required,
                'sort' => $sort,
                'status' => $status,
                'frontend' => $frontend,
            ];
        }

        if ($conflictNames) {
            $names = array_keys($conflictNames);
            $shown = array_slice($names, 0, 5);
            $msg = '存在相同字段：' . implode('、', $shown);
            if (count($names) > count($shown)) {
                $msg .= ' 等 ' . count($names) . ' 个';
            }
            $msg .= '，无法复制。请修改后缀或先删除已有字段。';
            return json([
                'code' => 1,
                'msg' => $msg,
                'data' => ['conflicts' => $names],
            ]);
        }

        if (!$items) {
            return json(['code' => 1, 'msg' => '没有可复制的字段，请检查后缀或字段标识']);
        }

        $created = 0;
        $modelObject = FieldService::isModelObject($object);
        foreach ($items as $item) {
            if ($modelObject) {
                $item['options']['table_column'] = true;
                $item['options']['model_column'] = true;
                try {
                    FieldService::addModelColumn(
                        $object,
                        $item['name'],
                        $item['type'],
                        $item['default_value'],
                        $item['label'],
                        $item['options']
                    );
                } catch (\Throwable $e) {
                    return json([
                        'code' => 1,
                        'msg' => '创建字段列「' . $item['label'] . '」失败：' . $e->getMessage(),
                        'data' => ['created' => $created],
                    ]);
                }
            }
            Field::create([
                'object' => $object,
                'name' => $item['name'],
                'label' => $item['label'],
                'type' => $item['type'],
                'options' => json_encode($item['options'], JSON_UNESCAPED_UNICODE),
                'default_value' => $item['default_value'],
                'tip' => $item['tip'],
                'required' => $item['required'] ? 1 : 0,
                'sort' => $item['sort'],
                'status' => $item['status'] ? 1 : 0,
                'frontend' => $item['frontend'],
            ]);
            $created++;
        }

        $msg = '已复制 ' . $created . ' 个字段，归入「' . $group . '」组';
        if ($skipped > 0) {
            $msg .= '，跳过 ' . $skipped . ' 个无效字段';
        }
        return json([
            'code' => 0,
            'msg' => $msg,
            'data' => [
                'created' => $created,
                'updated' => 0,
                'skipped' => $skipped,
                'groups' => FieldService::groupNames($object),
            ],
        ]);
    }

    /**
     * Delete a field (also deletes its values).
     * @param Request $request
     * @return Response
     */
    public function delete(Request $request): Response
    {
        $ids = $request->post('id');
        if (!$ids) {
            return json(['code' => 1, 'msg' => '参数错误']);
        }
        $idsArr = is_array($ids) ? $ids : explode(',', $ids);
        $idsArr = array_filter(array_map('intval', $idsArr));
        if (!$idsArr) {
            return json(['code' => 1, 'msg' => '参数错误']);
        }

        $fields = Field::whereIn('id', $idsArr)->get();
        foreach ($fields as $field) {
            if (FieldService::isModelColumn($field)) {
                try {
                    FieldService::dropModelColumn((string)$field->object, (string)$field->name);
                } catch (\Throwable $e) {
                    // When a system field or column no longer exists, keep the field record and let the user handle it manually.
                    continue;
                }
            }
        }

        \plugin\toolcms\app\model\FieldValue::whereIn('field_id', $idsArr)->delete();
        $count = Field::whereIn('id', $idsArr)->delete();
        return json(['code' => 0, 'msg' => '删除成功', 'count' => $count]);
    }

    /**
     * Toggle field configuration inline in the list (required / unique / list).
     *
     * @param Request $request
     * @return Response
     */
    public function toggle(Request $request): Response
    {
        if (strtoupper($request->method()) === 'GET') {
            return json(['code' => 1, 'msg' => '请求方式不正确']);
        }

        $key = (string)$request->input('key', '');
        $fieldName = (string)$request->input('field', '');
        $value = (int)$request->input('value', 0) ? 1 : 0;
        $object = (string)$request->input('object', 'article');

        if (!in_array($fieldName, ['required', 'unique', 'list'], true)) {
            return json(['code' => 1, 'msg' => '字段配置项不正确']);
        }
        if (!array_key_exists($object, FieldType::objects())) {
            return json(['code' => 1, 'msg' => '作用对象不正确']);
        }
        if ($object === 'global' && in_array($fieldName, ['unique', 'list'], true)) {
            return json(['code' => 1, 'msg' => '全局字段不支持该设置']);
        }

        if (strpos($key, 'table:') === 0) {
            $name = substr($key, 6);
            $column = $this->findTableColumn($object, $name);
            if (!$column) {
                return json(['code' => 1, 'msg' => '数据库字段不存在']);
            }

            $field = $this->findTableShadow($object, $name);
            if (!$field) {
                if (Field::where('object', $object)->where('name', $name)->exists()) {
                    return json(['code' => 1, 'msg' => '同一对象下已存在同名字段']);
                }
                $field = new Field();
                $field->fill([
                    'object' => $object,
                    'name' => $name,
                    'label' => (string)$column['label'],
                    'type' => (string)$column['type'],
                    'options' => json_encode(['table_column' => true, 'group' => '默认组'], JSON_UNESCAPED_UNICODE),
                    'required' => (int)$column['required'],
                    'sort' => (int)$column['sort'],
                    'status' => 1,
                    'frontend' => 0,
                ]);
            }
        } else {
            $id = (int)$key;
            if ($id <= 0) {
                return json(['code' => 1, 'msg' => '参数错误']);
            }
            $field = Field::where('object', $object)->where('id', $id)->first();
            if (!$field) {
                return json(['code' => 1, 'msg' => '字段不存在']);
            }
        }

        if ($fieldName === 'required') {
            $field->required = $value;
        } else {
            $options = $field->optionsArray();
            if ($field->isTableColumn()) {
                $options['table_column'] = true;
            }
            $options[$fieldName] = $value;
            $field->options = json_encode($options, JSON_UNESCAPED_UNICODE);
        }
        $field->save();

        return json(['code' => 0, 'msg' => '操作成功']);
    }

    /**
     * Enable/disable.
     * @param Request $request
     * @return Response
     */
    public function status(Request $request): Response
    {
        $key = (string)$request->input('key', '');
        $object = (string)$request->input('object', 'article');
        $status = (int)$request->input('status', 0) ? 1 : 0;

        if (strpos($key, 'table:') === 0) {
            if (!array_key_exists($object, FieldType::objects())) {
                return json(['code' => 1, 'msg' => '作用对象不正确']);
            }
            $name = substr($key, 6);
            $column = $this->findTableColumn($object, $name);
            if (!$column) {
                return json(['code' => 1, 'msg' => '数据库字段不存在']);
            }
            $field = $this->findTableShadow($object, $name);
            if (!$field) {
                if (Field::where('object', $object)->where('name', $name)->exists()) {
                    return json(['code' => 1, 'msg' => '同一对象下已存在同名字段']);
                }
                $field = new Field();
                $field->fill([
                    'object' => $object,
                    'name' => $name,
                    'label' => (string)$column['label'],
                    'type' => (string)$column['type'],
                    'options' => json_encode(['table_column' => true, 'group' => '默认组'], JSON_UNESCAPED_UNICODE),
                    'required' => (int)$column['required'],
                    'sort' => (int)$column['sort'],
                    'status' => $status,
                    'frontend' => 0,
                ]);
            } else {
                $field->status = $status;
            }
            $field->save();
            return json(['code' => 0, 'msg' => '操作成功']);
        }

        $id = (int)($key ?: $request->input('id', 0));
        if ($id <= 0) {
            return json(['code' => 1, 'msg' => '参数错误']);
        }
        $field = Field::find($id);
        if (!$field) {
            return json(['code' => 1, 'msg' => '字段不存在']);
        }
        $field->status = $status;
        $field->save();
        return json(['code' => 0, 'msg' => '操作成功']);
    }

    /**
     * Data-source options (for cascade/tree).
     * @param Request $request
     * @return Response
     */
    public function options(Request $request): Response
    {
        $table = FieldService::safeName((string)$request->input('table', ''));
        $valueField = FieldService::safeName((string)$request->input('value', 'id'));
        $labelField = FieldService::safeName((string)$request->input('label', 'name'));
        $parentField = FieldService::safeName((string)$request->input('parent', ''));
        $pid = (string)$request->input('pid', '0');

        if ($table === '' || $valueField === '' || $labelField === '') {
            return json(['code' => 1, 'msg' => '数据源配置不完整', 'data' => []]);
        }

        try {
            $query = Db::connection('mysql')->table($table);
            if ($parentField !== '') {
                $query->where($parentField, $pid === '' ? 0 : $pid);
            }
            $rows = $query->orderBy($valueField)->limit(500)->get([$valueField, $labelField]);
        } catch (\Throwable $e) {
            return json(['code' => 1, 'msg' => '读取数据源失败: ' . $e->getMessage(), 'data' => []]);
        }

        $data = [];
        foreach ($rows as $row) {
            $data[] = ['value' => (string)($row->$valueField ?? ''), 'label' => (string)($row->$labelField ?? '')];
        }
        return json(['code' => 0, 'msg' => 'ok', 'data' => $data]);
    }

    /**
     * Global-field form page.
     * @param Request $request
     * @return Response
     */
    public function globals(Request $request): Response
    {
        if ($request->expectsJson()) {
            return $this->globalsSave($request);
        }
        $globalFields = Field::where('object', 'global')->orderBy('sort')->orderBy('id')->get();
        return view('field/global', [
            'fieldHtml' => FieldService::renderForm('global', 0, null, ['title' => '全局字段']),
            'fieldScript' => FieldService::renderScript(),
            'globalFields' => $globalFields,
            'globalFieldCount' => count($globalFields),
        ]);
    }

    /**
     * Save global fields.
     * @param Request $request
     * @return Response
     */
    public function globalsSave(Request $request): Response
    {
        $error = FieldService::validate('global', $request->post());
        if ($error) {
            return json(['code' => 1, 'msg' => $error]);
        }
        FieldService::save('global', 0, $request->post());
        return json(['code' => 0, 'msg' => '保存成功']);
    }

    /**
     * Type metadata (for dynamic configuration on the edit page).
     * @param Request $request
     * @return Response
     */
    public function types(Request $request): Response
    {
        return json(['code' => 0, 'msg' => 'ok', 'data' => FieldType::all()]);
    }
}
