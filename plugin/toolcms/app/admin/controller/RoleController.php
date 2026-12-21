<?php

namespace plugin\toolcms\app\admin\controller;

use plugin\toolcms\app\admin\service\AdminAuth;
use plugin\toolcms\app\admin\service\AdminPermission;
use plugin\toolcms\app\model\UserRole;
use plugin\toolcms\app\model\Role;
use support\Request;
use support\Response;

class RoleController
{
    public function index(Request $request): Response
    {
        if ($request->expectsJson()) {
            $rows = [];
            foreach (Role::orderBy('id')->get() as $role) {
                $permissions = $role->permissionList();
                $labels = AdminPermission::labels();
                $names = [];
                foreach ($permissions as $permission) {
                    $names[] = $permission === AdminPermission::ALL ? '全部权限' : ($labels[$permission] ?? $permission);
                }
                $rows[] = [
                    'id' => (int)$role->id,
                    'name' => (string)$role->name,
                    'description' => (string)($role->description ?? ''),
                    'permissions' => implode('、', $names) ?: '未分配',
                    'status' => (int)$role->status,
                    'created_at' => (string)($role->created_at ?? ''),
                ];
            }
            return json(['code' => 0, 'msg' => 'success', 'count' => count($rows), 'data' => $rows]);
        }
        return view('role/index');
    }

    public function add(Request $request): Response
    {
        return view('role/edit', [
            'role' => null,
            'isNew' => true,
            'permissionGroups' => AdminPermission::groups(),
            'selected' => [],
        ]);
    }

    public function edit(Request $request, int $id): Response
    {
        $role = Role::find($id);
        if (!$role) {
            return redirect('/app/toolcms/admin/role/index');
        }
        return view('role/edit', [
            'role' => $role,
            'isNew' => false,
            'permissionGroups' => AdminPermission::groups(),
            'selected' => $role->permissionList(),
        ]);
    }

    public function save(Request $request): Response
    {
        $id = (int)$request->post('id', 0);
        $role = $id > 0 ? Role::find($id) : new Role();
        if (!$role) {
            return json(['code' => 1, 'msg' => '角色不存在']);
        }
        $name = trim((string)$request->post('name', ''));
        if ($name === '') {
            return json(['code' => 1, 'msg' => '角色名称不能为空']);
        }
        if (Role::where('name', $name)->where('id', '<>', $id)->exists()) {
            return json(['code' => 1, 'msg' => '角色名称已存在']);
        }
        $permissions = array_values(array_unique(array_map('strval', (array)$request->post('permissions', []))));
        if (in_array(AdminPermission::ALL, $permissions, true) && !AdminAuth::isSuperAdmin()) {
            return json(['code' => 1, 'msg' => '只有超级管理员可以授予全部权限']);
        }
        $permissions = array_values(array_filter($permissions, function ($permission) {
            return AdminPermission::isValid($permission);
        }));
        if (!$permissions) {
            return json(['code' => 1, 'msg' => '至少选择一项权限']);
        }
        $role->name = $name;
        $role->description = trim((string)$request->post('description', ''));
        $role->permissions = implode(',', $permissions);
        $role->status = (int)$request->post('status', 1) === 1 ? 1 : 0;
        $role->save();
        return json(['code' => 0, 'msg' => $id > 0 ? '已保存' : '已添加']);
    }

    public function delete(Request $request): Response
    {
        $ids = array_values(array_filter(array_map('intval', (array)$request->post('id', []))));
        if (!$ids) {
            return json(['code' => 1, 'msg' => '参数错误']);
        }
        if (UserRole::whereIn('role_id', $ids)->exists()) {
            return json(['code' => 1, 'msg' => '角色仍被用户使用，请先在用户管理里调整角色']);
        }
        Role::whereIn('id', $ids)->delete();
        return json(['code' => 0, 'msg' => '已删除']);
    }
}
