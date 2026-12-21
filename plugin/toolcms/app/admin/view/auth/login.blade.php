<!DOCTYPE html>
<html lang="zh-cn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
    <title>登录 · {{ $siteName ?: 'TOOLCMS' }}</title>
    <link rel="stylesheet" href="/app/toolcms/component/pear/css/pear.css" />
    <link rel="stylesheet" href="/app/toolcms/admin/css/pages/login.css?v=20261122g" />
</head>
<body class="login-body">
@php($brand = trim((string)($siteName ?: 'TOOLCMS')))
@php($brand = preg_replace('/\s*管理系统$/u', '', $brand) ?: 'TOOLCMS')
@php($siteTitle = (string)($siteName ?: 'TOOLCMS'))
<div class="login-container">
    <div class="login-header">
        <div class="login-logo">{{ mb_substr($brand, 0, 1, 'UTF-8') }}<span>{{ mb_substr($brand, 1, null, 'UTF-8') }}</span></div>
        <div class="login-subtitle">内容管理系统 · 后台登录</div>
        <div class="login-divider"></div>
    </div>
    <form class="login-form layui-form" lay-filter="toolcms-login-form">
        <div class="login-form-item">
            <span class="login-input-icon layui-icon layui-icon-username"></span>
            <input class="login-input" type="text" name="username" placeholder="请输入用户名" autocomplete="username"
                   lay-verify="required" maxlength="64" spellcheck="false" aria-label="用户名" />
        </div>
        <div class="login-form-item">
            <span class="login-input-icon layui-icon layui-icon-password"></span>
            <input class="login-input" type="password" name="password" placeholder="请输入密码" autocomplete="current-password"
                   lay-verify="required" maxlength="128" aria-label="密码" />
        </div>
        <div class="login-form-item login-captcha-item">
            <span class="login-input-icon layui-icon layui-icon-vercode"></span>
            <input class="login-input" name="captcha" placeholder="请输入验证码" maxlength="4" autocomplete="off"
                   lay-verify="required" aria-label="验证码" />
            <img class="codeImage" width="112" height="48" src="/app/toolcms/admin/captcha" alt="验证码" />
        </div>
        <input type="hidden" name="_token" value="{{ $csrf }}">
        <div class="login-form-item">
            <button type="submit" class="login-btn" lay-submit lay-filter="login">登 录</button>
        </div>
    </form>
    <div class="login-footer">
        <div class="login-copyright">© {{ date('Y') }} {{ $siteTitle }} · 后台管理系统</div>
    </div>
</div>
<script src="/app/toolcms/component/layui/layui.js?v=2.8.12"></script>
<script src="/app/toolcms/component/pear/pear.js"></script>
<script>
    layui.use(['form', 'popup', 'layer'], function () {
        var $ = layui.$, layer = layui.layer, form = layui.form;
        function refreshCaptcha() {
            $('.codeImage').attr('src', '/app/toolcms/admin/captcha?v=' + Date.now());
        }
        $('.codeImage').on('click', refreshCaptcha);
        form.on('submit(login)', function (data) {
            layer.load();
            $.post('/app/toolcms/admin/login', data.field, function (res) {
                layer.closeAll('loading');
                if (res.code === 0) {
                    location.href = '/app/toolcms/admin/index';
                    return;
                }
                layui.popup.failure(res.msg);
                refreshCaptcha();
            }, 'json').fail(function () {
                layer.closeAll('loading');
                layui.popup.failure('网络异常，请稍后重试');
            });
            return false;
        });
    });
</script>
</body>
</html>
