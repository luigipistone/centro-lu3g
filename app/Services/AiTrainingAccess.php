<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class AiTrainingAccess
{
    // Account del Centro, indipendenti da ruoli, nomi visualizzati ed email.
    public const MANAGERS = [
        '019eb23b-0e16-7115-b2f6-0815e01807ca', // Luigi Pistone
        '01a10c0e-e979-71df-9450-b2633549f06c', // Vincenzo Fabrizio Viola
    ];

    public static function manages(User $user): bool
    {
        return $user->account_status === 'active' && in_array($user->id, self::MANAGERS, true);
    }

    public static function allowed(User $user): bool
    {
        return self::manages($user) || ($user->account_status === 'active' &&
            DB::table('ai_training_access')->where('user_id', $user->id)->exists());
    }
}
