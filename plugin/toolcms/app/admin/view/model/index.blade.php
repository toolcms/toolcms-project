<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>模型管理</title>
    <meta name="renderer" content="webkit">
    <meta http-equiv="X-UA-Compatible" content="IE=edge,chrome=1">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, minimum-scale=1.0, maximum-scale=1.0, user-scalable=0">
    <link rel="stylesheet" href="/app/toolcms/component/pear/css/pear.css" />
</head>
<body class="pear-container">
    <div class="layui-card">
        <div class="layui-card-header">内容模型</div>
        <div class="layui-card-body">
            <div class="layui-word-aux" style="line-height:21px;">
                每个模型拥有独立的内容表和分类表。分类 ID 各自从 1 开始，分类 slug 全局唯一，所以内容 URL 不需要模型前缀。
                默认文章模型继续使用 <span style="font-family:ui-monospace,Consolas,monospace;">toolcms_articles</span> 和
                <span style="font-family:ui-monospace,Consolas,monospace;">toolcms_categories</span>，旧数据与旧链接保持不变。
            </div>
            <div style="margin-top:14px;">
                <table id="model-table" lay-filter="model-table"></table>
            </div>
        </div>
    </div>

    <script type="text/html" id="model-toolbar">
        <button class="pear-btn pear-btn-primary pear-btn-sm" lay-event="add"><i class="layui-icon layui-icon-add-1"></i> 新增模型</button>
    </script>

    <script type="text/html" id="model-status">
        <input type="checkbox" name="status" value="@{{d.key}}" lay-skin="switch" lay-text="启用|停用" lay-filter="model-status" @{{ d.status == 1 ? 'checked' : '' }} @{{ d.is_default == 1 ? 'disabled' : '' }}>
    </script>

    <script type="text/html" id="model-actions">
        <button class="pear-btn pear-btn-primary pear-btn-xs" lay-event="edit">编辑</button>
        <button class="pear-btn pear-btn-xs" lay-event="content">内容</button>
        <button class="pear-btn pear-btn-xs" lay-event="category">分类</button>
        <button class="pear-btn pear-btn-xs" lay-event="fields">字段</button>
        @{{# if(d.is_default != 1){ }}
        <button class="pear-btn pear-btn-danger pear-btn-xs" lay-event="delete">删除</button>
        @{{# } }}
    </script>

    <script src="/app/toolcms/component/layui/layui.js"></script>
    <script src="/app/toolcms/component/pear/pear.js"></script>
    <script>
        layui.use(["table", "form", "layer", "jquery"], function () {
            let table = layui.table;
            let form = layui.form;
            let layer = layui.layer;
            let $ = layui.jquery;

            table.render({
                elem: "#model-table",
                url: "/app/toolcms/admin/model/getList",
                toolbar: "#model-toolbar",
                defaultToolbar: [],
                page: false,
                cols: [[
                    {title: "模型", field: "name", width: 150},
                    {title: "标识", field: "key", width: 120, templet: function (d) {
                        return '<span style="font-family:ui-monospace,Consolas,monospace;">' + d.key + '</span>';
                    }},
                    {title: "内容表", field: "content_table", minWidth: 190, templet: function (d) {
                        return '<span style="font-family:ui-monospace,Consolas,monospace;font-size:12px;">' + d.content_table + '</span>';
                    }},
                    {title: "分类表", field: "category_table", minWidth: 210, templet: function (d) {
                        return '<span style="font-family:ui-monospace,Consolas,monospace;font-size:12px;">' + d.category_table + '</span>';
                    }},
                    {title: "内容数", field: "content_count", width: 90, align: "right", templet: function (d) {
                        return '<span style="font-family:ui-monospace,Consolas,monospace;">' + d.content_count + '</span>';
                    }},
                    {title: "分类数", field: "category_count", width: 90, align: "right", templet: function (d) {
                        return '<span style="font-family:ui-monospace,Consolas,monospace;">' + d.category_count + '</span>';
                    }},
                    {title: "状态", field: "status", width: 110, align: "center", templet: "#model-status"},
                    {title: "排序", field: "sort", width: 80, align: "right"},
                    {title: "操作", toolbar: "#model-actions", width: 270, fixed: "right"}
                ]]
            });

            function openForm(title, data) {
                data = data || {};
                let isEdit = !!data.key;
                let html = '<form class="layui-form" lay-filter="model-form" style="padding:20px 24px 4px;">'
                    + '<div class="layui-form-item"><label class="layui-form-label">模型名称</label><div class="layui-input-block">'
                    + '<input type="text" name="name" class="layui-input" value="' + (data.name || '') + '" placeholder="例如：产品" lay-verify="required"></div></div>'
                    + '<div class="layui-form-item"><label class="layui-form-label">模型标识</label><div class="layui-input-block">'
                    + '<input type="text" name="key" class="layui-input" value="' + (data.key || '') + '" placeholder="例如：product" lay-verify="required" ' + (isEdit ? 'readonly' : '') + '>'
                    + '<div class="layui-word-aux">小写字母开头，只能使用字母、数字、下划线；标识决定表名，创建后不可修改。</div></div></div>'
                    + '<div class="layui-form-item"><label class="layui-form-label">菜单图标</label><div class="layui-input-block">'
                    + '<input type="text" name="icon" class="layui-input" value="' + (data.icon || 'layui-icon-file') + '" placeholder="layui-icon-file"></div></div>'
                    + '<div class="layui-form-item"><label class="layui-form-label">排序</label><div class="layui-input-block">'
                    + '<input type="number" name="sort" class="layui-input" value="' + (data.sort || 0) + '"></div></div>'
                    + '<div class="layui-form-item"><label class="layui-form-label">列表模板</label><div class="layui-input-block">'
                    + '<input type="text" name="list_template" class="layui-input" value="' + (data.list_template || '') + '" placeholder="留空使用主题默认"></div></div>'
                    + '<div class="layui-form-item"><label class="layui-form-label">详情模板</label><div class="layui-input-block">'
                    + '<input type="text" name="detail_template" class="layui-input" value="' + (data.detail_template || '') + '" placeholder="留空使用主题默认"></div></div>'
                    + '<div class="layui-form-item"><label class="layui-form-label">分类模板</label><div class="layui-input-block">'
                    + '<input type="text" name="category_template" class="layui-input" value="' + (data.category_template || '') + '" placeholder="留空使用主题默认"></div></div>'
                    + '</form>';
                layer.open({
                    type: 1,
                    title: title,
                    area: ["560px", "640px"],
                    content: html,
                    btn: ["保存", "取消"],
                    success: function () {
                        form.render();
                    },
                    yes: function (index, layero) {
                        let payload = {};
                        layero.find("form").serializeArray().forEach(function (item) {
                            payload[item.name] = item.value;
                        });
                        payload.key = data.key || payload.key;
                        if (!payload.key) {
                            layer.msg("模型标识不能为空", {icon: 3});
                            return;
                        }
                        $.post(isEdit ? "/app/toolcms/admin/model/update" : "/app/toolcms/admin/model/save", payload, function (res) {
                            if (res.code === 0) {
                                layer.close(index);
                                layer.msg(res.msg || "保存成功", {icon: 1});
                                table.reload("model-table");
                            } else {
                                layer.msg(res.msg || "保存失败", {icon: 2});
                            }
                        }, "json");
                    }
                });
            }

            table.on("toolbar(model-table)", function (obj) {
                if (obj.event === "add") {
                    openForm("新增模型");
                }
            });

            table.on("tool(model-table)", function (obj) {
                let d = obj.data;
                if (obj.event === "edit") {
                    openForm("编辑模型", d);
                } else if (obj.event === "content") {
                    let url = d.is_default == 1 ? "/app/toolcms/admin/article/index" : "/app/toolcms/admin/content/" + d.key + "/index";
                    openPageInTab("toolcms-model-content-" + d.key, d.name + "管理", url);
                } else if (obj.event === "category") {
                    let url = d.is_default == 1 ? "/app/toolcms/admin/category/index" : "/app/toolcms/admin/category/" + d.key + "/index";
                    openPageInTab("toolcms-model-category-" + d.key, d.name + "分类", url);
                } else if (obj.event === "fields") {
                    window.location.href = "/app/toolcms/admin/field/index?object=" + encodeURIComponent(d.is_default == 1 ? "article" : "content:" + d.key);
                } else if (obj.event === "delete") {
                    layer.confirm("删除模型会同时删除空的内容表和分类表，确定删除「" + d.name + "」？", function (index) {
                        $.post("/app/toolcms/admin/model/delete", {key: d.key}, function (res) {
                            layer.close(index);
                            layer.msg(res.msg || (res.code === 0 ? "删除成功" : "删除失败"), {icon: res.code === 0 ? 1 : 2});
                            if (res.code === 0) {
                                table.reload("model-table");
                            }
                        }, "json");
                    });
                }
            });

            form.on("switch(model-status)", function (obj) {
                $.post("/app/toolcms/admin/model/status", {
                    key: obj.value,
                    status: obj.elem.checked ? 1 : 0
                }, function (res) {
                    if (res.code !== 0) {
                        layer.msg(res.msg || "操作失败", {icon: 2});
                        obj.elem.checked = !obj.elem.checked;
                        form.render("checkbox");
                    }
                }, "json");
            });

            function openPageInTab(id, title, url) {
                if (window.parent && window.parent !== window && typeof window.parent.openPageInTab === "function") {
                    window.parent.openPageInTab(id, title, url);
                } else {
                    window.location.href = url;
                }
            }
        });
    </script>
</body>
</html>
