@extends('member/layout')

@section('title', '账户资料')
@section('content')
<div class="page-head">
    <h1>账户资料</h1>
    <p>管理你的公开资料、联系方式与登录密码。</p>
</div>

<div class="avatar-block">
    <img id="avatar-preview" src="{{ $user['avatar'] ?? '/app/toolcms/user-assets/default-avatar.png' }}" alt="头像">
    <div>
        <div class="avatar-title" id="avatar-name">{{ $user['nickname'] ?? $user['username'] ?? '' }}</div>
        <div class="avatar-hint">支持 JPG、PNG、GIF，建议使用 200×200 像素图片。</div>
        <div class="avatar-actions">
            <label class="btn-ghost" for="avatar-file">更换头像</label>
            <span class="file-name" id="avatar-file-name">未选择文件</span>
            <input type="file" id="avatar-file" accept="image/png,image/jpeg,image/gif" style="display:none;">
        </div>
        <div class="notice" id="avatar-notice"></div>
    </div>
</div>

<div class="section">
    <div class="section-head">
        <h2>基本资料</h2>
        <p>昵称会显示在文章作者页与评论中。</p>
    </div>
    <form id="profile-form">
        <div class="field-grid">
            <div class="field">
                <label for="username">用户名</label>
                <input class="form-control" id="username" value="{{ $user['username'] ?? '' }}" disabled>
                <span class="hint">注册后不可修改</span>
            </div>
            <div class="field">
                <label for="nickname">昵称</label>
                <input class="form-control" id="nickname" name="nickname" value="{{ $user['nickname'] ?? '' }}" placeholder="填写显示名称">
            </div>
            <div class="field">
                <label for="email">邮箱</label>
                <input class="form-control" id="email" name="email" type="email" value="{{ $user['email'] ?? '' }}" placeholder="name@example.com">
            </div>
            <div class="field">
                <label for="mobile">手机号</label>
                <input class="form-control" id="mobile" name="mobile" value="{{ $user['mobile'] ?? '' }}" placeholder="选填">
            </div>
            <div class="field">
                <label for="sex">性别</label>
                <select class="form-control" id="sex" name="sex">
                    <option value="0" {{ (int)($user['sex'] ?? 0) === 0 ? 'selected' : '' }}>未设置</option>
                    <option value="1" {{ (int)($user['sex'] ?? 0) === 1 ? 'selected' : '' }}>男</option>
                    <option value="2" {{ (int)($user['sex'] ?? 0) === 2 ? 'selected' : '' }}>女</option>
                </select>
            </div>
            <div class="field">
                <label for="birthday">生日</label>
                <input class="form-control" id="birthday" name="birthday" type="date" value="{{ $user['birthday'] ?? '' }}">
            </div>
        </div>
        <div class="form-actions">
            <button class="btn-ink" type="submit">保存资料</button>
            <span class="notice" id="profile-notice"></span>
        </div>
    </form>
</div>

<div class="section">
    <div class="section-head">
        <h2>修改密码</h2>
        <p>修改成功后需要重新登录。</p>
    </div>
    <form id="password-form">
        <div class="password-grid">
            <div class="field">
                <label for="old-password">原密码</label>
                <input class="form-control" id="old-password" name="password" type="password" autocomplete="current-password">
            </div>
            <div class="field">
                <label for="new-password">新密码</label>
                <input class="form-control" id="new-password" name="new_password" type="password" autocomplete="new-password">
            </div>
        </div>
        <div class="form-actions">
            <button class="btn-ink" type="submit">更新密码</button>
            <span class="notice" id="password-notice"></span>
        </div>
    </form>
</div>
@endsection

@section('script')
<script>
(function () {
    var token = "{{ $csrf }}";
    var headers = { 'X-CSRF-TOKEN': token };
    var noticeTimers = {};

    function notice(id, message, state, autoHide) {
        var el = document.getElementById(id);
        if (!el) { return; }
        if (noticeTimers[id]) {
            clearTimeout(noticeTimers[id]);
            delete noticeTimers[id];
        }
        el.textContent = message;
        el.className = 'notice' + (state ? ' ' + state : '');
        if (autoHide) {
            noticeTimers[id] = setTimeout(function () {
                el.textContent = '';
                el.className = 'notice';
                delete noticeTimers[id];
            }, 5000);
        }
    }

    $('#profile-form').on('submit', function (e) {
        e.preventDefault();
        notice('profile-notice', '正在保存…', '');
        $.ajax({ url: '/app/toolcms/member/save', method: 'POST', data: $(this).serialize(), headers: headers, dataType: 'json' })
            .done(function (res) {
                if (res.code === 0) {
                    notice('profile-notice', res.msg || '资料已保存', 'ok', true);
                    var nickname = $('#nickname').val();
                    if (nickname) {
                        $('#avatar-name').text(nickname);
                        $('.account .name').text(nickname);
                    }
                } else {
                    notice('profile-notice', res.msg || '保存失败', 'err');
                }
            })
            .fail(function () { notice('profile-notice', '网络异常，请稍后重试', 'err'); });
    });

    $('#password-form').on('submit', function (e) {
        e.preventDefault();
        notice('password-notice', '正在提交…', '');
        $.ajax({ url: '/app/toolcms/member/password', method: 'POST', data: $(this).serialize(), headers: headers, dataType: 'json' })
            .done(function (res) {
                if (res.code === 0) {
                    notice('password-notice', res.msg || '密码已修改，即将退出登录', 'ok');
                    setTimeout(function () { location.href = '/app/toolcms/member/login'; }, 900);
                } else {
                    notice('password-notice', res.msg || '修改失败', 'err');
                }
            })
            .fail(function () { notice('password-notice', '网络异常，请稍后重试', 'err'); });
    });

    $('#avatar-file').on('change', function () {
        if (!this.files.length) { return; }
        var input = this;
        var file = this.files[0];
        $('#avatar-file-name').text(file.name);
        notice('avatar-notice', '正在上传…', '');
        var fd = new FormData();
        fd.append('avatar', file);
        $.ajax({
            url: '/app/toolcms/member/avatar', method: 'POST', data: fd, processData: false, contentType: false,
            headers: headers, dataType: 'json'
        }).done(function (res) {
            if (res.code === 0 && res.url) {
                $('#avatar-preview').attr('src', res.url);
                $('.account img').attr('src', res.url);
                notice('avatar-notice', '头像已更新', 'ok', true);
            } else {
                notice('avatar-notice', res.msg || '上传失败', 'err');
            }
        }).fail(function () {
            notice('avatar-notice', '网络异常，请稍后重试', 'err');
        }).always(function () {
            input.value = '';
        });
    });
})();
</script>
@endsection
