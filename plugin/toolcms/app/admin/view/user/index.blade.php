<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>用户列表</title>
    <meta name="renderer" content="webkit">
    <meta http-equiv="X-UA-Compatible" content="IE=edge,chrome=1">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="/app/toolcms/component/pear/css/pear.css"/>
    <link rel="stylesheet" href="/app/toolcms/admin/css/reset.css?v=20261122i" />
</head>
<body class="pear-container">
<div class="layui-card">
    <div class="layui-card-body">
        <form class="layui-form top-search-from" lay-filter="user-search">
            <div class="layui-form-item">
                <label class="layui-form-label">关键词</label>
                <div class="layui-input-inline">
                    <input type="text" name="keyword" value="" class="layui-input" placeholder="用户名 / 昵称 / 邮箱 / 手机">
                </div>
                <button class="pear-btn pear-btn-md pear-btn-primary" lay-submit lay-filter="user-query">
                    <i class="layui-icon layui-icon-search"></i>查询
                </button>
                <button type="reset" class="pear-btn pear-btn-md" lay-submit lay-filter="user-reset">
                    <i class="layui-icon layui-icon-refresh"></i>重置
                </button>
            </div>
        </form>
    </div>
</div>

<div class="layui-card">
    <div class="layui-card-body">
        <table id="data-table" lay-filter="data-table"></table>
    </div>
</div>

<script type="text/html" id="user-toolbar">
    <button class="pear-btn pear-btn-primary pear-btn-md" lay-event="add">
        <i class="layui-icon layui-icon-add-1"></i>
        新增用户
    </button>
    <button class="pear-btn pear-btn-danger pear-btn-md" lay-event="batchRemove">
        <i class="layui-icon layui-icon-delete"></i>
        删除
    </button>
</script>

<script type="text/html" id="user-bar">
    <button class="pear-btn pear-btn-primary pear-btn-sm" lay-event="edit" title="编辑用户" aria-label="编辑" style="padding:0 5px;margin-right:4px;">
        <i class="layui-icon layui-icon-edit"></i> 编辑
    </button>
    <button class="pear-btn pear-btn-danger pear-btn-sm" lay-event="remove" title="删除用户" aria-label="删除" style="padding:0 5px;">
        <i class="layui-icon layui-icon-delete"></i> 删除
    </button>
</script>

