<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>角色权限</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="/app/toolcms/component/pear/css/pear.css" />
</head>
<body class="pear-container">
<div class="layui-card">
    <div class="layui-card-body">
        <table id="role-table" lay-filter="role-table"></table>
    </div>
</div>
<script type="text/html" id="toolbar">
    <button class="pear-btn pear-btn-primary pear-btn-md" lay-event="add">
        <i class="layui-icon layui-icon-add-1"></i> 新增角色
    </button>
    <button class="pear-btn pear-btn-danger pear-btn-md" lay-event="batchRemove">
        <i class="layui-icon layui-icon-delete"></i> 删除
    </button>
</script>
<script type="text/html" id="bar">
    <button class="pear-btn pear-btn-primary pear-btn-sm" lay-event="edit">编辑</button>
    <button class="pear-btn pear-btn-danger pear-btn-sm" lay-event="remove">删除</button>
</script>
<script src="/app/toolcms/component/layui/layui.js?v=2.8.12"></script>
<script src="/app/toolcms/component/pear/pear.js"></script>
<script>
layui.use(['table', 'jquery', 'layer'], function () {
    var table = layui.table, $ = layui.$;
    var baseUrl = '/app/toolcms/admin/role';

    table.render({
        elem: '#role-table',
        url: baseUrl + '/index',
        page: false,
        cols: [[
            {type: 'checkbox'},
            {title: 'ID', field: 'id', width: 70, align: 'center'},
            {title: '角色', field: 'name', width: 160},
            {title: '说明', field: 'description', minWidth: 200},
            {title: '权限', field: 'permissions', minWidth: 320},
            {title: '状态', field: 'status', width: 90, align: 'center', templet: function (d) {
                return d.status === 1 ? '<span class="layui-badge layui-bg-green">启用</span>' : '<span class="layui-badge layui-bg-gray">停用</span>';
            }},
            {title: '操作', toolbar: '#bar', width: 150, align: 'center', fixed: 'right'}
        ]],
        skin: 'line',
        toolbar: '#toolbar'
    });

    function openForm(title, url) {
        layer.open({type: 2, title: title, area: ['760px', '86%'], content: url});
    }

    table.on('tool(role-table)', function (obj) {
        if (obj.event === 'edit') openForm('编辑角色', baseUrl + '/edit/' + obj.data.id);
        if (obj.event === 'remove') {
            layer.confirm('确定删除角色「' + obj.data.name + '」？', function (index) {
                $.post(baseUrl + '/delete', {id: [obj.data.id]}, function (res) {
                    layer.close(index);
                    layer.msg(res.msg, {icon: res.code === 0 ? 1 : 2});
                    if (res.code === 0) table.reloadData('role-table');
                }, 'json');
            });
        }
    });

    table.on('toolbar(role-table)', function (obj) {
        if (obj.event === 'add') openForm('新增角色', baseUrl + '/add');
        if (obj.event === 'batchRemove') {
            var rows = table.checkStatus('role-table').data;
            if (!rows.length) return layer.msg('请先选择角色', {icon: 3});
            layer.confirm('确定删除选中的 ' + rows.length + ' 个角色？', function (index) {
                $.post(baseUrl + '/delete', {id: rows.map(function (r) { return r.id; })}, function (res) {
                    layer.close(index);
                    layer.msg(res.msg, {icon: res.code === 0 ? 1 : 2});
                    if (res.code === 0) table.reloadData('role-table');
                }, 'json');
            });
        }
    });
});
</script>
</body>
</html>
