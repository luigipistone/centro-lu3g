<?php

namespace App\Services;

use App\Models\ApiConnection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Preloads only relationships for the current authorized capture page. */
class MonitoringCaptureBatch
{
    public function __construct(private MonitoringRecords $records, private CommonApiAccess $access) {}

    public function load(ApiConnection $connection, string $module, Collection $rows, string $user, string $role, array $modules, ?Builder $captureSource = null): array
    {
        $ids = $rows->pluck('id')->all();
        $data = array_fill_keys($ids, []);
        if (in_array($module, ['tasks', 'calendar', 'ongoing', 'subtasks'], true)) {
            foreach (['assignees', 'followers'] as $relation) {
                $people = $this->access->constrain(DB::table('task_'.$relation)->whereIn('task_id', $ids)
                    ->when($role !== 'superadmin', fn ($q) => $q->where('user_id', $user)), $connection, 'users', 'user_id')
                    ->orderBy('task_id')->orderBy('user_id')->get(['task_id', 'user_id']);
                foreach ($people as $person) $data[$person->task_id][$relation][] = $person->user_id;
            }
            if ($module === 'tasks') {
                $totals = DB::table('task_dependencies')->whereIn('task_id', $ids)->groupBy('task_id')->selectRaw('task_id, COUNT(*) as total')->pluck('total', 'task_id');
                foreach ($ids as $id) $data[$id] += ['dependency_ids' => [], 'blocked_dependency' => false, 'dependency_total' => (int) ($totals[$id] ?? 0)];
                if ($totals->isEmpty()) return $data;
                $authorized = $captureSource ? clone $captureSource : $this->records->query($connection, 'tasks');
                $authorized->select('id', 'status');
                $visible = DB::table('task_dependencies as d')->joinSub($authorized, 'authorized', 'authorized.id', '=', 'd.depends_on_task_id')
                    ->whereIn('d.task_id', $ids)->orderBy('d.task_id')->orderBy('d.depends_on_task_id')
                    ->select('d.task_id', 'd.depends_on_task_id')->selectRaw('CASE WHEN authorized.status != ? THEN 1 ELSE 0 END AS unfinished', ['done'])->get();
                foreach ($visible as $dependency) {
                    $data[$dependency->task_id]['dependency_ids'][] = $dependency->depends_on_task_id;
                    if ((bool) $dependency->unfinished) $data[$dependency->task_id]['blocked_dependency'] = true;
                }
            }
        }
        if ($module === 'projects' && in_array('tasks', $modules, true)) {
            $due = now('Europe/Rome')->toDateString();
            $counts = $this->records->query($connection, 'tasks')->whereIn('project_id', $ids)->select('project_id')
                ->selectRaw("SUM(CASE WHEN status != ? THEN 1 ELSE 0 END) as open_count, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as completed_count, SUM(CASE WHEN status != ? AND due_date < ? THEN 1 ELSE 0 END) as overdue_count", ['done', 'done', 'done', $due])
                ->groupBy('project_id')->get()->keyBy('project_id');
            foreach ($ids as $id) {
                $count = $counts->get($id);
                $data[$id]['task_counts'] = ['open' => (int) ($count?->open_count ?? 0), 'completed' => (int) ($count?->completed_count ?? 0), 'overdue' => (int) ($count?->overdue_count ?? 0)];
            }
        }
        if ($module === 'inventory') {
            $items = DB::table('inventory_items')->whereIn('id', $rows->pluck('item_id')->unique()->all())->get(['id', 'name', 'category'])->keyBy('id');
            foreach ($rows as $row) $data[$row->id]['inventory_item'] = $items->get($row->item_id);
        }
        return $data;
    }
}
