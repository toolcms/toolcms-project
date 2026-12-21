<?php

namespace plugin\toolcms\app\model;

use support\Model;

class Role extends Model
{
    protected $table = 'toolcms_roles';

    public function permissionList(): array
    {
        $raw = trim((string)$this->permissions);
        if ($raw === '') {
            return [];
        }
        return array_values(array_filter(array_map('trim', explode(',', $raw))));
    }
}
