<?php

namespace plugin\toolcms\app\model;

use support\Model;

/**
 * 统一用户账号：前台用户与后台人员共用一张表。
 * 是否拥有后台身份只看角色绑定，不再另设管理员账号表。
 */
class User extends Model
{
    protected $table = 'toolcms_users';

    protected $hidden = ['password'];

    public function roles()
    {
        return $this->belongsToMany(Role::class, 'toolcms_user_roles', 'user_id', 'role_id');
    }

    public function roleIds(): array
    {
        return UserRole::where('user_id', (int)$this->id)->pluck('role_id')->toArray();
    }

    public function hasAdminRole(): bool
    {
        $ids = $this->roleIds();
        if (!$ids) {
            return false;
        }
        return Role::whereIn('id', $ids)->where('status', 1)->exists();
    }
}
