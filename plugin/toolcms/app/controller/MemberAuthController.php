<?php

namespace plugin\toolcms\app\controller;

use plugin\toolcms\app\model\User;
use support\Request;
use support\Response;

/**
 * TOOLCMS front-end accounts: login, registration, logout and profile.
 * Accounts share toolcms_users with the admin; front-registered users have no admin role and can only use the user center.
 */
class MemberAuthController
{
    public function login(Request $request): Response
    {
        if ($this->member()) {
            return redirect('/app/toolcms/member/index');
        }
        if ($request->method() === 'POST') {
            $code = strtolower(trim((string)$request->post('captcha', '')));
            $expect = strtolower((string)$request->session()->get('toolcms_member_captcha', ''));
            $request->session()->delete('toolcms_member_captcha');
            if ($code === '' || $expect === '' || !hash_equals($expect, $code)) {
                return json(['code' => 1, 'msg' => '验证码错误']);
            }

            $username = trim((string)$request->post('username', ''));
            $password = (string)$request->post('password', '');
            if ($username === '' || $password === '') {
                return json(['code' => 1, 'msg' => '账号和密码不能为空']);
            }

            $query = User::where('username', $username);
            if (filter_var($username, FILTER_VALIDATE_EMAIL)) {
                $query->orWhere('email', $username);
            }
            if (ctype_digit($username)) {
                $query->orWhere('mobile', $username);
            }
            $user = $query->first();
            if (!$user || !password_verify($password, (string)$user->password)) {
                return json(['code' => 1, 'msg' => '账号或密码错误']);
            }
            if ((int)$user->status !== 1) {
                return json(['code' => 1, 'msg' => '当前账号已被禁用']);
            }

            $request->session()->set('user', $this->sessionData($user));
            $user->last_time = date('Y-m-d H:i:s');
            $user->last_ip = (string)$request->getRealIp();
            $user->save();
            return json(['code' => 0, 'msg' => '登录成功']);
        }

        return view('member/login', [
            'csrf' => $this->csrf($request),
            'siteName' => $this->siteName(),
            'registerEnable' => (bool)config('plugin.toolcms.member.register_enable', true),
        ]);
    }

    public function register(Request $request): Response
    {
        if (!(bool)config('plugin.toolcms.member.register_enable', true)) {
            return response('本站暂未开放注册', 403);
        }
        if ($this->member()) {
            return redirect('/app/toolcms/member/index');
        }
        if ($request->method() === 'POST') {
            $code = strtolower(trim((string)$request->post('captcha', '')));
            $expect = strtolower((string)$request->session()->get('toolcms_member_captcha', ''));
            $request->session()->delete('toolcms_member_captcha');
            if ($code === '' || $expect === '' || !hash_equals($expect, $code)) {
                return json(['code' => 1, 'msg' => '验证码错误']);
            }

            $username = trim((string)$request->post('username', ''));
            $password = (string)$request->post('password', '');
            $nickname = trim((string)$request->post('nickname', '')) ?: $username;
            $email = trim((string)$request->post('email', ''));

            if (mb_strlen($username) < 4) {
                return json(['code' => 1, 'msg' => '用户名至少 4 个字符']);
            }
            if (ctype_digit($username) || str_contains($username, '@')) {
                return json(['code' => 1, 'msg' => '用户名不能是纯数字或包含 @']);
            }
            if (mb_strlen($password) < 6) {
                return json(['code' => 1, 'msg' => '密码至少 6 个字符']);
            }
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return json(['code' => 1, 'msg' => '邮箱格式不正确']);
            }
            if (User::where('username', $username)->first()) {
                return json(['code' => 1, 'msg' => '用户名已被占用']);
            }
            if ($email !== '' && User::where('email', $email)->first()) {
                return json(['code' => 1, 'msg' => '邮箱已被占用']);
            }

            $user = new User();
            $user->username = $username;
            $user->nickname = $nickname;
            $user->password = password_hash($password, PASSWORD_DEFAULT);
            $user->email = $email !== '' ? $email : null;
            $user->avatar = '/app/toolcms/user-assets/default-avatar.png';
            $user->status = 1;
            $user->join_time = date('Y-m-d H:i:s');
            $user->join_ip = (string)$request->getRealIp();
            $user->save();

            $request->session()->set('user', $this->sessionData($user));
            return json(['code' => 0, 'msg' => '注册成功']);
        }

