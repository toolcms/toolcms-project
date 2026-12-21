<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>单页管理</title>
    <meta name="renderer" content="webkit">
    <meta http-equiv="X-UA-Compatible" content="IE=edge,chrome=1">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, minimum-scale=1.0, maximum-scale=1.0, user-scalable=0">
    <link rel="stylesheet" href="/app/toolcms/component/pear/css/pear.css" />
    <link rel="stylesheet" href="/app/toolcms/admin/css/reset.css?v=20261122i" />
</head>
<body class="pear-container">
    <div class="layui-card">
        <div class="layui-card-body">
            <form class="layui-form top-search-from" action="">
                <div class="layui-form-item layui-inline">
                        <label class="layui-form-label">模糊搜索</label>
                        <div class="layui-input-inline">
                            <input type="text" name="keyword" placeholder="页面标题/别名/内容" class="layui-input">
                        </div>
                    </div>
                    <div class="layui-form-item layui-inline">
                        <label class="layui-form-label">状态</label>
                        <div class="layui-input-inline">
                            <select name="status">
                                <option value="">全部状态</option>
                                <option value="1">显示</option>
                                <option value="0">隐藏</option>
                            </select>
                        </div>
                    </div>
                    <div class="layui-form-item layui-inline">
                        <button class="pear-btn pear-btn-md pear-btn-primary" lay-submit lay-filter="page-query">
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
            <table id="page-table" lay-filter="page-table"></table>
        </div>
    </div>

    <script type="text/html" id="page-toolbar">
        <button class="pear-btn pear-btn-primary pear-btn-md" lay-event="add">
            <i class="layui-icon layui-icon-add-1"></i>
            新增单页
        </button>
        <button class="pear-btn pear-btn-danger pear-btn-md" lay-event="batchRemove">
            <i class="layui-icon layui-icon-delete"></i>
            删除
        </button>
    </script>

    <script type="text/html" id="page-bar">
        <a class="pear-btn pear-btn-primary pear-btn-sm" href="@{{d.url}}" target="_blank" title="访问" aria-label="访问" style="padding:0 7px;margin-right:4px;display:inline-flex;align-items:center;justify-content:center;"><i class="layui-icon layui-icon-link"></i></a>
        <button class="pear-btn pear-btn-primary pear-btn-sm" lay-event="edit" title="编辑" aria-label="编辑" style="padding:0 7px;margin-right:4px;"><i class="layui-icon layui-icon-edit"></i></button>
        <button class="pear-btn pear-btn-danger pear-btn-sm" lay-event="remove" title="删除" aria-label="删除" style="padding:0 7px;"><i class="layui-icon layui-icon-delete"></i></button>
    </script>

    <script type="text/html" id="page-status">
        <input type="checkbox" name="status" value="@{{d.id}}" lay-skin="switch" lay-text="显示|隐藏" lay-filter="page-status" @{{ d.status == 1 ? 'checked' : '' }}>
    </script>

    <script type="text/html" id="page-updated">
        @{{ d.updated_at ? layui.util.toDateString(d.updated_at, 'yyyy-MM-dd HH:mm:ss') : '-' }}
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
            const MODULE_PATH = "/app/toolcms/admin/page/";
            const LIST_FIELDS = @json($listFields ?? []);
            const NATIVE_LIST = @json($nativeList ?? []);

            let baseCols = [
                {type: "checkbox"},
                {title: "ID", field: "id", align: "center", width: 70, sort: true, nativeField: "id"},
                {title: "页面标题", field: "title", align: "left", nativeField: "title", templet: function(d){
                    return '<a href="' + d.url + '" target="_blank">' + layui.util.escape(d.title) + '</a>';
                }},
                {title: "别名", field: "slug", align: "left", width: 180, nativeField: "slug"},
                {title: "类型", field: "type_text", align: "center", width: 100, nativeField: "type"},
                {title: "排序", field: "sort", align: "center", width: 80, nativeField: "sort"},
                {title: "状态", field: "status", align: "center", templet: "#page-status", width: 100, nativeField: "status"},
                {title: "更新时间", field: "updated_at", align: "center", templet: "#page-updated", width: 180, nativeField: "updated_at"},
                {title: "操作", toolbar: "#page-bar", align: "center", width: 180}
            ];
            let cols = [baseCols.filter(function(col) {
                return !col.nativeField || NATIVE_LIST[col.nativeField] !== 0;
            })];
            LIST_FIELDS.forEach(function(field) {
                if (field.fixed) return;
                cols[0].splice(cols[0].length - 1, 0, {
                    title: field.label,
                    field: 'field_' + field.name,
                    align: 'left',
                    minWidth: 110,
                    templet: function(d) {
                        return layui.util.escape(d['field_' + field.name] || '—');
                    }
                });
            });

            function renderTable() {
                table.render({
                    elem: "#page-table",
                    url: MODULE_PATH + "index",
                    page: true,
                    cols: cols,
                    skin: "line",
                    toolbar: "#page-toolbar",
                    defaultToolbar: [{
                        title: "刷新",
                        layEvent: "refresh",
                        icon: "layui-icon-refresh",
                    }, "filter", "print", "exports"],
                    done: function() {}
                });
            }
            renderTable();

            table.on("tool(page-table)", function(obj) {
                if (obj.event === "remove") {
                    doRemove(obj.data[PRIMARY_KEY]);
                } else if (obj.event === "edit") {
                    edit(obj.data[PRIMARY_KEY]);
                }
            });

            table.on("toolbar(page-table)", function(obj) {
                if (obj.event === "add") {
                    add();
                } else if (obj.event === "refresh") {
                    refreshTable();
                } else if (obj.event === "batchRemove") {
                    batchRemove(obj);
                }
            });

            form.on("submit(page-query)", function(data) {
                table.reload("page-table", {
                    page: {curr: 1},
                    where: data.field
                });
                return false;
            });

            form.on("switch(page-status)", function(obj) {
                let loading = layer.load();
                $.ajax({
                    url: MODULE_PATH + "change-status",
                    data: {id: obj.value, field: "status", value: obj.elem.checked ? 1 : 0},
                    dataType: "json",
                    type: "post",
                    success: function(res) {
                        layer.close(loading);
                        if (res.code === 0) {
                            layer.msg(res.msg, {icon: 1, time: 1000});
                        } else {
                            layer.msg(res.msg, {icon: 2});
                            obj.elem.checked = !obj.elem.checked;
                            form.render("checkbox");
                        }
                    },
                    error: function() {
                        layer.close(loading);
                        layer.msg("状态修改失败", {icon: 2});
                        obj.elem.checked = !obj.elem.checked;
                        form.render("checkbox");
                    }
                });
            });

            function add() {
                layer.open({
                    type: 2,
                    title: "新增单页",
                    content: MODULE_PATH + "add",
                    area: ["min(1000px, 95%)", "min(900px, 95%)"],
                    maxmin: true
                });
            }

            function edit(id) {
                layer.open({
                    type: 2,
                    title: "编辑单页",
                    content: MODULE_PATH + "edit/" + id,
                    area: ["min(1000px, 95%)", "min(900px, 95%)"],
                    maxmin: true
                });
            }

            function batchRemove(obj) {
                let data = table.checkStatus(obj.config.id).data;
                if (data.length === 0) {
                    layer.msg("未选中数据", {icon: 3, time: 1000});
                    return false;
                }
                doRemove(data.map(function(item){ return item.id; }));
            }

            function doRemove(ids) {
                layer.confirm("确定删除?", {icon: 3, title: "提示"}, function(index) {
                    layer.close(index);
                    let loading = layer.load();
                    $.ajax({
                        url: MODULE_PATH + "delete",
                        data: {id: ids},
                        dataType: "json",
                        type: "post",
                        success: function(res) {
                            layer.close(loading);
                            if (res.code === 0) {
                                layer.msg(res.msg, {icon: 1}, refreshTable);
                            } else {
                                layer.msg(res.msg, {icon: 2});
                            }
                        }
                    });
                });
            }

            window.refreshTable = function() {
                table.reloadData("page-table", {
                    scrollPos: "fixed",
                    done: function(res, curr) {
                        if (curr > 1 && res.data && !res.data.length) {
                            curr = curr - 1;
                            table.reloadData("page-table", {page: {curr: curr}});
                        }
                    }
                });
            };
        });
    </script>
</body>
</html>


