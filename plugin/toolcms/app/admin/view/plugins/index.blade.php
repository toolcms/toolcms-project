<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>插件管理</title>
    <meta name="renderer" content="webkit">
    <meta http-equiv="X-UA-Compatible" content="IE=edge,chrome=1">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, minimum-scale=1.0, maximum-scale=1.0, user-scalable=0">
    <link rel="stylesheet" href="/app/toolcms/component/pear/css/pear.css" />
    <style>
        .plugin-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 4px 2px 14px;
        }
        .plugin-bar .hint {
            color: #8a8f99;
            font-size: 13px;
            line-height: 22px;
        }
        .plugin-hook-summary {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px 12px;
            margin: 0 0 12px;
            padding: 9px 12px;
            border: 1px solid #e8e8e1;
            background: #fbfbf8;
            color: #626771;
            font-size: 12px;
            line-height: 20px;
        }
        .plugin-hook-summary strong {
            color: #1f2329;
            font-weight: 600;
            font-variant-numeric: tabular-nums;
        }
        .plugin-hook-summary .hook-sep {
            color: #c3c7ce;
        }
        .plugin-hook-summary .hook-plugin {
            color: #1f2329;
        }
        .plugin-name {
            font-weight: 600;
            color: #1f2329;
        }
        .plugin-desc {
            color: #8a8f99;
            font-size: 12px;
            line-height: 20px;
            margin-top: 2px;
        }
        .plugin-ops .pear-btn + .pear-btn {
            margin-left: 6px;
        }
        .plugin-empty {
            padding: 28px 8px;
            color: #8a8f99;
            text-align: center;
        }
    </style>
