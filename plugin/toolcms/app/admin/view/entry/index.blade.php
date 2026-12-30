<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>站点入口</title>
    <meta name="renderer" content="webkit">
    <meta http-equiv="X-UA-Compatible" content="IE=edge,chrome=1">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, minimum-scale=1.0, maximum-scale=1.0, user-scalable=0">
    <link rel="stylesheet" href="/app/toolcms/component/pear/css/pear.css" />
</head>
<body>
    <div class="mainBox">
        <div class="main-container">
            <blockquote class="layui-elem-quote layui-quote-nm">
                用于配置本站授权码，授权码与当前站点域名绑定；更换域名或有效期限续期时，把新的授权码粘贴到下方重新保存即可。
            </blockquote>

            <div class="layui-card">
                <div class="layui-card-header">访问状态</div>
                <div class="layui-card-body">
                    <table class="layui-table" style="margin:0;">
                        <tbody>
                            <tr>
                                <td style="width:150px;color:#888;">当前状态</td>
                                <td>
                                    @if (!empty($entryMeta['local']))
                                        <span class="layui-badge layui-bg-green">本地开发环境 · 直接放行</span>
                                    @elseif (!empty($entryMeta['hosts']))
                                        <span class="layui-badge layui-bg-green">校验正常</span>
                                    @else
                                        <span class="layui-badge layui-bg-orange">待配置</span>
                                    @endif
                                </td>
                            </tr>
                            <tr>
                                <td style="color:#888;">生效域名</td>
                                <td>{{ $entryHosts !== '' ? $entryHosts : '—' }}</td>
                            </tr>
                            <tr>
                                <td style="color:#888;">有效期限至</td>
                                <td>{{ $entryExpire }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="layui-card">
                <div class="layui-card-header">配置 / 更新授权码</div>
                <div class="layui-card-body">
                    <form class="layui-form" id="entryForm" lay-filter="entryForm">
                        <input type="hidden" name="_token" value="{{ $csrfToken }}">
                        <div class="layui-form-item layui-form-text">
                            <label class="layui-form-label">授权码</label>
                            <div class="layui-input-block">
                                <textarea name="code" placeholder="请粘贴服务商签发的完整授权码" class="layui-textarea" style="min-height:150px;"></textarea>
                                <div class="layui-word-aux">授权码仅保存在本站服务器，不会上传到任何第三方。</div>
                            </div>
                        </div>
                        <div class="layui-form-item">
                            <div class="layui-input-block">
                                <button type="submit" class="layui-btn" lay-submit lay-filter="entry-save">保存授权码</button>
                                <button type="reset" class="layui-btn layui-btn-primary">清空内容</button>
								@if (!empty($entryMeta['local']) || !empty($entryMeta['hosts']))<a class="layui-btn layui-btn-normal" href="/app/toolcms/admin/setting/index">返回设置</a>@endif
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script src="/app/toolcms/component/layui/layui.js"></script>
    <script src="/app/toolcms/component/pear/pear.js"></script>
    <script>
        layui.use(['form', 'jquery', 'layer'], function () {
            var form = layui.form;
            var $ = layui.jquery;
            var layer = layui.layer;

            form.on('submit(entry-save)', function (data) {
                var code = $.trim(data.field.code || '');
                if (code === '') {
                    layer.msg('请先粘贴授权码内容', { icon: 2 });
                    return false;
                }
                var loadIndex = layer.load(2);
                $.ajax({
                    url: '/app/toolcms/admin/entrySave',
                    type: 'post',
                    data: $('#entryForm').serialize(),
                    dataType: 'json',
                    success: function (res) {
                        layer.close(loadIndex);
                        if (res && res.code === 0) {
                            layer.msg(res.msg || '授权码已保存', { icon: 1, time: 1500 }, function () {
                                window.location.reload();
                            });
                        } else {
                            layer.msg((res && res.msg) || '授权码保存失败', { icon: 2 });
                        }
                    },
                    error: function (xhr) {
                        layer.close(loadIndex);
                        var msg = '网络异常，请稍后重试';
                        if (xhr && xhr.responseJSON && xhr.responseJSON.msg) {
                            msg = xhr.responseJSON.msg;
                        }
                        layer.msg(msg, { icon: 2 });
                    }
                });
                return false;
            });
        });
    </script>
</body>
</html>
