@extends('member/auth')

@section('title', '登录')
@section('subtitle', '登录用户中心')
@section('footLeft', '还没有账号？<a href="/app/toolcms/member/register">注册</a>')

@section('content')
<form id="login-form" autocomplete="on">
    <div class="mb-3">
        <label class="form-label" for="username">账号</label>
        <input class="form-control" id="username" name="username" placeholder="用户名、邮箱或手机号" autocomplete="username">
    </div>
    <div class="mb-3">
        <label class="form-label" for="password">密码</label>
        <input class="form-control" id="password" name="password" type="password" placeholder="登录密码" autocomplete="current-password">
    </div>
    <div class="mb-3">
        <label class="form-label" for="captcha">验证码</label>
        <div class="captcha-row">
            <input class="form-control" id="captcha" name="captcha" maxlength="4" placeholder="4 位字符" autocomplete="off">
            <img id="captcha-img" src="/app/toolcms/member/captcha" alt="验证码">
        </div>
    </div>
    <button class="btn btn-ink w-100" type="submit">登录</button>
</form>
@endsection

@section('script')
<script>
(function () {
    var token = "{{ $csrf }}";
    var $form = $('#login-form');
    $('#captcha-img').on('click', function () { this.src = '/app/toolcms/member/captcha?v=' + Date.now(); });
    $form.on('submit', function (e) {
        e.preventDefault();
        $.ajax({
            url: '/app/toolcms/member/login',
            method: 'POST',
            data: $form.serialize(),
            headers: { 'X-CSRF-TOKEN': token },
            dataType: 'json'
        }).done(function (res) {
            if (res.code === 0) { location.href = '/app/toolcms/member/index'; return; }
            alert(res.msg || '登录失败');
            $('#captcha-img').attr('src', '/app/toolcms/member/captcha?v=' + Date.now());
        }).fail(function () { alert('网络异常，请稍后重试'); });
    });
})();
</script>
@endsection
