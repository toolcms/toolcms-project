<!DOCTYPE html>
<html>
<head>
    @php($contentEditor = \plugin\toolcms\app\admin\service\EditorManager::activeInfo())
    <meta charset="utf-8">
    <title>{{ $isNew ? '新增单页' : '编辑单页' }}</title>
    <meta name="renderer" content="webkit">
    <meta http-equiv="X-UA-Compatible" content="IE=edge,chrome=1">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, minimum-scale=1.0, maximum-scale=1.0, user-scalable=0">
    <link rel="stylesheet" href="/app/toolcms/component/pear/css/pear.css" />
    {!! \plugin\toolcms\app\admin\service\EditorManager::assetsHtml() !!}
    <style>
        .editormd-fullscreen {
            z-index: 19891017;
        }
    </style>
</head>
<body>
    <form class="layui-form" action="">
        <div class="mainBox">
            <div class="main-container">
                <div class="layui-form-item">
                    <label class="layui-form-label">单页 ID</label>
                    <div class="layui-input-block">
                        <input type="text" value="{{ $page->id ?: '保存后自动生成' }}" readonly class="layui-input layui-disabled">
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">页面标题</label>
                    <div class="layui-input-block">
                        <input type="text" name="title" value="{{ $page->title }}" lay-verify="required"
                            placeholder="例如：关于我们、联系方式" autocomplete="off" class="layui-input">
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">URL 别名</label>
                    <div class="layui-input-block">
                        <input type="text" name="slug" value="{{ $page->slug ?? '' }}" placeholder="留空自动用标题生成，如 about"
                            autocomplete="off" class="layui-input">
                        <div class="layui-form-mid layui-word-aux" style="font-weight:400;">
                            @if (!$isNew)
                                页面链接：<a href="{{ $page->link() }}" target="_blank">{{ $page->link() }}</a>
                            @else
                                保存后按站点首页入口生成：根域名下为 /别名.html，应用模式下为 /app/toolcms/别名.html
                            @endif
                        </div>
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">单页模板</label>
                    <div class="layui-input-block">
                        <input type="text" name="theme" value="{{ $page->theme ?? '' }}" placeholder="留空使用主题默认 page 模板"
                            autocomplete="off" class="layui-input">
                        <div class="layui-form-mid layui-word-aux" style="font-weight:400;">可填当前主题内的模板名（不含 .php），例如 page-vip；也可直接填已安装主题目录名</div>
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">绑定域名 / URL</label>
                    <div class="layui-input-block">
                        <input type="text" name="domain" value="{{ $page->domain ?? '' }}" placeholder="留空跟随站点，例如 example.com 或 https://example.com/landing"
                            autocomplete="off" class="layui-input">
                        <div class="layui-form-mid layui-word-aux" style="font-weight:400;">只影响这个页面的对外链接与 canonical，原路径仍可访问</div>
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">页面摘要</label>
                    <div class="layui-input-block">
                        <textarea name="summary" placeholder="用于列表和 SEO 描述，可留空自动从正文提取" class="layui-textarea">{{ $page->summary }}</textarea>
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">页面内容</label>
                    <div class="layui-input-block">
                        {!! \plugin\toolcms\app\admin\service\EditorManager::renderEditor('content', (string)$page->content, ['id' => 'editor', 'editor' => $contentEditor['name']]) !!}
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">内容类型</label>
                    <div class="layui-input-block">
                        @if(!empty($contentEditor['has_editor']) && empty($contentEditor['is_markdown']))
                        <input type="radio" name="type" value="1" title="Markdown" disabled>
                        <input type="radio" name="type" value="2" title="HTML" checked>
                        <div class="layui-word-aux" style="margin-top:4px;">当前使用 {{ $contentEditor['title'] }}，内容按 HTML 保存</div>
                        @else
                        <input type="radio" name="type" value="1" title="Markdown" {{ (int) $page->type === 1 ? 'checked' : '' }}>
                        <input type="radio" name="type" value="2" title="HTML" {{ (int) $page->type === 2 ? 'checked' : '' }}>
                        @endif
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">SEO标题</label>
                    <div class="layui-input-block">
                        <input type="text" name="seo_title" value="{{ $page->seo_title }}" placeholder="留空使用页面标题"
                            autocomplete="off" class="layui-input">
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">SEO关键词</label>
                    <div class="layui-input-block">
                        <input type="text" name="seo_keywords" value="{{ $page->seo_keywords }}"
                            placeholder="请输入SEO关键词，用英文逗号分隔" autocomplete="off" class="layui-input">
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">SEO描述</label>
                    <div class="layui-input-block">
                        <textarea name="seo_description" placeholder="留空使用页面摘要" class="layui-textarea">{{ $page->seo_description }}</textarea>
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">排序值</label>
                    <div class="layui-input-block">
                        <input type="number" name="sort" value="{{ $page->sort }}" placeholder="数值越大越靠前"
                            autocomplete="off" class="layui-input">
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">状态</label>
                    <div class="layui-input-block">
                        <input type="checkbox" name="status" value="1" lay-skin="switch" lay-text="显示|隐藏"
                            {{ $page->status ? 'checked' : '' }}>
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">创建时间</label>
                    <div class="layui-input-block">
                        <input type="text" name="created_at" value="{{ $page->created_at ?: date('Y-m-d H:i:s') }}"
                            placeholder="YYYY-MM-DD HH:MM:SS" autocomplete="off" class="layui-input">
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">更新时间</label>
                    <div class="layui-input-block">
                        <input type="text" name="updated_at" value="{{ $page->updated_at ?: date('Y-m-d H:i:s') }}"
                            placeholder="YYYY-MM-DD HH:MM:SS" autocomplete="off" class="layui-input">
                    </div>
                </div>
            </div>
            {!! $fieldHtml !!}
        </div>
        <div class="bottom">
            <div class="layui-input-block" style="margin-left:125px;">
                <button type="submit" class="pear-btn pear-btn-primary pear-btn-sm" lay-submit=""
                    lay-filter="page-save">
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
        layui.use(['form', 'element', 'layer', 'jquery', 'upload'], function() {
            let form = layui.form;
            let layer = layui.layer;
            let $ = layui.jquery;

            // 保存成功后关闭当前选项卡并刷新单页列表
            function backToPageList() {
                let p = window.parent;
                if (p !== window && p.layui && p.layui.admin) {
                    let iframes = p.document.querySelectorAll("iframe");
                    for (let i = 0; i < iframes.length; i++) {
                        let src = iframes[i].getAttribute("src") || "";
                        if (src.indexOf("/app/toolcms/admin/page/index") > -1) {
                            iframes[i].src = src;
                        }
                    }
                    if (typeof p.layui.admin.closeCurrentTab === "function") {
                        p.layui.admin.closeCurrentTab();
                        return;
                    }
                }
                location.href = "/app/toolcms/admin/page/index";
            }

            const SAVE_URL = "{{ $isNew ? '/app/toolcms/admin/page/save' : '/app/toolcms/admin/page/update/' . $page->id }}";

            form.on('submit(page-save)', function(data) {
                if (window.ToolcmsFields) { window.ToolcmsFields.sync(); }
                (function(formEl) {
                    var arrayKeys = {};
                    [].forEach.call(formEl.querySelectorAll('input[name],select[name],textarea[name]'), function(el) {
                        if (!el.name || el.name.indexOf('f_') !== 0) { return; }
                        if ((el.type === 'checkbox' || el.type === 'radio') && !el.checked) { return; }
                        let key = el.name.slice(-2) === '[]' ? el.name.slice(0, -2) : el.name;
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
                data.field.status = data.field.status ? 1 : 0;

                $.ajax({
                    url: SAVE_URL,
                    data: data.field,
                    dataType: 'json',
                    type: 'post',
                    success: function(result) {
                        if (result.code === 0) {
                            layer.msg(result.msg, {icon: 1, time: 1000}, function() {
                                backToPageList();
                            });
                        } else {
                            layer.msg(result.msg, {icon: 2, time: 1500});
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
