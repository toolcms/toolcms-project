# 本地应用市场（plugin_market）

TOOLCMS 内置的本地应用管理器。它不连接 workerman.net，也不读取官方市场接口，只扫描：

`plugin/{name}`

即与 `plugin/toolcms` 同级的本地 Webman 应用。`plugin/toolcms/plugins` 里的 TOOLCMS 插件不在这里管理。

## 应用约定

一个可被本地市场识别的应用，至少需要：

- `plugin/{name}/config/app.php`
- `plugin/{name}/app/`

推荐增加 `plugin/{name}/toolcms.php` 清单：

```php
<?php

return [
    'title' => '国学工具',
    'description' => '字典、词典、成语三个前台工具和对应后台。',
    'author' => 'Jason',
    'version' => '1.0.1',
    'icon' => 'layui-icon-read',
    'installer' => 'php',          // sql 或 php；php 表示 api/Install.php
    'install_sql' => 'install.sql',
    'menu_file' => 'config/menu.php',
    'admin_prefix' => '/app/tool_guoxue/admin',
];
```

- 数据库统一使用 TOOLCMS 主库 `mysql` 连接；应用自己的 PDO 也读取根 `config/database.php`。
- 后台路由使用 `/app/{name}/admin/...`，并在该路由组上挂
  `plugin\toolcms\app\middleware\LocalAppAdminAuth::class`，由 TOOLCMS 统一校验登录态和应用启停状态。
- 菜单文件使用常见的 `title / key / icon / href / children` 结构；菜单里的
  `/app/admin/{name}/...` 会自动改写为 `/app/{name}/admin/...`。
- 前台路由也要受启停控制：在对应路由组挂
  `new \plugin\toolcms\app\middleware\LocalAppFrontGuard('{name}')`。
  应用停用后菜单立即消失，后台与前台路由都直接 404，不再返回缓存页面。
- 应用启停会同步让 `optimized` 的整页缓存整体失效，避免停用后继续命中旧的 200 页面。

## 操作

- 安装：执行 `install.sql`，或清单声明 `installer=php` 时调用 `plugin\{name}\api\Install::install()`。
- 启用/停用：只改 `plugin/toolcms/config/apps.json`，不删除代码和数据。
- 卸载：移除应用登记与菜单，执行可选的 `uninstall.sql`，并删除 `install.sql` 中声明的应用数据表；代码目录保留。
- 删除应用：在卸载的基础上，永久删除 `plugin/{name}` 整个应用目录，并清理 `runtime/{name}`、`runtime/{name}-*`、`runtime/{name}.*` 这些应用缓存与临时文件；受保护的 `toolcms`、`plugin_market` 和 `toolcms_*` 核心表不会被删除。
- 重启 Webman：页面工具栏的「重启 Webman」按钮（`action=restartWebman`），设为主应用/启用/停用后直接点，省得手工再运行 `windows.php`。仅 Windows 环境可用，线上请 `php start.php reload`。

## 重启与主应用生效（Windows）

路由在进程启动时注册，所以「主应用」「启用/停用」这类改动必须重建 worker 才生效。

- `windows.php` 带单实例守卫：记录上一棵进程树的 supervisor PID 到 `runtime/windows/supervisor.pid`，再次运行会先把旧树整棵结束（逐个 `taskkill /F /PID`，不用 `/T`），确认 8787 端口释放后再拉起新树。所以**再运行一次 `windows.php` 就等于重启**，不会再出现两棵树并存、旧 worker 继续占着 8787 的情况。
- 后台「重启 Webman」通过 WMI `Win32_Process.Create` 创建新进程，命令 `runtime/webman-restart.ps1` 会延迟 2 秒再拉起启动器。必须用 WMI 创建：从 worker 里 `popen`/`start` 出来的子进程会继承 8787 的监听句柄，旧 worker 被杀后端口仍被占着，新 worker 就绑不上，现象是重启后首页一直打不开。

## 入口

- 页面：`/app/toolcms/admin/plugins/page?name=plugin_market&view=index`
- 接口：`/app/toolcms/admin/plugins/api?name=plugin_market&action=data`
- 权限：`system.plugin`
