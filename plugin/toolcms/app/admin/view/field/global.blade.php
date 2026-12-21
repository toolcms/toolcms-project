<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>全局字段</title>
    <meta name="renderer" content="webkit">
    <meta http-equiv="X-UA-Compatible" content="IE=edge,chrome=1">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, minimum-scale=1.0, maximum-scale=1.0, user-scalable=0">
    <link rel="stylesheet" href="/app/toolcms/component/pear/css/pear.css" />
</head>
<body>
    <form class="layui-form" id="global-field-form" action="">
        <div class="mainBox">
            <div class="main-container">
                <fieldset class="layui-elem-field layui-field-title">
                    <legend>全局字段 <span class="layui-word-aux">共 {{ $globalFieldCount }} 个字段</span></legend>
                </fieldset>
                <blockquote class="layui-elem-quote layui-quote-nm">
                    全局字段对所有页面生效。模板中通过 <code>$site.fields.字段名</code> 读取，例如 <code>$site.fields.domain</code>；域名字段用于 canonical 与 og:url，当前页面绝对地址用 <code>$site.canonical</code> 输出。
                </blockquote>

                @if(trim(strip_tags($fieldHtml)) === '' || strpos($fieldHtml, 'data-toolcms-field') === false)
                <blockquote class="layui-elem-quote layui-quote-nm">还没有全局字段，请先新增字段定义。</blockquote>
                <a href="/app/toolcms/admin/field/add?object=global" class="pear-btn pear-btn-primary pear-btn-sm">
                    <i class="layui-icon layui-icon-add-1"></i>
                    新增全局字段
                </a>
                @else
                {!! $fieldHtml !!}
                @endif
            </div>
        </div>

        @if(strpos($fieldHtml, 'data-toolcms-field') !== false)
        <div class="bottom">
            <div class="layui-fluid">
                <button type="submit" class="pear-btn pear-btn-primary pear-btn-sm" lay-submit lay-filter="global-field-save">
                    <i class="layui-icon layui-icon-ok"></i>
                    保存
                </button>
                <a href="/app/toolcms/admin/field/index?object=global" class="pear-btn pear-btn-default pear-btn-sm">管理字段定义</a>
                <a href="/app/toolcms/admin/field/add?object=global" class="pear-btn pear-btn-default pear-btn-sm">
                    <i class="layui-icon layui-icon-add-1"></i>
                    新增全局字段
                </a>
            </div>
        </div>
        @endif
    </form>

    <script src="/app/toolcms/component/layui/layui.js"></script>
    <script src="/app/toolcms/component/pear/pear.js"></script>
    {!! $fieldScript !!}
    <script>
        layui.use(['form', 'element', 'jquery', 'layer'], function() {
            let form = layui.form;
            let element = layui.element;
            let $ = layui.jquery;
            let layer = layui.layer;

            element.render('tab');

            form.on('submit(global-field-save)', function() {
                if (window.ToolcmsFields) {
                    window.ToolcmsFields.sync();
                }
                let payload = {};
                $('#global-field-form').serializeArray().forEach(function(item) {
                    if (item.name.slice(-2) === '[]') {
                        let key = item.name.slice(0, -2);
                        payload[key] = payload[key] || [];
                        payload[key].push(item.value);
                    } else {
                        payload[item.name] = item.value;
                    }
                });
                let loading = layer.load();
                $.ajax({
                    url: '/app/toolcms/admin/field/global',
                    data: payload,
                    dataType: 'json',
                    type: 'post',
                    success: function(result) {
                        layer.close(loading);
                        layer.msg(result.msg, {icon: result.code === 0 ? 1 : 2, time: 1200});
                    },
                    error: function() {
                        layer.close(loading);
                        layer.msg('保存失败', {icon: 2});
                    }
                });
                return false;
            });
        });
    </script>
</body>
</html>
