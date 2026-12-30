<?php

namespace plugin\toolcms\app\admin\controller;

use plugin\toolcms\app\admin\service\InstallService;
use support\Request;
use support\Response;
use Throwable;

class InstallController
{
    public function index(Request $request): Response
    {
        // The installer stays reachable unless an administrator already exists:
        // a missing database is expected on a fresh deployment, and a transient
        // database error must not block the form. test()/run() connect with the
        // submitted PDO credentials and run() re-checks the target database for
        // an existing administrator before executing any DDL.
        if (InstallService::state() === InstallService::STATE_INSTALLED) {
            return redirect('/app/toolcms/admin/login')->withHeader('Cache-Control', 'no-store');
        }
        return view('install/index', [
            'csrf' => $this->csrf($request),
            'defaults' => [
                'host' => '127.0.0.1',
                'port' => 3306,
                'database' => '',
                'username' => 'root',
                'password' => '',
            ],
        ]);
    }

    public function test(Request $request): Response
    {
        if (InstallService::state() === InstallService::STATE_INSTALLED) {
            return json(['code' => 1, 'msg' => 'TOOLCMS 已安装，安装器已锁定。如需迁移数据库，请先移除数据库配置并重启。'])
                ->withHeader('Cache-Control', 'no-store');
        }
        if (!$this->verifyCsrf($request)) {
            return json(['code' => 1, 'msg' => '页面已过期，请刷新后重试']);
        }
        try {
            $config = $this->config($request);
            $pdo = InstallService::connect($config, true);
            return json(['code' => 0, 'msg' => '连接成功，数据库可用']);
        } catch (Throwable $e) {
            return json(['code' => 1, 'msg' => '连接失败：' . $e->getMessage()]);
        }
    }

    public function run(Request $request): Response
    {
        if (InstallService::state() === InstallService::STATE_INSTALLED) {
            return json(['code' => 1, 'msg' => 'TOOLCMS 已安装，安装器已锁定。如需迁移数据库，请先移除数据库配置并重启。'])
                ->withHeader('Cache-Control', 'no-store');
        }
        if (!$this->verifyCsrf($request)) {
            return json(['code' => 1, 'msg' => '页面已过期，请刷新后重试']);
        }
        try {
            $config = $this->config($request);
            $username = trim((string)$request->post('admin_username', ''));
            $password = (string)$request->post('admin_password', '');
            $nickname = trim((string)$request->post('admin_nickname', ''));
            $pdo = InstallService::connect($config, true);

            // Judge installation status by the target database the user filled in, not the old database the current process is connected to.
            $tableStmt = $pdo->query("SHOW TABLES LIKE 'toolcms_users'");
            if ($tableStmt && $tableStmt->fetch()) {
                $countStmt = $pdo->query('SELECT COUNT(*) FROM toolcms_users');
                if ($countStmt && (int)$countStmt->fetchColumn() > 0) {
                    return json(['code' => 1, 'msg' => '目标数据库里已有 TOOLCMS 管理员，不能重复安装']);
                }
            }

            InstallService::runSql($pdo, base_path() . '/plugin/toolcms/install.sql');
            InstallService::createAdmin($pdo, $username, $password, $nickname);
            InstallService::writeConfig($config);
            return json([
                'code' => 0,
                'msg' => '安装完成。数据库配置已写入，请重启 Webman 进程后登录后台。',
            ]);
        } catch (Throwable $e) {
            return json(['code' => 1, 'msg' => '安装失败：' . $e->getMessage()]);
        }
    }

    private function config(Request $request): array
    {
        return [
            'host' => trim((string)$request->post('host', '127.0.0.1')),
            'port' => (int)$request->post('port', 3306),
            'database' => trim((string)$request->post('database', '')),
            'username' => trim((string)$request->post('username', '')),
            'password' => (string)$request->post('password', ''),
        ];
    }

    private function csrf(Request $request): string
    {
        $token = (string)$request->session()->get('toolcms_admin_csrf', '');
        if ($token === '') {
            $token = bin2hex(random_bytes(24));
            $request->session()->set('toolcms_admin_csrf', $token);
        }
        return $token;
    }

    private function verifyCsrf(Request $request): bool
    {
        $token = (string)$request->post('_token', '');
        $session = (string)$request->session()->get('toolcms_admin_csrf', '');
        return $token !== '' && $session !== '' && hash_equals($session, $token);
    }
}
