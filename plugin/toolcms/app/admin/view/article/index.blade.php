<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $modelName ?? '文章' }}管理</title>
    <meta name="renderer" content="webkit">
    <meta http-equiv="X-UA-Compatible" content="IE=edge,chrome=1">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, minimum-scale=1.0, maximum-scale=1.0, user-scalable=0">
    <link rel="stylesheet" href="/app/toolcms/component/pear/css/pear.css" />
    <link rel="stylesheet" href="/app/toolcms/admin/css/reset.css?v=20261122i" />
    <style>
        .article-actions { display: flex; align-items: center; justify-content: center; gap: 6px; }
        .article-actions .pear-btn { flex: none; padding: 0 8px; margin: 0; }
    </style>
</head>
<body class="pear-container">
    <div class="layui-card">
        <div class="layui-card-body">
            <form class="layui-form top-search-from" action="">
                <div class="layui-form-item layui-inline">
                        <label class="layui-form-label">模糊搜索</label>
                        <div class="layui-input-inline">
                            <input type="text" name="keyword" placeholder="请输入{{ $modelName ?? '文章' }}标题/内容" class="layui-input">
                        </div>
                    </div>
                    <div class="layui-form-item layui-inline">
                        <label class="layui-form-label">分类</label>
                        <div class="layui-input-inline">
                            <select name="category_id">
                                <option value="">全部分类</option>
                                @foreach($categories as $category)
                                <option value="{{$category->id}}">{{$category->name}}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="layui-form-item layui-inline">
                        <label class="layui-form-label">标签</label>
                        <div class="layui-input-inline">
                            <select name="tag_id">
                                <option value="">全部标签</option>
                                @if(isset($tags))
                                    @foreach($tags as $tag)
                                    <option value="{{$tag->id}}">{{$tag->name}}</option>
                                    @endforeach
                                @endif
                            </select>
                        </div>
                    </div>
                    <div class="layui-form-item layui-inline">
                        <label class="layui-form-label">作者</label>
                        <div class="layui-input-inline">
                            <select name="author_id">
                                <option value="">全部作者</option>
                                @if(isset($authors))
                                    @foreach($authors as $author)
                                    <option value="{{$author->id}}">{{$author->username}}</option>
                                    @endforeach
                                @endif
                            </select>
                        </div>
                    </div>
                    <div class="layui-form-item layui-inline">
                        <button class="pear-btn pear-btn-md pear-btn-primary" lay-submit lay-filter="article-query">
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
            <table id="article-table" lay-filter="article-table"></table>
        </div>
    </div>

    <script type="text/html" id="article-toolbar">
        <button class="pear-btn pear-btn-primary pear-btn-md" lay-event="add">
            <i class="layui-icon layui-icon-add-1"></i>
            新增
        </button>
        <button class="pear-btn pear-btn-success pear-btn-md" lay-event="move">
            <i class="layui-icon layui-icon-transfer"></i>
            移动
        </button>
        <button class="pear-btn pear-btn-danger pear-btn-md" lay-event="batchRemove">
            <i class="layui-icon layui-icon-delete"></i>
            删除
        </button>
    </script>

    <script type="text/html" id="article-bar">
        <div class="article-actions">
            <button class="pear-btn pear-btn-primary pear-btn-sm" lay-event="edit" title="编辑"><i class="layui-icon layui-icon-edit"></i></button>
            <button class="pear-btn pear-btn-success pear-btn-sm" lay-event="move" title="移动"><i class="layui-icon layui-icon-transfer"></i></button>
            <button class="pear-btn pear-btn-danger pear-btn-sm" lay-event="remove" title="删除"><i class="layui-icon layui-icon-delete"></i></button>
        </div>
    </script>

    <script type="text/html" id="article-top">
        <input type="checkbox" name="is_top" value="@{{d.id}}" lay-skin="switch" lay-text="是|否" lay-filter="article-top" @{{ d.is_top == 1 ? 'checked' : '' }}>
    </script>

    <script type="text/html" id="article-recommend">
        <input type="checkbox" name="is_recommend" value="@{{d.id}}" lay-skin="switch" lay-text="是|否" lay-filter="article-recommend" @{{ d.is_recommend == 1 ? 'checked' : '' }}>
    </script>

    <script type="text/html" id="article-status">
        <input type="checkbox" name="status" value="@{{d.id}}" lay-skin="switch" lay-text="显示|隐藏" lay-filter="article-status" @{{ d.status == 1 ? 'checked' : '' }}>
    </script>

    <script type="text/html" id="article-createTime">
        @{{layui.util.toDateString(d.created_at, 'yyyy-MM-dd HH:mm:ss')}}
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
            const MODULE_PATH = @json(rtrim($adminBase ?? '/app/toolcms/admin/article', '/') . '/');
            const CATEGORY_OPTIONS = @json($categoryOptions ?? []);
            const CATEGORY_DEPTHS = {};
            (Array.isArray(CATEGORY_OPTIONS) ? CATEGORY_OPTIONS : []).forEach(function(item) {
                CATEGORY_DEPTHS[String(item.id)] = Number(item.depth || 0);
            });
            const LIST_FIELDS = @json($listFields ?? []);
            const NATIVE_LIST = @json($nativeList ?? []);
            const MODEL_KEY = @json($modelKey ?? 'article');
            const MODEL_NAME = @json($modelName ?? '文章');
            // 表头参数
            let baseCols = [[
                {type: "checkbox"},
                {title: "ID", field: "id", align: "center", width: 80, sort: true, nativeField: "id"},
                {title: "标题", field: "title", align: "left", nativeField: "title", templet: function(d){ return '<a href="'+d.url+'" target="_blank">'+layui.util.escape(d.title)+'</a>'; }},
                {title: "分类", field: "category_name", align: "center", nativeField: "category_id", templet: function(d){
                    return d.category_name ? '<a href="javascript:;" class="pear-text-primary category-filter" data-id="'+d.category_id+'">'+layui.util.escape(d.category_name)+'</a>' : '-';
                }},
                {title: "标签", field: "tags", align: "center", nativeField: "tags", templet: function(d){
                    if(!d.tags || d.tags.length === 0) return '-';
                    return d.tags.map(function(tag){ return '<span class="layui-badge layui-bg-blue tag-filter" data-id="'+tag.id+'" style="cursor:pointer;">'+layui.util.escape(tag.name)+'</span>'; }).join(' ');
                }},
                {title: "作者", field: "author_name", align: "center", nativeField: "user_id", templet: function(d){
                    return d.author_name ? '<a href="javascript:;" class="pear-text-primary author-filter" data-id="'+d.user_id+'">'+layui.util.escape(d.author_name)+'</a>' : '-';
                }},
                {title: "置顶", field: "is_top", align: "center", templet: '#article-top', width: 100, nativeField: "is_top"},
                {title: "推荐", field: "is_recommend", align: "center", templet: '#article-recommend', width: 100, nativeField: "is_recommend"},
                {title: "状态", field: "status", align: "center", templet: '#article-status', width: 100, nativeField: "status"},
                {title: "浏览量", field: "views", align: "center", width: 100, nativeField: "views"},
                {title: "创建时间", field: "created_at", align: "center", templet: '#article-createTime', width: 180, nativeField: "created_at"},
                {title: "操作", toolbar: '#article-bar', align: 'center', width: 200, fixed: 'right'}
            ]];
            let cols = [baseCols[0].filter(function(col) {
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
            // 渲染表格
            function renderTable() {
                table.render({
                    elem: "#article-table",
                    url: MODULE_PATH + "index",
                    page: true,
                    cols: cols,
                    skin: "line",
                    toolbar: "#article-toolbar",
                    defaultToolbar: [{
                        title: "刷新",
                        layEvent: "refresh",
                        icon: "layui-icon-refresh",
                    }, "filter", "print", "exports"],
                    done: function () {}
                });
            }
            renderTable();
            // 工具条事件
            table.on("tool(article-table)", function(obj) {
                if (obj.event === "remove") {
                    doRemove(obj.data[PRIMARY_KEY]);
                } else if (obj.event === "edit") {
                    edit(obj);
                } else if (obj.event === "move") {
                    moveArticles([obj.data[PRIMARY_KEY]]);
                }
            });
            // toolbar事件
            table.on("toolbar(article-table)", function(obj) {
                if (obj.event === "add") {
                    add();
                } else if (obj.event === "refresh") {
                    refreshTable();
                } else if (obj.event === "move") {
                    batchMove(obj);
                } else if (obj.event === "batchRemove") {
                    batchRemove(obj);
                }
            });
            // 查询事件
            form.on("submit(article-query)", function(data) {
                table.reload("article-table", {
                    page: {curr: 1},
                    where: data.field
                });
                return false;
            });
            window.remove = function(obj) {
                doRemove([obj.data[PRIMARY_KEY]]);
            }
            window.batchRemove = function(obj) {
                let data = table.checkStatus(obj.config.id).data;
                if (data.length === 0) {
                    layer.msg("未选中数据", {icon: 3, time: 1000});
                    return false;
                }
                let ids = data.map(function(item){ return item.id; });
                doRemove(ids);
            }
            window.batchMove = function(obj) {
                let data = table.checkStatus(obj.config.id).data;
                if (data.length === 0) {
                    layer.msg("请先勾选要移动的内容", {icon: 3, time: 1000});
                    return false;
                }
                moveArticles(data.map(function(item){ return item.id; }));
            }
            // 移动文章：单个和多个共用同一个目标分类弹窗
            function moveArticles(ids) {
                let list = (Array.isArray(ids) ? ids : [ids]).map(function(id) {
                    return parseInt(id, 10);
                }).filter(function(id) {
                    return id > 0;
                });
                list = Array.from(new Set(list));
                if (list.length === 0) {
                    layer.msg("请先勾选要移动的内容", {icon: 3, time: 1000});
                    return;
                }

                let options = '<option value="">请选择目标分类</option>';
                (Array.isArray(CATEGORY_OPTIONS) ? CATEGORY_OPTIONS : []).forEach(function(item) {
                    options += '<option value="' + item.id + '">' + layui.util.escape(item.name) + '</option>';
                });

                let optionCount = (Array.isArray(CATEGORY_OPTIONS) ? CATEGORY_OPTIONS.length : 0) + 1;
                let dropdownHeight = Math.min(300, optionCount * 40);
                let compactHeight = 210;
                let expandedHeight = Math.min(520, Math.max(340, 190 + dropdownHeight));
                let moveLayerIndex = 0;

                let html = '<div class="layui-form" lay-filter="article-move-form" style="padding:22px 24px 8px;">'
                    + '<div class="layui-form-item">'
                    + '<label class="layui-form-label">目标分类</label>'
                    + '<div class="layui-input-block">'
                    + '<select id="article-move-category">' + options + '</select>'
                    + '</div></div></div>';

                moveLayerIndex = layer.open({
                    type: 1,
                    title: "移动内容（已选 " + list.length + " 篇）",
                    area: ["460px", compactHeight + "px"],
                    content: html,
                    btn: ["确定移动", "取消"],
                    success: function(layero) {
                        form.render("select");
                        layero.find("#article-move-category").next(".layui-form-select").find("dd[lay-value]").each(function() {
                            let depth = Number(CATEGORY_DEPTHS[String($(this).attr("lay-value") || "")]);
                            if (depth > 0) {
                                $(this).css("padding-left", (10 + depth * 18) + "px")
                                    .html('<span style="color:#c0c4cc;margin-right:4px;">├</span>' + $(this).html());
                            }
                        });

                        let selectBox = layero.find("#article-move-category").next(".layui-form-select");
                        let resizeMoveLayer = function(height) {
                            let windowHeight = $(window).height() || 0;
                            let targetHeight = Math.min(height, Math.max(compactHeight, windowHeight - 20));
                            let targetTop = Math.max(10, Math.round((windowHeight - targetHeight) / 2));
                            if (layer.style) {
                                layer.style(moveLayerIndex, {
                                    height: targetHeight + "px",
                                    top: targetTop + "px"
                                });
                            }
                        };
                        let expandMoveLayer = function() {
                            resizeMoveLayer(expandedHeight);
                        };
                        let collapseMoveLayer = function() {
                            resizeMoveLayer(compactHeight);
                        };

                        selectBox.on("click", function(e) {
                            if ($(e.target).closest("dd[lay-value]").length) {
                                return;
                            }
                            expandMoveLayer();
                        });
                        selectBox.find(".layui-input").on("focus", expandMoveLayer);
                        selectBox.find("dd[lay-value]").on("click", function() {
                            setTimeout(collapseMoveLayer, 0);
                        });
                        layero.find("#article-move-category").on("change", function() {
                            setTimeout(collapseMoveLayer, 0);
                        });
                    },
                    yes: function(index, layero) {
                        let categoryId = parseInt(layero.find("#article-move-category").val(), 10);
                        if (!categoryId) {
                            layer.msg("请选择目标分类", {icon: 3});
                            return;
                        }
                        let loading = layer.load(2);
                        $.ajax({
                            url: MODULE_PATH + "move",
                            data: {id: list, category_id: categoryId},
                            dataType: "json",
                            type: "post",
                            success: function(res) {
                                layer.close(loading);
                                if (res.code === 0) {
                                    layer.close(index);
                                    layer.msg(res.msg, {icon: 1}, refreshTable);
                                } else {
                                    layer.msg(res.msg, {icon: 2});
                                }
                            },
                            error: function() {
                                layer.close(loading);
                                layer.msg("请求失败，请重试", {icon: 2});
                            }
                        });
                    }
                });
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
            // 刷新表格
            window.refreshTable = function() {
                table.reloadData("article-table", {
                    scrollPos: "fixed",
                    done: function (res, curr) {
                        if (curr > 1 && res.data && !res.data.length) {
                            curr = curr - 1;
                            table.reloadData("article-table", {
                                page: {curr: curr}
                            });
                        }
                    }
                });
            }
            // 在后台选项卡中打开页面（无选项卡环境时退回新窗口）
            function openPageInTab(id, title, url) {
                let p = window.parent;
                if (p !== window && p.layui && p.layui.admin && typeof p.layui.admin.addTab === "function" &&
                    p.document.querySelector(".layui-tab-title")) {
                    p.layui.admin.addTab(id, title, url);
                } else {
                    window.open(url, "_blank");
                }
            }
            // 新增
            function add() {
                openPageInTab("toolcms-content-add-" + MODEL_KEY, "新增" + MODEL_NAME, MODULE_PATH + "add");
            }
            // 编辑
            function edit(obj) {
                openPageInTab("toolcms-article-edit-" + obj.data[PRIMARY_KEY], "编辑" + MODEL_NAME, MODULE_PATH + "edit/" + obj.data[PRIMARY_KEY]);
            }
            // 状态switch事件
            form.on('switch(article-top)', function(obj) {
                let id = obj.value;
                let status = obj.elem.checked ? 1 : 0;
                $.ajax({
                    url: MODULE_PATH + 'change-status',
                    data: {id: id, field: 'is_top', value: status},
                    dataType: 'json',
                    type: 'post',
                    success: function(result) {
                        if (result.code === 0) {
                            layer.msg(result.msg, {icon: 1});
                        } else {
                            layer.msg(result.msg, {icon: 2});
                            $(obj.elem).prop('checked', !obj.elem.checked);
                            form.render();
                        }
                    }
                });
            });
            form.on('switch(article-recommend)', function(obj) {
                let id = obj.value;
                let status = obj.elem.checked ? 1 : 0;
                $.ajax({
                    url: MODULE_PATH + 'change-status',
                    data: {id: id, field: 'is_recommend', value: status},
                    dataType: 'json',
                    type: 'post',
                    success: function(result) {
                        if (result.code === 0) {
                            layer.msg(result.msg, {icon: 1});
                        } else {
                            layer.msg(result.msg, {icon: 2});
                            $(obj.elem).prop('checked', !obj.elem.checked);
                            form.render();
                        }
                    }
                });
            });
            form.on('switch(article-status)', function(obj) {
                let id = obj.value;
                let status = obj.elem.checked ? 1 : 0;
                $.ajax({
                    url: MODULE_PATH + 'change-status',
                    data: {id: id, field: 'status', value: status},
                    dataType: 'json',
                    type: 'post',
                    success: function(result) {
                        if (result.code === 0) {
                            layer.msg(result.msg, {icon: 1});
                        } else {
                            layer.msg(result.msg, {icon: 2});
                            $(obj.elem).prop('checked', !obj.elem.checked);
                            form.render();
                        }
                    }
                });
            });
            // 分类/标签/作者筛选点击事件
            $(document).on('click', '.category-filter', function(){
                var id = $(this).data('id');
                $('select[name=category_id]').val(id);
                form.render('select');
                table.reload('article-table', {
                    where: {
                        category_id: id,
                        tag_id: $('select[name=tag_id]').val(),
                        author_id: $('select[name=author_id]').val(),
                        keyword: $('input[name=keyword]').val()
                    },
                    page: {curr: 1}
                });
            });
            $(document).on('click', '.tag-filter', function(){
                var id = $(this).data('id');
                $('select[name=tag_id]').val(id);
                form.render('select');
                table.reload('article-table', {
                    where: {
                        tag_id: id,
                        category_id: $('select[name=category_id]').val(),
                        author_id: $('select[name=author_id]').val(),
                        keyword: $('input[name=keyword]').val()
                    },
                    page: {curr: 1}
                });
            });
            $(document).on('click', '.author-filter', function(){
                var id = $(this).data('id');
                $('select[name=author_id]').val(id);
                form.render('select');
                table.reload('article-table', {
                    where: {
                        author_id: id,
                        category_id: $('select[name=category_id]').val(),
                        tag_id: $('select[name=tag_id]').val(),
                        keyword: $('input[name=keyword]').val()
                    },
                    page: {curr: 1}
                });
            });
        });
    </script>
</body>
</html>


