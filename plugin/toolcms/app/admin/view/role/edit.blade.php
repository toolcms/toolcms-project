<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $isNew ? '新增角色' : '编辑角色' }}</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="/app/toolcms/component/pear/css/pear.css" />
    <style>
        .perm-group { border: 1px solid #eceef1; margin-bottom: 12px; }
        .perm-group-head { padding: 10px 14px; background: #fafbfc; border-bottom: 1px solid #eceef1; font-weight: 600; }
        .perm-group-body { padding: 12px 14px 4px; }
        .perm-group-body .layui-form-item { margin-bottom: 4px; }
    </style>
</head>
<body class="pear-container">
<div class="layui-card">
    <div class="layui-card-body">
        <form class="layui-form">
            <input type="hidden" name="id" value="{{ $isNew ? 0 : $role->id }}">
            <div class="layui-form-item">
                <label class="layui-form-label">角色名称</label>
                <div class="layui-input-block"><input class="layui-input" name="name" value="{{ $isNew ? '' : $role->name }}"></div>
            </div>
            <div class="layui-form-item">
                <label class="layui-form-label">角色说明</label>
                <div class="layui-input-block">
                    <input class="layui-input" name="description" value="{{ $isNew ? '' : $role->description }}">
                    <div class="layui-word-aux" style="margin-top:6px;">角色绑定到用户后，该用户即可登录后台；权限按下方勾选范围生效，未绑定角色的用户只能使用前台。</div>
                </div>
            </div>
            <div class="layui-form-item">
                <label class="layui-form-label">全部权限</label>
                <div class="layui-input-block">
                    <input type="checkbox" name="permissions[]" value="*" title="拥有全部后台权限（仅超级管理员可授予）" lay-filter="all-permission" @if(in_array('*', $selected)) checked @endif>
                </div>
            </div>
            @foreach($permissionGroups as $groupKey => $group)
            <div class="perm-group">
                <div class="perm-group-head">{{ $group['label'] }}</div>
                @if($groupKey === 'action')
                <div class="layui-word-aux" style="padding:8px 15px 0;">执行权限，需配合上方菜单权限使用；只勾菜单不勾这里，进入模块后不能新增、编辑、删除、移动、复制或上传。</div>
                @endif
                <div class="perm-group-body">
                    @foreach($group['items'] as $permission => $label)
                    <div class="layui-form-item">
                        <input type="checkbox" name="permissions[]" value="{{ $permission }}" title="{{ $label }}" @if(in_array($permission, $selected)) checked @endif>
                    </div>
                    @endforeach
                </div>
            </div>
            @endforeach
            <div class="layui-form-item">
                <label class="layui-form-label">状态</label>
                <div class="layui-input-block">
                    <input type="radio" name="status" value="1" title="启用" @if($isNew || $role->status == 1) checked @endif>
                    <input type="radio" name="status" value="0" title="停用" @if(!$isNew && $role->status == 0) checked @endif>
                </div>
            </div>
            <div class="layui-form-item">
                <div class="layui-input-block">
                    <button class="pear-btn pear-btn-primary" lay-submit lay-filter="save">保存</button>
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
    form.on('checkbox(all-permission)', function (data) {
        if (data.elem.checked) {
            $('input[name="permissions[]"]').not(data.elem).prop('checked', false).prop('disabled', true);
        } else {
            $('input[name="permissions[]"]').prop('disabled', false);
        }
        form.render('checkbox');
    });
    if ($('input[value="*"]').prop('checked')) {
        $('input[name="permissions[]"]').not('input[value="*"]').prop('disabled', true);
        form.render('checkbox');
    }
    $('#cancel').on('click', function () { parent.layer.close(parent.layer.getFrameIndex(window.name)); });
    form.on('submit(save)', function (data) {
        $('input[name="permissions[]"]:disabled').prop('disabled', false);
        $.post('/app/toolcms/admin/role/save', data.field, function (res) {
            layer.msg(res.msg, {icon: res.code === 0 ? 1 : 2});
            if (res.code === 0) {
                parent.layer.close(parent.layer.getFrameIndex(window.name));
                parent.layui.table.reloadData('role-table');
            }
        }, 'json');
        return false;
    });
});
</script>
</body>
</html>
