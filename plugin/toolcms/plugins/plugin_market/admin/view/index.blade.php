<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>本地应用</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="/app/toolcms/component/pear/css/pear.css" />
    <link rel="stylesheet" href="/app/toolcms/component/layui/css/layui.css" />
    <style>
        body { background: #f6f6f2; }
        .app-card { box-shadow: none; border: 1px solid #e6e6df; border-radius: 4px; background: #fff; }
        .app-note { padding: 12px 14px; margin-bottom: 14px; border: 1px solid #e6e6df; border-radius: 3px; background: #fbfbf8; color: #4b4f56; font-size: 12px; line-height: 22px; }
        .app-note strong { color: #1f2329; }
        .app-mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-variant-numeric: tabular-nums; }
        .app-name { color: #1f2329; }
        .app-desc { margin-top: 3px; color: #8a8e96; font-size: 12px; line-height: 18px; max-width: 520px; }
        .app-status { display: inline-block; padding: 0 8px; height: 22px; line-height: 22px; border-radius: 2px; font-size: 12px; }
        .app-status-on { color: #1f6b3a; background: #edf5ef; border: 1px solid #cfdfd3; }
        .app-status-off { color: #8a6d1d; background: #fbf5e8; border: 1px solid #e8dcc2; }
        .app-status-new { color: #8a8e96; background: #f4f4f1; border: 1px solid #e2e2dc; }
        .app-status-warn { color: #8a4b1d; background: #fbf1e8; border: 1px solid #e8d3c2; }
        .app-status-root { color: #1f4b7a; background: #eef3f9; border: 1px solid #d3e0ec; margin-left: 6px; }
        .app-ops { display: flex; gap: 6px; align-items: center; justify-content: center; }
        .app-ops .pear-btn { margin: 0; }
        .app-tables { color: #6b7078; font-size: 11px; line-height: 16px; margin-top: 4px; }
        .app-path { color: #9aa0a6; font-size: 11px; }
    </style>
</head>
<body class="pear-container">
<div class="layui-card app-card">
    <div class="layui-card-header" style="display:flex;align-items:center;justify-content:space-between;font-weight:600;">
        <span>本地应用</span>
        <button class="pear-btn pear-btn-sm" id="back-plugin" type="button">返回插件列表</button>
    </div>
    <div class="layui-card-body">
        <div class="app-note">
            <div><strong>范围：</strong>只扫描 <span class="app-mono">{{ $root }}</span> 下与 toolcms 同级的应用。</div>
            <div><strong>数据：</strong>安装脚本统一使用 TOOLCMS 主库；卸载会删除应用数据表和登记，代码目录保留；删除应用会同时永久删除代码目录及 runtime 下的应用缓存文件。</div>
            <div><strong>主应用：</strong>同一时刻只有一个应用占用根目录 <span class="app-mono">/</span>，其余应用走各自的二级目录。切换主应用后需重启 Webman 生效；取消主应用则根目录交还 TOOLCMS 首页。改完直接「重启 Webman」，页面会自动刷新。</div>
        </div>

        <table id="apps-table" lay-filter="apps-table"></table>
    </div>
</div>

<script type="text/html" id="app-toolbar">
    <button class="pear-btn pear-btn-primary pear-btn-sm" lay-event="refresh">重新扫描</button>
    <button class="pear-btn pear-btn-success pear-btn-sm" lay-event="restart">重启 Webman</button>
</script>

<script src="/app/toolcms/component/layui/layui.js"></script>
<script src="/app/toolcms/component/pear/pear.js"></script>
<script>
layui.use(["jquery", "table", "layer"], function () {
    var $ = layui.jquery, table = layui.table, layer = layui.layer;

    function api(action) {
        return "/app/toolcms/admin/plugins/api?name=plugin_market&action=" + action;
    }

    // 应用路由在进程启动时注册，改完必须让 worker 重建；这里给一键重启 + 自动刷新。
    function restartWebman() {
        $.post(api("restartWebman"), {}, function (res) {
            if (!res || res.code !== 0) {
                layer.msg((res && res.msg) || "重启失败", {icon: 2});
                return;
            }
            var tip = layer.msg("正在重启 Webman…", {icon: 16, time: 0, shade: 0.1});
            var tries = 0;
            var probe = function () {
                tries++;
                $.ajax({url: "/", type: "get", cache: false, timeout: 3000, dataType: "text"})
                    .done(function () {
                        layer.close(tip);
                        location.reload();
                    })
                    .fail(function () {
                        if (tries >= 30) {
                            layer.close(tip);
                            layer.msg("重启超时，请查看启动窗口里的报错", {icon: 2});
                            return;
                        }
                        setTimeout(probe, 1000);
                    });
            };
            // 先等旧进程退场，再开始探测新进程
            setTimeout(probe, 4000);
        }, "json").fail(function () {
            layer.msg("重启请求没有返回，等几秒刷新页面确认", {icon: 2});
        });
    }

    function askRestart(text) {
        layer.confirm(text + "。现在重启？", {title: "重启 Webman", btn: ["立即重启", "稍后"]}, function (index) {
            layer.close(index);
            restartWebman();
        });
    }

    function statusLabel(d) {
        if (d.enabled) {
            return '<span class="app-status app-status-on">已启用</span>';
        }
        if (d.installed) {
            return '<span class="app-status app-status-off">已安装未启用</span>';
        }
        if ((d.tables || []).length > 0) {
            return '<span class="app-status app-status-warn">未安装 · 有数据表</span>';
        }
        return '<span class="app-status app-status-new">未安装</span>';
    }

    table.render({
        elem: "#apps-table",
        url: api("data"),
        toolbar: "#app-toolbar",
        defaultToolbar: [],
        page: false,
        cols: [[
            {field: "title", title: "应用", minWidth: 260, templet: function (d) {
                return '<div class="app-name">' + layui.util.escape(d.title) + '</div>'
                    + '<div class="app-mono app-path">' + layui.util.escape(d.name) + '</div>'
                    + '<div class="app-desc">' + layui.util.escape(d.description || "") + '</div>';
            }},
            {field: "version", title: "版本", width: 100, templet: function (d) {
                return '<span class="app-mono">' + layui.util.escape(d.version || "-") + '</span>';
            }},
            {field: "tables", title: "数据表", width: 150, templet: function (d) {
                var count = (d.tables || []).length;
                var names = (d.tables || []).join(", ");
                return '<span class="app-mono">' + count + '</span>'
                    + (count ? '<div class="app-tables" title="' + layui.util.escape(names) + '">' + layui.util.escape(names) + '</div>' : "");
            }},
            {field: "menu_count", title: "菜单", width: 72, align: "center", templet: function (d) {
                return '<span class="app-mono">' + (d.menu_count || 0) + '</span>';
            }},
            {field: "status", title: "状态", width: 210, templet: function (d) {
                var html = statusLabel(d);
                if (d.is_root) {
                    html += '<span class="app-status app-status-root">主应用 · 根目录 /</span>';
                }
                return html;
            }},
            {title: "操作", width: 400, align: "center", templet: function (d) {
                var html = '<div class="app-ops">';
                if (d.rootable && d.enabled) {
                    html += d.is_root
                        ? '<button class="pear-btn pear-btn-primary pear-btn-xs" lay-event="clearRoot">取消主应用</button>'
                        : '<button class="pear-btn pear-btn-xs" lay-event="setRoot">设为主应用</button>';
                }
                if (d.enabled) {
                    html += '<button class="pear-btn pear-btn-danger pear-btn-xs" lay-event="disable">停用</button>';
                    html += '<button class="pear-btn pear-btn-success pear-btn-xs" lay-event="uninstall">卸载</button>';
                } else if (d.installed) {
                    html += '<button class="pear-btn pear-btn-primary pear-btn-xs" lay-event="enable">启用</button>';
                    html += '<button class="pear-btn pear-btn-success pear-btn-xs" lay-event="uninstall">卸载</button>';
                } else {
                    html += '<button class="pear-btn pear-btn-primary pear-btn-xs" lay-event="install">安装并启用</button>';
                }
                html += '<button class="pear-btn pear-btn-danger pear-btn-xs" lay-event="delete">删除应用</button>';
                html += '</div>';
                return html;
            }}
        ]]
    });

    table.on("toolbar(apps-table)", function (obj) {
        if (obj.event === "refresh") {
            table.reload("apps-table", {page: {curr: 1}});
        }
        if (obj.event === "restart") {
            layer.confirm("重启期间站点会短暂无法访问（约 5 秒），完成后页面自动刷新。继续？", {title: "重启 Webman"}, function (index) {
                layer.close(index);
                restartWebman();
            });
        }
    });

    table.on("tool(apps-table)", function (obj) {
        var d = obj.data;
        var map = {install: "installApp", enable: "enableApp", disable: "disableApp", uninstall: "uninstallApp", delete: "deleteApp", setRoot: "setRootApp", clearRoot: "clearRootApp"};
        var action = map[obj.event];
        if (!action) { return; }

        var run = function () {
            $.post(api(action), {app: d.name}, function (res) {
                if (res.code === 0) {
                    layer.msg(res.msg || "操作成功", {icon: 1});
                    table.reload("apps-table", {page: {curr: 1}});
                    // 触发即时的操作（启用/停用/卸载由中间件按登记实时判断）不打扰，只提示成功
                    var needRestart = {installApp: 1, setRootApp: 1, clearRootApp: 1, deleteApp: 1}[action];
                    if (needRestart) {
                        setTimeout(function () {
                            askRestart(action === "deleteApp"
                                ? "应用已删除，重启 Webman 后相关路由才会彻底清掉"
                                : "操作已保存，重启 Webman 后应用路由才会生效");
                        }, 400);
                    }
                } else {
                    layer.msg(res.msg || "操作失败", {icon: 2});
                }
            }, "json");
        };

        if (obj.event === "uninstall") {
            layer.confirm("卸载会移除应用登记和左侧菜单，并删除该应用的数据表；代码目录保留。此操作不可撤销。继续？", {title: "卸载应用"}, function (index) {
                layer.close(index);
                run();
            });
            return;
        }
        if (obj.event === "delete") {
            layer.confirm("删除应用会移除登记、删除数据表，永久删除 plugin/" + d.name + " 整个目录，并清理 runtime 下的 " + d.name + " 缓存文件。此操作不可撤销。继续？", {title: "删除应用"}, function (index) {
                layer.close(index);
                run();
            });
            return;
        }
        if (obj.event === "disable") {
            layer.confirm("停用后该应用的后台与前台都会返回 404，数据保留。继续？", {title: "停用应用"}, function (index) {
                layer.close(index);
                run();
            });
            return;
        }
        if (obj.event === "setRoot") {
            layer.confirm("设为主应用后，「" + d.title + "」的前台会占用根目录 /，其他应用与 TOOLCMS 首页退到各自的二级目录。需重启 Webman 生效。继续？", {title: "设为主应用"}, function (index) {
                layer.close(index);
                run();
            });
            return;
        }
        if (obj.event === "clearRoot") {
            layer.confirm("取消后根目录 / 交还 TOOLCMS 首页，「" + d.title + "」退回二级目录。需重启 Webman 生效。继续？", {title: "取消主应用"}, function (index) {
                layer.close(index);
                run();
            });
            return;
        }
        run();
    });

    $("#back-plugin").on("click", function () {
        location.href = "/app/toolcms/admin/plugins/index";
    });
});
</script>
</body>
</html>
