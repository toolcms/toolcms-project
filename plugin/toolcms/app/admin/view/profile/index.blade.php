<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>基本资料</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="/app/toolcms/component/pear/css/pear.css" />
</head>
<body class="pear-container">
<div class="layui-card">
    <div class="layui-card-header">基本资料</div>
    <div class="layui-card-body">
        <form class="layui-form" id="profile-form">
            <div class="layui-form-item">
                <label class="layui-form-label">登录账号</label>
                <div class="layui-input-block"><input class="layui-input" value="{{ $admin->username }}" disabled></div>
            </div>
            <div class="layui-form-item">
                <label class="layui-form-label">显示名称</label>
                <div class="layui-input-block"><input class="layui-input" name="nickname" value="{{ $admin->nickname }}"></div>
            </div>
            <div class="layui-form-item">
                <label class="layui-form-label">邮箱</label>
                <div class="layui-input-block"><input class="layui-input" name="email" value="{{ $admin->email }}"></div>
            </div>
            <div class="layui-form-item">
                <div class="layui-input-block"><button type="button" class="pear-btn pear-btn-primary" id="saveProfile">保存资料</button></div>
            </div>
        </form>
    </div>
</div>
<div class="layui-card">
    <div class="layui-card-header">修改密码</div>
    <div class="layui-card-body">
        <form class="layui-form" id="password-form">
            <div class="layui-form-item">
                <label class="layui-form-label">当前密码</label>
                <div class="layui-input-block"><input class="layui-input" type="password" name="current_password" autocomplete="current-password"></div>
            </div>
            <div class="layui-form-item">
                <label class="layui-form-label">新密码</label>
                <div class="layui-input-block"><input class="layui-input" type="password" name="new_password" autocomplete="new-password" placeholder="至少 6 位"></div>
            </div>
            <div class="layui-form-item">
                <div class="layui-input-block"><button type="button" class="pear-btn pear-btn-primary" id="savePassword">更新密码</button></div>
            </div>
        </form>
    </div>
</div>
<script src="/app/toolcms/component/layui/layui.js?v=2.8.12"></script>
<script src="/app/toolcms/component/pear/pear.js"></script>
<script>
layui.use(['jquery', 'layer'], function () {
    var $ = layui.$;
    $('#saveProfile').on('click', function () {
        $.post('/app/toolcms/admin/profile/save', $('#profile-form').serialize(), function (res) {
            layer.msg(res.msg, {icon: res.code === 0 ? 1 : 2});
        }, 'json');
    });
    $('#savePassword').on('click', function () {
        $.post('/app/toolcms/admin/profile/password', $('#password-form').serialize(), function (res) {
            layer.msg(res.msg, {icon: res.code === 0 ? 1 : 2});
            if (res.code === 0) $('#password-form')[0].reset();
        }, 'json');
    });
});
</script>
</body>
</html>
