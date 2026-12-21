<?php

namespace plugin\toolcms\app\admin\controller;

use plugin\toolcms\app\admin\service\AdminAuth;
use support\Request;
use support\Response;

class ProfileController
{
    public function index(Request $request): Response
    {
        return view('profile/index', [
            'admin' => AdminAuth::admin(),
        ]);
    }

    public function save(Request $request): Response
    {
        $admin = AdminAuth::admin();
        if (!$admin) {
            return json(['code' => 1, 'msg' => '登录已过期']);
        }
        $nickname = trim((string)$request->post('nickname', ''));
        $email = trim((string)$request->post('email', ''));
        if ($nickname === '') {
            return json(['code' => 1, 'msg' => '显示名称不能为空']);
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return json(['code' => 1, 'msg' => '邮箱格式不正确']);
        }
        $admin->nickname = $nickname;
        $admin->email = $email;
        $admin->save();
        return json(['code' => 0, 'msg' => '已保存']);
    }

    public function password(Request $request): Response
    {
        $admin = AdminAuth::admin();
        if (!$admin) {
            return json(['code' => 1, 'msg' => '登录已过期']);
        }
        $current = (string)$request->post('current_password', '');
        $new = (string)$request->post('new_password', '');
        if (!password_verify($current, (string)$admin->password)) {
            return json(['code' => 1, 'msg' => '当前密码不正确']);
        }
        if (mb_strlen($new) < 6) {
            return json(['code' => 1, 'msg' => '新密码至少 6 位']);
        }
        $admin->password = password_hash($new, PASSWORD_DEFAULT);
        $admin->save();
        return json(['code' => 0, 'msg' => '密码已更新']);
    }
}
