<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>字段管理</title>
    <meta name="renderer" content="webkit">
    <meta http-equiv="X-UA-Compatible" content="IE=edge,chrome=1">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, minimum-scale=1.0, maximum-scale=1.0, user-scalable=0">
    <link rel="stylesheet" href="/app/toolcms/component/pear/css/pear.css" />
    <link rel="stylesheet" href="/app/toolcms/admin/css/reset.css?v=20261122i" />
    <style>
        .field-group-tabs {
            margin: -2px 0 4px !important;
        }
        .field-group-tabs .layui-tab-title li {
            min-width: 52px;
            padding: 0 10px;
            font-size: 12px;
            line-height: 34px;
        }
    </style>
</head>
<body class="pear-container">
    <div class="layui-card">
        <div class="layui-card-body">
            <div class="layui-tab layui-tab-brief" lay-filter="field-object-tab" style="margin:0;">
                <ul class="layui-tab-title">
                    @foreach($objects as $key => $label)
                    <li class="{{ $key === $currentObject ? 'layui-this' : '' }}" data-object="{{ $key }}">{{ $label }}</li>
                    @endforeach
                </ul>
            </div>
            <form class="layui-form top-search-from" action="" style="margin-top:10px;">
                <div class="layui-form-item layui-inline">
                        <label class="layui-form-label">字段名称</label>
                        <div class="layui-input-inline">
                            <input type="text" name="label" placeholder="请输入字段名称" class="layui-input">
                        </div>
                    </div>
                    <div class="layui-form-item layui-inline">
                        <button class="pear-btn pear-btn-md pear-btn-primary" lay-submit lay-filter="field-query">
                            <i class="layui-icon layui-icon-search"></i>
                            查询
                        </button>
                        <button type="reset" class="pear-btn pear-btn-md">
                            <i class="layui-icon layui-icon-refresh"></i>
                            重置
                        </button>
                    </div>
            </form>
        </div>
    </div>

    <div class="layui-card">
        <div class="layui-card-body">
            <div id="field-group-tabs" class="layui-tab layui-tab-brief field-group-tabs" lay-filter="field-group-tab" style="margin:0;display:{{ count($groups) > 1 ? 'block' : 'none' }};">
                <ul class="layui-tab-title">
                    @foreach($groups as $group)
                    <li class="{{ $group === $currentGroup ? 'layui-this' : '' }}" data-group="{{ $group }}">{{ $group }}</li>
                    @endforeach
                </ul>
            </div>
            <table id="field-table" lay-filter="field-table"></table>
        </div>
    </div>

    <script type="text/html" id="field-toolbar">
        <button class="pear-btn pear-btn-primary pear-btn-md" lay-event="add">
            <i class="layui-icon layui-icon-add-1"></i>
            新增字段
        </button>
        <button class="pear-btn pear-btn-success pear-btn-md" lay-event="batchCopy">
            <i class="layui-icon layui-icon-file"></i>
            批量复制字段
        </button>
        <button class="pear-btn pear-btn-danger pear-btn-md" lay-event="batchRemove">
            <i class="layui-icon layui-icon-delete"></i>
            删除
        </button>
    </script>

    <script type="text/html" id="field-bar">
        @{{# if (d.source === 'table') { }}
        <button class="pear-btn pear-btn-success pear-btn-sm" lay-event="copyOne" title="复制字段" style="padding:0 6px;margin-right:4px;"><i class="layui-icon layui-icon-file"></i> 复制</button>
        <button class="pear-btn pear-btn-primary pear-btn-sm" lay-event="tableEdit" title="编辑表字段" aria-label="编辑" style="padding:0 6px;margin-right:4px;"><i class="layui-icon layui-icon-edit"></i></button>
        <button class="pear-btn pear-btn-danger pear-btn-sm" lay-event="tableRemove" title="从字段列表移除" aria-label="删除" style="padding:0 6px;"><i class="layui-icon layui-icon-delete"></i></button>
        @{{# } else { }}
        <button class="pear-btn pear-btn-success pear-btn-sm" lay-event="copyOne" title="复制字段" style="padding:0 6px;margin-right:4px;"><i class="layui-icon layui-icon-file"></i> 复制</button>
        <button class="pear-btn pear-btn-primary pear-btn-sm" lay-event="edit" title="编辑字段" aria-label="编辑" style="padding:0 6px;margin-right:4px;"><i class="layui-icon layui-icon-edit"></i></button>
        <button class="pear-btn pear-btn-danger pear-btn-sm" lay-event="remove" title="删除字段" aria-label="删除" style="padding:0 6px;"><i class="layui-icon layui-icon-delete"></i></button>
        @{{# } }}
    </script>

    <script type="text/html" id="field-status">
        <input type="checkbox" name="status" value="@{{ d.source === 'table' ? 'table:' + d.name : d.id }}" lay-skin="switch" lay-text="启用|停用" lay-filter="field-status" @{{ d.status == 1 ? 'checked' : '' }}>
    </script>

    <script type="text/html" id="field-required">
        <input type="checkbox" name="required" value="@{{ d.source === 'table' ? 'table:' + d.name : d.id }}" lay-skin="switch" lay-text="是|否" lay-filter="field-toggle" data-field="required" @{{ d.required == 1 ? 'checked' : '' }}>
    </script>

    <script type="text/html" id="field-unique">
        @{{# if (d.object === 'global') { }}
        —
        @{{# } else { }}
        <input type="checkbox" name="unique" value="@{{ d.source === 'table' ? 'table:' + d.name : d.id }}" lay-skin="switch" lay-text="是|否" lay-filter="field-toggle" data-field="unique" @{{ d.unique == 1 ? 'checked' : '' }}>
        @{{# } }}
    </script>

    <script type="text/html" id="field-list">
        @{{# if (d.object === 'global') { }}
        —
        @{{# } else { }}
        <input type="checkbox" name="list" value="@{{ d.source === 'table' ? 'table:' + d.name : d.id }}" lay-skin="switch" lay-text="显示|隐藏" lay-filter="field-toggle" data-field="list" @{{ d.list == 1 ? 'checked' : '' }}>
        @{{# } }}
    </script>

    <script type="text/html" id="field-sort">
        <i class="layui-icon layui-icon-shrink-right field-drag" draggable="true" title="按住拖动排序" style="cursor:move;color:#999;margin-right:6px;"></i><span>@{{ d.sort }}</span>
    </script>

    <script src="/app/toolcms/component/layui/layui.js"></script>
    <script src="/app/toolcms/component/pear/pear.js"></script>
    <script>
        layui.use(["table", "form", "layer", "jquery"], function() {
            let table = layui.table;
            let form = layui.form;
            let $ = layui.jquery;
            let layer = layui.layer;
            const PRIMARY_KEY = "id";
            const MODULE_PATH = "/app/toolcms/admin/field/";
            let currentObject = "{{ $currentObject }}";
            let currentGroup = @json($currentGroup);
            let groupsByObject = @json($groupsByObject);

            let cols = [
                [
                    {type: 'checkbox'},
                    {type: 'numbers', title: 'ID', width: 80, align: 'center'},
                    {title: '字段名称', field: 'label', align: 'left'},
                    {title: '字段标识', field: 'name', align: 'left'},
                    {title: '分组', field: 'group', align: 'center'},
                    {title: '来源', field: 'source', align: 'center', templet: function(d) {
                        return d.source === 'table' ? '表字段' : '自定义';
                    }},
                    {title: '类型', field: 'type_label', align: 'center'},
                    {title: '必填', field: 'required', width: 90, align: 'center', templet: '#field-required'},
                    {title: '唯一', field: 'unique', width: 90, align: 'center', templet: '#field-unique'},
                    {title: '列表', field: 'list', width: 100, align: 'center', templet: '#field-list'},
                    {title: '排序', field: 'sort', width: 110, align: 'center', templet: '#field-sort'},
                    {title: '状态', field: 'status', width: 100, align: 'center', templet: '#field-status'},
                    {title: '操作', toolbar: '#field-bar', width: 180, align: 'center'}
                ]
            ];

            function bindSortDrag() {
                let $tbody = $('#field-table').nextAll('.layui-table-view').first().find('.layui-table-body tbody');
                if (!$tbody.length) {
                    $tbody = $('#field-table').closest('.layui-table-view').find('.layui-table-body tbody');
                }
                $tbody.off('.fielddrag');
                let dragRow = null;

                $tbody.on('dragstart.fielddrag', '.field-drag', function(e) {
                    dragRow = $(this).closest('tr')[0];
                    if (!dragRow) { return; }
                    e.originalEvent.dataTransfer.effectAllowed = 'move';
                    try {
                        e.originalEvent.dataTransfer.setData('text/plain', dragRow.getAttribute('data-index') || '');
                    } catch (err) {}
                });

                $tbody.on('dragover.fielddrag', function(e) {
                    if (!dragRow) { return; }
                    e.preventDefault();
                    let target = $(e.target).closest('tr')[0];
                    if (!target || target === dragRow) { return; }
                    let rect = target.getBoundingClientRect();
                    if (e.originalEvent.clientY < rect.top + rect.height / 2) {
                        $(target).before(dragRow);
                    } else {
                        $(target).after(dragRow);
                    }
                });

                $tbody.on('drop.fielddrag', function(e) {
                    e.preventDefault();
                    if (dragRow) { saveSortOrder($tbody); }
                    dragRow = null;
                });

                $tbody.on('dragend.fielddrag', function() {
                    dragRow = null;
                });
            }

            function saveSortOrder($tbody) {
                let cache = table.cache['field-table'] || [];
                let items = [];
                $tbody.find('tr').each(function() {
                    let data = cache[parseInt(this.getAttribute('data-index'), 10)];
                    if (!data) { return; }
                    items.push({
                        key: data.source === 'table' ? 'table:' + data.name : String(data.id)
                    });
                });
                if (!items.length) { return; }

                let loading = layer.load(2);
                $.ajax({
                    url: MODULE_PATH + 'sort',
                    data: {object: currentObject, items: JSON.stringify(items)},
                    dataType: 'json',
                    type: 'post',
                    success: function(result) {
                        layer.close(loading);
                        if (result.code === 0) {
                            layer.msg('排序已保存', {icon: 1, time: 1200});
                            refreshTable();
                        } else {
                            layer.msg(result.msg || '排序保存失败', {icon: 2});
                            refreshTable();
                        }
                    },
                    error: function() {
                        layer.close(loading);
                        layer.msg('排序保存失败，请检查接口', {icon: 2});
                        refreshTable();
                    }
                });
            }

            function searchLabel() {
                return ($('input[name="label"]').val() || '').trim();
            }

            function renderGroupTabs(groups) {
                groups = (groups && groups.length) ? groups.slice() : ['默认组'];
                if (groups.indexOf('默认组') === -1) {
                    groups.unshift('默认组');
                }
                if (groups.indexOf(currentGroup) === -1) {
                    currentGroup = '默认组';
                }
                let $title = $('#field-group-tabs .layui-tab-title').empty();
                groups.forEach(function(group) {
                    $('<li>')
                        .attr('data-group', group)
                        .addClass(group === currentGroup ? 'layui-this' : '')
                        .text(group)
                        .appendTo($title);
                });
                $('#field-group-tabs').css('display', groups.length > 1 ? 'block' : 'none');
            }

            function reloadTable() {
                table.reload('field-table', {
                    page: {curr: 1},
                    where: {object: currentObject, group: currentGroup, label: searchLabel()}
                });
            }

            function renderTable() {
                table.render({
                    elem: "#field-table",
                    url: MODULE_PATH + 'index',
                    where: {object: currentObject, group: currentGroup},
                    page: {limit: 100, limits: [10, 20, 30, 40, 50, 100]},
                    cols: cols,
                    skin: 'line',
                    toolbar: '#field-toolbar',
                    defaultToolbar: [{
                        title: '刷新',
                        layEvent: 'refresh',
                        icon: 'layui-icon-refresh',
                    }, 'filter', 'print', 'exports'],
                    done: function () {
                        bindSortDrag();
                    }
                });
            }
            renderGroupTabs(groupsByObject[currentObject] || ['默认组']);
            renderTable();

            // 作用对象切换
            $('.layui-tab-title li[data-object]').on('click', function() {
                currentObject = $(this).data('object');
                $('.layui-tab-title li[data-object]').removeClass('layui-this');
                $(this).addClass('layui-this');
                currentGroup = '默认组';
                renderGroupTabs(groupsByObject[currentObject] || ['默认组']);
                $('input[name="label"]').val('');
                reloadTable();
            });

            // 字段组切换（默认组 / 英文版 / ...）
            $('#field-group-tabs .layui-tab-title').on('click', 'li', function() {
                currentGroup = String($(this).attr('data-group') || '默认组');
                $('#field-group-tabs .layui-tab-title li').removeClass('layui-this');
                $(this).addClass('layui-this');
                reloadTable();
            });

            table.on('tool(field-table)', function(obj) {
                if (obj.event === 'remove') {
                    doRemove([obj.data[PRIMARY_KEY]]);
                } else if (obj.event === 'edit') {
                    edit(obj);
                } else if (obj.event === 'tableEdit') {
                    editTable(obj.data);
                } else if (obj.event === 'tableRemove') {
                    doRemoveTable([obj.data.name]);
                } else if (obj.event === 'copyOne') {
                    copyFields([obj.data.id]);
                }
            });

            table.on('toolbar(field-table)', function(obj) {
                if (obj.event === 'add') {
                    add();
                } else if (obj.event === 'refresh') {
                    refreshTable();
                } else if (obj.event === 'batchCopy') {
                    let data = table.checkStatus('field-table').data;
                    if (!data.length) {
                        layer.msg('请先勾选要复制的字段', {icon: 3, time: 1200});
                        return false;
                    }
                    copyFields(data.map(function(item) { return item.id; }));
                } else if (obj.event === 'batchRemove') {
                    batchRemove(obj);
                }
            });

            form.on('submit(field-query)', function(data) {
                table.reload('field-table', {
                    page: {curr: 1},
                    where: {object: currentObject, group: currentGroup, label: data.field.label || ''}
                });
                return false;
            });

            function doRemove(ids) {
                layer.confirm('确定要删除?删除字段会同时清除该字段的全部数据。', {icon: 3, title: '提示'}, function(index) {
                    layer.close(index);
                    let loading = layer.load();
                    $.ajax({
                        url: MODULE_PATH + 'delete',
                        data: {id: ids},
                        dataType: 'json',
                        type: 'post',
                        success: function(result) {
                            layer.close(loading);
                            if (result.code === 0) {
                                layer.msg(result.msg, {icon: 1}, refreshTable);
                            } else {
                                layer.msg(result.msg, {icon: 2});
                            }
                        }
                    });
                });
            }

            function editTable(data) {
                layer.open({
                    type: 2,
                    title: '编辑表字段',
                    shade: 0.1,
                    area: ['820px', '86%'],
                    content: MODULE_PATH + 'editTable?object=' + encodeURIComponent(currentObject) + '&name=' + encodeURIComponent(data.name)
                });
            }

            function doRemoveTable(names) {
                layer.confirm('确定要从字段列表移除所选原生表字段？只会隐藏显示记录，不会删除数据库列，也不会影响文章数据。', {icon: 3, title: '提示'}, function(index) {
                    layer.close(index);
                    let loading = layer.load();
                    $.ajax({
                        url: MODULE_PATH + 'deleteTable',
                        data: {object: currentObject, names: names},
                        dataType: 'json',
                        type: 'post',
                        success: function(result) {
                            layer.close(loading);
                            if (result.code === 0) {
                                layer.msg(result.msg, {icon: 1}, refreshTable);
                            } else {
                                layer.msg(result.msg, {icon: 2});
                            }
                        },
                        error: function() {
                            layer.close(loading);
                            layer.msg('请求失败，请检查接口', {icon: 2});
                        }
                    });
                });
            }

            function batchRemove(obj) {
                let checkStatus = table.checkStatus('field-table');
                let data = checkStatus.data;
                if (data.length === 0) {
                    layer.msg('未选中数据', {icon: 3, time: 1000});
                    return false;
                }
                let ids = data.filter(function(item) {
                    return item.source !== 'table';
                }).map(function(item) { return item.id; });
                let tableNames = data.filter(function(item) {
                    return item.source === 'table';
                }).map(function(item) { return item.name; });
                if (!ids.length && !tableNames.length) {
                    layer.msg('没有可删除的字段', {icon: 3, time: 1200});
                    return false;
                }
                let message = [];
                if (ids.length) {
                    message.push('删除 ' + ids.length + ' 个自定义字段（会同时清除字段数据）');
                }
                if (tableNames.length) {
                    message.push('从字段列表移除 ' + tableNames.length + ' 个原生表字段（数据库列保留）');
                }
                layer.confirm('确定要执行？' + message.join('；') + '。', {icon: 3, title: '提示'}, function(index) {
                    layer.close(index);
                    let pending = (ids.length ? 1 : 0) + (tableNames.length ? 1 : 0);
                    let done = function(result) {
                        pending--;
                        if (result.code !== 0) {
                            layer.msg(result.msg, {icon: 2});
                            pending = 0;
                            return;
                        }
                        if (pending === 0) {
                            layer.msg('操作完成', {icon: 1}, refreshTable);
                        }
                    };
                    if (ids.length) {
                        $.ajax({
                            url: MODULE_PATH + 'delete',
                            data: {id: ids},
                            dataType: 'json',
                            type: 'post',
                            success: done,
                            error: function() {
                                layer.msg('请求失败，请检查接口', {icon: 2});
                            }
                        });
                    }
                    if (tableNames.length) {
                        $.ajax({
                            url: MODULE_PATH + 'deleteTable',
                            data: {object: currentObject, names: tableNames},
                            dataType: 'json',
                            type: 'post',
                            success: done,
                            error: function() {
                                layer.msg('请求失败，请检查接口', {icon: 2});
                            }
                        });
                    }
                });
            }

            function copyFields(ids) {
                let html = '<div style="padding:20px 24px 8px;">'
                    + '<div class="layui-form-item"><label class="layui-form-label">字段后缀</label>'
                    + '<div class="layui-input-block"><input id="copy-suffix" class="layui-input" value="_en" placeholder="如 _en"></div></div>'
                    + '<div class="layui-form-item"><label class="layui-form-label">新字段组</label>'
                    + '<div class="layui-input-block"><input id="copy-group" class="layui-input" value="" placeholder="如 英文版"></div></div>'
                    + '<div class="layui-word-aux" style="margin-left:110px;">复制后的字段标识会加上后缀，并放入新的字段组；内容编辑页会按组显示标签页。</div>'
                    + '</div>';
                layer.open({
                    type: 1,
                    title: '批量复制字段',
                    area: ['500px', 'auto'],
                    content: html,
                    btn: ['复制', '取消'],
                    yes: function(index, layero) {
                        let suffix = (layero.find('#copy-suffix').val() || '').trim();
                        let group = (layero.find('#copy-group').val() || '').trim();
                        if (!suffix || !/^[a-zA-Z0-9_]+$/.test(suffix)) {
                            layer.msg('后缀只能使用字母、数字、下划线', {icon: 3});
                            return false;
                        }
                        if (!group) {
                            layer.msg('请填写新字段组名称', {icon: 3});
                            return false;
                        }
                        let loading = layer.load();
                        $.ajax({
                            url: MODULE_PATH + 'copy',
                            data: {
                                object: currentObject,
                                ids: ids,
                                suffix: suffix,
                                group: group
                            },
                            dataType: 'json',
                            type: 'post',
                            success: function(result) {
                                layer.close(loading);
                                if (result.code === 0) {
                                    layer.close(index);
                                    let groups = (result.data && result.data.groups) ? result.data.groups : [];
                                    if (groups.length) {
                                        groupsByObject[currentObject] = groups;
                                        if (groups.indexOf(group) !== -1) {
                                            currentGroup = group;
                                        }
                                        renderGroupTabs(groups);
                                        layer.msg(result.msg, {icon: 1}, reloadTable);
                                    } else {
                                        layer.msg(result.msg, {icon: 1}, refreshTable);
                                    }
                                } else {
                                    layer.msg(result.msg, {icon: 2});
                                }
                            },
                            error: function() {
                                layer.close(loading);
                                layer.msg('请求失败，请检查接口', {icon: 2});
                            }
                        });
                    }
                });
            }

            window.refreshTable = function() {
                table.reloadData('field-table', {
                    scrollPos: "fixed",
                    done: function (res, curr) {
                        bindSortDrag();
                        if (curr > 1 && res.data && !res.data.length) {
                            curr = curr - 1;
                            table.reloadData('field-table', {
                                page: {curr: curr}
                            });
                        }
                    }
                });
            }

            function add() {
                layer.open({
                    type: 2,
                    title: '新增字段',
                    shade: 0.1,
                    area: ['820px', '86%'],
                    content: MODULE_PATH + 'add?object=' + currentObject
                });
            }

            function edit(obj) {
                layer.open({
                    type: 2,
                    title: '编辑字段',
                    shade: 0.1,
                    area: ['820px', '86%'],
                    content: MODULE_PATH + 'edit/' + obj.data[PRIMARY_KEY]
                });
            }

            form.on('switch(field-status)', function(obj) {
                let key = obj.value;
                let status = obj.elem.checked ? 1 : 0;
                $.ajax({
                    url: MODULE_PATH + 'status',
                    data: {object: currentObject, key: key, status: status},
                    dataType: 'json',
                    type: 'post',
                    success: function(result) {
                        if (result.code === 0) {
                            layer.msg(result.msg, {icon: 1, time: 1000});
                        } else {
                            layer.msg(result.msg, {icon: 2, time: 1000}, refreshTable);
                        }
                    },
                    error: function() {
                        layer.msg('请求失败，请检查接口', {icon: 2, time: 1000}, refreshTable);
                    }
                });
            });
            form.on('switch(field-toggle)', function(obj) {
                let key = obj.value;
                let field = obj.elem.getAttribute('data-field');
                let value = obj.elem.checked ? 1 : 0;
                $.ajax({
                    url: MODULE_PATH + 'toggle',
                    data: {object: currentObject, key: key, field: field, value: value},
                    dataType: 'json',
                    type: 'post',
                    success: function(result) {
                        if (result.code === 0) {
                            layer.msg(result.msg || '已更新', {icon: 1, time: 1000});
                        } else {
                            layer.msg(result.msg || '设置失败', {icon: 2, time: 1500}, refreshTable);
                        }
                    },
                    error: function() {
                        layer.msg('请求失败，请检查接口', {icon: 2, time: 1500}, refreshTable);
                    }
                });
            });
        });
    </script>
</body>
</html>


