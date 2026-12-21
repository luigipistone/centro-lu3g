<?php

namespace App\Services;

use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class AttendanceService
{
    public const TYPES = ['vacation', 'permission', 'sickness', 'late', 'smart_working', 'other', 'travel', 'recovery'];

    public static function validatePermissionHours(array $payload): void
    {
        if (($payload['type'] ?? null) !== 'permission') {
            return;
        }

        $start = $payload['start_time'] ?? null;
        $end = $payload['end_time'] ?? null;
        if (! $start) {
            throw ValidationException::withMessages(['start_time' => 'Seleziona l\'ora di inizio del permesso.']);
        }
        if (! $end) {
            throw ValidationException::withMessages(['end_time' => 'Seleziona l\'ora di fine del permesso.']);
        }

        $minutes = ((int) substr($end, 0, 2) * 60 + (int) substr($end, 3, 2))
            - ((int) substr($start, 0, 2) * 60 + (int) substr($start, 3, 2));
        if ($minutes < 30 || $minutes > 240) {
            throw ValidationException::withMessages(['end_time' => 'Il permesso deve durare da 30 minuti a 4 ore.']);
        }
    }

    private array $profileCache = [];

    private array $holidayCache = [];

    public function settings(): array
    {
        $row = DB::table('attendance_settings')->first();

        return [
            'default_daily_minutes' => (int) ($row->default_daily_minutes ?? 480),
            'working_days' => json_decode($row->working_days ?? '[1,2,3,4,5]', true) ?: [1, 2, 3, 4, 5],
            'approvers' => json_decode($row->approvers ?? '{}', true) ?: [],
        ];
    }

    public function calendarHolidays(string $from, string $to): array
    {
        $byDay = [];
        foreach ($this->holidayRanges($from, $to) as $holiday) {
            foreach (CarbonPeriod::create(max($holiday['day'], $from), min($holiday['end_day'], $to)) as $day) {
                $byDay[$day->toDateString()] = $holiday['name'];
            }
        }

        return $byDay;
    }

    public function holidayRanges(string $from, string $to): array
    {
        $ranges = [];
        foreach (DB::table('attendance_holidays')->get(['day', 'end_day', 'name', 'recurs_annually']) as $holiday) {
            $start = Carbon::parse($holiday->day);
            $end = Carbon::parse($holiday->end_day ?: $holiday->day);
            $years = $holiday->recurs_annually
                ? range((int) substr($from, 0, 4) - 1, (int) substr($to, 0, 4) + 1)
                : [(int) $start->year];
            foreach ($years as $year) {
                if ($holiday->recurs_annually && ($start->format('m-d') === '02-29' || $end->format('m-d') === '02-29') && ! Carbon::create($year)->isLeapYear()) {
                    continue;
                }
                $offset = $year - $start->year;
                $rangeStart = $start->copy()->addYearsNoOverflow($offset);
                $rangeEnd = $end->copy()->addYearsNoOverflow($offset);
                if ($rangeStart->toDateString() <= $to && $rangeEnd->toDateString() >= $from) {
                    $ranges[] = ['day' => $rangeStart->toDateString(), 'end_day' => $rangeEnd->toDateString(), 'name' => $holiday->name];
                }
            }
        }

        return $ranges;
    }

    public function workingMinutes(string $userId, Carbon $day, ?array $settings = null): int
    {
        $settings ??= $this->settings();
        $date = $day->toDateString();
        $this->holidayCache[$date] ??= isset($this->calendarHolidays($date, $date)[$date]);
        if (! in_array($day->dayOfWeekIso, $settings['working_days'], true) || $this->holidayCache[$date]) {
            return 0;
        }

        if (! array_key_exists($userId, $this->profileCache)) {
            $this->profileCache[$userId] = DB::table('profiles')->where('user_id', $userId)->first(['weekly_hours', 'part_time', 'part_time_percentage', 'work_schedule']);
        }
        $profile = $this->profileCache[$userId];
        $schedule = json_decode($profile->work_schedule ?? '[]', true) ?: [];
        $weekday = strtolower($day->englishDayOfWeek);
        $scheduled = $schedule[$weekday] ?? $schedule[(string) $day->dayOfWeekIso] ?? null;
        if (is_numeric($scheduled)) {
            return max(0, (int) round((float) $scheduled * 60));
        }

        if (is_numeric($profile?->weekly_hours)) {
            return max(0, (int) round(((float) $profile->weekly_hours * 60) / max(1, count($settings['working_days']))));
        }

        if ($profile?->part_time && $profile->part_time_percentage) {
            return (int) round($settings['default_daily_minutes'] * $profile->part_time_percentage / 100);
        }

        return (int) $settings['default_daily_minutes'];
    }

    // Keep closures separate from holidays: their scheduled hours still count as planned.
    public function closureDays(string $from, string $to, ?array $ids = null, ?string $manager = null): array
    {
        if (! Schema::hasTable('attendance_closures')) {
            return [];
        }

        $dates = DB::table('attendance_closures')->whereBetween('day', [$from, $to])->pluck('day');
        if ($dates->isEmpty()) {
            return [];
        }

        $settings = $this->settings();
        $users = DB::table('users as u')->leftJoin('profiles as p', 'p.user_id', '=', 'u.id')
            ->leftJoin('user_roles as r', 'r.user_id', '=', 'u.id')
            ->where(fn ($q) => $q->whereNull('r.role')->orWhere('r.role', '!=', 'guest'))
            ->where('u.account_status', 'active')
            ->when($ids !== null, fn ($q) => $q->whereIn('u.id', $ids))
            ->when($manager, fn ($q) => $q->where('p.manager_user_id', $manager))
            ->get(['u.id', 'u.name', 'p.avatar_url', 'p.hire_date', 'p.termination_date',
                'p.weekly_hours', 'p.work_schedule', 'p.part_time', 'p.part_time_percentage']);
        $holidays = $this->calendarHolidays($from, $to);
        $result = [];
        foreach ($dates as $date) {
            $day = Carbon::parse($date);
            $this->holidayCache[$date] = isset($holidays[$date]);
            foreach ($users as $user) {
                if (($user->hire_date && $date < $user->hire_date) || ($user->termination_date && $date > $user->termination_date)) {
                    continue;
                }
                $this->profileCache[$user->id] = $user;
                $minutes = $this->workingMinutes($user->id, $day, $settings);
                if ($minutes > 0) {
                    $result[$date][$user->id] = (object) [
                        'id' => "closure-$date-$user->id", 'closure' => true, 'user_id' => $user->id,
                        'user_name' => $user->name, 'user_avatar_url' => $user->avatar_url,
                        'start_date' => $date, 'end_date' => $date, 'start_time' => null, 'end_time' => null,
                        'type' => 'vacation', 'status' => 'approved', 'minutes' => $minutes,
                    ];
                }
            }
        }

        return $result;
    }

    public function calendarEvents(string $viewerId, bool $isSuperadmin, bool $isManager, string $from, string $to): array
    {
        $teamIds = $isManager ? DB::table('profiles')->where('manager_user_id', $viewerId)->pluck('user_id')->push($viewerId)->all() : [$viewerId];
        $userIds = $isSuperadmin ? null : $teamIds;
        $users = DB::table('users as u')->leftJoin('user_roles as r', 'r.user_id', '=', 'u.id')
            ->where(fn ($query) => $query->whereNull('r.role')->orWhere('r.role', '!=', 'guest'))
            ->where('u.account_status', 'active')
            ->when($userIds, fn ($query) => $query->whereIn('u.id', $userIds))->pluck('u.id');
        $requests = DB::table('absence_requests as a')->join('users as u', 'u.id', '=', 'a.user_id')
            ->where('a.status', 'approved')
            ->whereDate('a.start_date', '<=', $to)->whereRaw('DATE(COALESCE(a.end_date, a.start_date)) >= ?', [$from])
            ->when($userIds, fn ($query) => $query->whereIn('a.user_id', $userIds))
            ->get(['a.id', 'a.user_id', 'a.type', 'a.cause_code', 'a.start_date', 'a.end_date', 'a.start_time', 'a.end_time', 'u.name']);
        $closures = $this->closureDays($from, $to, $users->all());
        $absenceDays = [];
        foreach ($requests as $request) {
            if (in_array($request->type, ['smart_working', 'travel'], true) || ($request->start_time && $request->end_time)) {
                continue;
            }
            foreach (CarbonPeriod::create(max($request->start_date, $from), min($request->end_date ?: $request->start_date, $to)) as $day) {
                $absenceDays[$day->toDateString()][$request->user_id] = true;
            }
        }
        $events = [];
        $settings = $this->settings();
        foreach (CarbonPeriod::create($from, $to) as $day) {
            $date = $day->toDateString();
            foreach ($closures[$date] ?? [] as $id => $row) {
                if (! isset($absenceDays[$date][$id])) {
                    $events[] = ['id' => $row->id, 'date' => $date, 'user_id' => $id, 'user_name' => $row->user_name,
                        'type' => 'vacation', 'closure' => true, 'time' => null, 'cause_code' => null];
                    $absenceDays[$date][$id] = true;
                }
            }
            $present = $users->filter(fn ($id) => $this->workingMinutes($id, $day, $settings) > 0 && ! isset($absenceDays[$date][$id]))->count();
            $events[] = ['date' => $date, 'type' => 'presence_summary', 'present' => $present];
        }
        foreach ($requests as $request) {
            foreach (CarbonPeriod::create(max($request->start_date, $from), min($request->end_date ?: $request->start_date, $to)) as $day) {
                if (isset($closures[$day->toDateString()][$request->user_id]) && in_array($request->type, ['smart_working', 'travel'], true)) {
                    continue;
                }
                $events[] = [
                    'id' => $request->id,
                    'date' => $day->toDateString(),
                    'user_id' => $request->user_id,
                    'user_name' => $request->name,
                    'type' => $request->type,
                    'cause_code' => $request->cause_code,
                    'time' => $request->start_time && $request->end_time ? substr($request->start_time, 0, 5).'–'.substr($request->end_time, 0, 5) : null,
                ];
            }
        }

        return $events;
    }

    public function availability(string $viewerId, bool $isSuperadmin, int $days = 14): array
    {
        $users = DB::table('users as u')->join('profiles as p', 'p.user_id', '=', 'u.id')
            ->leftJoin('user_roles as r', 'r.user_id', '=', 'u.id')
            ->where('u.account_status', 'active')
            ->where(fn ($query) => $query->whereNull('r.role')->orWhere('r.role', '!=', 'guest'))
            ->when(! $isSuperadmin, fn ($query) => $query->where('p.manager_user_id', $viewerId))
            ->get(['u.id', 'u.name', 'p.smartworking_day', 'p.smartworking_days']);
        $start = now('Europe/Rome')->startOfWeek();
        $end = $start->copy()->addDays($days - 1);
        $closures = $this->closureDays($start->toDateString(), $end->toDateString(), $users->pluck('id')->all());
        $absences = DB::table('absence_requests')->where('status', 'approved')->whereDate('start_date', '<=', $end->toDateString())
            ->whereRaw('DATE(COALESCE(end_date, start_date)) >= ?', [$start->toDateString()])
            ->whereIn('user_id', $users->pluck('id'))->get();
        $settings = $this->settings();
        $result = [];
        foreach (CarbonPeriod::create($start, $end) as $day) {
            $planned = $available = $smart = 0;
            foreach ($users as $user) {
                if (! $this->workingMinutes($user->id, $day, $settings)) {
                    continue;
                }
                $planned++;
                if (isset($closures[$day->toDateString()][$user->id])) {
                    continue;
                }
                $absence = $absences->first(fn ($row) => $row->user_id === $user->id && $row->start_date <= $day->toDateString() && ($row->end_date ?: $row->start_date) >= $day->toDateString());
                if (! $absence || in_array($absence->type, ['smart_working', 'travel'], true)) {
                    $available++;
                }
                $smartDays = json_decode($user->smartworking_days ?: '[]', true) ?: [];
                if ($absence?->type === 'smart_working' || (! $absence && (in_array(strtolower($day->englishDayOfWeek), $smartDays, true) || $user->smartworking_day === strtolower($day->englishDayOfWeek)))) {
                    $smart++;
                }
            }
            $result[] = [
                'date' => $day->toDateString(), 'planned' => $planned, 'available' => $available,
                'smart' => $smart, 'closure' => isset($closures[$day->toDateString()]),
            ];
        }

        return $result;
    }
}
