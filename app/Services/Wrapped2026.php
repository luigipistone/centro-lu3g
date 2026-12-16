<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Wrapped2026
{
    private const KEY = 'wrapped_2026';

    public static function allowed(?string $role): bool
    {
        return in_array($role, ['admin', 'superadmin'], true)
            && app(RolePermissionService::class)->allows($role, 'tasks.view')
            && app(RolePermissionService::class)->allows($role, 'projects.view');
    }

    public static function seen(string $user): bool
    {
        return DB::table('dashboard_widget_settings')->where('user_id', $user)
            ->where('widget_type', self::KEY)->exists();
    }

    public static function markSeen(string $user): bool
    {
        // The existing unique user/widget pair also arbitrates concurrent tabs.
        return DB::table('dashboard_widget_settings')->insertOrIgnore([
            'id' => (string) Str::uuid(), 'user_id' => $user, 'widget_type' => self::KEY,
            'settings' => '{"seen":true}', 'created_at' => now(), 'updated_at' => now(),
        ]) === 1;
    }

    public static function summary(string $user): array
    {
        $months = array_fill(0, 12, 0);
        $days = array_fill(0, 7, 0);
        $mine = $projects = $shared = [];
        $team = 0;
        $last = null;
        $until = min(now()->toDateTimeString(), '2026-12-31 23:59:59');

        // One latest recorded closure per still-completed task, regardless of assignees.
        $rows = DB::table('task_activity as a')->join('tasks as t', 't.id', '=', 'a.task_id')
            ->where('a.field', 'status')->where('a.new_value', 'done')
            ->whereBetween('a.created_at', ['2026-01-01 00:00:00', $until])
            ->where('t.status', 'done')->where('t.task_type', '!=', 'meeting')
            ->whereNull('t.google_cancelled_at')->whereNull('t.teamleader_cancelled_at')
            ->where(fn ($q) => $q->whereNull('t.parent_task_id')->orWhere('t.parent_task_id', ''))
            ->orderBy('a.task_id')->orderByDesc('a.created_at')->orderByDesc('a.id')
            ->select(['a.task_id', 'a.user_id', 'a.created_at', 't.project_id'])->cursor();

        foreach ($rows as $row) {
            if ($row->task_id === $last) continue;
            $last = $row->task_id;
            $team++;
            $project = $row->project_id;
            if ($project) {
                $projects[$project] ??= $row->user_id;
                if ($row->user_id && $projects[$project] !== $row->user_id) $shared[$project] = true;
            }
            if ($row->user_id !== $user) continue;
            if ($project) $mine[$project] = true;
            $date = new \DateTimeImmutable($row->created_at);
            $months[(int) $date->format('n') - 1]++;
            $days[(int) $date->format('N') - 1]++;
        }

        return [
            'months' => $months, 'days' => $days, 'personal' => array_sum($months),
            'projects' => count($mine), 'team' => $team, 'teamProjects' => count($projects),
            'shared' => count($shared), 'until' => date('d/m/Y', strtotime($until)),
        ];
    }
}
