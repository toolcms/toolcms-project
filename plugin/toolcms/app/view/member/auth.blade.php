<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', '登录') · {{ $siteName ?? 'TOOLCMS' }}</title>
    <link rel="stylesheet" href="/app/toolcms/user-assets/css/bootstrap.min.css">
    <style>
        :root { --line: #e6e8eb; --ink: #16181c; --muted: #6b7280; }
        body { min-height: 100vh; margin: 0; background: #fbfbfa; color: var(--ink); display: flex; align-items: center; justify-content: center; font-family: -apple-system, BlinkMacSystemFont, "PingFang SC", "Hiragino Sans GB", "Microsoft YaHei", sans-serif; }
        .box { width: 100%; max-width: 420px; padding: 32px 28px; background: #fff; border: 1px solid var(--line); }
        .wordmark { font-size: 20px; font-weight: 600; margin: 0; }
        .wordmark span { display: block; font-size: 13px; color: var(--muted); font-weight: 400; margin-top: 6px; }
        .form-label { font-size: 13px; color: #374151; margin-bottom: 6px; }
        .form-control { border-radius: 0; border-color: #dcdfe3; height: 42px; }
        .form-control:focus { box-shadow: none; border-color: #16181c; }
        .captcha-row { display: flex; gap: 10px; }
        .captcha-row input { flex: 1; }
        .captcha-row img { width: 120px; height: 42px; border: 1px solid #dcdfe3; cursor: pointer; }
        .btn-ink { background: #16181c; border-color: #16181c; color: #fff; border-radius: 0; height: 42px; }
        .btn-ink:hover { background: #000; border-color: #000; color: #fff; }
        .foot { margin-top: 16px; font-size: 13px; color: var(--muted); display: flex; justify-content: space-between; }
        .foot a { color: var(--ink); text-decoration: none; }
        .tip { font-size: 12px; color: var(--muted); }
    </style>
</head>
<body>
<div class="box">
    <p class="wordmark">{{ $siteName ?? 'TOOLCMS' }}<span>@yield('subtitle', '内容管理系统')</span></p>
    <div class="mt-4">
        @yield('content')
    </div>
    <div class="foot">
        <span>@yield('footLeft', '')</span>
        <a href="/app/toolcms">返回站点</a>
    </div>
</div>
<script src="/app/toolcms/user-assets/js/jquery.min.js"></script>
<script src="/app/toolcms/user-assets/js/bootstrap.bundle.min.js"></script>
@yield('script')
</body>
</html>