<script src="/app/toolcms/component/layui/layui.js?v=2.8.12"></script>
<script src="/app/toolcms/component/pear/pear.js"></script>
<script>
    layui.use(["table", "form", "jquery", "util"], function () {
        let table = layui.table;
        let form = layui.form;
        let $ = layui.jquery;
        let util = layui.util;
        const LIST_FIELDS = @json($listFields ?? []);
        const NATIVE_LIST = @json($nativeList ?? []);

        let baseCols = [[
            {type: "checkbox"},
            {title: "ID", field: "id", align: "center", width: 80, sort: true, nativeField: "id"},
            {title: "用户名", field: "username", minWidth: 120, nativeField: "username"},
            {title: "昵称", field: "nickname", minWidth: 120, nativeField: "nickname"},
            {title: "邮箱", field: "email", minWidth: 180, nativeField: "email"},
            {title: "手机", field: "mobile", minWidth: 130, nativeField: "mobile"},
            {title: "后台角色", field: "roles", minWidth: 170, templet: function (d) {
                return d.roles
                    ? '<span class="layui-badge layui-bg-blue">' + util.escape(d.roles) + '</span>'
                    : '<span class="layui-badge layui-bg-gray">普通用户</span>';
            }},
            {title: "状态", field: "status", align: "center", width: 90, nativeField: "status", templet: function (d) {
                return Number(d.status) === 1
                    ? '<span class="layui-badge layui-bg-green">正常</span>'
                    : '<span class="layui-badge layui-bg-gray">禁用</span>';
            }},
            {title: "登录时间", field: "last_time", minWidth: 170, nativeField: "last_time"},
            {title: "注册时间", field: "created_at", minWidth: 170, nativeField: "created_at", templet: function (d) {
                return d.created_at ? util.toDateString(d.created_at, "yyyy-MM-dd HH:mm:ss") : "—";
            }}
        ]];
        let cols = [baseCols[0].filter(function (col) {
            return !col.nativeField || NATIVE_LIST[col.nativeField] !== 0;
        })];

        LIST_FIELDS.forEach(function (field) {
            if (field.fixed) return;
            cols[0].push({
                title: field.label,
                field: 'field_' + field.name,
                align: 'left',
                minWidth: 120,
                templet: function (d) {
                    return util.escape(d['field_' + field.name] || '—');
                }
            });
        });

        cols[0].push({
            title: '操作',
            toolbar: '#user-bar',
            align: 'center',
            width: 200,
            fixed: 'right'
        });

        table.render({
            elem: "#data-table",
            url: "/app/toolcms/admin/user/index",
            page: true,
            limit: 20,
            limits: [10, 20, 30, 40, 50, 100],
            cols: cols,
            skin: "line",
            size: "lg",
            toolbar: '#user-toolbar',
            text: {none: "暂无用户"},
            defaultToolbar: ["filter", "print", "exports"]
        });

        window.refreshTable = function () {
            table.reloadData('data-table', {
                scrollPos: "fixed",
                done: function (res, curr) {
                    if (curr > 1 && res.data && !res.data.length) {
                        table.reloadData('data-table', {page: {curr: curr - 1}});
                    }
                }
            });
        };

        table.on('tool(data-table)', function (obj) {
            if (obj.event === 'edit') {
                editUser(obj.data.id);
            } else if (obj.event === 'remove') {
                removeUsers([obj.data.id], obj.data.username);
            }
        });

        table.on('toolbar(data-table)', function (obj) {
            if (obj.event === 'add') {
                addUser();
            } else if (obj.event === 'batchRemove') {
                let data = table.checkStatus('data-table').data;
                if (!data.length) {
                    layui.layer.msg('请先勾选要删除的用户', {icon: 3, time: 1200});
                    return;
                }
                removeUsers(data.map(function (item) { return item.id; }));
            }
        });

        function userModalArea() {
            let height = Math.min(790, Math.max(600, window.innerHeight - 20));
            return ['820px', height + 'px'];
        }

        function addUser() {
            layui.layer.open({
                type: 2,
                title: '新增用户',
                shade: 0.1,
                area: userModalArea(),
                content: '/app/toolcms/admin/user/add'
            });
        }

        function editUser(id) {
            layui.layer.open({
                type: 2,
                title: '编辑用户',
                shade: 0.1,
                area: userModalArea(),
                content: '/app/toolcms/admin/user/edit/' + id
            });
        }

        function removeUsers(ids, username) {
            let message = username ? '确定删除用户「' + username + '」？' : '确定删除选中的 ' + ids.length + ' 个用户？';
            layui.layer.confirm(message + '删除后无法恢复。', {icon: 3, title: '提示'}, function (index) {
                layui.layer.close(index);
                let loading = layui.layer.load(2);
                $.ajax({
                    url: '/app/toolcms/admin/user/delete',
                    data: {id: ids},
                    dataType: 'json',
                    type: 'post',
                    success: function (result) {
                        layui.layer.close(loading);
                        if (result.code === 0) {
                            layui.layer.msg(result.msg, {icon: 1}, refreshTable);
                        } else {
                            layui.layer.msg(result.msg, {icon: 2});
                        }
                    },
                    error: function () {
                        layui.layer.close(loading);
                        layui.layer.msg('请求失败，请检查接口', {icon: 2});
                    }
                });
            });
        }

        form.on("submit(user-query)", function (data) {
            table.reload("data-table", {
                page: {curr: 1},
                where: data.field
            });
            return false;
        });

        form.on("submit(user-reset)", function () {
            table.reload("data-table", {
                page: {curr: 1},
                where: {keyword: ""}
            });
        });
    });
</script>
</body>
</html>


