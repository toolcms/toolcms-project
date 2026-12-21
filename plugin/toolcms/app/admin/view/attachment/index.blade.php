<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>TOOLCMS 附件管理</title>
    <meta name="renderer" content="webkit">
    <meta http-equiv="X-UA-Compatible" content="IE=edge,chrome=1">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, minimum-scale=1.0, maximum-scale=1.0, user-scalable=0">
    <link rel="stylesheet" href="/app/toolcms/component/pear/css/pear.css" />
    <link rel="stylesheet" href="/app/toolcms/admin/css/reset.css?v=20261122i" />
</head>
<body class="pear-container">
    <div class="layui-card">
        <div class="layui-card-body">
            <form class="layui-form top-search-from" lay-filter="attachment-search">
                    <div class="layui-form-item layui-inline">
                        <label class="layui-form-label">分类</label>
                        <div class="layui-input-inline">
                            <select name="article_category">
                                <option value="">全部分类</option>
                                @foreach($articleCategories as $category)
                                    <option value="{{ $category['id'] }}">{{ str_repeat('　', $category['depth'] ?? 0) }}{{ $category['name'] }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="layui-form-item layui-inline">
                        <label class="layui-form-label">关键词</label>
                        <div class="layui-input-inline">
                            <input type="text" name="keyword" value="" class="layui-input" placeholder="文件名或目录">
                        </div>
                    </div>
                    <div class="layui-form-item layui-inline">
                        <label class="layui-form-label">扩展名</label>
                        <div class="layui-input-inline">
                            <input type="text" name="ext" value="" class="layui-input" placeholder="jpg,png,webp">
                        </div>
                    </div>
                    <div class="layui-form-item layui-inline">
                        <label class="layui-form-label">目录</label>
                        <div class="layui-input-inline">
                            <input type="text" name="dir" value="" class="layui-input" placeholder="img/20261119">
                        </div>
                    </div>
                    <div class="layui-form-item layui-inline">
                        <button class="layui-btn" lay-submit lay-filter="attachment-query">
                            <i class="layui-icon layui-icon-search"></i>查询
                        </button>
                        <button type="reset" class="layui-btn layui-btn-primary" lay-submit lay-filter="attachment-reset">
                            <i class="layui-icon layui-icon-refresh"></i>重置
                        </button>
                    </div>
            </form>
        </div>
    </div>

    <div class="layui-card">
        <div class="layui-card-body">
            <table id="attachment-table" lay-filter="attachment-table"></table>
        </div>
    </div>

    <script type="text/html" id="attachment-toolbar">
        <button type="button" class="pear-btn pear-btn-primary pear-btn-md" id="attachment-upload">
            <i class="layui-icon layui-icon-upload"></i>上传附件
        </button>
        <button type="button" class="pear-btn pear-btn-danger pear-btn-md" lay-event="batchRemove">
            <i class="layui-icon layui-icon-delete"></i>删除
        </button>
    </script>
    <script type="text/html" id="attachment-bar">
        <a class="layui-btn layui-btn-xs layui-btn-normal" href="@{{ d.url }}" target="_blank">查看</a>
        <button type="button" class="layui-btn layui-btn-xs layui-btn-primary" lay-event="copy">复制地址</button>
        <button type="button" class="layui-btn layui-btn-xs layui-btn-danger" lay-event="remove">删除</button>
    </script>
    <script type="text/html" id="attachment-name">
        @{{# if (["jpg","jpeg","png","gif","bmp","webp","avif","svg"].indexOf((d.ext || "").toLowerCase()) !== -1) { }}
        <img src="@{{ d.url }}" style="max-width:32px;max-height:32px;vertical-align:middle;margin-right:6px;">
        @{{# } }}
        <a href="@{{ d.url }}" target="_blank" style="color:#1e6fff;">@{{ layui.util.escape(d.name) }}</a>
    </script>

    <script src="/app/toolcms/component/layui/layui.js?v=2.8.12"></script>
    <script src="/app/toolcms/component/pear/pear.js"></script>
    <script src="/app/toolcms/admin/js/common.js?v=20261122h"></script>
    <script>
    layui.use(["table", "form", "common", "popup", "upload", "util"], function() {
        let table = layui.table;
        let form = layui.form;
        let $ = layui.$;
        let common = layui.common;
        let upload = layui.upload;
        let util = layui.util;
        let layer = layui.layer;
        const TABLE_ID = "attachment-table";
        const LIST_API = "/app/toolcms/admin/attachment/files";
        const DELETE_API = "/app/toolcms/admin/attachment/delete";
        const UPLOAD_API = "/app/toolcms/admin/attachment/upload";

        function formatSize(value) {
            value = Number(value || 0);
            if (value <= 0) return "0 B";
            let units = ["B", "KB", "MB", "GB", "TB"];
            let index = Math.floor(Math.log(value) / Math.log(1024));
            index = Math.min(index, units.length - 1);
            return (value / Math.pow(1024, index)).toFixed(index === 0 ? 0 : 2) + " " + units[index];
        }

        table.render({
            elem: "#" + TABLE_ID,
            url: LIST_API,
            page: true,
            limit: 20,
            limits: [10, 20, 50, 100],
            cols: [[
                {type: "checkbox", width: 50},
                {title: "文件名", field: "name", minWidth: 220, templet: "#attachment-name"},
                {title: "目录", field: "dir", minWidth: 130, templet: function(d) {
                    return util.escape(d.dir || "upload");
                }},
                {title: "大小", field: "file_size", width: 100, templet: function(d) {
                    return formatSize(d.file_size);
                }},
                {title: "类型", field: "mime_type", minWidth: 140, hide: true},
                {title: "尺寸", field: "image_width", width: 110, templet: function(d) {
                    return d.image_width && d.image_height ? d.image_width + " × " + d.image_height : "—";
                }},
                {title: "修改时间", field: "created_at", width: 170},
                {title: "操作", toolbar: "#attachment-bar", width: 220, align: "center", fixed: "right"}
            ]],
            skin: "line",
            size: "lg",
            toolbar: "#attachment-toolbar",
            defaultToolbar: [{title: "刷新", layEvent: "refresh", icon: "layui-icon-refresh"}, "filter", "print"],
            done: function() {
                layer.photos({photos: 'div[lay-id="attachment-table"]', anim: 5});
            }
        });

        upload.render({
            elem: "#attachment-upload",
            url: UPLOAD_API,
            field: "file",
            accept: "file",
            done: function(res) {
                if (res.code) {
                    return layui.popup.failure(res.msg || "上传失败");
                }
                layui.popup.success("上传成功", function() {
                    table.reload(TABLE_ID, {page: {curr: 1}});
                });
            },
            error: function() {
                layui.popup.failure("上传失败");
            }
        });

        form.on("submit(attachment-query)", function(data) {
            table.reload(TABLE_ID, {
                page: {curr: 1},
                where: data.field
            });
            return false;
        });

        form.on("submit(attachment-reset)", function() {
            $('select[name="article_category"]').val("");
            form.render("select", "attachment-search");
            table.reload(TABLE_ID, {
                page: {curr: 1},
                where: {article_category: "", keyword: "", ext: "", dir: ""}
            });
            return false;
        });

        table.on("toolbar(attachment-table)", function(obj) {
            if (obj.event === "refresh") {
                table.reload(TABLE_ID);
            } else if (obj.event === "batchRemove") {
                let rows = table.checkStatus(TABLE_ID).data;
                if (!rows.length) {
                    return layui.popup.warning("未选中附件");
                }
                remove(rows.map(function(row) { return row.id; }));
            }
        });

        table.on("tool(attachment-table)", function(obj) {
            if (obj.event === "remove") {
                remove([obj.data.id]);
            } else if (obj.event === "copy") {
                copy(obj.data.url);
            }
        });

        function remove(ids) {
            layer.confirm("确定删除选中的附件文件？删除后不可恢复。", {icon: 3, title: "提示"}, function(index) {
                layer.close(index);
                let loading = layer.load();
                $.ajax({
                    url: DELETE_API,
                    type: "POST",
                    data: {ids: ids},
                    dataType: "json",
                    success: function(res) {
                        layer.close(loading);
                        if (res.code) {
                            return layui.popup.failure(res.msg || "删除失败");
                        }
                        layui.popup.success(res.msg || "删除成功", function() {
                            table.reload(TABLE_ID);
                        });
                    },
                    error: function() {
                        layer.close(loading);
                        layui.popup.failure("删除失败");
                    }
                });
            });
        }

        function copy(text) {
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(function() {
                    layer.msg("地址已复制");
                }).catch(function() {
                    fallbackCopy(text);
                });
                return;
            }
            fallbackCopy(text);
        }

        function fallbackCopy(text) {
            let textarea = document.createElement("textarea");
            textarea.value = text;
            textarea.style.position = "fixed";
            textarea.style.opacity = "0";
            document.body.appendChild(textarea);
            textarea.select();
            try {
                document.execCommand("copy");
                layer.msg("地址已复制");
            } catch (e) {
                layer.msg("复制失败，请手动选择地址");
            }
            document.body.removeChild(textarea);
        }
    });
    </script>
</body>
</html>



