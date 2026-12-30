<?php

namespace plugin\toolcms\app\admin\controller;

use plugin\toolcms\app\admin\service\AdminAuth;
use plugin\toolcms\app\admin\service\AdminMenu;
use support\Request;
use support\Response;

class AdminController
{
    public function index(Request $request): Response
    {
        return view('admin/index', [
            'configUrl' => '/app/toolcms/admin/config',
            'menuUrl' => '/app/toolcms/admin/menu',
            'infoUrl' => '/app/toolcms/admin/info',
            'logoutUrl' => '/app/toolcms/admin/logout',
            'profileUrl' => '/app/toolcms/admin/profile/index',
            // Top-bar "Front-end home" icon: follows "Home entry" in System Settings; root-domain mode is /, app mode is /app/toolcms.
            'homeUrl' => toolcms_home_url(),
            // Full browser-tab title; the compact sidebar logo keeps using the short app name.
            'adminTitle' => $this->adminTitle(),
        ]);
    }

    /**
     * Full browser-tab title for the admin shell.
     * The short app name is reserved for the compact sidebar logo.
     */
    private function adminTitle(): string
    {
        $title = trim((string)config('plugin.toolcms.app.admin_title', ''));
        if ($title === '') {
            $name = trim((string)(config('plugin.toolcms.app.name') ?: 'TOOLCMS'));
            $title = ($name !== '' ? $name : 'TOOLCMS') . ' 内容管理系统';
        }
        return $title;
    }

    public function config(Request $request): Response
    {
        $homeMenu = null;
        foreach (AdminMenu::tree() as $item) {
            if (!empty($item['href'])) {
                $homeMenu = $item;
                break;
            }
            foreach ((array)($item['children'] ?? []) as $child) {
                if (!empty($child['href'])) {
                    $homeMenu = $child;
                    break 2;
                }
            }
        }

        return json([
            'logo' => [
                'title' => (string)(config('plugin.toolcms.app.name') ?: 'TOOLCMS'),
                'pageTitle' => $this->adminTitle(),
                'image' => '/app/toolcms/admin/images/logo.png',
            ],
            'menu' => [
                'data' => '/app/toolcms/admin/menu',
                'method' => 'GET',
                'accordion' => true,
                'collapse' => false,
                'control' => false,
                'controlWidth' => 2000,
                'select' => '0',
                'async' => true,
            ],
            'tab' => [
                'enable' => true,
                'keepState' => true,
                'session' => true,
                'preload' => false,
                'max' => '30',
                'index' => [
                    'id' => (string)($homeMenu['id'] ?? '0'),
                    'href' => (string)($homeMenu['href'] ?? '/app/toolcms/admin/dashboard/index'),
                    'title' => (string)($homeMenu['title'] ?? '工作台'),
                ],
            ],
            'theme' => [
                'defaultColor' => '2',
                'defaultMenu' => 'light-theme',
                'defaultHeader' => 'light-theme',
                'allowCustom' => true,
                'banner' => false,
            ],
            'colors' => [
                ['id' => '1', 'color' => '#36b368', 'second' => '#f0f9eb'],
                ['id' => '2', 'color' => '#2d8cf0', 'second' => '#ecf5ff'],
                ['id' => '3', 'color' => '#f6ad55', 'second' => '#fdf6ec'],
                ['id' => '4', 'color' => '#f56c6c', 'second' => '#fef0f0'],
                ['id' => '5', 'color' => '#3963bc', 'second' => '#ecf5ff'],
            ],
            'other' => [
                'keepLoad' => '500',
                'autoHead' => false,
                'footer' => false,
            ],
            'header' => [
                'message' => false,
            ],
        ]);
    }

    public function menu(Request $request): Response
    {
        return json(['code' => 0, 'msg' => 'ok', 'data' => AdminMenu::tree()])
            ->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    public function info(Request $request): Response
    {
        $admin = AdminAuth::admin();
        if (!$admin) {
            return json(['code' => 1, 'msg' => '未登录']);
        }
        return json([
            'code' => 0,
            'data' => [
                'id' => (int)$admin->id,
                'username' => (string)$admin->username,
                'nickname' => (string)($admin->nickname ?: $admin->username),
                'avatar' => (string)($admin->avatar ?: '/app/toolcms/admin/images/avatar.png'),
                'roles' => array_map(fn($role) => $role->name, AdminAuth::roles()),
            ],
        ]);
    }
}
