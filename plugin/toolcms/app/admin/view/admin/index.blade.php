<!DOCTYPE html>
<html lang="zh-cn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
    <title>{{ $adminTitle }}</title>
    <link rel="stylesheet" href="/app/toolcms/component/pear/css/pear.css" />
    <link rel="stylesheet" href="/app/toolcms/admin/css/loader.css" />
    <link rel="stylesheet" href="/app/toolcms/admin/css/admin.css" />
    <link rel="stylesheet" href="/app/toolcms/admin/css/reset.css?v=20261124a" />
</head>
<body class="layui-layout-body pear-admin">
<div class="layui-layout layui-layout-admin">
    <div class="layui-header">
        <div class="layui-logo" id="admin-logo" title="刷新后台并关闭所有标签页">
            <img class="logo">
            <span class="title"></span>
        </div>
        <ul class="layui-nav layui-layout-left">
            <li class="collapse layui-nav-item"><a href="#" class="layui-icon layui-icon-shrink-right"></a></li>
            <li class="home layui-nav-item"><a href="{{ $homeUrl }}" target="_blank" rel="noopener" class="layui-icon layui-icon-home" title="访问前台首页"></a></li>
            <li class="refresh layui-nav-item"><a href="#" class="layui-icon layui-icon-refresh-1" loading="600"></a></li>
        </ul>
        <div id="control" class="layui-layout-control"></div>
        <ul class="layui-nav layui-layout-right">
            <li class="layui-nav-item layui-hide-xs"><a href="#" class="menuSearch layui-icon layui-icon-search"></a></li>
            <li class="layui-nav-item layui-hide-xs"><a href="#" class="fullScreen layui-icon layui-icon-screen-full"></a></li>
            <li class="layui-nav-item user">
                <a class="layui-icon layui-icon-username" href="javascript:;"></a>
                <dl class="layui-nav-child">
                    <dd><a user-menu-url="{{ $profileUrl }}" user-menu-id="10" user-menu-title="基本资料">基本资料</a></dd>
                    <dd><a href="javascript:void(0);" class="logout">注销登录</a></dd>
                </dl>
            </li>
            <li class="layui-nav-item setting"><a href="#" class="layui-icon layui-icon-more-vertical"></a></li>
        </ul>
    </div>
    <div class="layui-side layui-bg-black">
        <div class="layui-logo">
            <img class="logo">
            <span class="title"></span>
        </div>
        <div class="layui-side-scroll">
            <div id="sideMenu"></div>
        </div>
    </div>
    <div class="layui-body">
        <div id="content"></div>
    </div>
    <div class="layui-footer layui-text">
        <span class="left">TOOLCMS</span>
        <span class="center"></span>
    </div>
    <div class="pear-cover"></div>
    <div class="loader-main"><div class="loader"></div></div>
</div>
<div class="pear-collapsed-pe collapse"><a href="#" class="layui-icon layui-icon-shrink-right"></a></div>
<script src="/app/toolcms/component/layui/layui.js?v=2.8.12"></script>
<script src="/app/toolcms/component/pear/pear.js?v=20261230a"></script>
<script>
    // 兼容旧标签页缓存：早期默认页 id=0「数据看板」与菜单「工作台」是同一页，
    // 保留会造成两个重复标签。这里在渲染前移除旧默认页，并修正当前标签。
    (function () {
        try {
            var raw = sessionStorage.getItem("content-pear-tab-data");
            if (!raw) return;
            var tabs = JSON.parse(raw);
            if (!Array.isArray(tabs)) return;
            var changed = false;
            tabs = tabs.filter(function (item) {
                if (String(item.id) === "0") {
                    changed = true;
                    return false;
                }
                return true;
            });
            if (!changed) return;
            if (!tabs.length) {
                sessionStorage.removeItem("content-pear-tab-data");
                sessionStorage.removeItem("content-pear-tab-data-current");
                return;
            }
            sessionStorage.setItem("content-pear-tab-data", JSON.stringify(tabs));
            if (String(sessionStorage.getItem("content-pear-tab-data-current")) === "0") {
                sessionStorage.setItem("content-pear-tab-data-current", String(tabs[tabs.length - 1].id));
            }
        } catch (e) {}
    })();

    document.addEventListener("click", function (event) {
        var logo = event.target.closest && event.target.closest(".layui-logo");
        if (!logo) return;
        event.preventDefault();
        event.stopPropagation();
        sessionStorage.removeItem("content-pear-tab-data");
        sessionStorage.removeItem("content-pear-tab-data-current");
        location.reload();
    }, true);

    window.Admin = { Account: {} };

    layui.use(["admin", "jquery", "popup", "drawer"], function () {
        var $ = layui.$;
        var admin = layui.admin;
        var popup = layui.popup;

        admin.setConfigType("json");
        admin.setConfigPath("{{ $configUrl }}");
        admin.render();

        $(".layui-logo").css("cursor", "pointer").attr("title", "刷新后台并关闭所有标签页");

        admin.logout(function () {
            $.ajax({
                url: "{{ $logoutUrl }}",
                dataType: "json",
                success: function () {
                    location.href = "/app/toolcms/admin/login";
                }
            });
            return false;
        });

        $.ajax({
            url: "{{ $infoUrl }}",
            dataType: "json",
            success: function (res) {
                if (res.code === 0) window.Admin.Account = res.data;
            }
        });
    });
</script>
</body>
</html>


