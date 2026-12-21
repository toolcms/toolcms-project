<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>主题管理</title>
    <meta name="renderer" content="webkit">
    <meta http-equiv="X-UA-Compatible" content="IE=edge,chrome=1">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, minimum-scale=1.0, maximum-scale=1.0, user-scalable=0">
    <link rel="stylesheet" href="/app/toolcms/component/pear/css/pear.css" />
</head>
<body class="pear-container">
    <div class="layui-card">
        <div class="layui-card-body">
            <div style="display:flex;align-items:center;justify-content:space-between;padding:4px 2px 14px;">
                <div class="layui-word-aux">主题目录 plugin/toolcms/themes/，启用后前台立即生效</div>
                <div class="layui-btn-group">
                    <button type="button" class="layui-btn layui-btn-sm layui-btn-normal view-switch" data-view="list">列表</button>
                    <button type="button" class="layui-btn layui-btn-sm layui-btn-primary view-switch" data-view="card">图文</button>
                </div>
            </div>
            <table class="layui-table" id="theme-list" lay-skin="line" style="margin:0;">
                <colgroup>
                    <col width="200">
                    <col width="150">
                    <col width="80">
                    <col width="90">
                    <col width="120">
                    <col>
                    <col width="110">
                    <col width="230">
                </colgroup>
                <thead>
                    <tr>
                        <th>主题</th>
                        <th>目录</th>
                        <th>引擎</th>
                        <th>版本</th>
                        <th>作者</th>
                        <th>说明</th>
                        <th>状态</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($themes as $dir => $info)
                    <tr>
                        <td>{{ $info['name'] ?: $dir }}</td>
                        <td>{{ $dir }}</td>
                        <td>
                            @if(in_array($info['engine'] ?? 'blade', ['smarty', 'cms'], true))
                            <span class="layui-badge layui-bg-blue">Smarty</span>
                            @else
                            <span class="layui-badge layui-bg-gray">Blade</span>
                            @endif
                        </td>
                        <td>{{ $info['version'] ?: '—' }}</td>
                        <td>{{ $info['author'] ?: '—' }}</td>
                        <td>{{ $info['description'] ?: '—' }}</td>
                        <td>
                            @if($dir === $active)
                            <span class="layui-badge layui-bg-green">使用中</span>
                            @else
                            <span class="layui-badge layui-bg-gray">未启用</span>
                            @endif
                        </td>
                        <td>
                            @if($dir === $active)
                            <span class="layui-word-aux">使用中</span>
                            @else
                            <button class="pear-btn pear-btn-primary pear-btn-sm btn-theme-active" data-name="{{ $dir }}">启用</button>
                            @endif
                            <button class="pear-btn pear-btn-sm btn-theme-copy" data-name="{{ $dir }}" style="margin-left:6px;">复制</button>
                            @if($dir !== $active && $dir !== 'default')
                            <button class="pear-btn pear-btn-danger pear-btn-sm btn-theme-remove" data-name="{{ $dir }}" plain style="margin-left:6px;">删除</button>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="layui-word-aux" style="text-align:center;">未找到主题目录</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>

            @php
                $tones = ['layui-bg-blue', 'layui-bg-cyan', 'layui-bg-green', 'layui-bg-purple', 'layui-bg-black', 'layui-bg-red'];
            @endphp
            <div class="layui-row layui-col-space15" id="theme-cards" style="display:none;">
                @forelse($themes as $dir => $info)
                @php
                    $isSmarty = in_array($info['engine'] ?? 'blade', ['smarty', 'cms'], true);
                    if (strpos($dir, 'license') !== false) {
                        $themeIcon = 'layui-icon-note';
                    } elseif (strpos($dir, 'nav') !== false) {
                        $themeIcon = 'layui-icon-website';
                    } elseif ($isSmarty) {
                        $themeIcon = 'layui-icon-template-1';
                    } else {
                        $themeIcon = 'layui-icon-theme';
                    }
                @endphp
                <div class="layui-col-md2 layui-col-sm4 layui-col-xs6">
                    <div class="layui-card" style="height:100%;min-height:260px;margin-bottom:0;overflow:hidden;">
                        <div class="{{ $tones[$loop->index % count($tones)] }}" style="height:112px;position:relative;display:flex;align-items:center;justify-content:center;">
                            <i class="layui-icon {{ $themeIcon }}" style="font-size:44px;color:#fff;opacity:.92;"></i>
                            <span style="position:absolute;left:14px;bottom:10px;color:#fff;font-size:12px;opacity:.85;">{{ $dir }}</span>
                            <span class="layui-badge layui-bg-gray" style="position:absolute;right:12px;top:10px;">
                                {{ $isSmarty ? 'Smarty' : 'Blade' }}
                            </span>
                        </div>
                        <div class="layui-card-body" style="padding:14px 15px;">
                            <div style="font-size:15px;font-weight:600;color:#1f2329;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">{{ $info['name'] ?: $dir }}</div>
                            <div class="layui-word-aux" style="font-size:12px;margin-top:4px;">
                                {{ $info['author'] ?: '—' }} · v{{ $info['version'] ?: '—' }}
                            </div>
                            <div class="layui-word-aux" style="height:40px;line-height:20px;margin-top:8px;overflow:hidden;">
                                {{ $info['description'] ?: '—' }}
                            </div>
                            <div style="margin-top:8px;">
                                @if($dir === $active)
                                <span class="layui-badge layui-bg-green">使用中</span>
                                @else
                                <span class="layui-badge layui-bg-gray">未启用</span>
                                @endif
                            </div>
                            <div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:12px;">
                                @if($dir === $active)
                                <span class="layui-word-aux" style="line-height:30px;">使用中</span>
                                @else
                                <button class="pear-btn pear-btn-primary pear-btn-sm btn-theme-active" data-name="{{ $dir }}">启用</button>
                                @endif
                                <button class="pear-btn pear-btn-sm btn-theme-copy" data-name="{{ $dir }}">复制</button>
                                @if($dir !== $active && $dir !== 'default')
                                <button class="pear-btn pear-btn-danger pear-btn-sm btn-theme-remove" data-name="{{ $dir }}" plain>删除</button>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
                @empty
                <div class="layui-col-md12">
                    <div class="layui-word-aux" style="text-align:center;padding:28px 8px;">未找到主题目录</div>
                </div>
                @endforelse
            </div>

            @if(isset($total) && $total > 0)
            <div id="theme-pager" style="margin-top:16px;"></div>
            @endif

            <div class="layui-word-aux" style="margin-top:12px;line-height:24px;">
                主题目录位于 plugin/toolcms/themes/。Blade 主题需要 layout.blade.php；Smarty 语法主题用 layout.php 等 .php 模板，并在 theme.php 里写 'engine' => 'smarty'。切换后前台立即生效，无需重启。<br>
                复制：从该主题生成一份可改的副本，默认不启用，同时复制 public/themes/ 下的静态资源并改写资源前缀；删除：模板移入 themes/.trash，静态资源移入 themes/.trash-assets（均带时间戳），default 和正在使用的主题不能删。
            </div>
        </div>
    </div>

    <script src="/app/toolcms/component/layui/layui.js"></script>
    <script src="/app/toolcms/component/pear/pear.js"></script>
    <script>
        layui.use(["layer", "jquery", "laypage"], function() {
            let layer = layui.layer;
            let $ = layui.jquery;
            let laypage = layui.laypage;

            function setThemeView(view) {
                let card = view === "card";
                $("#theme-list").toggle(!card);
                $("#theme-cards").toggle(card);
                $(".view-switch").each(function() {
                    let active = $(this).data("view") === view;
                    $(this).toggleClass("layui-btn-normal", active).toggleClass("layui-btn-primary", !active);
                });
                try { localStorage.setItem("toolcms_theme_view", view); } catch (e) {}
            }

            let savedThemeView = "list";
            try { savedThemeView = localStorage.getItem("toolcms_theme_view") || "list"; } catch (e) {}
            setThemeView(savedThemeView === "card" ? "card" : "list");

            $(".view-switch").on("click", function() {
                setThemeView($(this).data("view") === "card" ? "card" : "list");
            });

            if ($("#theme-pager").length) {
                function rememberThemeLimit(limit) {
                    try {
                        document.cookie = "toolcms_theme_limit=" + limit + "; path=/; max-age=2592000; SameSite=Lax";
                    } catch (e) {}
                }
                rememberThemeLimit({{ $perPage }});

                laypage.render({
                    elem: "theme-pager",
                    count: {{ $total }},
                    limit: {{ $perPage }},
                    curr: {{ $page }},
                    layout: ["prev", "page", "next", "skip", "count", "limit"],
                    limits: [10, 20, 30, 50],
                    jump: function(obj, first) {
                        if (!first) {
                            rememberThemeLimit(obj.limit);
                            let targetPage = obj.limit == {{ $perPage }} ? obj.curr : 1;
                            location.href = location.pathname + "?page=" + targetPage + "&limit=" + obj.limit;
                        }
                    }
                });
            }

            $(".btn-theme-active").on("click", function() {
                let name = $(this).data("name");
                let btn = $(this);
                btn.addClass("layui-btn-disabled").prop("disabled", true);
                $.ajax({
                    url: "/app/toolcms/admin/themes/active",
                    data: {name: name},
                    dataType: "json",
                    type: "post",
                    success: function(result) {
                        if (result.code === 0) {
                            layer.msg(result.msg, {icon: 1, time: 1200}, function() {
                                location.reload();
                            });
                        } else {
                            layer.msg(result.msg, {icon: 2, time: 1500});
                            btn.removeClass("layui-btn-disabled").prop("disabled", false);
                        }
                    },
                    error: function() {
                        layer.msg("请求失败，请刷新后重试", {icon: 2});
                        btn.removeClass("layui-btn-disabled").prop("disabled", false);
                    }
                });
            });

            function post(url, data) {
                $.ajax({
                    url: url,
                    data: data,
                    dataType: "json",
                    type: "post",
                    success: function(result) {
                        if (result.code === 0) {
                            layer.msg(result.msg, {icon: 1, time: 1600}, function() {
                                location.reload();
                            });
                        } else {
                            layer.msg(result.msg, {icon: 2, time: 1800});
                        }
                    },
                    error: function() {
                        layer.msg("请求失败，请刷新后重试", {icon: 2});
                    }
                });
            }

            $(".btn-theme-copy").on("click", function() {
                let name = $(this).data("name");
                layer.prompt({
                    title: "复制成新目录（2-30 位小写字母、数字、下划线、中划线）",
                    value: name + "-copy",
                    formType: 0
                }, function(value, index) {
                    layer.close(index);
                    post("/app/toolcms/admin/themes/copy", {from: name, to: value});
                });
            });

            $(".btn-theme-remove").on("click", function() {
                let name = $(this).data("name");
                layer.confirm("目录会移入 themes/.trash，之后可以手工移回。确认删除「" + name + "」？", {
                    icon: 3,
                    title: "删除主题"
                }, function(index) {
                    layer.close(index);
                    post("/app/toolcms/admin/themes/remove", {name: name});
                });
            });
        });
    </script>
</body>
</html>
