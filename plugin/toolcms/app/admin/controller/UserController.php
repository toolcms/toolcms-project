<?php

namespace plugin\toolcms\app\admin\controller;

use plugin\toolcms\app\model\User;
use plugin\toolcms\app\model\UserRole;
use plugin\toolcms\app\model\Role;
use plugin\toolcms\app\admin\service\AdminAuth;
use plugin\toolcms\app\admin\service\FieldService;
use support\Request;
use support\Response;

/**
 * User management.
 *
 * The list shows user field values and provides create/edit/delete capabilities consistent with user management.
 */
class UserController
{
    public function index(Request $request): Response
    {
        if ($request->expectsJson()) {
            $keyword = trim((string)$request->get('keyword', ''));
            $limit = (int)$request->get('limit', 10);
            if (!in_array($limit, [10, 20, 30, 40, 50, 100], true)) {
                $limit = 10;
            }

            $query = User::query();
            if ($keyword !== '') {
                $query->where(function ($q) use ($keyword) {
                    $q->where('username', 'like', "%{$keyword}%")
                        ->orWhere('nickname', 'like', "%{$keyword}%")
                        ->orWhere('email', 'like', "%{$keyword}%")
                        ->orWhere('mobile', 'like', "%{$keyword}%");
                });
            }

            $select = ['id', 'username', 'nickname', 'email', 'mobile', 'status', 'created_at', 'last_time'];
            foreach (FieldService::listFields('user') as $field) {
                if ($field->isTableColumn()) {
                    $select[] = (string)$field->name;
                }
            }

            $paginator = $query->orderBy('id', 'desc')
                ->paginate($limit, array_values(array_unique($select)), 'page', max(1, (int)$request->get('page', 1)));

            $rows = FieldService::attachListValues('user', $paginator->items());
            $roleNames = Role::pluck('name', 'id')->toArray();
            foreach ($rows as &$row) {
                $uid = (int)($row['id'] ?? 0);
                $ids = UserRole::where('user_id', $uid)->pluck('role_id')->toArray();
                $names = [];
                foreach ($ids as $rid) {
                    if (isset($roleNames[$rid])) {
                        $names[] = $roleNames[$rid];
                    }
                }
                $row['roles'] = implode('、', $names);
            }
            unset($row);
            return json([
                'code' => 0,
                'msg' => 'success',
                'count' => $paginator->total(),
                'data' => $rows,
            ]);
        }

        return view('user/index', [
            'listFields' => FieldService::listFieldsMeta('user'),
            'nativeList' => FieldService::nativeListStatus('user'),
        ]);
    }

    /**
     * Add-user page.
     */
    public function add(Request $request): Response
    {
        $user = new User();
        $user->status = 1;
        $user->sex = 1;
        $user->level = 0;
        $user->money = 0;
        $user->score = 0;
        $user->join_time = date('Y-m-d H:i:s');
        $user->last_time = '';
        $user->last_ip = '';
        $user->join_ip = '';
        $user->avatar = '';

        return view('user/edit', [
            'user' => $user,
            'isNew' => true,
            'roles' => Role::where('status', 1)->orderBy('id')->get(),
            'roleIds' => [],
            'timeValues' => $this->timeValues($user),
            'fieldHtml' => FieldService::renderForm('user', 0),
            'fieldScript' => FieldService::renderScript('user'),
        ]);
    }

    /**
     * Edit-user page.
     */
    public function edit(Request $request, int $id): Response
    {
        $user = User::find($id);
        if (!$user) {
            return redirect('/app/toolcms/admin/user/index');
        }

        return view('user/edit', [
            'user' => $user,
            'isNew' => false,
            'roles' => Role::where('status', 1)->orderBy('id')->get(),
            'roleIds' => UserRole::where('user_id', (int)$user->id)->pluck('role_id')->toArray(),
            'timeValues' => $this->timeValues($user),
            'fieldHtml' => FieldService::renderForm('user', (int)$user->id),
            'fieldScript' => FieldService::renderScript('user'),
        ]);
    }

