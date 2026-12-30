<?php

namespace plugin\toolcms\app\admin\controller;

use plugin\toolcms\app\admin\service\AdminAuth;
use plugin\toolcms\app\admin\service\InstallService;
use support\Request;
use support\Response;

class AuthController
{
    public function index(Request $request): Response
    {
        $installState = InstallService::state();
        if ($installState === InstallService::STATE_DB_ERROR) {
            return InstallService::databaseUnavailable($request);
        }
        if ($installState === InstallService::STATE_NOT_INSTALLED) {
            return InstallService::redirectToInstall();
        }
        if (AdminAuth::check()) {
            return redirect('/app/toolcms/admin/index');
        }
        return view('auth/login', [
            'csrf' => $this->csrf($request),
            'siteName' => (string)(config('plugin.toolcms.app.name') ?: 'TOOLCMS'),
        ]);
    }

    public function login(Request $request): Response
    {
        if (!$this->verifyCsrf($request)) {
            return json(['code' => 1, 'msg' => '页面已过期，请刷新后重试']);
        }
        $code = strtolower(trim((string)$request->post('captcha', '')));
        $expect = strtolower((string)$request->session()->get('toolcms_admin_captcha', ''));
        $request->session()->delete('toolcms_admin_captcha');
        if ($code === '' || $expect === '' || !hash_equals($expect, $code)) {
            return json(['code' => 1, 'msg' => '验证码错误']);
        }
        [$state, $message] = AdminAuth::login(
            $request,
            (string)$request->post('username', ''),
            (string)$request->post('password', '')
        );
        return json(['code' => $state, 'msg' => $message]);
    }

    public function captcha(Request $request): Response
    {
        $chars = '346789ABCDEFGHJKLMNPQRTUVWXY';
        $code = '';
        for ($i = 0; $i < 4; $i++) {
            $code .= $chars[random_int(0, strlen($chars) - 1)];
        }
        $request->session()->set('toolcms_admin_captcha', $code);
        if (!function_exists('imagecreatetruecolor')) {
            return response($code, 200, ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        $width = 120;
        $height = 40;
        $image = imagecreatetruecolor($width, $height);
        $bg = imagecolorallocate($image, 255, 255, 255);
        imagefilledrectangle($image, 0, 0, $width, $height, $bg);
        for ($i = 0; $i < 6; $i++) {
            $line = imagecolorallocate($image, random_int(210, 245), random_int(210, 245), random_int(210, 245));
            imageline($image, random_int(0, $width), random_int(0, $height), random_int(0, $width), random_int(0, $height), $line);
        }
        $text = imagecolorallocate($image, 40, 50, 65);
        imagestring($image, 5, 30, 11, $code, $text);
        ob_start();
        imagepng($image);
        $body = (string)ob_get_clean();
        return response($body, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    public function logout(Request $request): Response
    {
        AdminAuth::logout($request);
        return redirect('/app/toolcms/admin/login');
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
