<!DOCTYPE html>
<html>

<head>
    @php($contentEditor = \plugin\toolcms\app\admin\service\EditorManager::activeInfo())
    <meta charset="utf-8">
    <title>编辑{{ $modelName ?? '文章' }}</title>
    <meta name="renderer" content="webkit">
    <meta http-equiv="X-UA-Compatible" content="IE=edge,chrome=1">
    <meta name="viewport"
        content="width=device-width, initial-scale=1.0, minimum-scale=1.0, maximum-scale=1.0, user-scalable=0">
    <link rel="stylesheet" href="/app/toolcms/component/pear/css/pear.css" />
    {!! \plugin\toolcms\app\admin\service\EditorManager::assetsHtml() !!}
    <style>
        .editormd-fullscreen {
            z-index: 19891017;
        }
        .article-tabs {
            padding: 0 15px 15px;
        }
        .article-tabs .layui-tab-title li {
            padding: 0 14px;
        }
        .article-tabs .layui-tab-content {
            padding-top: 12px;
        }
    </style>
</head>

<body>
    <form class="layui-form" action="">
        <div class="mainBox">
            <div class="main-container article-tabs">
                <div class="layui-tab layui-tab-brief" lay-filter="article-tabs">
                    @php
                        $defaultFieldHtml = $fieldGroups['默认组'] ?? '';
                        unset($fieldGroups['默认组']);
                    @endphp
                    <ul class="layui-tab-title">
                        <li class="layui-this">默认字段</li>
                        @foreach($fieldGroups as $group => $html)
                        <li>{{ $group }}</li>
                        @endforeach
                        @if(!empty($pluginFormHtml))
                        <li>插件字段</li>
                        @endif
                    </ul>
                    <div class="layui-tab-content">
                        <div class="layui-tab-item layui-show">
                            @include('article._default', ['article' => $article])
                            {!! $defaultFieldHtml !!}
                        </div>
                        @foreach($fieldGroups as $group => $html)
                        <div class="layui-tab-item">
                            {!! $html !!}
                        </div>
                        @endforeach
                        @if(!empty($pluginFormHtml))
                        <div class="layui-tab-item">
                            {!! $pluginFormHtml !!}
                        </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
        <div class="bottom">
            <div class="layui-input-block" style="margin-left:125px;">
                <button type="submit" class="pear-btn pear-btn-primary pear-btn-sm" lay-submit=""
                    lay-filter="article-update">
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

    <script src="/app/toolcms/user-assets/js/jquery.min.js"></script>
    <script>
        window.Zepto = window.Zepto || window.jQuery;
    </script>
    <script src="/app/toolcms/component/layui/layui.js"></script>
    <script src="/app/toolcms/component/pear/pear.js"></script>
    <script>
        layui.use(['form', 'element', 'select', 'layer', 'jquery', 'upload'], function() {
            let form = layui.form;
            let element = layui.element;
            let select = layui.select;
            let layer = layui.layer;
            let upload = layui.upload;
            let $ = layui.jquery;

            element.render('tab', 'article-tabs');

            const MODULE_PATH = @json(rtrim($adminBase ?? '/app/toolcms/admin/article', '/'));
            // 保存成功后关闭当前选项卡并刷新文章列表
            function backToArticleList() {
                let p = window.parent;
                if (p !== window && p.layui && p.layui.admin) {
                    let iframes = p.document.querySelectorAll("iframe");
                    for (let i = 0; i < iframes.length; i++) {
                        let src = iframes[i].getAttribute("src") || "";
                        if (src.indexOf(MODULE_PATH + "/index") > -1) {
                            iframes[i].src = src;
                        }
                    }
                    if (typeof p.layui.admin.closeCurrentTab === "function") {
                        p.layui.admin.closeCurrentTab();
                        return;
                    }
                }
                location.href = MODULE_PATH + "/index";
            }

            // 缩略图上传
            upload.render({
                elem: '#thumb-upload',
                url: '/app/toolcms/admin/upload/image',
                acceptMime: 'image/gif,image/jpeg,image/jpg,image/png,image/webp',
                field: 'editormd-image-file',
                done: function(res) {
                    if (res.success === 1) {
                        $('#thumb-preview').attr('src', res.url).show();
                        $('input[name="thumb"]').val(res.url);
                    } else {
                        layer.msg(res.message || '上传失败', { icon: 2 });
                    }
                }
            });

            // 监听提交
            form.on('submit(article-update)', function(data) {
                if (window.ToolcmsFields) { window.ToolcmsFields.sync(); }
                (function (formEl) {
                var arrayKeys = {};
                    [].forEach.call(formEl.querySelectorAll('input[name],select[name],textarea[name]'), function (el) {
                        if (!el.name || el.name.indexOf('f_') !== 0) { return; }
                        if ((el.type === 'checkbox' || el.type === 'radio') && !el.checked) { return; }
                        var key = el.name.slice(-2) === '[]' ? el.name.slice(0, -2) : el.name;
                        if (el.name.slice(-2) === '[]') {
                            if (!arrayKeys[key]) { arrayKeys[key] = true; data.field[key] = []; }
                            data.field[key].push(el.value);
                        } else {
                            data.field[key] = el.value;
                        }
                    });
                })(data.form || data.elem.form);
                // 将编辑器的当前内容赋值给表单
                data.field.content = window.ToolcmsEditor.getValue('editor');
                @if(!empty($contentEditor['has_editor']) && empty($contentEditor['is_markdown']))
                data.field.type = 2;
                @endif

                // 处理复选框
                data.field.is_top = data.field.is_top ? 1 : 0;
                data.field.is_recommend = data.field.is_recommend ? 1 : 0;
                data.field.status = data.field.status ? 1 : 0;

                // 发送请求
                $.ajax({
                    url: MODULE_PATH + '/update/{{ $article->id }}',
                    data: data.field,
                    dataType: 'json',
                    type: 'post',
                    success: function(result) {
                        if (result.code === 0) {
                            layer.msg(result.msg, {
                                icon: 1,
                                time: 1000
                            }, function() {
                                backToArticleList();
                            });
                        } else {
                            layer.alert(result.msg, {
                                icon: 2,
                                title: '无法保存'
                            });
                        }
                    }
                });
                return false;
            });
        });
    </script>
    {!! $fieldScript !!}
</body>

</html>
