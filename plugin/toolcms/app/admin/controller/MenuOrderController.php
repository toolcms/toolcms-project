<?php

namespace plugin\toolcms\app\admin\controller;

use plugin\toolcms\app\admin\service\AdminMenu;
use plugin\toolcms\app\admin\service\MenuOrder;
use support\Request;
use support\Response;

/**
 * System Settings -> Menu Management.
 */
class MenuOrderController
{
    public function index(Request $request): Response
    {
        return view('menu-order/index', [
            'tree' => AdminMenu::rawTree(),
            'save_url' => '/app/toolcms/admin/menu-order/save',
            'reset_url' => '/app/toolcms/admin/menu-order/reset',
            'has_order' => is_file(MenuOrder::file()),
        ]);
    }

    public function save(Request $request): Response
    {
        $raw = $request->post('order', '');
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }
        if (!is_array($raw)) {
            return json(['code' => 1, 'msg' => '菜单顺序格式不正确']);
        }

        [$ok, $msg] = MenuOrder::save($raw);
        return json(['code' => $ok ? 0 : 1, 'msg' => $msg]);
    }

    public function reset(Request $request): Response
    {
        [$ok, $msg] = MenuOrder::reset();
        return json(['code' => $ok ? 0 : 1, 'msg' => $msg]);
    }
}
