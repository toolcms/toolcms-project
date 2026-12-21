@php($options = $field ? $field->optionsArray() : [])
@php($choices = is_array($options['choices'] ?? null) ? $options['choices'] : [])
@php($fieldTypes = \plugin\toolcms\app\admin\service\FieldType::all())
@php($editorOptions = \plugin\toolcms\app\admin\service\EditorManager::options())
@php($tableMode = $tableMode ?? false)
@php($listDefault = (int)($listDefault ?? 0))
@php($listChecked = array_key_exists('list', $options) ? (int)$options['list'] : $listDefault)
@php($saveUrl = $saveUrl ?? '/app/toolcms/admin/field/save')
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $tableMode ? '编辑表字段' : ($field ? '编辑字段' : '新增字段') }}</title>
    <meta name="renderer" content="webkit">
    <meta http-equiv="X-UA-Compatible" content="IE=edge,chrome=1">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, minimum-scale=1.0, maximum-scale=1.0, user-scalable=0">
    <link rel="stylesheet" href="/app/toolcms/component/pear/css/pear.css" />
</head>
<body>
<form class="layui-form" action="" id="field-form">
    <input type="hidden" name="id" value="{{ $field->id ?? 0 }}">
    <div class="mainBox">
        <div class="main-container">
            @if($tableMode)
            <div class="layui-form-item">
                <div class="layui-input-block" style="margin-left:0;">
                    <div style="padding:8px 12px;background:#f6f8fa;border:1px solid #e5e6eb;border-radius:4px;color:#4e5969;font-size:13px;">
                        当前编辑的是「默认组」原生表字段（数据库列 <code>{{ $field->name }}</code>）。字段标识不能修改，只能从字段列表移除；修改的名称、分组、排序、状态等只影响字段管理展示，不会改动数据库表结构。
                    </div>
                </div>
            </div>
            @endif
            <div class="layui-form-item">
                <label class="layui-form-label">作用对象</label>
                <div class="layui-input-block">
                    @if($tableMode)
                    <input type="hidden" name="object" value="{{ $object }}">
                    <input type="text" class="layui-input" value="{{ $objects[$object] ?? $object }}" readonly>
                    <div class="layui-word-aux" style="margin-top:4px;">原生表字段所属对象固定，不能切换</div>
                    @else
                    <select name="object" lay-filter="field-object">
                        @foreach($objects as $key => $label)
                        <option value="{{ $key }}" {{ $object === $key ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                    @endif
                </div>
            </div>

            <div class="layui-form-item">
                <label class="layui-form-label">字段名称</label>
                <div class="layui-input-block">
                    <input type="text" name="label" lay-verify="required" placeholder="如：文章来源" autocomplete="off" value="{{ $field->label ?? '' }}" class="layui-input">
                </div>
            </div>

            <div class="layui-form-item">
                <label class="layui-form-label">字段标识</label>
                <div class="layui-input-block">
                    <input type="text" name="name" lay-verify="required" placeholder="英文或下划线，如 source_name" autocomplete="off" value="{{ $field->name ?? '' }}" class="layui-input" {{ $tableMode ? 'readonly' : '' }}>
                    <div class="layui-word-aux" style="margin-top:4px;">
                        @if($tableMode)
                        原生表字段的标识对应数据库列名，不能修改；只能从字段列表移除。
                        @else
                        前台调用用这个标识，只允许字母、数字、下划线
                        @endif
                    </div>
                </div>
            </div>

            <div class="layui-form-item">
                <label class="layui-form-label">字段类型</label>
                <div class="layui-input-block">
                    <select name="type" lay-filter="field-type">
                        @foreach($types as $group => $items)
                        <optgroup label="{{ $group }}">
                            @foreach($items as $item)
                            <option value="{{ $item['value'] }}" {{ ($field->type ?? 'text') === $item['value'] ? 'selected' : '' }}>{{ $item['label'] }}</option>
                            @endforeach
                        </optgroup>
                        @endforeach
                    </select>
                    <div class="layui-word-aux" style="margin-top:4px;" id="field-type-desc"></div>
                </div>
            </div>

            <div class="layui-form-item">
                <label class="layui-form-label">字段分组</label>
                <div class="layui-input-block">
                    <input type="hidden" name="group" id="field-group-value" value="{{ $options['group'] ?? '默认组' }}">
                    <select id="field-group-select" lay-filter="field-group-select">
                        @php $groupOptions = $groups ?? ['默认组']; @endphp
                        @foreach($groupOptions as $group)
                        <option value="{{ $group }}" {{ ($options['group'] ?? '默认组') === $group ? 'selected' : '' }}>{{ $group }}</option>
                        @endforeach
                        <option value="__new__">+ 新建分组</option>
                    </select>
                    <input type="text" id="field-group-new" placeholder="输入新分组名称，如：英文版" autocomplete="off" class="layui-input" style="display:none; margin-top:8px;">
                    <div class="layui-word-aux" style="margin-top:4px;">优先选择已有分组，避免同一组出现多个写法；需要新组时再选择“新建分组”。</div>
                </div>
            </div>

            <div class="layui-form-item">
                <label class="layui-form-label">默认值</label>
                <div class="layui-input-block">
                    <textarea name="default_value" rows="3" placeholder="留空则不填充；可填固定值，也可填 {content:50} 这类填充规则" class="layui-textarea">{{ $field->default_value ?? '' }}</textarea>
                    <div style="margin-top:8px;display:flex;flex-wrap:wrap;gap:8px;">
                        <button type="button" class="layui-btn layui-btn-primary layui-btn-xs default-token" data-token="{content:50}">内容前50字</button>
                        <button type="button" class="layui-btn layui-btn-primary layui-btn-xs default-token" data-token="{random:20}">随机20字符</button>
                        <button type="button" class="layui-btn layui-btn-primary layui-btn-xs default-token" data-token="{number:100-500}">随机数字</button>
                        <button type="button" class="layui-btn layui-btn-primary layui-btn-xs default-token" data-token="{views:100-500}">随机浏览量</button>
                        <button type="button" class="layui-btn layui-btn-primary layui-btn-xs default-token" data-token="{pinyin:title}">标题拼音</button>
                        <button type="button" class="layui-btn layui-btn-primary layui-btn-xs default-token" data-token="{excerpt:200}">内容摘要200</button>
                    </div>
                    <div class="layui-word-aux" style="margin-top:4px;line-height:20px;">
                        新增记录时字段为空才执行。支持：{content:50} 内容前50字、{random:20} 随机20字符、{number:100-500} 随机整数、{views:100-500} 随机浏览量、{pinyin:title} 标题拼音、{excerpt:200} 单行摘要。
                    </div>
                </div>
            </div>

            <div class="layui-form-item">
                <label class="layui-form-label">填写提示</label>
                <div class="layui-input-block">
                    <input type="text" name="tip" placeholder="显示在控件下方的一行说明" autocomplete="off" value="{{ $field->tip ?? '' }}" class="layui-input">
                </div>
            </div>

            <div class="layui-form-item">
                <label class="layui-form-label">必填</label>
                <div class="layui-input-block">
                    <input type="hidden" name="required" value="{{ $field->required ?? 0 }}">
                    <input type="checkbox" value="1" lay-skin="switch" lay-text="是|否" lay-filter="field-required-switch" data-target="required" {{ ($field->required ?? 0) ? 'checked' : '' }}>
                </div>
            </div>

            <div class="layui-form-item" id="opt-unique" style="display:none;">
                <label class="layui-form-label">唯一</label>
                <div class="layui-input-block">
                    <input type="hidden" name="unique" value="{{ (int)($options['unique'] ?? 0) }}">
                    <input type="checkbox" value="1" lay-skin="switch" lay-text="是|否" lay-filter="field-unique-switch" {{ (int)($options['unique'] ?? 0) ? 'checked' : '' }}>
                    <div class="layui-word-aux" style="margin-top:4px;">启用后，同一对象下该字段的值不能与其他记录重复，例如文章标题、URL 别名。</div>
                </div>
            </div>

            <div class="layui-form-item" id="opt-list" style="display:none;">
                <label class="layui-form-label">列表显示</label>
                <div class="layui-input-block">
                    <input type="hidden" name="list" value="{{ $listChecked }}">
                    <input type="checkbox" value="1" lay-skin="switch" lay-text="显示|隐藏" lay-filter="field-list-switch" {{ $listChecked ? 'checked' : '' }}>
                    <div class="layui-word-aux" style="margin-top:4px;">启用后，该字段会追加到文章、标签、分类、评论、单页等后台列表；全局字段不参与列表展示。</div>
                </div>
            </div>

            <div class="layui-form-item">
                <label class="layui-form-label">排序</label>
                <div class="layui-input-block">
                    <input type="number" name="sort" value="{{ $field->sort ?? 0 }}" placeholder="越小越靠前" autocomplete="off" class="layui-input">
                </div>
            </div>

            <div class="layui-form-item">
                <label class="layui-form-label">状态</label>
                <div class="layui-input-block">
                    <input type="hidden" name="status" value="{{ $field->status ?? 1 }}">
                    <input type="checkbox" value="1" lay-skin="switch" lay-text="启用|停用" lay-filter="field-status-switch" data-target="status" {{ ($field->status ?? 1) ? 'checked' : '' }}>
                </div>
            </div>

            <!-- 编辑器：富文本编辑器 -->
            <div id="opt-editor" style="display:none;">
                <div class="layui-form-item">
                    <label class="layui-form-label">编辑器</label>
                    <div class="layui-input-block">
                        <select name="editor">
                            <option value="">跟随当前默认</option>
                            @foreach($editorOptions as $editorName => $editorTitle)
                                <option value="{{ $editorName }}" {{ ($options['editor'] ?? '') === $editorName ? 'selected' : '' }}>{{ $editorTitle }}</option>
                            @endforeach
                        </select>
                        <div class="layui-word-aux" style="margin-top:4px;">只列出已安装并启用的编辑器插件；留空时使用当前默认编辑器</div>
                    </div>
                </div>
            </div>

            <!-- 选项列表：单选框/多选框/列表框/穿梭框 -->
            <div id="opt-choices" style="display:none;">
                <div class="layui-form-item">
                    <label class="layui-form-label">选项</label>
                    <div class="layui-input-block">
                        <div id="choice-rows">
                            @forelse($choices as $choice)
                            <div class="choice-row">
                                <div class="layui-input-inline" style="width:200px;">
                                    <input type="text" name="choice_label[]" value="{{ $choice['label'] ?? '' }}" placeholder="选项名称" class="layui-input">
                                </div>
                                <div class="layui-input-inline" style="width:160px;">
                                    <input type="text" name="choice_value[]" value="{{ $choice['value'] ?? '' }}" placeholder="选项值" class="layui-input">
                                </div>
                                <button type="button" class="pear-btn pear-btn-danger pear-btn-sm choice-remove"><i class="layui-icon layui-icon-delete"></i></button>
                            </div>
                            @empty
                            <div class="choice-row">
                                <div class="layui-input-inline" style="width:200px;">
                                    <input type="text" name="choice_label[]" value="" placeholder="选项名称" class="layui-input">
                                </div>
                                <div class="layui-input-inline" style="width:160px;">
                                    <input type="text" name="choice_value[]" value="" placeholder="选项值" class="layui-input">
                                </div>
                                <button type="button" class="pear-btn pear-btn-danger pear-btn-sm choice-remove"><i class="layui-icon layui-icon-delete"></i></button>
                            </div>
                            @endforelse
                        </div>
                        <button type="button" class="pear-btn pear-btn-primary pear-btn-sm" id="choice-add" style="margin-top:8px;">
                            <i class="layui-icon layui-icon-add-1"></i> 添加选项
                        </button>
                        <div class="layui-word-aux" style="margin-top:4px;">选项值可留空，留空时使用名称作为值</div>
                    </div>
                </div>
            </div>

            <!-- 列数：多项文本框 -->
            <div id="opt-columns" style="display:none;">
                <div class="layui-form-item">
                    <label class="layui-form-label">列数</label>
                    <div class="layui-input-block">
                        <input type="number" name="columns" value="{{ $options['columns'] ?? 3 }}" min="1" max="6" class="layui-input" style="max-width:200px;">
                        <div class="layui-word-aux" style="margin-top:4px;">1 - 6 列</div>
                    </div>
                </div>
            </div>

            <!-- 数值范围：数字/滑块 -->
            <div id="opt-minmax" style="display:none;">
                <div class="layui-form-item">
                    <label class="layui-form-label">数值范围</label>
                    <div class="layui-input-block">
                        <div class="layui-input-inline" style="width:120px;">
                            <input type="number" name="min" value="{{ $options['min'] ?? '' }}" placeholder="最小值" class="layui-input">
                        </div>
                        <div class="layui-input-inline" style="width:120px;">
                            <input type="number" name="max" value="{{ $options['max'] ?? '' }}" placeholder="最大值" class="layui-input">
                        </div>
                        <div class="layui-input-inline" style="width:120px;">
                            <input type="number" name="step" value="{{ $options['step'] ?? '' }}" placeholder="步长" class="layui-input">
                        </div>
                    </div>
                </div>
            </div>

            <!-- 扩展名：图片/文件 -->
            <div id="opt-ext" style="display:none;">
                <div class="layui-form-item">
                    <label class="layui-form-label">允许格式</label>
                    <div class="layui-input-block">
                        <input type="text" name="ext" value="{{ $options['ext'] ?? '' }}" placeholder="如 jpg,png,pdf，留空表示不限" class="layui-input">
                    </div>
                </div>
            </div>

            <!-- 多选：图片/文件/文章/数据 -->
            <div id="opt-multiple" style="display:none;">
                <div class="layui-form-item">
                    <label class="layui-form-label">多选</label>
                    <div class="layui-input-block">
                        <input type="hidden" name="multiple" value="{{ $options['multiple'] ?? 0 }}">
                        <input type="checkbox" value="1" lay-skin="switch" lay-text="多选|单选" lay-filter="field-multiple-switch" data-target="multiple" {{ ($options['multiple'] ?? 0) ? 'checked' : '' }}>
                    </div>
                </div>
            </div>

            <!-- 文章分类限制 -->
            <div id="opt-article" style="display:none;">
                <div class="layui-form-item">
                    <label class="layui-form-label">来源栏目</label>
                    <div class="layui-input-block">
                        @foreach($categoryOptions as $category)
                        <input type="checkbox" name="category_ids[]" value="{{ $category->id }}" title="{{ $category->name }}" lay-skin="primary" {{ in_array((int)$category->id, (array)($options['category_ids'] ?? []), true) ? 'checked' : '' }}>
                        @endforeach
                        <div class="layui-word-aux" style="margin-top:4px;">不勾选表示可选全部栏目的文章</div>
                    </div>
                </div>
            </div>

            <!-- 数据源 -->
            <div id="opt-source" style="display:none;">
                <div class="layui-form-item">
                    <label class="layui-form-label">数据表</label>
                    <div class="layui-input-block">
                        <input type="text" name="source_table" value="{{ $options['source']['table'] ?? '' }}" placeholder="如 toolcms_categories（不加前缀库名）" class="layui-input">
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">值字段</label>
                    <div class="layui-input-block">
                        <input type="text" name="source_value" value="{{ $options['source']['value'] ?? 'id' }}" placeholder="存库的字段，如 id" class="layui-input">
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">显示字段</label>
                    <div class="layui-input-block">
                        <input type="text" name="source_label" value="{{ $options['source']['label'] ?? 'name' }}" placeholder="显示出来的字段，如 name" class="layui-input">
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">父级字段</label>
                    <div class="layui-input-block">
                        <input type="text" name="source_parent" value="{{ $options['source']['parent'] ?? '' }}" placeholder="联动/树形用，如 parent_id，留空则平铺" class="layui-input">
                    </div>
                </div>
            </div>

            <!-- 联动层级 -->
            <div id="opt-levels" style="display:none;">
                <div class="layui-form-item">
                    <label class="layui-form-label">联动层级</label>
                    <div class="layui-input-block">
                        <input type="number" name="levels" value="{{ $options['levels'] ?? 2 }}" min="2" max="5" class="layui-input" style="max-width:200px;">
                        <div class="layui-word-aux" style="margin-top:4px;">2 - 5 级，逐级从父级字段取值</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="bottom">
        <div class="layui-input-block" style="margin-left:125px;">
            <button type="submit" class="pear-btn pear-btn-primary pear-btn-sm" lay-submit lay-filter="field-save">
                <i class="layui-icon layui-icon-ok"></i>
                提交
            </button>
            <button type="reset" class="pear-btn pear-btn-sm">
                <i class="layui-icon layui-icon-refresh"></i>
                重置
            </button>
        </div>
    </div>
</form>

<script src="/app/toolcms/component/layui/layui.js"></script>
<script src="/app/toolcms/component/pear/pear.js"></script>
<script>
    var TOOLCMS_FIELD_TYPES = @json($fieldTypes);

    layui.use(['form', 'jquery', 'layer'], function() {
        let form = layui.form;
        let $ = layui.jquery;
        let layer = layui.layer;

        // 类型配置区显隐
        function refreshTypeOptions() {
            let type = $('select[name="type"]').val();
            let info = TOOLCMS_FIELD_TYPES[type] || {};
            let needed = (info.options || []).map(function(name) {
                return name === 'source_article' ? 'article' : name;
            });
            let blocks = ['choices', 'columns', 'minmax', 'ext', 'multiple', 'article', 'source', 'levels', 'editor'];
            blocks.forEach(function(name) {
                $('#opt-' + name).css('display', needed.indexOf(name) >= 0 ? '' : 'none');
            });
            $('#field-type-desc').text(info.desc || '');
        }
        refreshTypeOptions();

        // 唯一 / 列表显示：全局字段不显示
        function currentObject() {
            return $('select[name="object"]').val() || $('input[name="object"]').val() || '';
        }
        function refreshObjectOptions() {
            let object = currentObject();
            $('#opt-unique').css('display', object !== 'global' ? '' : 'none');
            $('#opt-list').css('display', object !== 'global' ? '' : 'none');
        }
        refreshObjectOptions();

        form.on('select(field-object)', function() {
            refreshObjectOptions();
        });

        form.on('select(field-type)', function() {
            refreshTypeOptions();
        });

        // 字段分组：下拉选择已有组，必要时新建
        function syncFieldGroup() {
            let select = $('#field-group-select');
            let input = $('#field-group-new');
            let target = $('#field-group-value');
            if (select.val() === '__new__') {
                input.show();
                target.val($.trim(input.val()));
            } else {
                input.hide();
                target.val(select.val() || '默认组');
            }
        }
        form.on('select(field-group-select)', function() {
            syncFieldGroup();
        });
        $('#field-group-new').on('input', function() {
            syncFieldGroup();
        });
        syncFieldGroup();

        // 开关同步 hidden
        form.on('switch(field-required-switch)', function(data) {
            $('input[name="required"]').val(data.elem.checked ? 1 : 0);
        });
        form.on('switch(field-status-switch)', function(data) {
            $('input[name="status"]').val(data.elem.checked ? 1 : 0);
        });
        form.on('switch(field-multiple-switch)', function(data) {
            $('input[name="multiple"]').val(data.elem.checked ? 1 : 0);
        });
        form.on('switch(field-unique-switch)', function(data) {
            $('input[name="unique"]').val(data.elem.checked ? 1 : 0);
        });
        form.on('switch(field-list-switch)', function(data) {
            $('input[name="list"]').val(data.elem.checked ? 1 : 0);
        });

        // 默认值规则快捷插入
        $('.default-token').on('click', function() {
            let area = $('textarea[name="default_value"]');
            let token = $(this).data('token') || '';
            let value = $.trim(area.val());
            area.val(value === '' ? token : value + token).focus();
        });

        // 选项行增删
        $('#choice-add').on('click', function() {
            let row = '<div class="choice-row">'
                + '<div class="layui-input-inline" style="width:200px;"><input type="text" name="choice_label[]" placeholder="选项名称" class="layui-input"></div>'
                + '<div class="layui-input-inline" style="width:160px;"><input type="text" name="choice_value[]" placeholder="选项值" class="layui-input"></div>'
                + '<button type="button" class="pear-btn pear-btn-danger pear-btn-sm choice-remove"><i class="layui-icon layui-icon-delete"></i></button>'
                + '</div>';
            $('#choice-rows').append(row);
        });
        $(document).on('click', '.choice-remove', function() {
            if ($('.choice-row').length <= 1) {
                layer.msg('至少保留一行', {icon: 3, time: 1000});
                return;
            }
            $(this).closest('.choice-row').remove();
        });

        form.on('submit(field-save)', function() {
            let loading = layer.load();
            let payload = {};
            $('#field-form').serializeArray().forEach(function(item) {
                if (item.name.slice(-2) === '[]') {
                    let key = item.name.slice(0, -2);
                    payload[key] = payload[key] || [];
                    payload[key].push(item.value);
                } else {
                    payload[item.name] = item.value;
                }
            });
            $.ajax({
                url: '{{ $saveUrl }}',
                data: payload,
                dataType: 'json',
                type: 'post',
                success: function(result) {
                    layer.close(loading);
                    if (result.code === 0) {
                        layer.msg(result.msg, {icon: 1, time: 1000}, function() {
                            parent.layer.close(parent.layer.getFrameIndex(window.name));
                            parent.window.refreshTable && parent.window.refreshTable();
                        });
                    } else {
                        layer.msg(result.msg, {icon: 2, time: 1500});
                    }
                },
                error: function() {
                    layer.close(loading);
                    layer.msg('提交失败', {icon: 2});
                }
            });
            return false;
        });
    });
</script>
</body>
</html>
