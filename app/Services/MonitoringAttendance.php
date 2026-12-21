<?php

namespace App\Services;

use App\Http\Controllers\CentroPageController;
use App\Models\ApiConnection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class MonitoringAttendance
{
    // Live only. Never store individual attendance in capture records or events.
    public function page(ApiConnection $connection, string $module, array $filters, string $after, bool $includeClosures): array
    {
        abort_unless(Schema::hasTable('attendance_closures'), 503);
        $reports = $module === 'attendance_reports';
        $fields = ['modules', 'limit', 'cursor', 'from', 'to', 'q'];
        if ($reports) $fields[] = 'person';
        abort_if(array_diff(array_keys($filters), $fields), 422);
        $from = $filters['from'] ?? now('Europe/Rome')->startOfMonth()->toDateString();
        $to = $filters['to'] ?? now('Europe/Rome')->endOfMonth()->toDateString();
        abort_if($from > $to || date_diff(date_create($from), date_create($to))->days >= ($reports ? 31 : 366), 422);
        $limit = min($reports ? 10 : 100, (int) ($filters['limit'] ?? 100));

        if (!$reports) {
            $rows = DB::table('attendance_closures')->whereBetween('day', [$from, $to])
                ->when($after !== '', fn ($q) => $q->where('day', '>', $after))
                ->when(isset($filters['q']), fn ($q) => $q->where('name', 'like', '%'.$filters['q'].'%'))
                ->orderBy('day')->limit($limit + 1)->get(['day', 'name', 'batch_id']);
            $page = $rows->take($limit);
            return [$page->map(fn ($row) => [
                'entity_type' => 'closures', 'entity_id' => $row->day, 'day' => $row->day,
                'name' => $row->name, 'batch_id' => $row->batch_id,
            ])->all(), $rows->count() > $limit ? $page->last()->day : null];
        }

        $users = app(CommonApiAccess::class)->constrain(DB::table('users'), $connection, 'users', 'users.id')
            ->leftJoin('profiles', 'profiles.user_id', '=', 'users.id')
            ->whereNotExists(fn ($q) => $q->from('user_roles')->whereColumn('user_roles.user_id', 'users.id')->where('role', 'guest'))
            ->when($after !== '', fn ($q) => $q->where('users.id', '>', $after));
        foreach (array_intersect_key($filters, array_flip(['person', 'q'])) as $term) {
            $users->where(fn ($q) => $q->where('users.name', 'like', "%$term%")
                ->orWhere('profiles.full_name', 'like', "%$term%")->orWhere('users.id', $term));
        }
        $ids = $users->orderBy('users.id')->limit($limit + 1)->pluck('users.id');
        $page = $ids->take($limit);
        $rows = app(CentroPageController::class)->monitoringHours($page->all(), $from, $to, $includeClosures);
        return [$rows, $ids->count() > $limit ? $page->last() : null];
    }
}