</head>
<body class="pear-container">
    <div class="layui-card">
        <div class="layui-card-body">
            <div class="plugin-bar">
                <div class="hint">插件目录 plugin/toolcms/plugins/，只对 TOOLCMS 生效，不会挂到 Webman 全局插件里</div>
                <div style="display:flex;align-items:center;gap:10px;">
                    <div class="layui-btn-group">
                        <button type="button" class="layui-btn layui-btn-sm layui-btn-normal view-switch" data-view="list">列表</button>
                        <button type="button" class="layui-btn layui-btn-sm layui-btn-primary view-switch" data-view="card">图文</button>
                    </div>
                    <button class="pear-btn pear-btn-primary pear-btn-sm" id="upload-plugin">
                        <i class="layui-icon layui-icon-upload"></i> 上传插件包
                    </button>
                </div>
            </div>

            <div class="plugin-hook-summary">
                <span>运行中已注册</span>
                <span><strong>{{ (int)($hookSummary['listeners'] ?? 0) }}</strong> 个监听</span>
                <span class="hook-sep">/</span>
                <span><strong>{{ (int)($hookSummary['hooks'] ?? 0) }}</strong> 个钩子</span>
                @if(!empty($hookSummary['plugins']))
                <span class="hook-sep">·</span>
                @foreach($hookSummary['plugins'] as $hookPlugin)
                <span class="hook-plugin">{{ $hookPlugin['title'] }} <strong>{{ (int)$hookPlugin['count'] }}</strong></span>
                @endforeach
                @else
                <span>暂无插件注册钩子</span>
                @endif
            </div>

            <table class="layui-table" id="plugin-list" lay-skin="line" style="margin:0;">
                <colgroup>
                    <col width="200">
                    <col width="150">
                    <col width="80">
                    <col width="90">
                    <col width="120">
					<col width="120">
                    <col>
                    <col width="110">
                    <col width="310">
                </colgroup>
                <thead>
                    <tr>
                        <th>插件</th>
                        <th>目录</th>
                        <th>版本</th>
                        <th>作者</th>
                        <th title="按插件运行时实际注册的监听数统计，未启用插件不注册钩子">钩子数量</th>
                        <th>菜单数量</th>
						<th>介绍</th>
                        <th>状态</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($plugins as $name => $plugin)
                    <tr>
                        <td>
                            <div class="plugin-name">{{ $plugin['title'] }}</div>
                        </td>
                        <td>{{ $name }}</td>
                        <td>{{ $plugin['version'] ?: '—' }}</td>
                        <td>{{ $plugin['author'] ?: '—' }}</td>
                        <td>{{ $plugin['hook_count'] }}</td>
                        <td>{{ $plugin['menu_count'] }}</td>
                       <td>
                            <div class="plugin-desc">{{ $plugin['description'] ?: '—' }}</div>
                        </td>						
                        <td>
                            @if($plugin['enabled'])
                            <span class="layui-badge layui-bg-green">已启用</span>
                            @elseif($plugin['installed'])
                            <span class="layui-badge layui-bg-gray">已停用</span>
                            @else
                            <span class="layui-badge layui-bg-orange">未启用</span>
                            @endif
                            @if($plugin['error'])
                            <div class="plugin-desc" style="color:#f56c6c;">{{ $plugin['error'] }}</div>
                            @endif
                        </td>
                        <td class="plugin-ops">
                            @if($plugin['enabled'])
                            <button class="pear-btn pear-btn-sm btn-plugin-disable" data-name="{{ $name }}">停用</button>
                            @else
                            <button class="pear-btn pear-btn-primary pear-btn-sm btn-plugin-enable" data-name="{{ $name }}">启用</button>
                            @endif

                            @if($plugin['enabled'] && $plugin['has_page'])
                            <button class="pear-btn pear-btn-sm btn-plugin-open" data-name="{{ $name }}">打开</button>
                            @endif

                            @if($plugin['enabled'] && $plugin['has_settings_page'])
                            <button class="pear-btn pear-btn-sm btn-plugin-settings" data-name="{{ $name }}">设置</button>
                            @endif

                            @if($plugin['installed'])
                            <button class="pear-btn pear-btn-warming pear-btn-sm btn-plugin-uninstall" data-name="{{ $name }}" plain>卸载</button>
                            @endif

                            @if(! $plugin['is_builtin'])
                            <button class="pear-btn pear-btn-danger pear-btn-sm btn-plugin-remove" data-name="{{ $name }}" plain>删除</button>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="9" class="plugin-empty">plugins 目录里还没有插件，可以先上传一个 zip 插件包</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>

            @php
                $tones = ['layui-bg-blue', 'layui-bg-cyan', 'layui-bg-green', 'layui-bg-purple', 'layui-bg-black', 'layui-bg-red'];
            @endphp
            <div class="layui-row layui-col-space15" id="plugin-cards" style="display:none;">
                @forelse($plugins as $name => $plugin)
                <div class="layui-col-md2 layui-col-sm4 layui-col-xs6">
                    <div class="layui-card" style="height:100%;min-height:260px;margin-bottom:0;overflow:hidden;">
                        <div class="{{ $tones[$loop->index % count($tones)] }}" style="height:112px;position:relative;display:flex;align-items:center;justify-content:center;">
                            <i class="layui-icon {{ $plugin['icon'] ?: 'layui-icon-app' }}" style="font-size:44px;color:#fff;opacity:.92;"></i>
                            <span style="position:absolute;left:14px;bottom:10px;color:#fff;font-size:12px;opacity:.85;">{{ $name }}</span>
                        </div>
                        <div class="layui-card-body" style="padding:14px 15px;">
                            <div style="font-size:15px;font-weight:600;color:#1f2329;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">{{ $plugin['title'] }}</div>
                            <div class="layui-word-aux" style="font-size:12px;margin-top:4px;">
                                {{ $plugin['author'] ?: '—' }} · v{{ $plugin['version'] ?: '—' }}
                            </div>
                            <div class="layui-word-aux" style="height:40px;line-height:20px;margin-top:8px;overflow:hidden;">
                                {{ $plugin['description'] ?: '—' }}
                            </div>
                            <div style="margin-top:8px;">
                                @if($plugin['enabled'])
                                <span class="layui-badge layui-bg-green">已启用</span>
                                @elseif($plugin['installed'])
                                <span class="layui-badge layui-bg-gray">已停用</span>
                                @else
                                <span class="layui-badge layui-bg-orange">未启用</span>
                                @endif
                                <span class="layui-badge layui-bg-gray">钩子 {{ $plugin['hook_count'] }}</span>
                                <span class="layui-badge layui-bg-gray">菜单 {{ $plugin['menu_count'] }}</span>
                                @if($plugin['error'])
                                <div class="layui-word-aux" style="color:#f56c6c;margin-top:6px;">{{ $plugin['error'] }}</div>
                                @endif
                            </div>
                            <div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:12px;">
                                @if($plugin['enabled'])
                                <button class="pear-btn pear-btn-sm btn-plugin-disable" data-name="{{ $name }}">停用</button>
                                @else
                                <button class="pear-btn pear-btn-primary pear-btn-sm btn-plugin-enable" data-name="{{ $name }}">启用</button>
                                @endif

                                @if($plugin['enabled'] && $plugin['has_page'])
                                <button class="pear-btn pear-btn-sm btn-plugin-open" data-name="{{ $name }}">打开</button>
                                @endif

                                @if($plugin['enabled'] && $plugin['has_settings_page'])
                                <button class="pear-btn pear-btn-sm btn-plugin-settings" data-name="{{ $name }}">设置</button>
                                @endif

                                @if($plugin['installed'])
                                <button class="pear-btn pear-btn-warming pear-btn-sm btn-plugin-uninstall" data-name="{{ $name }}" plain>卸载</button>
                                @endif

                                @if(! $plugin['is_builtin'])
                                <button class="pear-btn pear-btn-danger pear-btn-sm btn-plugin-remove" data-name="{{ $name }}" plain>删除</button>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
                @empty
                <div class="layui-col-md12">
                    <div class="plugin-empty">plugins 目录里还没有插件，可以先上传一个 zip 插件包</div>
                </div>
                @endforelse
            </div>

            @if(isset($total) && $total > 0)
            <div id="plugin-pager" style="margin-top:16px;"></div>
            @endif

            <div class="layui-word-aux" style="margin-top:14px;line-height:24px;">
                启用：执行 install.sql（如果有）、加载钩子，并把设置入口挂到一级「插件配置」；停用：关闭钩子、移除设置入口，数据与设置保留；
                卸载：清空该插件的数据表与设置，目录保留；删除：目录移入 plugins/.trash（带时间戳）。
                <br>
                插件钩子改动即时生效，插件自带前台路由（routes.php）需要重载 webman 后生效。
				<br>
                当前已注册的钩子（{{ (int)($hookSummary['hooks'] ?? 0) }} 个钩子 / {{ (int)($hookSummary['listeners'] ?? 0) }} 个监听）：
                @if($hooks)
                @foreach($hooks as $hookName => $count)
                <span class="layui-badge layui-bg-gray" style="margin:2px 4px 2px 0;">{{ $hookName }} × {{ $count }}</span>
                @endforeach
                @else
                <span>无</span>
                @endif
            </div>
        </div>
    </div>

    <script src="/app/toolcms/component/layui/layui.js"></script>
    <script src="/app/toolcms/component/pear/pear.js"></script>
    <script>
        layui.use(["layer", "jquery", "upload", "laypage"], function() {
            let layer = layui.layer;
            let $ = layui.jquery;
            let upload = layui.upload;
            let laypage = layui.laypage;

            function setPluginView(view) {
                let card = view === "card";
                $("#plugin-list").toggle(!card);
                $("#plugin-cards").toggle(card);
                $(".view-switch").each(function() {
                    let active = $(this).data("view") === view;
                    $(this).toggleClass("layui-btn-normal", active).toggleClass("layui-btn-primary", !active);
                });
                try { localStorage.setItem("toolcms_plugin_view", view); } catch (e) {}
            }

            let savedPluginView = "list";
            try { savedPluginView = localStorage.getItem("toolcms_plugin_view") || "list"; } catch (e) {}
            setPluginView(savedPluginView === "card" ? "card" : "list");

            $(".view-switch").on("click", function() {
                setPluginView($(this).data("view") === "card" ? "card" : "list");
            });

            function rememberPluginLimit(limit) {
                try {
                    document.cookie = "toolcms_plugin_limit=" + limit + "; path=/; max-age=2592000; SameSite=Lax";
                } catch (e) {}
            }
            function rememberPluginPage(page) {
                try {
                    // 浏览器会话内记住当前页码，从设置页返回时接着看
                    document.cookie = "toolcms_plugin_page=" + page + "; path=/; SameSite=Lax";
                } catch (e) {}
            }
            rememberPluginLimit({{ $perPage }});
            rememberPluginPage({{ $page }});

            if ($("#plugin-pager").length) {
                laypage.render({
                    elem: "plugin-pager",
                    count: {{ $total }},
                    limit: {{ $perPage }},
                    curr: {{ $page }},
                    layout: ["prev", "page", "next", "skip", "count", "limit"],
                    limits: [10, 20, 30, 50],
                    jump: function(obj, first) {
                        if (!first) {
                            let targetPage = obj.limit == {{ $perPage }} ? obj.curr : 1;
                            rememberPluginLimit(obj.limit);
                            rememberPluginPage(targetPage);
                            location.href = location.pathname + "?page=" + targetPage + "&limit=" + obj.limit;
                        }
                    }
                });
            }

            function post(url, data, tip) {
                $.ajax({
                    url: url,
                    data: data,
                    dataType: "json",
                    type: "post",
                    success: function(result) {
                        if (result.code === 0) {
                            layer.msg(result.msg, {icon: 1, time: 1800}, function() {
                                location.reload();
                            });
                        } else {
                            layer.msg(result.msg, {icon: 2, time: 2400});
                        }
                    },
                    error: function() {
                        layer.msg("请求失败，请刷新后重试", {icon: 2});
                    }
                });
            }

            function confirmPost(url, data, text) {
                layer.confirm(text, {icon: 3, title: "确认操作"}, function(index) {
                    layer.close(index);
                    post(url, data);
                });
            }

            $(".btn-plugin-enable").on("click", function() {
                let btn = $(this);
                btn.addClass("layui-btn-disabled").prop("disabled", true);
                post("/app/toolcms/admin/plugins/enable", {name: btn.data("name")});
            });

            $(".btn-plugin-disable").on("click", function() {
                let btn = $(this);
                btn.addClass("layui-btn-disabled").prop("disabled", true);
                post("/app/toolcms/admin/plugins/disable", {name: btn.data("name")});
            });

            $(".btn-plugin-open").on("click", function() {
                rememberPluginPage({{ $page }});
                location.href = "/app/toolcms/admin/plugins/page?name=" + encodeURIComponent($(this).data("name"));
            });

            $(".btn-plugin-settings").on("click", function() {
                rememberPluginPage({{ $page }});
                location.href = "/app/toolcms/admin/plugins/settings?name=" + encodeURIComponent($(this).data("name"));
            });

            $(".btn-plugin-uninstall").on("click", function() {
                let name = $(this).data("name");
                confirmPost("/app/toolcms/admin/plugins/uninstall", {name: name},
                    "卸载会清空「" + name + "」的数据表与设置，插件目录保留。确认卸载？");
            });

            $(".btn-plugin-remove").on("click", function() {
                let name = $(this).data("name");
                confirmPost("/app/toolcms/admin/plugins/remove", {name: name},
                    "插件目录会移入 plugins/.trash，之后可以手工移回。确认删除「" + name + "」？");
            });

            upload.render({
                elem: "#upload-plugin",
                url: "/app/toolcms/admin/plugins/upload",
                field: "file",
                accept: "file",
                exts: "zip",
                size: 30720,
                done: function(result) {
                    if (result.code === 0) {
                        layer.msg(result.msg, {icon: 1, time: 2000}, function() {
                            location.reload();
                        });
                    } else {
                        layer.msg(result.msg, {icon: 2, time: 2400});
                    }
                },
                error: function() {
                    layer.msg("上传失败，请重试", {icon: 2});
                }
            });
        });
    </script>
</body>
</html>
