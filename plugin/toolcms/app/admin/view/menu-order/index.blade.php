<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>菜单管理</title>
    <meta name="renderer" content="webkit">
    <meta http-equiv="X-UA-Compatible" content="IE=edge,chrome=1">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, minimum-scale=1.0, maximum-scale=1.0, user-scalable=0">
    <link rel="stylesheet" href="/app/toolcms/component/pear/css/pear.css" />
    <style>
        .menu-order-list {
            margin: 0;
            padding: 0;
            list-style: none;
        }
        .menu-order-item {
            list-style: none;
        }
        .menu-order-row {
            display: flex;
            align-items: center;
            gap: 9px;
            min-height: 40px;
            padding-right: 10px;
            border-top: 1px solid #edf0f3;
            box-sizing: border-box;
        }
        .menu-order-seq {
            width: 20px;
            flex-shrink: 0;
            color: #8a919b;
            font: 12px/1 ui-monospace, Consolas, monospace;
        }
        .menu-order-title {
            color: #1f2329;
            font-size: 13px;
            white-space: nowrap;
        }
        .menu-order-key {
            min-width: 0;
            overflow: hidden;
            color: #a3aab3;
            font: 11px/1 ui-monospace, Consolas, monospace;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .menu-order-actions {
            display: flex;
            gap: 5px;
            margin-left: auto;
            flex-shrink: 0;
        }
        .menu-order-up,
        .menu-order-down {
            height: 24px;
            padding: 0 8px;
            border: 1px solid #dfe3e8;
            border-radius: 2px;
            background: #fff;
            color: #4b5563;
            font-size: 12px;
            line-height: 22px;
            cursor: pointer;
        }
        .menu-order-up:hover:not(:disabled),
        .menu-order-down:hover:not(:disabled) {
            border-color: #b9c1cb;
            color: #1f2329;
        }
        .menu-order-up:disabled,
        .menu-order-down:disabled {
            color: #c5cad1;
            cursor: default;
        }
        .menu-order-status-default,
        .menu-order-status-custom {
            display: inline-block;
            padding: 0 6px;
            border-radius: 2px;
            font-size: 11px;
            line-height: 18px;
        }
        .menu-order-status-default {
            border: 1px solid #dfe3e8;
            color: #8a919b;
        }
        .menu-order-status-custom {
            border: 1px solid #c7e3d4;
            color: #1f7a4d;
        }
        #menu-order-tree > .menu-order-item:first-child > .menu-order-row {
            border-top: 0;
        }
        .menu-order-list[data-parent]:not([data-parent=""]) {
            margin-left: 20px;
            border-left: 1px solid #edf0f3;
        }
    </style>
