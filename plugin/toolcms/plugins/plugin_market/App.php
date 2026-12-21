<?php

namespace plugin\toolcms\plugins\plugin_market;

use plugin\toolcms\app\admin\service\LocalApps;
use support\Request;
use support\Response;

/**
 * 本地应用市场。
 *
 * 只管理 plugin/{name} 下与 plugin/toolcms 同级的本地应用，不访问 workerman.net。
 * 安装 SQL / Install.php 统一走 TOOLCMS 主库 mysql 连接。
 */
class App
{
    public static function install(): void
    {
    }

    public static function uninstall(): void
    {
    }

    public static function pageIndex(Request $request, array $manifest): Response
    {
        return view('/plugin/toolcms/plugins/plugin_market/admin/view/index', [
            'title' => '本地应用市场',
            'root' => LocalApps::root(),
        ]);
    }

    public static function data(Request $request, array $manifest): array
    {
        $apps = [];
        foreach (LocalApps::all() as $name => $app) {
            $apps[] = LocalApps::info($name);
        }

        return [
            'code' => 0,
            'msg' => '',
            'count' => count($apps),
            'data' => $apps,
        ];
    }

    public static function installApp(Request $request, array $manifest): array
    {
        return self::result(LocalApps::install(self::appName($request)));
    }

    public static function enableApp(Request $request, array $manifest): array
    {
        return self::result(LocalApps::enable(self::appName($request)));
    }

    public static function disableApp(Request $request, array $manifest): array
    {
        return self::result(LocalApps::disable(self::appName($request)));
    }

    public static function uninstallApp(Request $request, array $manifest): array
    {
        return self::result(LocalApps::uninstall(self::appName($request)));
    }

    public static function deleteApp(Request $request, array $manifest): array
    {
        return self::result(LocalApps::destroy(self::appName($request)));
    }

    /**
     * 把某个应用设为主应用：前台整体占用根目录 `/`。
     */
    public static function setRootApp(Request $request, array $manifest): array
    {
        return self::result(LocalApps::setRootApp(self::appName($request)));
    }

    /**
     * 取消主应用：根目录交还给 TOOLCMS 首页。
     */
    public static function clearRootApp(Request $request, array $manifest): array
    {
        return self::result(LocalApps::clearRootApp());
    }

    /**
     * 重启 Webman（仅 Windows 本地环境）。
     *
     * 「主应用」这类配置是在进程启动时注册路由的，改完必须让 worker 重建。
     * 后台直接给一个按钮，省得手工再运行一次 windows.php（那样很容易开出第二个实例）。
     * 这里先写一个延迟脚本：2 秒后拉起 windows.php，让当前请求的响应先发回浏览器。
     */
    public static function restartWebman(Request $request, array $manifest): array
    {
        if (DIRECTORY_SEPARATOR !== '\\') {
            return ['code' => 1, 'msg' => '一键重启只支持 Windows 本地环境，线上请执行 php start.php reload'];
        }

        // 关键点：新进程必须用 WMI 创建，不能从 worker 里 popen/popen('start ...')。
        // worker 手里握着 8787 的监听句柄，子进程会把它一起继承过去，旧 worker 死了端口还挂着，
        // 新 worker 就再也绑不上 —— 现象就是重启后首页一直打不开。
        $ps1 = base_path('runtime/webman-restart.ps1');
        // 用占位符拼脚本，别在 PHP 字符串里写 "$phpBin"：单双引号混用很容易被 PHP
        // 当成变量插值，直接抛 Undefined variable 让整个重启失败。
        $template = <<<'PS1'
Start-Sleep -Seconds 2
Invoke-CimMethod -ClassName Win32_Process -MethodName Create -Arguments @{
    CommandLine = '"__PHP__" windows.php'
    CurrentDirectory = '__ROOT__'
} | Out-Null
PS1;
        $script = str_replace(
            ['__PHP__', '__ROOT__'],
            [str_replace("'", "''", PHP_BINARY), str_replace("'", "''", base_path())],
            $template
        );
        if (@file_put_contents($ps1, $script) === false) {
            return ['code' => 1, 'msg' => '无法写入重启脚本 runtime/webman-restart.ps1'];
        }

        pclose(popen('cmd /c start "" /B powershell -NoProfile -ExecutionPolicy Bypass -File "' . $ps1 . '" > NUL 2>&1', 'r'));

        return ['code' => 0, 'msg' => '正在重启 Webman，约 6 秒后自动刷新'];
    }

    protected static function appName(Request $request): string
    {
        return trim((string)$request->input('app', ''));
    }

    /**
     * @param array{0: bool, 1: string} $result
     */
    protected static function result(array $result): array
    {
        return [
            'code' => $result[0] ? 0 : 1,
            'msg' => $result[1],
        ];
    }
}
