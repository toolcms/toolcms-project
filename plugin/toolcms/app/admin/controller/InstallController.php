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
        // 只要没有确认“已安装”就保留安装器入口：全新部署时数据库缺失属正常情况，
        // 瞬时数据库异常也不应阻断表单。test()/run() 使用表单填写的 PDO 凭据连接，
        // run() 在执行任何 DDL 前还会再次检查目标库是否已存在管理员。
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

            // 以用户填写的目标库为准判断是否已安装，而不是当前进程连着的旧库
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
