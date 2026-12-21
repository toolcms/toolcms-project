@extends('member/auth')

@section('title', '注册')
@section('subtitle', '创建用户账号')
@section('footLeft', '已有账号？<a href="/app/toolcms/member/login">登录</a>')

@section('content')
<form id="register-form" autocomplete="on">
    <div class="mb-3">
        <label class="form-label" for="username">用户名</label>
        <input class="form-control" id="username" name="username" placeholder="至少 4 个字符，不能是纯数字" autocomplete="username">
    </div>
    <div class="mb-3">
        <label class="form-label" for="nickname">昵称</label>
        <input class="form-control" id="nickname" name="nickname" placeholder="可选，默认与用户名相同">
    </div>
    <div class="mb-3">
        <label class="form-label" for="email">邮箱</label>
        <input class="form-control" id="email" name="email" type="email" placeholder="可选">
    </div>
    <div class="mb-3">
        <label class="form-label" for="password">密码</label>
        <input class="form-control" id="password" name="password" type="password" placeholder="至少 6 个字符" autocomplete="new-password">
    </div>
    <div class="mb-3">
        <label class="form-label" for="captcha">验证码</label>
        <div class="captcha-row">
            <input class="form-control" id="captcha" name="captcha" maxlength="4" placeholder="4 位字符" autocomplete="off">
            <img id="captcha-img" src="/app/toolcms/member/captcha" alt="验证码">
        </div>
    </div>
    <button class="btn btn-ink w-100" type="submit">注册</button>
</form>
@endsection

@section('script')
<script>
(function () {
    var token = "{{ $csrf }}";
    var $form = $('#register-form');
    $('#captcha-img').on('click', function () { this.src = '/app/toolcms/member/captcha?v=' + Date.now(); });
    $form.on('submit', function (e) {
        e.preventDefault();
        $.ajax({
            url: '/app/toolcms/member/register',
            method: 'POST',
            data: $form.serialize(),
            headers: { 'X-CSRF-TOKEN': token },
            dataType: 'json'
        }).done(function (res) {
            if (res.code === 0) { location.href = '/app/toolcms/member/index'; return; }
            alert(res.msg || '注册失败');
            $('#captcha-img').attr('src', '/app/toolcms/member/captcha?v=' + Date.now());
        }).fail(function () { alert('网络异常，请稍后重试'); });
    });
})();
</script>
@endsection
