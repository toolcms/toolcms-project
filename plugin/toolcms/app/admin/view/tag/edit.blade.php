<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ isset($tag) && $tag ? '编辑标签' : '新增标签' }}</title>
    <meta name="renderer" content="webkit">
    <meta http-equiv="X-UA-Compatible" content="IE=edge,chrome=1">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, minimum-scale=1.0, maximum-scale=1.0, user-scalable=0">
    <link rel="stylesheet" href="/app/toolcms/component/pear/css/pear.css" />
</head>
<body>
<form class="layui-form" action="">
    <div class="mainBox">
        <div class="main-container">
            <div class="layui-form-item">
                <label class="layui-form-label">标签 ID</label>
                <div class="layui-input-block">
                    <input type="text" value="{{ isset($tag) && $tag ? $tag->id : '保存后自动生成' }}" readonly class="layui-input layui-disabled">
                </div>
            </div>
            <div class="layui-form-item">
                <label class="layui-form-label">标签名称</label>
                <div class="layui-input-block">
                    <input type="text" name="name" value="{{$tag->name ?? ''}}" lay-verify="required" placeholder="请输入标签名称" autocomplete="off" class="layui-input">
                </div>
            </div>
            
            <div class="layui-form-item">
                <label class="layui-form-label">标签别名</label>
                <div class="layui-input-block">
                    <input type="text" name="slug" value="{{$tag->slug ?? ''}}" placeholder="请输入别名，用于URL优化" autocomplete="off" class="layui-input">
                </div>
            </div>
            
            <div class="layui-form-item">
                <label class="layui-form-label">排序</label>
                <div class="layui-input-block">
                    <input type="number" name="sort" value="{{$tag->sort ?? 0}}" placeholder="请输入排序值，值越小越靠前" autocomplete="off" class="layui-input">
                </div>
            </div>

            <div class="layui-form-item">
                <label class="layui-form-label">文章数</label>
                <div class="layui-input-block">
                    <input type="number" name="count" value="{{$tag->count ?? 0}}" placeholder="使用该标签的文章数量" autocomplete="off" class="layui-input">
                </div>
            </div>
            
            <div class="layui-form-item">
                <label class="layui-form-label">状态</label>
                <div class="layui-input-block">
                    <input type="checkbox" name="status" value="1" lay-skin="switch" lay-text="显示|隐藏" {{isset($tag->status) && $tag->status == 1 ? 'checked' : ''}}>
                </div>
            </div>
            
            <div class="layui-form-item layui-form-text">
                <label class="layui-form-label">描述</label>
                <div class="layui-input-block">
                    <textarea name="description" placeholder="请输入标签描述" class="layui-textarea">{{$tag->description ?? ''}}</textarea>
                </div>
            </div>
            
            <div class="layui-form-item">
                <label class="layui-form-label">创建时间</label>
                <div class="layui-input-block">
                    <input type="text" name="created_at" value="{{ isset($tag) && $tag ? $tag->created_at : date('Y-m-d H:i:s') }}" placeholder="YYYY-MM-DD HH:MM:SS" autocomplete="off" class="layui-input">
                </div>
            </div>

            <div class="layui-form-item">
                <label class="layui-form-label">更新时间</label>
                <div class="layui-input-block">
                    <input type="text" name="updated_at" value="{{ isset($tag) && $tag ? $tag->updated_at : date('Y-m-d H:i:s') }}" placeholder="YYYY-MM-DD HH:MM:SS" autocomplete="off" class="layui-input">
                </div>
            </div>

            <input type="hidden" name="id" value="{{$tag->id ?? ''}}">
        </div>
        {!! $fieldHtml !!}
    </div>
    <div class="bottom">
        <div class="button-container">
            <button type="submit" class="pear-btn pear-btn-primary pear-btn-sm" lay-submit lay-filter="tag-save">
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
    layui.use(['form', 'element', 'jquery', 'layer'], function() {
        let form = layui.form;
        let $ = layui.jquery;
        let layer = layui.layer;
        
        let MODULE_PATH = "/app/toolcms/admin/tag/";

        form.on('submit(tag-save)', function(data) {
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
            let loading = layer.load();
            
            // 处理开关状态
            if (data.field.status === undefined) {
                data.field.status = 0;
            }
            
            $.ajax({
                url: MODULE_PATH + 'save',
                data: data.field,
                dataType: 'json',
                type: 'post',
                success: function(result) {
                    layer.close(loading);
                    if (result.code === 0) {
                        layer.msg(result.msg, {
                            icon: 1,
                            time: 1000
                        }, function() {
                            parent.layer.close(parent.layer.getFrameIndex(window.name));
                            parent.window.refresh();
                        });
                    } else {
                        layer.msg(result.msg, {
                            icon: 2,
                            time: 1000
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