        return view('member/register', [
            'csrf' => $this->csrf($request),
            'siteName' => $this->siteName(),
        ]);
    }

    public function captcha(Request $request): Response
    {
        $chars = '346789ABCDEFGHJKLMNPQRTUVWXY';
        $code = '';
        for ($i = 0; $i < 4; $i++) {
            $code .= $chars[random_int(0, strlen($chars) - 1)];
        }
        $request->session()->set('toolcms_member_captcha', $code);
        if (!function_exists('imagecreatetruecolor')) {
            return response($code, 200, ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        $width = 120;
        $height = 40;
        $image = imagecreatetruecolor($width, $height);
        $bg = imagecolorallocate($image, 255, 255, 255);
        imagefilledrectangle($image, 0, 0, $width, $height, $bg);
        for ($i = 0; $i < 5; $i++) {
            $line = imagecolorallocate($image, random_int(215, 245), random_int(215, 245), random_int(215, 245));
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
        $request->session()->delete('user');
        return redirect('/app/toolcms/member/login');
    }

    public function index(Request $request): Response
    {
        $user = $this->requireMember();
        if (!$user) {
            return redirect('/app/toolcms/member/login');
        }
        $profile = User::find((int)$user['id']);
        if ($profile) {
            $birthday = (string)($profile->birthday ?? '');
            if ($birthday === '0000-00-00') {
                $birthday = '';
            }
            $user = array_merge($user, [
                'sex' => (int)$profile->sex,
                'birthday' => $birthday,
            ]);
        }
        $latest = [];
        try {
            $latest = \plugin\toolcms\app\model\Article::visible()
                ->with('category')
                ->orderBy('id', 'desc')
                ->limit(5)
                ->get()->all();
        } catch (\Throwable $e) {
            $latest = [];
        }
        return view('member/index', [
            'user' => $user,
            'latest' => $latest,
            'active' => 'index',
            'csrf' => $this->csrf($request),
            'siteName' => $this->siteName(),
        ]);
    }

    public function save(Request $request): Response
    {
        if (!$this->member()) {
            return json(['code' => 401, 'msg' => '请先登录']);
        }
        $id = (int)session('user.id');
        $user = User::find($id);
        if (!$user) {
            return json(['code' => 401, 'msg' => '账号不存在']);
        }
        $nickname = trim((string)$request->post('nickname', ''));
        $email = trim((string)$request->post('email', ''));
        $mobile = trim((string)$request->post('mobile', ''));
        $sex = (int)$request->post('sex', 0);
        if (!in_array($sex, [0, 1, 2], true)) {
            $sex = 0;
        }
        $birthday = trim((string)$request->post('birthday', ''));
        if ($birthday !== '') {
            $date = \DateTime::createFromFormat('!Y-m-d', $birthday);
            if (!$date || $date->format('Y-m-d') !== $birthday) {
                return json(['code' => 1, 'msg' => '生日格式不正确']);
            }
            if ($birthday > date('Y-m-d')) {
                return json(['code' => 1, 'msg' => '生日不能晚于今天']);
            }
        }
        if ($nickname === '') {
            return json(['code' => 1, 'msg' => '昵称不能为空']);
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return json(['code' => 1, 'msg' => '邮箱格式不正确']);
        }
        if ($email !== '' && User::where('email', $email)->where('id', '<>', $id)->first()) {
            return json(['code' => 1, 'msg' => '邮箱已被其他账号占用']);
        }
        $user->nickname = $nickname;
        $user->email = $email !== '' ? $email : null;
        $user->mobile = $mobile !== '' ? $mobile : null;
        $user->sex = $sex;
        $user->birthday = $birthday !== '' ? $birthday : null;
        $user->save();
        $request->session()->set('user', $this->sessionData($user));
        return json(['code' => 0, 'msg' => '已保存']);
    }

    public function password(Request $request): Response
    {
        if (!$this->member()) {
            return json(['code' => 401, 'msg' => '请先登录']);
        }
        $user = User::find((int)session('user.id'));
        if (!$user) {
            return json(['code' => 401, 'msg' => '账号不存在']);
        }
        $old = (string)$request->post('password', '');
        $new = (string)$request->post('new_password', '');
        if (!password_verify($old, (string)$user->password)) {
            return json(['code' => 1, 'msg' => '原密码不正确']);
        }
        if (mb_strlen($new) < 6) {
            return json(['code' => 1, 'msg' => '新密码至少 6 个字符']);
        }
        $user->password = password_hash($new, PASSWORD_DEFAULT);
        $user->save();
        $request->session()->delete('user');
        return json(['code' => 0, 'msg' => '密码已修改，请重新登录']);
    }

    public function avatar(Request $request): Response
    {
        if (!$this->member()) {
            return json(['code' => 401, 'msg' => '请先登录']);
        }
        $file = $request->file('avatar');
        if (!$file || !$file->isValid()) {
            return json(['code' => 1, 'msg' => '请选择头像文件']);
        }
        $ext = strtolower((string)$file->getUploadExtension());
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif'], true)) {
            return json(['code' => 1, 'msg' => '头像仅支持 jpg、png、gif']);
        }
        $id = (int)session('user.id');
        $dir = base_path('/plugin/toolcms/public/upload/avatar');
        if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
            return json(['code' => 1, 'msg' => '头像目录不可写']);
        }
        $name = 'member-' . $id . '-' . time() . '-' . bin2hex(random_bytes(3)) . '.' . $ext;
        $file->move($dir . '/' . $name);
        $url = '/app/toolcms/upload/avatar/' . $name;
        $user = User::find($id);
        if (!$user) {
            return json(['code' => 401, 'msg' => '账号不存在']);
        }
        $oldAvatar = (string)$user->avatar;
        $user->avatar = $url;
        $user->save();
        $this->deleteManagedAvatar($oldAvatar, $url, $dir);
        $request->session()->set('user', $this->sessionData($user));
        return json(['code' => 0, 'msg' => '头像已更新', 'url' => $url]);
    }

    /**
     * Delete only old avatars inside this site's avatar directory; external URLs or the default avatar are left untouched.
     */
    protected function deleteManagedAvatar(string $oldUrl, string $newUrl, string $dir): void
    {
        $prefix = '/app/toolcms/upload/avatar/';
        if ($oldUrl === '' || $oldUrl === $newUrl || !str_starts_with($oldUrl, $prefix)) {
            return;
        }
        $name = basename(substr($oldUrl, strlen($prefix)));
        if ($name === '' || str_contains($name, '/') || str_contains($name, '\\')) {
            return;
        }
        $path = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $name;
        $realDir = realpath($dir);
        $realPath = realpath($path);
        if ($realDir === false || $realPath === false) {
            return;
        }
        if (dirname($realPath) !== $realDir || !is_file($realPath)) {
            return;
        }
        @unlink($realPath);
    }

    protected function member(): ?array
    {
        $sessionUser = session('user');
        if (!is_array($sessionUser) || empty($sessionUser['id'])) {
            return null;
        }
        $user = User::find((int)$sessionUser['id']);
        if (!$user || (int)$user->status !== 1) {
            session()->forget('user');
            return null;
        }
        return $sessionUser;
    }

    protected function requireMember(): ?array
    {
        return $this->member();
    }

    protected function sessionData(User $user): array
    {
        $birthday = (string)($user->birthday ?? '');
        if ($birthday === '0000-00-00') {
            $birthday = '';
        }
        return [
            'id' => (int)$user->id,
            'username' => (string)$user->username,
            'nickname' => (string)($user->nickname ?: $user->username),
            'avatar' => (string)($user->avatar ?: '/app/toolcms/user-assets/default-avatar.png'),
            'email' => (string)$user->email,
            'mobile' => (string)$user->mobile,
            'sex' => (int)$user->sex,
            'birthday' => $birthday,
        ];
    }

    protected function csrf(Request $request): string
    {
        $token = (string)$request->session()->get('csrf_token', '');
        if ($token === '') {
            $token = bin2hex(random_bytes(24));
            $request->session()->set('csrf_token', $token);
        }
        return $token;
    }

    protected function siteName(): string
    {
        return (string)(config('plugin.toolcms.app.name') ?: 'TOOLCMS');
    }
}
