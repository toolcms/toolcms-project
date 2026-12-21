<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', '用户中心') · {{ $siteName ?? 'TOOLCMS' }}</title>
    <link rel="stylesheet" href="/app/toolcms/user-assets/css/bootstrap.min.css">
    <style>
        :root {
            --bg: #f6f6f4;
            --surface: #ffffff;
            --ink: #17181a;
            --muted: #737780;
            --line: #e4e5e2;
            --line-strong: #d4d5d1;
            --soft: #f8f8f6;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: var(--bg);
            color: var(--ink);
            font-family: -apple-system, BlinkMacSystemFont, "PingFang SC", "Hiragino Sans GB", "Microsoft YaHei", sans-serif;
            font-size: 14px;
            -webkit-font-smoothing: antialiased;
        }
        .container { max-width: 1080px; margin: 0 auto; padding: 0 24px; }
        .topbar { background: var(--surface); border-bottom: 1px solid var(--line); }
        .topbar-inner { height: 62px; display: flex; align-items: center; justify-content: space-between; gap: 16px; }
        .brand { color: var(--ink); text-decoration: none; font-size: 16px; font-weight: 600; letter-spacing: -.01em; }
        .brand span { color: var(--muted); font-size: 12px; font-weight: 400; margin-left: 9px; }
        .account { display: flex; align-items: center; gap: 10px; font-size: 13px; color: var(--muted); }
        .account img { width: 24px; height: 24px; border-radius: 50%; object-fit: cover; border: 1px solid var(--line); }
        .account .name { color: var(--ink); }
        .account .logout { color: var(--muted); text-decoration: none; padding-left: 10px; margin-left: 2px; border-left: 1px solid var(--line); }
        .account .logout:hover { color: var(--ink); }

        .shell { display: grid; grid-template-columns: 208px minmax(0, 1fr); gap: 24px; padding: 30px 0 64px; align-items: start; }
        .side { background: var(--surface); border: 1px solid var(--line); }
        .side-label { padding: 16px 17px 9px; color: var(--muted); font-size: 12px; }
        .side nav a {
            display: block;
            padding: 11px 16px;
            border-top: 1px solid #f1f2ef;
            border-left: 3px solid transparent;
            color: #45484e;
            text-decoration: none;
            font-size: 13.5px;
            transition: background .15s, color .15s;
        }
        .side nav a:hover { background: #fafaf8; color: var(--ink); }
        .side nav a.active { background: #fafaf8; border-left-color: var(--ink); color: var(--ink); font-weight: 600; }
        .side-foot { border-top: 1px solid #f1f2ef; padding: 13px 16px; }
        .side-foot a { color: var(--muted); text-decoration: none; font-size: 12.5px; }
        .side-foot a:hover { color: var(--ink); }

        .panel { background: var(--surface); border: 1px solid var(--line); padding: 32px 34px 36px; min-width: 0; }
        .page-head { margin-bottom: 28px; }
        .page-head h1 { margin: 0; font-size: 22px; font-weight: 650; letter-spacing: -.02em; line-height: 1.3; }
        .page-head p { margin: 7px 0 0; color: var(--muted); font-size: 13px; line-height: 1.6; }
        .section { border-top: 1px solid var(--line); padding-top: 26px; margin-top: 26px; }
        .section-head { margin-bottom: 18px; }
        .section-head h2 { margin: 0; font-size: 15px; font-weight: 600; }
        .section-head p { margin: 5px 0 0; color: var(--muted); font-size: 12.5px; line-height: 1.6; }

        .avatar-block { display: flex; align-items: center; gap: 18px; padding-bottom: 26px; }
        .avatar-block img { width: 72px; height: 72px; border-radius: 50%; object-fit: cover; border: 1px solid var(--line); flex: 0 0 auto; }
        .avatar-title { font-size: 14px; font-weight: 600; }
        .avatar-hint { margin-top: 4px; color: var(--muted); font-size: 12.5px; line-height: 1.6; }
        .avatar-actions { display: flex; align-items: center; gap: 10px; margin-top: 10px; flex-wrap: wrap; }
        .file-name { max-width: 240px; color: var(--muted); font-size: 12.5px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

        .field-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px 20px; }
        .field label { display: block; margin-bottom: 7px; color: #3f434a; font-size: 13px; }
        .field .hint { display: block; margin-top: 6px; color: var(--muted); font-size: 12px; line-height: 1.5; }
        .form-control {
            height: 41px;
            border: 1px solid var(--line-strong);
            border-radius: 4px;
            box-shadow: none;
            background: #fff;
            color: var(--ink);
            font-size: 14px;
            padding: 8px 11px;
        }
        .form-control:focus { border-color: var(--ink); box-shadow: none; outline: 0; }
        .form-control:disabled, .form-control[readonly] { background: var(--soft); color: #8a8e96; border-color: var(--line); }
        select.form-control { appearance: auto; }

        .form-actions { display: flex; align-items: center; gap: 14px; flex-wrap: wrap; margin-top: 22px; }
        .btn-ink {
            display: inline-flex; align-items: center; justify-content: center;
            height: 38px; padding: 0 20px;
            background: var(--ink); border: 1px solid var(--ink); border-radius: 4px;
            color: #fff; font-size: 13.5px; cursor: pointer; text-decoration: none;
        }
        .btn-ink:hover { background: #000; border-color: #000; color: #fff; }
        .btn-ghost {
            display: inline-flex; align-items: center; justify-content: center;
            height: 36px; padding: 0 14px; margin: 0;
            background: #fff; border: 1px solid var(--line-strong); border-radius: 4px;
            color: var(--ink); font-size: 13px; cursor: pointer;
        }
        .btn-ghost:hover { border-color: var(--ink); }
        .notice { font-size: 12.5px; color: var(--muted); min-height: 18px; }
        .avatar-block .notice { margin-top: 8px; }
        .notice.ok { color: #1f6b3a; }
        .notice.err { color: #a33a32; }

        .password-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px 20px; max-width: 620px; }

        .list-row { display: flex; align-items: flex-start; justify-content: space-between; gap: 24px; padding: 15px 0; border-bottom: 1px solid #f0f1ee; text-decoration: none; }
        .list-row:last-child { border-bottom: 0; }
        .list-row a { color: var(--ink); text-decoration: none; font-size: 14px; line-height: 1.55; }
        .list-row a:hover { text-decoration: underline; text-underline-offset: 3px; }
        .list-row .excerpt { margin-top: 5px; color: var(--muted); font-size: 12.5px; line-height: 1.6; }
        .list-row time { color: var(--muted); font-size: 12px; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .empty { padding: 50px 0 44px; text-align: center; color: var(--muted); font-size: 13.5px; }
        .empty a { display: inline-block; margin-top: 10px; color: var(--ink); font-size: 13px; text-decoration: none; border-bottom: 1px solid var(--line-strong); padding-bottom: 2px; }
        .pager { margin-top: 24px; }
        .pagination { display: flex; flex-wrap: wrap; gap: 6px; margin: 0; padding: 0; list-style: none; }
        .pagination li a, .pagination li span {
            display: inline-flex; align-items: center; justify-content: center;
            min-width: 34px; height: 34px; padding: 0 10px;
            background: #fff; border: 1px solid var(--line-strong); border-radius: 4px;
            color: var(--ink); font-size: 12.5px; text-decoration: none;
        }
        .pagination li a:hover { border-color: var(--ink); }
        .pagination li.active a { background: var(--ink); border-color: var(--ink); color: #fff; }
        .pagination li.disabled span { background: var(--soft); border-color: var(--line); color: #a6a9af; }
        .num { font-variant-numeric: tabular-nums; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }

        @media (max-width: 860px) {
            .container { padding: 0 18px; }
            .shell { grid-template-columns: 1fr; gap: 16px; padding-top: 20px; }
            .side nav { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .side nav a { border-left: 0; border-bottom: 1px solid #f1f2ef; }
            .side nav a.active { border-left: 0; box-shadow: inset 3px 0 0 var(--ink); }
            .side-foot { display: none; }
            .panel { padding: 24px 20px 28px; }
            .field-grid, .password-grid { grid-template-columns: 1fr; }
            .avatar-block { align-items: flex-start; }
            .file-name { max-width: 160px; }
        }
    </style>
    @yield('head')
</head>
<body>
<header class="topbar">
    <div class="container topbar-inner">
        <a class="brand" href="/app/toolcms">{{ $siteName ?? 'TOOLCMS' }}<span>用户中心</span></a>
        <div class="account">
            <img src="{{ $user['avatar'] ?? '/app/toolcms/user-assets/default-avatar.png' }}" alt="">
            <span class="name">{{ $user['nickname'] ?? $user['username'] ?? '' }}</span>
            <a class="logout" href="/app/toolcms/member/logout">退出登录</a>
        </div>
    </div>
</header>
<main class="container">
    <div class="shell">
        <aside>
            <div class="side">
                <div class="side-label">用户中心</div>
                <nav aria-label="用户中心导航">
                    <a href="/app/toolcms/member/index" class="{{ ($active ?? '') === 'index' ? 'active' : '' }}">账户资料</a>
                    <a href="/app/toolcms/member/likes" class="{{ ($active ?? '') === 'likes' ? 'active' : '' }}">我的收藏</a>
                    <a href="/app/toolcms/member/history" class="{{ ($active ?? '') === 'history' ? 'active' : '' }}">浏览历史</a>
                    <a href="/app/toolcms/member/commented" class="{{ ($active ?? '') === 'commented' ? 'active' : '' }}">我的评论</a>
                </nav>
                <div class="side-foot"><a href="/app/toolcms">返回站点首页</a></div>
            </div>
        </aside>
        <div class="panel">
            @yield('content')
        </div>
    </div>
</main>
<script src="/app/toolcms/user-assets/js/jquery.min.js"></script>
<script src="/app/toolcms/user-assets/js/bootstrap.bundle.min.js"></script>
@yield('script')
</body>
</html>