    /**
     * Save a user (shared by create and edit).
     */
    public function save(Request $request): Response
    {
        if (strtoupper($request->method()) === 'GET') {
            return json(['code' => 1, 'msg' => '请求方式不正确']);
        }

        $data = $request->post();
        $id = (int)($data['id'] ?? 0);
        $isNew = $id <= 0;
        $user = $isNew ? new User() : User::find($id);
        if (!$user) {
            return json(['code' => 1, 'msg' => '用户不存在']);
        }
        if (!$isNew && !$this->canManageUser($user)) {
            return json(['code' => 1, 'msg' => '该用户拥有你无权管理的后台角色']);
        }

        $username = trim((string)($data['username'] ?? ''));
        if ($username === '') {
            return json(['code' => 1, 'msg' => '用户名不能为空']);
        }
        if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $username)) {
            return json(['code' => 1, 'msg' => '用户名需为 3-50 位字母、数字、下划线、点或短横线']);
        }
        if (User::where('username', $username)->where('id', '<>', $id)->exists()) {
            return json(['code' => 1, 'msg' => '用户名已存在，请更换']);
        }
        $email = trim((string)($data['email'] ?? ''));
        if ($email !== '' && User::where('email', $email)->where('id', '<>', $id)->exists()) {
            return json(['code' => 1, 'msg' => '邮箱已被其他账号占用']);
        }
        if ($isNew && trim((string)($data['password'] ?? '')) === '') {
            return json(['code' => 1, 'msg' => '新增用户必须填写密码']);
        }

        $roleIds = array_values(array_filter(array_map('intval', (array)($data['role_ids'] ?? []))));
        $selectedRoles = $roleIds ? Role::whereIn('id', $roleIds)->where('status', 1)->get() : [];
        if ($roleIds && $selectedRoles->count() !== count($roleIds)) {
            return json(['code' => 1, 'msg' => '选择的角色不存在或已停用']);
        }
        foreach ($selectedRoles as $role) {
            if (!AdminAuth::canGrantRole($role)) {
                return json(['code' => 1, 'msg' => '不能授予权限高于自己的角色']);
            }
        }
        $status = array_key_exists('status', $data)
            ? ((int)$data['status'] === 1 ? 1 : 0)
            : ($isNew ? 1 : (int)$user->status);
        if (!$isNew && $id === AdminAuth::id()) {
            if (!$roleIds) {
                return json(['code' => 1, 'msg' => '不能移除当前登录账号的后台角色，否则会立即失去后台权限']);
            }
            if ($status === 0) {
                return json(['code' => 1, 'msg' => '不能停用当前登录账号']);
            }
        }
        $data['status'] = $status;
        unset($data['role_ids']);

        $data['nickname'] = trim((string)($data['nickname'] ?? '')) ?: $username;
        $password = trim((string)($data['password'] ?? ''));
        if ($password !== '') {
            if (mb_strlen($password) < 6) {
                return json(['code' => 1, 'msg' => '密码至少 6 位']);
            }
            $data['password'] = password_hash($password, PASSWORD_DEFAULT);
        } else {
            unset($data['password']);
        }

        $allowed = [
            'username', 'nickname', 'password', 'sex', 'avatar', 'email', 'mobile',
            'level', 'birthday', 'money', 'score', 'last_time', 'last_ip',
            'join_time', 'join_ip', 'token', 'created_at', 'updated_at', 'status',
        ];
        $hasCustomTimestamps = !empty($data['created_at']) || !empty($data['updated_at']);
        if ($hasCustomTimestamps) {
            $user->timestamps = false;
        }

        foreach ($allowed as $key) {
            if (!array_key_exists($key, $data)) {
                continue;
            }
            $value = $data[$key];
            if (in_array($key, ['last_time', 'join_time', 'created_at', 'updated_at'], true) && is_string($value) && trim($value) !== '') {
                $value = str_replace('T', ' ', trim($value));
                if (strlen($value) === 16) {
                    $value .= ':00';
                }
            }
            if (in_array($key, ['created_at', 'updated_at'], true) && $value === '') {
                continue;
            }
            if (in_array($key, ['birthday', 'last_time', 'join_time'], true) && $value === '') {
                $value = null;
            }
            if (in_array($key, ['status', 'level', 'score'], true)) {
                $value = (int)$value;
            }
            if ($key === 'money') {
                $value = number_format((float)$value, 2, '.', '');
            }
            $user->$key = $value;
        }

        if ($isNew) {
            if (empty($user->created_at)) {
                $user->created_at = date('Y-m-d H:i:s');
            }
            if (empty($user->updated_at)) {
                $user->updated_at = date('Y-m-d H:i:s');
            }
            if (empty($user->join_time)) {
                $user->join_time = date('Y-m-d H:i:s');
            }
        }

        try {
            $user->save();
        } catch (\Throwable $e) {
            \support\Log::error('TOOLCMS user save failed: ' . $e->getMessage(), (array)$data);
            return json(['code' => 1, 'msg' => '保存失败，请检查填写内容或数据库字段']);
        }

        UserRole::where('user_id', (int)$user->id)->delete();
        foreach ($roleIds as $roleId) {
            UserRole::insert(['user_id' => (int)$user->id, 'role_id' => $roleId]);
        }

        FieldService::save('user', (int)$user->id, $data);

        return json([
            'code' => 0,
            'msg' => $isNew ? '添加成功' : '更新成功',
            'data' => ['id' => (int)$user->id],
        ]);
    }

    /**
     * Delete users (supports single and bulk).
     */
    public function delete(Request $request): Response
    {
        if (strtoupper($request->method()) === 'GET') {
            return json(['code' => 1, 'msg' => '请求方式不正确']);
        }

        $ids = $request->post('id');
        if (!$ids) {
            return json(['code' => 1, 'msg' => '参数错误']);
        }
        $idsArr = array_filter(array_unique(array_map('intval', is_array($ids) ? $ids : explode(',', $ids))));
        if (!$idsArr) {
            return json(['code' => 1, 'msg' => '参数错误']);
        }

        if (in_array(AdminAuth::id(), $idsArr, true)) {
            return json(['code' => 1, 'msg' => '不能删除当前登录账号']);
        }
        foreach (User::whereIn('id', $idsArr)->get() as $target) {
            if (!$this->canManageUser($target)) {
                return json(['code' => 1, 'msg' => '不能删除权限高于自己的用户']);
            }
        }

        $count = User::whereIn('id', $idsArr)->delete();
        UserRole::whereIn('user_id', $idsArr)->delete();
        foreach ($idsArr as $delId) {
            FieldService::purge('user', (int)$delId);
        }

        return json(['code' => 0, 'msg' => '删除成功', 'count' => $count]);
    }

    /**
     * Convert a database time into the format required by datetime-local.
     */
    protected function timeValues(User $user): array
    {
        $values = [];
        foreach (['last_time', 'join_time', 'created_at', 'updated_at'] as $key) {
            $raw = method_exists($user, 'getRawOriginal')
                ? $user->getRawOriginal($key)
                : ($user->{$key} ?? null);
            $timestamp = $raw ? strtotime((string)$raw) : false;
            $values[$key] = $timestamp ? date('Y-m-d\TH:i:s', $timestamp) : '';
        }
        return $values;
    }

    /**
     * Super administrators can manage all users; other administrators can only manage users without an admin role,
     * or users whose role permissions are no higher than their own, preventing account takeover of higher-privilege accounts via password reset.
     */
    protected function canManageUser(User $user): bool
    {
        if (AdminAuth::isSuperAdmin()) {
            return true;
        }
        $roleIds = UserRole::where('user_id', (int)$user->id)->pluck('role_id')->toArray();
        if (!$roleIds) {
            return true;
        }
        foreach (Role::whereIn('id', $roleIds)->get() as $role) {
            if (!AdminAuth::canGrantRole($role)) {
                return false;
            }
        }
        return true;
    }
}
