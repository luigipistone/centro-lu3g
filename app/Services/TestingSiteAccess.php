<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class TestingSiteAccess
{
    public function managersEnabled(): bool
    {
        return (bool) DB::table('testing_site_settings')->where('id', 1)->value('managers_enabled');
    }

    public function allowed(User $user): bool
    {
        $role = DB::table('user_roles')->where('user_id', $user->id)->value('role');

        return $role === 'superadmin' || ($role === 'admin' && $this->managersEnabled());
    }
}
