<?php

namespace plugin\toolcms\app\admin\service;

use plugin\toolcms\app\model\User;
use plugin\toolcms\app\model\Role;
use support\Request;

/**
 * TOOLCMS 独立后台认证。
 */
class AdminAuth
{
    public const SESSION_KEY = 'toolcms_admin_id';

    public static function admin(): ?User
    {
        $id = (int)session(static::SESSION_KEY);
        if ($id <= 0) {
            return null;
        }
        $admin = User::find($id);
        if (!$admin || (int)$admin->status !== 1 || !$admin->hasAdminRole()) {
            return null;
        }

        return $admin;
    }

    public static function id(): int
    {
        return (int)(static::admin()->id ?? 0);
    }

    public static function check(): bool
    {
        return static::admin() !== null;
    }

    public static function login(Request $request, string $username, string $password): array
    {
        $username = trim($username);
        if ($username === '' || $password === '') {
            return [1, '账号和密码不能为空'];
        }
        $admin = User::where('username', $username)->first();
        if (!$admin || !password_verify($password, (string)$admin->password)) {
            return [1, '账号或密码错误'];
        }
        if ((int)$admin->status !== 1) {
            return [1, '当前账号已停用'];
        }
        if (!$admin->hasAdminRole()) {
            return [1, '当前账号没有后台角色，无法登录后台'];
        }
        $request->session()->set(static::SESSION_KEY, (int)$admin->id);
        $admin->last_time = date('Y-m-d H:i:s');
        $admin->last_ip = (string)$request->getRealIp();
        $admin->save();

        return [0, '登录成功'];
    }

    public static function logout(Request $request): void
    {
        $request->session()->delete(static::SESSION_KEY);
    }

    /**
     * @return Role[]
     */
    public static function roles(): array
    {
        $admin = static::admin();
        if (!$admin) {
            return [];
        }
        $ids = \plugin\toolcms\app\model\UserRole::where('user_id', $admin->id)->pluck('role_id')->toArray();
        if (!$ids) {
            return [];
        }
        return Role::whereIn('id', $ids)->where('status', 1)->get()->all();
    }

    public static function permissions(): array
    {
        $permissions = [];
        foreach (static::roles() as $role) {
            $permissions = array_merge($permissions, $role->permissionList());
        }
        return array_values(array_unique($permissions));
    }

    public static function isSuperAdmin(): bool
    {
        return in_array(AdminPermission::ALL, static::permissions(), true);
    }

    public static function can(string $permission): bool
    {
        if ($permission === '') {
            return true;
        }
        if (!static::check()) {
            return false;
        }
        $permissions = static::permissions();
        return in_array(AdminPermission::ALL, $permissions, true)
            || in_array($permission, $permissions, true);
    }

    /**
     * 非超级管理员只能授予自己已拥有的权限，避免借角色分配提权。
     */
    public static function canGrantRole(Role $role): bool
    {
        if (static::isSuperAdmin()) {
            return true;
        }
        $mine = static::permissions();
        foreach ($role->permissionList() as $permission) {
            if ($permission === AdminPermission::ALL || !in_array($permission, $mine, true)) {
                return false;
            }
        }
        return true;
    }

    public static function routePermission(string $path): string
    {
        $path = trim($path, '/');
        $segments = explode('/', $path);
        // /app/toolcms/admin/<module>/...
        $module = $segments[3] ?? '';
        $sub = $segments[4] ?? '';
        if ($module === 'content') {
            return $sub !== '' ? 'content.' . $sub : 'content.article';
        }
        if ($module === 'category') {
            $actions = ['index', 'add', 'save', 'edit', 'update', 'delete', 'change-status', 'getList'];
            if ($sub !== '' && !in_array($sub, $actions, true)) {
                return 'content.' . $sub . '.category';
            }
        }
        return match ($module) {
            '', 'index', 'config', 'menu' => '',
            'login', 'logout', 'install', 'captcha' => 'public',
            'profile' => '',
            'dashboard' => 'dashboard',
            'article' => 'content.article',
            'model' => 'content.model',
            'category' => 'content.category',
            'tag' => 'content.tag',
            'page' => 'content.page',
            'comment' => 'content.comment',
            'attachment' => 'content.attachment',
            'upload', 'editor' => '',
            'member', 'user', 'admin-user' => 'user.member',
            'role' => 'user.role',
            'themes' => 'appearance.theme',
            'field' => 'appearance.field',
            'setting' => 'system.setting',
            'cache' => 'system.cache',
            'menu-order' => 'system.menu',
            'plugins' => 'system.plugin',
            default => 'system.setting',
        };
    }

    /**
     * 当前后台路由需要的执行权限。
     *
     * 菜单权限决定“能不能进某个模块”，执行权限决定“进去后能不能新增/编辑/删除/上传”。
     * 返回空字符串表示该请求只读，不需要执行权限。
     */
    public static function routeAction(string $path, string $method, array $input = []): string
    {
        $path = trim($path, '/');
        $segments = explode('/', $path);
        // /app/toolcms/admin/<module>/<action>/...
        $module = $segments[3] ?? '';
        $action = $segments[4] ?? '';
        $method = strtoupper($method);
        $isWrite = in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true);

        // 登录、安装、个人资料不受执行权限限制
        if (in_array($module, ['', 'login', 'logout', 'install', 'captcha', 'profile'], true)) {
            return '';
        }

        // 编辑器上传接口由 EditorUploadController 自己返回编辑器可识别的错误文本
        if ($module === 'editor') {
            return '';
        }

        // 菜单排序保存和恢复默认都属于编辑配置
        if ($module === 'menu-order') {
            return $isWrite ? 'action.edit' : '';
        }

        // 文章/字段编辑器和附件库的图片、文件上传
        if ($module === 'upload' || $action === 'upload') {
            return 'action.upload';
        }

        if (in_array($action, ['delete', 'del', 'remove', 'deleteTable'], true)) {
            return 'action.delete';
        }

        if ($action === 'move') {
            return 'action.move';
        }

        if ($action === 'copy') {
            return 'action.copy';
        }

        if (in_array($action, ['edit', 'update', 'change-status', 'status', 'toggle', 'audit', 'sort', 'active', 'saveTable'], true)) {
            return 'action.edit';
        }

        if ($action === 'global') {
            return $isWrite ? 'action.edit' : '';
        }

        if ($action === 'save') {
            // 文章、单页、分类的 save 只负责新增；设置保存属于编辑
            if (in_array($module, ['article', 'page', 'category'], true)) {
                return 'action.create';
            }
            if ($module === 'setting') {
                return 'action.edit';
            }
            $id = $input['id'] ?? 0;
            $id = is_array($id) ? 0 : (int)$id;
            return $id > 0 ? 'action.edit' : 'action.create';
        }

        if ($action === 'add' || $action === 'create') {
            return 'action.create';
        }

        if ($action === 'enable' || $action === 'disable') {
            return 'action.edit';
        }

        if ($module === 'cache') {
            return match ($action) {
                'clear', 'empty-dirs' => 'action.delete',
                'token' => 'action.edit',
                default => '',
            };
        }

        if ($action === 'uninstall') {
            return 'action.delete';
        }

        if ($action === 'settings' && $isWrite) {
            return 'action.edit';
        }

        return '';
    }
}
