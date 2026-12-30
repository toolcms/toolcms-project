<?php

namespace plugin\toolcms\app\model;

use support\Model;

/**
 * Unified user accounts: front-end members and admin staff share one table.
 * Whether one has an admin identity depends only on role bindings; no separate admin-account table is kept.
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
