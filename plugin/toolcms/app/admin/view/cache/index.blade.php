<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>系统清理</title>
    <meta name="renderer" content="webkit">
    <meta http-equiv="X-UA-Compatible" content="IE=edge,chrome=1">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, minimum-scale=1.0, maximum-scale=1.0, user-scalable=0">
    <link rel="stylesheet" href="/app/toolcms/component/pear/css/pear.css" />
</head>
<body class="pear-container">
    <div class="layui-card">
        <div class="layui-card-header">清理概览</div>
        <div class="layui-card-body">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;">
                <div style="min-width:0;">
                    <div style="font-size:13px;color:#1f2329;">
                        选中 <span id="cache-selected-count" style="font-family:ui-monospace,Consolas,monospace;">{{ $safe_total['count'] }}</span> 项 ·
                        <span id="cache-selected-size" style="font-family:ui-monospace,Consolas,monospace;">{{ $safe_total['human'] }}</span>
                    </div>
                    <div class="layui-word-aux" style="margin-top:3px;">安全缓存 {{ $safe_total['count'] }} 项 · {{ $safe_total['files'] }} 个文件</div>
                </div>
                <div style="display:flex;gap:8px;flex-shrink:0;">
                    <button type="button" class="pear-btn pear-btn-success pear-btn-sm" id="cache-select-safe">全选安全缓存</button>
                    <button type="button" class="pear-btn pear-btn-primary pear-btn-sm" id="cache-clear">清理选中</button>
					<button type="button" class="pear-btn pear-btn-danger pear-btn-sm" id="cache-empty-dirs">清理空目录</button>
                </div>
            </div>
            <div class="layui-word-aux" style="margin-top:10px;line-height:20px;">
                清理会删除文件本身，安全缓存删除后自动重建；登录会话、上传和任务数据不会动。运行日志和备份在「运行数据与日志」组，默认不勾选，删除后不可恢复。清理空目录只删除 <span style="font-family:ui-monospace,Consolas,monospace;">public</span> 下不含任何文件的文件夹，不会删除文件。
            </div>
        </div>
    </div>

    <div class="layui-card">
        <div class="layui-card-header">清理清单</div>
        <div class="layui-card-body" style="padding-top:6px;padding-bottom:6px;">
            @foreach($groups as $group)
                @if($group['entries'])
                <div style="margin-top:{{ $loop->first ? '8px' : '20px' }};">
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;">
                        <div>
                            <div style="font-size:13px;font-weight:600;color:#1f2329;">{{ $group['title'] }}</div>
                            <div class="layui-word-aux" style="margin-top:2px;line-height:18px;">{{ $group['note'] }}</div>
                        </div>
                        @if(in_array($group['key'], ['theme', 'data'], true))
                        <button type="button" class="pear-btn pear-btn-sm cache-select-group" data-group="{{ $group['key'] }}" style="flex-shrink:0;">全选</button>
                        @endif
                    </div>

                    @foreach($group['entries'] as $entry)
                    <div style="display:flex;align-items:flex-start;gap:10px;padding:12px 0 11px;border-top:1px solid #edf0f3;{{ $loop->first ? 'margin-top:10px;' : '' }}">
                        @if($entry['deletable'])
                        <input type="checkbox" class="cache-item" name="ids[]" value="{{ $entry['id'] }}" data-group="{{ $group['key'] }}" data-files="{{ $entry['files'] }}" data-bytes="{{ $entry['bytes'] }}" {{ $group['key'] === 'safe' ? 'checked' : '' }} style="width:15px;height:15px;margin:3px 0 0;flex-shrink:0;">
                        @else
                        <span style="width:15px;height:15px;margin:3px 0 0;flex-shrink:0;"></span>
                        @endif
                        <div style="flex:1;min-width:0;">
                            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                                <span style="font-size:14px;color:#1f2329;">{{ $entry['name'] }}</span>
                                @if($entry['deletable'])
                                    @if($group['key'] === 'theme')
                                    <span style="font-size:11px;line-height:17px;padding:0 5px;border:1px solid #e6d2ae;color:#8a5d13;border-radius:2px;">可删除 · 需重装主题</span>
                                    @elseif($group['key'] === 'data')
                                    <span style="font-size:11px;line-height:17px;padding:0 5px;border:1px solid #efcaca;color:#a12828;border-radius:2px;">可删除 · 不可恢复</span>
                                    @else
                                    <span style="font-size:11px;line-height:17px;padding:0 5px;border:1px solid #c7e3d4;color:#1f7a4d;border-radius:2px;">可删除</span>
                                    @endif
                                @else
                                <span style="font-size:11px;line-height:17px;padding:0 5px;border:1px solid #dfe3e8;color:#8a919b;border-radius:2px;">使用中</span>
                                @endif
                            </div>
                            <div style="font-size:12px;color:#8a919b;margin-top:3px;line-height:17px;font-family:ui-monospace,Consolas,monospace;word-break:break-all;">{{ $entry['path_label'] }}</div>
                            <div style="font-size:12px;color:#8a919b;line-height:18px;margin-top:1px;">{{ $entry['note'] }}</div>
                        </div>
                        <div style="text-align:right;min-width:72px;flex-shrink:0;font-family:ui-monospace,Consolas,monospace;font-size:12px;">
                            <div style="color:#1f2329;">{{ $entry['human'] }}</div>
                            <div style="color:#8a919b;margin-top:2px;">{{ $entry['files'] }} 个文件</div>
                        </div>
                    </div>
                    @endforeach
                </div>
                @endif
            @endforeach

            <div class="layui-word-aux" style="margin-top:18px;padding-top:12px;border-top:1px solid #edf0f3;line-height:21px;">
				<div>runtime/sessions 和 runtime/windows 是系统缓存，清理将严重影响系统使用，故不在清理范围内。</div>				
                <div>runtime/tmp 是临时文件，删除后不影响前后台；</div>
                <div>runtime/logs、runtime/backup 不影响前后台运行，但删除后日志和备份不可恢复，默认不勾选。</div>		
                <div>toolcms/public/themes 是主题静态资源，不是编译缓存；未启用主题默认不勾选，删除后再次启用前需要重新导入主题包。</div>
                <div>toolcms/public/editor/asset 是编辑器插件发布的资源；未启用的编辑器可以删除，启用时会自动重新发布。</div>
                <div>toolcms/public/upload 里的图片、文件是用户数据；其中 toolcms/upload/thumb 是缩略图缓存，会单独列为可删除项。</div>
            </div>
        </div>
    </div>

    <div class="layui-card">
        <div class="layui-card-header">外部清理</div>
        <div class="layui-card-body">
            @if($cache_url)
            <div style="display:flex;align-items:center;gap:8px;">
                <input type="text" id="cache-url" class="layui-input" readonly value="{{ $cache_url }}" style="flex:1;min-width:0;font-family:ui-monospace,Consolas,monospace;font-size:12px;">
                <button type="button" class="pear-btn pear-btn-primary pear-btn-sm" id="cache-copy">复制</button>
            </div>
            <div class="layui-word-aux" style="margin-top:8px;line-height:21px;">
                免登录地址，支持 GET / POST，访问即清理安全缓存；不会清理未启用主题资源和正在使用的资源。<br>
                令牌保存在 runtime/toolcms/cache-token。链接外泄可 <a href="javascript:;" id="cache-token" style="color:#1677ff;">重置令牌</a>，旧地址立即失效。
            </div>
            @else
            <div class="layui-word-aux" style="color:#b42318;">无法生成外部地址，请检查 runtime/toolcms 目录权限。</div>
            @endif
        </div>
    </div>

    <script src="/app/toolcms/component/layui/layui.js"></script>
    <script src="/app/toolcms/component/pear/pear.js"></script>
    <script>
        layui.use(["layer", "jquery"], function() {
            let layer = layui.layer;
            let $ = layui.jquery;

            function formatBytes(bytes) {
                if (!bytes) {
                    return '0 B';
                }
                let units = ['B', 'KB', 'MB', 'GB', 'TB'];
                let index = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1);
                let value = bytes / Math.pow(1024, index);
                let text = index === 0 ? Math.round(value).toString() : parseFloat(value.toFixed(2)).toString();
                return text + ' ' + units[index];
            }

            function updateSelection() {
                let items = $('.cache-item:checked');
                let bytes = 0;
                items.each(function() {
                    bytes += Number($(this).data('bytes') || 0);
                });
                if (items.length) {
                    $('#cache-selected-count').text(items.length);
                    $('#cache-selected-size').text(formatBytes(bytes));
                    $('#cache-clear').removeClass('layui-btn-disabled').prop('disabled', false);
                } else {
                    $('#cache-selected-count').text(0);
                    $('#cache-selected-size').text('0 B');
                    $('#cache-clear').addClass('layui-btn-disabled').prop('disabled', true);
                }
            }

            $('.cache-item').on('change', updateSelection);
            updateSelection();

            $('#cache-select-safe').on('click', function() {
                $('.cache-item[data-group="safe"]').prop('checked', true);
                updateSelection();
            });

            $('.cache-select-group').on('click', function() {
                let group = $(this).data('group');
                let boxes = $('.cache-item[data-group="' + group + '"]');
                let allChecked = boxes.length > 0 && boxes.filter(':checked').length === boxes.length;
                boxes.prop('checked', !allChecked);
                updateSelection();
            });

            function copyText(text, input) {
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    return navigator.clipboard.writeText(text);
                }
                input.focus();
                input.select();
                try {
                    return document.execCommand('copy') ? Promise.resolve() : Promise.reject(new Error('copy failed'));
                } catch (e) {
                    return Promise.reject(e);
                }
            }

            $('#cache-copy').on('click', function() {
                let input = $('#cache-url')[0];
                copyText(input.value, input).then(function() {
                    layer.msg('已复制外部清理地址', {
                        icon: 1,
                        time: 1500
                    });
                }).catch(function() {
                    input.focus();
                    input.select();
                    layer.msg('浏览器未允许自动复制，地址已选中，请按 Ctrl+C', {
                        icon: 0,
                        time: 3000
                    });
                });
            });

            $('#cache-token').on('click', function() {
                $.ajax({
                    url: '/app/toolcms/admin/cache/token',
                    type: 'post',
                    dataType: 'json',
                    success: function(res) {
                        if (res.code === 0) {
                            $('#cache-url').val(res.url);
                            layer.msg(res.msg, {
                                icon: 1,
                                time: 2000
                            });
                        } else {
                            layer.msg(res.msg || '重置失败', {
                                icon: 2
                            });
                        }
                    },
                    error: function() {
                        layer.msg('重置失败，请稍后重试', {
                            icon: 2
                        });
                    }
                });
            });

            $('#cache-empty-dirs').on('click', function() {
                let button = $(this);
                layer.confirm('将清理 plugin/toolcms/public 下所有不含文件的空文件夹，不会删除任何文件。', {
                    title: '清理空目录',
                    icon: 3
                }, function(index) {
                    layer.close(index);
                    button.addClass('layui-btn-disabled').prop('disabled', true);
                    let loading = layer.load(1, {
                        shade: [0.1, '#fff']
                    });
                    $.ajax({
                        url: '/app/toolcms/admin/cache/empty-dirs',
                        type: 'post',
                        dataType: 'json',
                        success: function(res) {
                            layer.close(loading);
                            button.removeClass('layui-btn-disabled').prop('disabled', false);
                            layer.msg(res.msg || '清理完成', {
                                icon: res.code === 0 ? 1 : 2,
                                time: 2000
                            });
                        },
                        error: function() {
                            layer.close(loading);
                            button.removeClass('layui-btn-disabled').prop('disabled', false);
                            layer.msg('清理失败，请稍后重试', {
                                icon: 2
                            });
                        }
                    });
                });
            });

            $('#cache-clear').on('click', function() {
                let button = $(this);
                let ids = $('.cache-item:checked').map(function() {
                    return $(this).val();
                }).get();
                if (!ids.length) {
                    layer.msg('请先勾选要清理的项目', {
                        icon: 0
                    });
                    return;
                }

                button.addClass('layui-btn-disabled').prop('disabled', true);
                let loading = layer.load(1, {
                    shade: [0.1, '#fff']
                });
                $.ajax({
                    url: '/app/toolcms/admin/cache/clear',
                    type: 'post',
                    data: {
                        ids: ids
                    },
                    dataType: 'json',
                    success: function(res) {
                        layer.close(loading);
                        button.removeClass('layui-btn-disabled').prop('disabled', false);
                        if (res.code === 0) {
                            layer.msg(res.msg, {
                                icon: 1,
                                time: 2200
                            });
                            setTimeout(function() {
                                location.reload();
                            }, 1200);
                        } else {
                            layer.msg(res.msg || '清理失败', {
                                icon: 2
                            });
                        }
                    },
                    error: function() {
                        layer.close(loading);
                        button.removeClass('layui-btn-disabled').prop('disabled', false);
                        layer.msg('清理失败，请稍后重试', {
                            icon: 2
                        });
                    }
                });
            });
        });
    </script>
</body>
</html>
