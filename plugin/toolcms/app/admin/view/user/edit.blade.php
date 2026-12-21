<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $isNew ? '新增用户' : '编辑用户' }}</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="/app/toolcms/component/pear/css/pear.css" />
    <style>
        html, body { margin: 0; padding: 0; overflow-x: hidden; }
        body { background: #fff; }
        .layui-card { margin: 0; border-radius: 0; box-shadow: none; }
        .layui-card-body { padding: 10px 14px 14px; }
        .user-form { padding: 0; }
        .form-section { margin-top: 14px; padding-top: 10px; border-top: 1px solid #e8e8e8; }
        .form-section:first-of-type { margin-top: 0; padding-top: 0; border-top: 0; }
        .form-section-title { margin: 0 0 8px; color: #1f2329; font-size: 12.5px; font-weight: 600; line-height: 18px; }
        .form-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px 14px; }
        .form-grid .layui-form-item { margin-bottom: 0; }
        .form-grid .layui-form-label { float: none; width: auto; padding: 0 0 3px; color: #666b73; font-size: 12px; line-height: 16px; text-align: left; }
        .form-grid .layui-input-block { min-height: 32px; margin-left: 0; line-height: 32px; }
        .form-grid .layui-input { height: 32px; padding: 0 8px; font-size: 12.5px; line-height: 30px; }
        .form-grid .layui-input[readonly] { background: #f7f7f5; color: #8a8e96; }
        .form-grid .layui-form-radio { margin: 5px 10px 0 0; padding-right: 6px; line-height: 20px; }
        .form-grid .layui-form-radio > i { margin-right: 4px; font-size: 16px; }
        .form-span-2 { grid-column: span 2; }
        .form-full { grid-column: 1 / -1; }
        .form-help { margin-top: 3px; color: #8a8e96; font-size: 11.5px; line-height: 1.4; }
        .form-help-inline { color: #8a8e96; font-size: 12px; font-weight: 400; }
        .form-actions { margin: 10px 0 0; padding-top: 10px; border-top: 1px solid #ededed; }
        @media (max-width: 760px) {
            .form-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .form-full { grid-column: 1 / -1; }
        }
        @media (max-width: 520px) {
            .form-grid { grid-template-columns: 1fr; }
            .form-span-2 { grid-column: auto; }
        }
    </style>
</head>
<body class="pear-container">
<div class="layui-card">
    <div class="layui-card-body">
        <form class="layui-form user-form" lay-filter="user-form">
            <input type="hidden" name="id" value="{{ $isNew ? 0 : $user->id }}">

            <div class="form-section">
                <div class="form-section-title">账号信息</div>
                <div class="form-grid">
                    <div class="layui-form-item">
                        <label class="layui-form-label">用户 ID</label>
                        <div class="layui-input-block">
                            <input class="layui-input" value="{{ $isNew ? '' : $user->id }}" readonly placeholder="保存后自动生成">
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <label class="layui-form-label">用户名</label>
                        <div class="layui-input-block">
                            <input class="layui-input" name="username" value="{{ $isNew ? '' : $user->username }}" lay-verify="required" placeholder="3-50 位字母、数字、下划线、点或短横线" autocomplete="off">
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <label class="layui-form-label">昵称</label>
                        <div class="layui-input-block">
                            <input class="layui-input" name="nickname" value="{{ $isNew ? '' : $user->nickname }}" placeholder="留空使用用户名" autocomplete="off">
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <label class="layui-form-label">{{ $isNew ? '密码' : '新密码' }}</label>
                        <div class="layui-input-block">
                            <input class="layui-input" type="password" name="password" autocomplete="new-password" placeholder="{{ $isNew ? '至少 6 位' : '留空表示不修改' }}" @if($isNew) lay-verify="required" @endif>
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <label class="layui-form-label">邮箱</label>
                        <div class="layui-input-block">
                            <input class="layui-input" name="email" type="email" value="{{ $isNew ? '' : ($user->email ?? '') }}" autocomplete="off">
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <label class="layui-form-label">手机</label>
                        <div class="layui-input-block">
                            <input class="layui-input" name="mobile" value="{{ $isNew ? '' : ($user->mobile ?? '') }}" autocomplete="off">
                        </div>
                    </div>
                    <div class="layui-form-item form-span-2">
                        <label class="layui-form-label">头像</label>
                        <div class="layui-input-block">
                            <input class="layui-input" name="avatar" value="{{ $isNew ? '' : ($user->avatar ?? '') }}" placeholder="头像图片地址" autocomplete="off">
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <label class="layui-form-label">登录令牌</label>
                        <div class="layui-input-block">
                            <input class="layui-input" name="token" value="{{ $isNew ? '' : ($user->token ?? '') }}" placeholder="token" autocomplete="off">
                        </div>
                    </div>
                </div>
            </div>

            <div class="form-section">
                <div class="form-section-title">资料与状态</div>
                <div class="form-grid">
                    <div class="layui-form-item">
                        <label class="layui-form-label">性别</label>
                        <div class="layui-input-block">
                            <input type="radio" name="sex" value="0" title="未知" @if(!$isNew && (int)$user->sex === 0) checked @endif>
                            <input type="radio" name="sex" value="1" title="男" @if($isNew || (int)$user->sex === 1) checked @endif>
                            <input type="radio" name="sex" value="2" title="女" @if(!$isNew && (int)$user->sex === 2) checked @endif>
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <label class="layui-form-label">状态</label>
                        <div class="layui-input-block">
                            <input type="radio" name="status" value="1" title="正常" @if($isNew || (int)$user->status === 1) checked @endif>
                            <input type="radio" name="status" value="0" title="禁用" @if(!$isNew && (int)$user->status === 0) checked @endif>
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <label class="layui-form-label">等级</label>
                        <div class="layui-input-block">
                            <input class="layui-input" type="number" name="level" value="{{ $isNew ? 0 : (int)$user->level }}" min="0" step="1">
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <label class="layui-form-label">生日</label>
                        <div class="layui-input-block">
                            <input class="layui-input" type="date" name="birthday" value="{{ $isNew ? '' : (($user->birthday && $user->birthday !== '0000-00-00') ? $user->birthday : '') }}">
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <label class="layui-form-label">余额</label>
                        <div class="layui-input-block">
                            <input class="layui-input" type="number" name="money" value="{{ $isNew ? '0.00' : $user->money }}" min="0" step="0.01">
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <label class="layui-form-label">积分</label>
                        <div class="layui-input-block">
                            <input class="layui-input" type="number" name="score" value="{{ $isNew ? 0 : (int)$user->score }}" step="1">
                        </div>
                    </div>
                </div>
            </div>

            <div class="form-section">
                <div class="form-section-title">后台权限</div>
                <div class="form-grid">
                    <div class="layui-form-item form-full">
                        <label class="layui-form-label">后台角色</label>
                        <div class="layui-input-block">
                            @forelse($roles as $role)
                            <input type="checkbox" name="role_ids[]" value="{{ $role->id }}" title="{{ $role->name }}" @if(in_array($role->id, $roleIds)) checked @endif>
                            @empty
                            <span class="layui-word-aux">还没有可用角色，请先到「角色权限」创建</span>
                            @endforelse
                            <div class="form-help">勾选角色即成为后台管理员；不勾选则为前台普通用户。账号仍可在前台登录。</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="form-section">
                <div class="form-section-title">登录与时间记录</div>
                <div class="form-grid">
                    <div class="layui-form-item">
                        <label class="layui-form-label">最后登录</label>
                        <div class="layui-input-block">
                            <input class="layui-input" type="datetime-local" name="last_time" value="{{ $timeValues['last_time'] }}">
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <label class="layui-form-label">最后登录 IP</label>
                        <div class="layui-input-block">
                            <input class="layui-input" name="last_ip" value="{{ $isNew ? '' : ($user->last_ip ?? '') }}" placeholder="IP 地址">
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <label class="layui-form-label">注册时间</label>
                        <div class="layui-input-block">
                            <input class="layui-input" type="datetime-local" name="join_time" value="{{ $timeValues['join_time'] }}">
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <label class="layui-form-label">注册 IP</label>
                        <div class="layui-input-block">
                            <input class="layui-input" name="join_ip" value="{{ $isNew ? '' : ($user->join_ip ?? '') }}" placeholder="IP 地址">
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <label class="layui-form-label">创建时间</label>
                        <div class="layui-input-block">
                            <input class="layui-input" type="datetime-local" name="created_at" value="{{ $timeValues['created_at'] }}" placeholder="留空自动生成">
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <label class="layui-form-label">更新时间</label>
                        <div class="layui-input-block">
                            <input class="layui-input" type="datetime-local" name="updated_at" value="{{ $timeValues['updated_at'] }}" placeholder="留空自动生成">
                        </div>
                    </div>
                </div>
            </div>

            @if(!empty($fieldHtml))
            {!! $fieldHtml !!}
            @endif

            <div class="layui-form-item form-actions">
                <div class="layui-input-block" style="margin-left:0;">
                    <button class="pear-btn pear-btn-primary" lay-submit lay-filter="user-save">保存</button>
                    <button type="button" class="pear-btn" id="cancel">取消</button>
                </div>
            </div>
        </form>
    </div>
</div>
<script src="/app/toolcms/component/layui/layui.js?v=2.8.12"></script>
<script src="/app/toolcms/component/pear/pear.js"></script>
<script>
layui.use(['form', 'jquery', 'layer'], function () {
    var form = layui.form, $ = layui.$;
    form.render();

    $('#cancel').on('click', function () {
        parent.layer.close(parent.layer.getFrameIndex(window.name));
    });

    form.on('submit(user-save)', function (data) {
        if (window.ToolcmsFields) { window.ToolcmsFields.sync(); }
        var loading = layer.load(2);
        $.post('/app/toolcms/admin/user/save', data.field, function (res) {
            layer.close(loading);
            layer.msg(res.msg, {icon: res.code === 0 ? 1 : 2});
            if (res.code === 0) {
                if (parent.refreshTable) { parent.refreshTable(); }
                else if (parent.layui && parent.layui.table) { parent.layui.table.reloadData('data-table'); }
                parent.layer.close(parent.layer.getFrameIndex(window.name));
            }
        }, 'json').fail(function () {
            layer.close(loading);
            layer.msg('请求失败，请检查接口', {icon: 2});
        });
        return false;
    });
});
</script>
{!! $fieldScript !!}
</body>
</html>
