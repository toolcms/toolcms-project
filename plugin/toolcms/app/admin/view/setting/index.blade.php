<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>系统设置</title>
    <meta name="renderer" content="webkit">
    <meta http-equiv="X-UA-Compatible" content="IE=edge,chrome=1">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, minimum-scale=1.0, maximum-scale=1.0, user-scalable=0">
    <link rel="stylesheet" href="/app/toolcms/component/pear/css/pear.css" />
</head>
<body>
    <form class="layui-form" action="">
        <div class="mainBox">
            <div class="main-container">
                <blockquote class="layui-elem-quote layui-quote-nm">
                    配置前台栏目、标签、文章的地址结构，以及前台注册等系统选项。保存后 webman 会自动重载 worker，数秒内生效，无需手动重启。
                </blockquote>

                <div class="layui-card" style="margin-bottom:15px;">
                    <div class="layui-card-header">授权码</div>
                    <div class="layui-card-body">
                        @if (!empty($entry['local']))
                            <span class="layui-badge layui-bg-green">本地开发环境 · 直接放行</span>
                        @elseif (!empty($entry['ok']))
                            <span class="layui-badge layui-bg-green">校验正常</span>
                        @else
                            <span class="layui-badge layui-bg-orange">待配置</span>
                        @endif
                        <span style="margin-left:10px;color:#666;font-size:13px;">
                            生效域名：{{ $entry['hostText'] }}　有效期限至：{{ $entry['expireText'] }}
                        </span>
                        <a href="/app/toolcms/admin/entry" class="layui-btn layui-btn-sm layui-btn-danger" style="margin-left:12px;">配置授权码</a>
                    </div>
                </div>

                <div class="layui-card">
                    <div class="layui-card-header">路由规则</div>
                    <div class="layui-card-body">
                        <div class="layui-form-item">
                            <label class="layui-form-label">首页入口</label>
                            <div class="layui-input-block">
                                <input type="radio" name="home_mode" value="root" title="根域名 /"
                                    @if ($routing['home_mode'] === 'root') checked @endif>
                                <input type="radio" name="home_mode" value="app" title="/app/toolcms"
                                    @if ($routing['home_mode'] !== 'root') checked @endif>
                                <div class="layui-word-aux">选「根域名 /」时 http://域名/ 就是 CMS 首页，/app/toolcms、/app/toolcms/list 会 301 到 /</div>
                            </div>
                        </div>
                        <div class="layui-form-item">
                            <label class="layui-form-label">栏目前缀</label>
                            <div class="layui-input-block">
                                <input type="text" name="category_prefix" value="{{ $routing['category_prefix'] }}"
                                    placeholder="留空即 /栏目地址/，填 c 则 /c/栏目地址/" autocomplete="off" class="layui-input">
                                <div class="layui-word-aux">只允许字母、数字、下划线、短横线，最长 30 位</div>
                            </div>
                        </div>
                        <div class="layui-form-item">
                            <label class="layui-form-label">栏目地址</label>
                            <div class="layui-input-block">
                                <input type="radio" name="category_key" value="slug" title="栏目别名"
                                    lay-filter="categoryKey" @if (($routing['category_key'] ?? 'slug') === 'slug') checked @endif>
                                <input type="radio" name="category_key" value="id" title="栏目 ID"
                                    lay-filter="categoryKey" @if (($routing['category_key'] ?? 'slug') === 'id') checked @endif>
                                <div class="layui-word-aux">决定 <span class="demo-category-prefix">/</span> 后面放什么：别名（英文，最利于 SEO）｜ID（最短，但不含关键词）</div>
                            </div>
                        </div>
                        <div class="layui-form-item">
                            <label class="layui-form-label">标签前缀</label>
                            <div class="layui-input-block">
                                <input type="text" name="tag_prefix" value="{{ $routing['tag_prefix'] }}"
                                    placeholder="默认 tags，即 /tags/别名/" autocomplete="off" class="layui-input">
                                <div class="layui-word-aux">只允许字母、数字、下划线、短横线，留空按 tag 处理</div>
                            </div>
                        </div>
                        <div class="layui-form-item">
                            <label class="layui-form-label">标签地址</label>
                            <div class="layui-input-block">
                                <input type="radio" name="tag_key" value="slug" title="标签别名"
                                    lay-filter="tagKey" @if (($routing['tag_key'] ?? 'slug') === 'slug') checked @endif>
                                <input type="radio" name="tag_key" value="id" title="标签 ID"
                                    lay-filter="tagKey" @if (($routing['tag_key'] ?? 'slug') === 'id') checked @endif>
                                <input type="radio" name="tag_key" value="name" title="标签名称"
                                    lay-filter="tagKey" @if (($routing['tag_key'] ?? 'slug') === 'name') checked @endif>
                                <div class="layui-word-aux">决定 <span class="demo-tag-prefix">/tags/</span> 后面放什么：别名（英文，最利于 SEO）｜ID（最短，但不含关键词）｜名称（中文会在地址栏显示成编码，需保证标签不重名）</div>
                            </div>
                        </div>
                        <div class="layui-form-item">
                            <label class="layui-form-label">文章路径</label>
                            <div class="layui-input-block">
                                <input type="checkbox" name="article_in_category" value="1" lay-skin="switch"
                                    lay-filter="articleInCategory" lay-text="带栏目目录|不带栏目"
                                    @if ($routing['article_in_category']) checked @endif>
                                <div class="layui-word-aux">开启：/栏目地址/文章别名.后缀；关闭：/文章别名.后缀</div>
                            </div>
                        </div>
                        <div class="layui-form-item">
                            <label class="layui-form-label">文章后缀</label>
                            <div class="layui-input-block">
                                <select name="article_suffix" lay-filter="articleSuffix">
                                    <option value=".html" @if ($routing['article_suffix'] === '.html') selected @endif>.html</option>
                                    <option value=".htm" @if ($routing['article_suffix'] === '.htm') selected @endif>.htm</option>
                                    <option value="" @if ($routing['article_suffix'] === '') selected @endif>留空（无后缀）</option>
                                </select>
                                <div class="layui-word-aux">留空时文章地址形如 /栏目/文章，可能与后台等其他路由冲突，建议保持 .html</div>
                            </div>
                        </div>
                        <div class="layui-form-item">
                            <label class="layui-form-label">规范跳转</label>
                            <div class="layui-input-block">
                                <input type="checkbox" name="enable_301" value="1" lay-skin="switch"
                                    lay-text="开启|关闭" @if ($routing['enable_301']) checked @endif>
                                <div class="layui-word-aux">开启后 ?page=2、缺少尾斜杠等非规范地址会 301 到规范地址</div>
                            </div>
                        </div>
                        <div class="layui-form-item">
                            <div class="layui-input-block">
                                <div class="layui-word-aux">示例：栏目 <span class="demo-category">/blockchain/</span> ｜ 标签 <span class="demo-tag">/tags/php/</span> ｜ 文章 <span class="demo-article">/blockchain/nb.htm</span></div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="layui-card">
                    <div class="layui-card-header">用户注册</div>
                    <div class="layui-card-body">
                        <div class="layui-form-item">
                            <label class="layui-form-label">前台注册</label>
                            <div class="layui-input-block">
                                <input type="checkbox" name="member_register_enable" value="1" lay-skin="switch"
                                    lay-text="开放|关闭" @if (!empty($member['register_enable'])) checked @endif>
                                <div class="layui-word-aux">关闭后 /app/toolcms/member/register 返回 403，已有用户仍可登录</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="layui-form-item" style="margin-top:16px;">
                    <div class="layui-input-block" style="margin-left:0;">
                        <button type="submit" class="pear-btn pear-btn-primary pear-btn-sm" lay-submit="" lay-filter="setting-save">
                            <i class="layui-icon layui-icon-ok"></i>
                            保存
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </form>

    <script src="/app/toolcms/component/layui/layui.js"></script>
    <script src="/app/toolcms/component/pear/pear.js"></script>
    <script>
        layui.use(['form', 'jquery', 'layer'], function() {
            let form = layui.form;
            let $ = layui.jquery;
            let layer = layui.layer;

            form.render();

            function refreshDemo() {
                let prefix = $.trim($('input[name="category_prefix"]').val()).replace(/\//g, '');
                let categoryKey = $('input[name="category_key"]:checked').val() || 'slug';
                let categorySample = categoryKey === 'id' ? '12' : 'blockchain';
                let tagPrefix = $.trim($('input[name="tag_prefix"]').val()).replace(/\//g, '') || 'tags';
                let inCategory = $('input[name="article_in_category"]').is(':checked');
                let suffix = $('select[name="article_suffix"]').val();
                let tagKey = $('input[name="tag_key"]:checked').val() || 'slug';
                let tagSample = tagKey === 'id' ? '12' : (tagKey === 'name' ? '区块链' : 'php');
                $('.demo-category').text((prefix ? '/' + prefix : '') + '/' + categorySample + '/');
                $('.demo-category-prefix').text((prefix ? '/' + prefix : '') + '/');
                $('.demo-tag').text('/' + tagPrefix + '/' + tagSample + '/');
                $('.demo-tag-prefix').text('/' + tagPrefix + '/');
                $('.demo-article').text((prefix ? '/' + prefix : '') + (inCategory ? '/' + categorySample + '/nb' : '/nb') + suffix);
            }

            $('input[name="category_prefix"]').on('input', refreshDemo);
            $('input[name="tag_prefix"]').on('input', refreshDemo);
            form.on('switch(articleInCategory)', refreshDemo);
            form.on('select(articleSuffix)', refreshDemo);
            form.on('radio(categoryKey)', refreshDemo);
            form.on('radio(tagKey)', refreshDemo);
            refreshDemo();

            // 保存后等 webman 重启完成：轮询探活地址，能拿到响应说明服务已恢复
            function waitForRestart() {
                let tries = 0;
                let loading = layer.load(1, {
                    shade: [0.3, "#000"]
                });
                let timer = setInterval(function() {
                    tries++;
                    if (tries > 30) {
                        clearInterval(timer);
                        layer.close(loading);
                        layer.msg("自动重载超时，可在项目根运行 restart-webman.ps1 手动重启", {
                            icon: 2
                        });
                        return;
                    }
                    $.ajax({
                        url: "/app/toolcms/admin/setting/ping?_=" + Date.now(),
                        type: "get",
                        dataType: "text",
                        timeout: 3000,
                        success: function() {
                            clearInterval(timer);
                            layer.close(loading);
                            layer.msg("已生效，新路由已启用", {
                                icon: 1
                            }, function() {
                                location.reload();
                            });
                        },
                        error: function() {
                            // 服务重启中，继续轮询
                        }
                    });
                }, 1200);
            }

            form.on('submit(setting-save)', function(data) {
                data.field.article_in_category = data.field.article_in_category ? 1 : 0;
                data.field.enable_301 = data.field.enable_301 ? 1 : 0;
                data.field.member_register_enable = data.field.member_register_enable ? 1 : 0;
                $.ajax({
                    url: '/app/toolcms/admin/setting/save',
                    type: 'post',
                    data: data.field,
                    dataType: 'json',
                    success: function(res) {
                        if (res.code === 0) {
                            layer.msg(res.msg, {
                                icon: 1,
                                time: 1500
                            }, function() {
                                waitForRestart();
                            });
                        } else {
                            layer.msg(res.msg || '保存失败', {
                                icon: 2
                            });
                        }
                    },
                    error: function() {
                        layer.msg('保存失败', {
                            icon: 2
                        });
                    }
                });
                return false;
            });
        });
    </script>
</body>
</html>