</head>
<body class="pear-container">
    <div class="layui-card">
        <div class="layui-card-header">菜单顺序</div>
        <div class="layui-card-body">
            <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:16px;">
                <div style="min-width:0;">
                    <div style="font-size:13px;color:#1f2329;">上下移动一级菜单和子菜单，保存后按新顺序显示。</div>
                    <div class="layui-word-aux" style="margin-top:4px;line-height:20px;">
                        顺序保存在 <span style="font-family:ui-monospace,Consolas,monospace;">plugin/toolcms/config/menu_order.json</span>，不写数据库；删除该文件即恢复默认。
                    </div>
                </div>
                <div style="flex-shrink:0;text-align:right;">
                    @if($has_order)
                    <span id="menu-order-status" class="menu-order-status-custom">自定义顺序</span>
                    @else
                    <span id="menu-order-status" class="menu-order-status-default">默认顺序</span>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="layui-card">
        <div class="layui-card-header">左侧菜单</div>
        <div class="layui-card-body" style="padding-top:8px;padding-bottom:8px;">
            <ul id="menu-order-tree" class="menu-order-list" data-parent="">
                @include('menu-order/tree', ['items' => $tree, 'level' => 0])
            </ul>
        </div>
    </div>

    <div class="layui-card">
        <div class="layui-card-body">
            <div style="display:flex;align-items:center;gap:8px;">
                <button type="button" class="pear-btn pear-btn-primary pear-btn-sm" id="menu-order-save">保存顺序</button>
                <button type="button" class="pear-btn pear-btn-sm" id="menu-order-reset">恢复默认</button>
                <span class="layui-word-aux" style="margin-left:4px;">保存后刷新整个后台页面，左侧菜单才会更新。</span>
            </div>
        </div>
    </div>

    <script src="/app/toolcms/component/layui/layui.js"></script>
    <script src="/app/toolcms/component/pear/pear.js"></script>
    <script>
        layui.use(["layer", "jquery"], function() {
            var layer = layui.layer;
            var $ = layui.jquery;
            var saveUrl = @json($save_url);
            var resetUrl = @json($reset_url);

            function refresh(list) {
                var items = list.children('li');
                items.each(function(index) {
                    var row = $(this).children('.menu-order-row');
                    row.find('.menu-order-seq').text(String(index + 1).padStart(2, '0'));
                    row.find('.menu-order-up').prop('disabled', index === 0);
                    row.find('.menu-order-down').prop('disabled', index === items.length - 1);
                });
            }

            function refreshAll() {
                $('#menu-order-tree').find('ul.menu-order-list').addBack().each(function() {
                    refresh($(this));
                });
            }

            function collect(list, result, children) {
                list.children('li').each(function() {
                    var item = $(this);
                    var key = String(item.attr('data-menu-key') || '');
                    if (key === '') {
                        return;
                    }
                    result.push(key);
                    var childList = item.children('ul.menu-order-list');
                    if (childList.length) {
                        children[key] = [];
                        collect(childList, children[key], children);
                    }
                });
            }

            function payload() {
                var order = {top: [], children: {}};
                collect($('#menu-order-tree'), order.top, order.children);
                return order;
            }

            $('#menu-order-tree').on('click', '.menu-order-up', function() {
                var item = $(this).closest('li');
                var previous = item.prev('li');
                if (!previous.length) {
                    return;
                }
                item.insertBefore(previous);
                refresh(item.parent());
            });

            $('#menu-order-tree').on('click', '.menu-order-down', function() {
                var item = $(this).closest('li');
                var next = item.next('li');
                if (!next.length) {
                    return;
                }
                item.insertAfter(next);
                refresh(item.parent());
            });

            $('#menu-order-save').on('click', function() {
                var button = $(this);
                button.prop('disabled', true);
                var loading = layer.load(1, {shade: [0.1, '#fff']});
                $.ajax({
                    url: saveUrl,
                    type: 'post',
                    dataType: 'json',
                    data: {order: JSON.stringify(payload())},
                    success: function(res) {
                        layer.close(loading);
                        button.prop('disabled', false);
                        if (res.code === 0) {
                            $('#menu-order-status')
                                .removeClass('menu-order-status-default')
                                .addClass('menu-order-status-custom')
                                .text('自定义顺序');
                        }
                        layer.msg(res.msg || '保存完成', {icon: res.code === 0 ? 1 : 2, time: 2200});
                    },
                    error: function() {
                        layer.close(loading);
                        button.prop('disabled', false);
                        layer.msg('保存失败，请稍后重试', {icon: 2});
                    }
                });
            });

            $('#menu-order-reset').on('click', function() {
                layer.confirm('恢复默认会删除已保存的菜单顺序，确定继续？', {
                    title: '恢复默认',
                    icon: 3
                }, function(index) {
                    layer.close(index);
                    var button = $('#menu-order-reset');
                    button.prop('disabled', true);
                    var loading = layer.load(1, {shade: [0.1, '#fff']});
                    $.ajax({
                        url: resetUrl,
                        type: 'post',
                        dataType: 'json',
                        success: function(res) {
                            layer.close(loading);
                            button.prop('disabled', false);
                            layer.msg(res.msg || '已恢复默认', {icon: res.code === 0 ? 1 : 2, time: 2200});
                            if (res.code === 0) {
                                setTimeout(function() {
                                    location.reload();
                                }, 900);
                            }
                        },
                        error: function() {
                            layer.close(loading);
                            button.prop('disabled', false);
                            layer.msg('恢复失败，请稍后重试', {icon: 2});
                        }
                    });
                });
            });

            refreshAll();
        });
    </script>
</body>
</html>
