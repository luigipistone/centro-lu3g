<?php

namespace App\Services;

use App\Models\ApiConnection;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class MonitoringRecords
{
    public function __construct(private CommonApiAccess $access) {}

    public function query(ApiConnection $connection, string $module)
    {
        abort_unless(in_array($module, MonitoringAccess::MODULES, true), 404);
        $user = MonitoringAccess::referenceUser($connection);
        $role = $user ? MonitoringAccess::role($user) : null;
        abort_unless($role && app(RolePermissionService::class)->allows($role, MonitoringAccess::PERMISSIONS[$module]), 403);
        $memberProjects = $this->access->constrain(DB::table('project_followers')->where('user_id', $user), $connection, 'projects', 'project_id')->select('project_id');
        $visibleClients = $this->access->constrain(DB::table('clients'), $connection, 'clients', 'id');
        if ($role !== 'superadmin' && $module !== 'ongoing') {
            $visibleClients->whereIn('id', DB::table('projects')->whereIn('id', $memberProjects)->select('client_id'));
        }
        if (in_array($module, ['documents', 'airmail', 'video', 'smtp', 'smtp_tests', 'testing_sites', 'requests', 'notifications'], true) && !$this->access->allows($connection, 'users', $user)) {
            return DB::table('users')->whereRaw('1 = 0')->select('id', 'updated_at');
        }
        if ($module === 'team_directory') {
            $profiles = DB::table('users')->leftJoin('profiles', 'profiles.user_id', '=', 'users.id')
                ->where('users.account_status', 'active')->select('users.id', 'users.name', 'profiles.job_title',
                    'profiles.department', 'profiles.team_division', 'profiles.company_phone')
                ->selectRaw('COALESCE(profiles.updated_at, users.updated_at) as updated_at');
            return DB::query()->fromSub($this->access->constrain($profiles, $connection, 'users', 'users.id'), 'team_directory');
        }
        if ($module === 'documents') return DB::table('company_documents')->whereIn('category', ['corsi_attestati', 'documenti_vari'])->where(fn ($q) => $q->where('audience', 'all')->orWhereIn('id', DB::table('company_document_user')->where('user_id', $user)->select('company_document_id'))->orWhereIn('id', DB::table('company_document_group')->whereIn('document_group_id', DB::table('document_group_user')->where('user_id', $user)->select('document_group_id'))->select('company_document_id')))->select('id', 'title', 'category', 'created_at', 'updated_at')->selectSub(DB::table('company_document_reads')->whereColumn('company_document_id', 'company_documents.id')->where('user_id', $user)->select('read_at')->limit(1), 'read_at');
        if ($module === 'airmail') return DB::table('airmail_transfers')->where('user_id', $user)->select('id', 'status', 'expires_at', 'email_sent_at', 'created_at', 'updated_at');
        if ($module === 'video') return DB::table('video_conversions')->where('user_id', $user)->select('id', 'status', 'expires_at', 'created_at', 'updated_at');
        if ($module === 'smtp') return DB::table('smtp_provision_operations')->where('user_id', $user)->select('id', 'status', 'created_at', 'updated_at');
        if ($module === 'smtp_tests') return DB::table('smtp_test_attempts')->where('user_id', $user)->select('id', 'status', 'created_at', 'updated_at');
        if ($module === 'testing_sites') return DB::table('testing_site_deletions')->where('requested_by', $user)->select('id', 'status', 'finished_at', 'created_at', 'updated_at');
        if ($module === 'backups') return DB::table('backup_runs')->select('id', 'status', 'frequency', 'started_at', 'finished_at')->selectRaw('COALESCE(finished_at, started_at) as updated_at');
        if ($module === 'report_sync') return DB::table('report_sync_runs')->select('id', 'status', 'dry_run', 'started_at', 'finished_at', 'error_count', 'updated_at');
        if ($module === 'password_summary') {
            $items = DB::table('password_items')->where('created_by', $user)
                ->whereIn('password_vault_id', DB::table('password_vaults')->where('created_by', $user)->whereRaw('LOWER(name) != ?', ['amministrazione'])->select('id'))
                ->where(fn ($q) => $q->whereNull('client_id')->orWhereIn('client_id', (clone $visibleClients)->select('id')))
                ->where(fn ($q) => $q->whereNull('project_id')->orWhereIn('project_id', $this->access->constrain(DB::table('projects'), $connection, 'projects', 'id')->whereIn('client_id', (clone $visibleClients)->select('id'))->select('id')));
            if (!$this->access->allows($connection, 'users', $user)) $items->whereRaw('1 = 0');
            // Aggregate declared rotation status only; no credential values, hashes, IDs or URLs.
            return DB::query()->fromSub($items->selectRaw('? as id, COUNT(*) as total, COALESCE(SUM(CASE WHEN credential_status = ? THEN 1 ELSE 0 END), 0) as rotation_due, MAX(updated_at) as updated_at', [$user, 'rotation_due']), 'summary');
        }
        if ($module === 'licenses') return DB::table('inventory_items')->where('type', 'digital')->when($role !== 'superadmin', fn ($q) => $q->where('created_by', $user))->select('id', 'name', 'category', 'renewal_date', 'updated_at');
        if ($module === 'editorial') return DB::table('client_service_updates')->whereIn('client_id', (clone $visibleClients)->select('id'))->whereIn('service_id', DB::table('services')->whereIn(DB::raw('UPPER(name)'), ['SOCIAL', 'NEWSLETTER', 'SEO'])->select('id'))->when($role !== 'superadmin', fn ($q) => $q->where('responsible_user_id', $user))->select('id', 'client_id', 'service_id', 'cadence', 'updated_at');
        if ($module === 'holidays') return DB::table('attendance_holidays')->select('id', 'name', 'day', 'end_day', 'recurs_annually', 'updated_at');
        if ($module === 'client_contacts') return DB::table('client_contacts')
            ->whereIn('client_id', (clone $visibleClients)->select('id'))
            ->select('id', 'client_id', 'first_name', 'last_name', 'role', 'updated_at');
        if ($module === 'clients') return $visibleClients->select('id', 'name', 'active', 'website', 'updated_at');
        if ($module === 'availability') return $this->access->constrain(DB::table('absence_requests')->when($role !== 'superadmin', fn ($q) => $q->where('user_id', $user))->where('status', 'approved')->whereNotIn('type', ['smart_working', 'travel'])->where(fn ($q) => $q->where('type', '!=', 'other')->orWhereNull('cause_code')->orWhereNotIn('cause_code', DB::table('attendance_causes')->where('reduces_presence', false)->select('code'))), $connection, 'users', 'user_id')->select('id', 'user_id', 'start_date', 'end_date', 'start_time', 'end_time', 'status', 'updated_at');
        if ($module === 'inventory') return $this->access->constrain(DB::table('inventory_units')->when($role !== 'superadmin', fn ($q) => $q->where('assigned_user_id', $user))->whereNotNull('assigned_user_id'), $connection, 'users', 'assigned_user_id')->select('id', 'item_id', 'assigned_user_id', 'condition', 'purchased_at', 'warranty_until', 'updated_at');
        $clients = $visibleClients->select('id');
        $advertising = DB::table('services')->whereIn(DB::raw('UPPER(name)'), ['ADV', 'ADS', 'ADVERTISING', 'GOOGLE ADS', 'META ADS'])->select('id');
        $projects = $this->access->constrain(DB::table('projects'), $connection, 'projects', 'id')->whereIn('client_id', $clients)->where(fn ($q) => $q->whereNull('service_id')->orWhereNotIn('service_id', $advertising))->when($role !== 'superadmin', fn ($q) => $q->whereIn('id', $memberProjects));
        if (in_array($module, ['project_files', 'project_sections'], true)) {
            $fields = $module === 'project_files' ? ['kind', 'mime_type', 'size'] : ['position'];
            return DB::table($module)->whereIn('project_id', (clone $projects)->select('id'))
                ->select('id', 'project_id', 'name', 'created_at', 'updated_at', ...$fields)
                ->selectSub(DB::table('projects')->whereColumn('projects.id', $module.'.project_id')->select('client_id'), 'client_id');
        }
        if ($module === 'wordpress') return DB::table('wordpress_provisionings')->whereIn('project_id', (clone $projects)->select('id'))->whereIn('client_id', $clients)->select('id', 'client_id', 'project_id', 'status', 'progress', 'started_at', 'completed_at', 'updated_at');
        if ($module === 'figma') return DB::table('figma_design_systems')->whereIn('project_id', (clone $projects)->select('id'))->select('id', 'project_id', 'status', 'analyzed_at', 'applied_at', 'updated_at');
        if ($module === 'ai_agency') return DB::table('ai_agency_runs')->whereIn('project_id', $projects->select('id'))->select('id', 'project_id', 'status', 'approved_at', 'created_at', 'updated_at');
        if ($module === 'projects') return $projects->select('id', 'name', 'client_id', 'status', 'updated_at');
        if ($module === 'drive') {
            $allowed = MonitoringAccess::allowedModules($connection, $user);
            $root = app(GoogleDriveStorage::class)->root();
            $files = DB::table('drive_attachments')->where('drive_id', $root)
                ->whereRaw($root === '' ? '1 = 0' : '1 = 1')
                ->where(function ($target) use ($allowed, $connection) {
                    $target->whereRaw('1 = 0');
                    if (in_array('projects', $allowed, true)) {
                        $target->orWhere(fn ($q) => $q->whereNull('task_id')
                            ->whereIn('project_id', $this->query($connection, 'projects')->select('id')));
                    }
                    foreach (array_intersect(['tasks','ongoing','subtasks'], $allowed) as $type) {
                        $target->orWhere(fn ($q) => $q->whereNull('project_id')
                            ->whereIn('task_id', $this->query($connection, $type)->select('id')));
                    }
                });
            return $files->select('id','name','size','project_id','task_id','created_at','updated_at');
        }

        $tasks = DB::table('tasks')
            ->where(fn ($q) => $q->whereNull('service_id')->orWhereNotIn('service_id', $advertising))
            ->where(fn ($q) => $q->whereNull('client_id')->orWhereIn('client_id', $clients));
        $participants = function ($query, $column) use ($user) {
            $query->whereIn($column, DB::table('task_assignees')->where('user_id', $user)->select('task_id'))
                ->orWhereIn($column, DB::table('task_followers')->where('user_id', $user)->select('task_id'));
        };
        if ($module === 'ongoing') {
            $tasks->whereNull('project_id')->whereNull('parent_task_id')->where('task_type', 'ongoing')
                ->where(fn ($q) => $participants($q, 'id'));
            // A restricted project list never implies permission on unbound work.
            if (!($connection->access_policy['projects']['all'] ?? false)) $tasks->whereRaw('1 = 0');
            if (!($connection->access_policy['clients']['all'] ?? false)) $tasks->whereNotNull('client_id');
        } else {
            $projectTask = function ($q) use ($projects, $advertising, $clients) {
                $q->whereIn('project_id', (clone $projects)->select('id'))
                    ->where(fn ($q) => $q->whereNull('parent_task_id')->orWhereExists(fn ($p) => $p
                        ->selectRaw('1')->from('tasks as parent')->whereColumn('parent.id', 'tasks.parent_task_id')
                        ->whereColumn('parent.project_id', 'tasks.project_id')->whereNull('parent.parent_task_id')
                        ->where(fn ($a) => $a->whereNull('parent.service_id')->orWhereNotIn('parent.service_id', $advertising))
                        ->where(fn ($a) => $a->whereNull('parent.client_id')->orWhereIn('parent.client_id', $clients))));
            };
            if ($module === 'subtasks') {
                $allowed = MonitoringAccess::allowedModules($connection, $user);
                $tasks->whereNotNull('parent_task_id')->where(function ($q) use ($participants, $projectTask, $role, $allowed, $connection) {
                    $q->whereRaw('1 = 0');
                    // Project children already included in the superadmin tasks list.
                    if ($role !== 'superadmin' && in_array('tasks', $allowed, true)) {
                        $q->orWhere(fn ($child) => $child->where($projectTask)->where(function ($member) use ($participants) {
                            $member->where(fn ($direct) => $participants($direct, 'id'))
                                ->orWhere(fn ($parent) => $participants($parent, 'parent_task_id'));
                        }));
                    }
                    if (in_array('ongoing', $allowed, true)) {
                        $parents = $this->query($connection, 'ongoing')->select('id');
                        $q->orWhere(fn ($child) => $child->whereNull('project_id')->whereIn('parent_task_id', $parents));
                    }
                });
            } else {
                $tasks->where($projectTask);
                if ($role !== 'superadmin') {
                    $tasks->where(fn ($q) => $participants($q, 'id'))->whereNull('parent_task_id');
                }
            }
        }
        if ($module === 'services') return DB::table('services')->whereNotIn(DB::raw('UPPER(name)'), ['ADV', 'ADS', 'ADVERTISING', 'GOOGLE ADS', 'META ADS'])->whereIn('id', DB::table('client_services')->whereIn('client_id', $clients)->select('service_id'))->select('id', 'name', 'active', 'updated_at');
        if ($module === 'comments') return $this->access->constrain(DB::table('task_comments')->when($role !== 'superadmin', fn ($q) => $q->where('user_id', $user))->whereIn('task_id', $tasks->select('id')), $connection, 'users', 'user_id')->select('id', 'task_id', 'user_id', 'created_at', 'updated_at');
        if ($module === 'notifications') {
            $userId = MonitoringAccess::referenceUser($connection);
            return $this->access->constrain(DB::table('notifications')->where('user_id', $userId)->whereIn('task_id', $tasks->select('id')), $connection, 'users', 'user_id')->select('id', 'task_id', 'user_id', 'type', 'read', 'created_at', 'updated_at');
        }
        if (in_array($module, ['requests', 'unlinked_requests'], true)) {
            $userId = MonitoringAccess::referenceUser($connection);
            $q = DB::table('mail_requests')->whereIn('connection_id', DB::table('gmail_connections')->where('user_id', $userId)->select('id'))
                ->where(fn ($q) => $q->whereNull('task_id')->orWhereIn('task_id', $tasks->select('id')));
            if ($module === 'unlinked_requests') {
                $q->where(fn ($q) => $q->whereNull('suggested_client_id')->orWhereNull('suggested_project_id'));
                foreach (['clients'=>'suggested_client_id','projects'=>'suggested_project_id'] as $scope => $column) {
                    $ids = $scope === 'clients' ? $clients : (clone $projects)->select('id');
                    $q->where(function ($q) use ($ids, $column, $scope, $connection) {
                        $q->whereIn($column, $ids);
                        if ($connection->access_policy[$scope]['all'] ?? false) $q->orWhereNull($column);
                    });
                }
            } else {
                $q->whereIn('suggested_client_id', $clients)->whereIn('suggested_project_id', $projects->select('id'));
            }
            if (!app(RolePermissionService::class)->allows($role, 'tasks.view')) $q->whereNull('task_id');
            return $q->select('id', 'subject', 'status', 'suggested_client_id as client_id', 'suggested_project_id as project_id', 'task_id', 'thread_id', 'has_updates', 'created_at', 'updated_at');
        }
        $tasks->where('task_type', $module === 'calendar' ? '=' : '!=', 'meeting');
        $query = $tasks->select('id', 'title', 'client_id', 'project_id', 'parent_task_id', 'task_type', 'status', 'priority', 'start_date', 'due_date', 'due_time', 'recurring_enabled', 'recurring_interval_value', 'recurring_interval_unit', 'updated_at', 'google_cancelled_at', 'teamleader_cancelled_at', 'google_starts_at', 'google_ends_at', 'teamleader_starts_at', 'teamleader_ends_at');
        if ($module === 'calendar') $query->addSelect('google_event_id', 'teamleader_meeting_id');
        return $query;
    }

    public function search($query, string $module, string $term): void
    {
        $columns = match ($module) {
            'clients' => ['id', 'name', 'legal_name', 'vat_number'],
            'projects', 'services', 'holidays', 'licenses', 'project_files', 'project_sections', 'team_directory' => ['id', 'name'],
            'client_contacts' => ['id', 'first_name', 'last_name'],
            'tasks', 'ongoing', 'subtasks', 'calendar', 'documents' => ['id', 'title'],
            'requests', 'unlinked_requests' => ['id', 'subject'],
            'drive' => ['id','name'],
            default => ['id'],
        };
        // Apply the same accent-insensitive matching as the ordinary client list.
        if (\App\Support\TextSearch::normalize($term) === '') {
            $query->whereRaw('1 = 0');

            return;
        }
        $query->where(fn ($matches) => \App\Support\TextSearch::apply($matches, $columns, $term));
    }

    public function detail(ApiConnection $connection, string $module, object $row, string $user): array
    {
        $result = $this->serialize($connection, $module, $row, $user);
        $allowed = MonitoringAccess::allowedModules($connection, $user);
        // Navigation hints only. Snapshot rechecks scope before reading any target.
        $related = [];
        $link = static function (array $targets, array $filters) use ($allowed, &$related) {
            foreach (array_intersect($targets, $allowed) as $target) {
                $related[] = ['modules'=>$target] + $filters;
            }
        };
        if ($module === 'clients') {
            $link(['clients'], ['parent_client_id'=>$row->id]);
            $link(['projects','tasks','requests','project_files','project_sections','client_contacts','ongoing','subtasks','calendar','editorial','unlinked_requests'], ['client_id'=>$row->id]);
        } elseif ($module === 'projects') {
            $link(['tasks','requests','project_files','project_sections','drive','subtasks','calendar','unlinked_requests','wordpress','figma','ai_agency'], ['project_id'=>$row->id]);
        } elseif ($module === 'project_sections') {
            $link(['tasks','calendar','subtasks'], ['project_id'=>$row->project_id, 'section_id'=>$row->id]);
        } elseif ($module === 'editorial') {
            $link(['tasks','ongoing','subtasks','calendar'], ['client_id'=>$row->client_id, 'service_id'=>$row->service_id]);
        } elseif (in_array($module, ['tasks','ongoing','subtasks'], true)) {
            $link(['drive','comments','notifications','requests','unlinked_requests'], ['task_id'=>$row->id]);
            if (!$row->parent_task_id) {
                $link($module === 'ongoing' ? ['subtasks'] : ['tasks','subtasks'], ['parent_id'=>$row->id]);
            }
        }
        $result['details']['related'] = $related;
        if (in_array($module, ['drive','project_files','documents'], true)) {
            $result['details']['content_access'] = 'metadata_only';
        }
        if ($module === 'clients') {
            $profile = DB::table('clients')->where('id', $row->id)->first([
                'legal_name', 'business_sector', 'vat_number', 'tax_code', 'email', 'phone', 'country', 'street', 'street_number',
                'postal_code', 'city', 'province', 'created_at',
            ]);
            $result['details'] += (array) $profile;
            $result['details']['parent_client_id'] = $this->query($connection,'clients')
                ->whereIn('id',DB::table('clients')->where('id',$row->id)->select('parent_client_id'))->value('id');
        }
        if ($module === 'editorial') {
            $result['details']['service'] = DB::table('services')->where('id', $row->service_id)->value('name');
            if (in_array('tasks', $allowed, true)) {
                $last = $this->query($connection, 'tasks')->where('client_id', $row->client_id)
                    ->where('service_id', $row->service_id)->where('status', 'done')
                    ->latest('updated_at')->first();
                $result['details']['last_task_id'] = $last?->id;
                $result['details']['last_task_title'] = $last?->title;
                $result['details']['last_task_updated_at'] = $last?->updated_at;
            }
            $owner = DB::table('client_service_updates')->where('id', $row->id)->value('responsible_user_id');
            if ($owner && $this->access->allows($connection, 'users', $owner)) {
                $result['details']['responsible'] = DB::table('users')->where('id', $owner)->value('name');
            }
        }
        if ($module === 'documents') {
            $result['details'] += (array) DB::table('company_documents')->where('id',$row->id)
                ->first(['document_year','file_mime','file_size']);
        }
        if ($module === 'inventory') {
            $result['details'] += (array) DB::table('inventory_items')->where('id', $row->item_id)->first(['brand','model','model_year']);
        }
        if ($module === 'licenses') {
            $result['details'] += (array) DB::table('inventory_items')->where('id', $row->id)->first(['license_type','capacity_total','used_count']);
        }
        if ($module === 'client_contacts') {
            $result['details'] += (array) DB::table('client_contacts')->where('id', $row->id)->first(['email', 'phone']);
        }
        if (in_array($module, ['tasks', 'calendar', 'ongoing', 'subtasks'], true)) {
            if ($row->project_id && in_array('project_sections',$allowed,true)) {
                $section = $this->query($connection,'project_sections')->where('project_id',$row->project_id)
                    ->whereIn('id',DB::table('tasks')->where('id',$row->id)->select('project_section_id'))->first();
                $result['details']['section_id'] = $section?->id;
                $result['details']['section_name'] = $section?->name;
            }
            if ($row->recurring_enabled) {
                $result['details'] += (array) DB::table('tasks')->where('id', $row->id)
                    ->first(['recurring_mode', 'recurring_weekday', 'recurring_month_day']);
                $result['details']['occurrences'] = 'Solo task creati. Collegamento alla serie non disponibile in Monitoring.';
            }
            foreach (['assignees', 'followers'] as $relation) {
                $result['details'][$relation.'_names'] = DB::table('users')
                    ->whereIn('id', $result['details'][$relation])->orderBy('name')->pluck('name')->all();
            }
        }

        return $result;
    }

    public function serialize(ApiConnection $connection, string $module, object $row, string $userId, ?array $loaded = null): array
    {
        $details = (array) $row;
        if ($module === 'clients') {
            $parts = parse_url((string) $row->website);
            $details['website'] = is_array($parts) && in_array($parts['scheme'] ?? '', ['http', 'https'], true) && isset($parts['host']) && !isset($parts['user']) && !isset($parts['pass']) ? $parts['scheme'].'://'.$parts['host'] : null;
        }
        $result = ['entity_type' => $module, 'entity_id' => $row->id, 'title' => $row->title ?? $row->name ?? $row->subject ?? null, 'client_id' => $row->client_id ?? null, 'project_id' => $row->project_id ?? null, 'status' => $row->status ?? (isset($row->active) ? ($row->active ? 'active' : 'archived') : null), 'priority' => $row->priority ?? null, 'due_at' => null, 'assigned_to_me' => null, 'followed_by_me' => null, 'blocked' => null, 'blocker_reason' => null, 'last_activity_at' => isset($row->updated_at) ? Carbon::parse($row->updated_at, 'Europe/Rome')->toIso8601String() : null];
        if (in_array($module, ['tasks', 'calendar', 'ongoing', 'subtasks'])) {
            foreach (['assignees', 'followers'] as $relation) {
                $ids = $loaded !== null ? ($loaded[$relation] ?? []) : $this->access->constrain(DB::table('task_'.$relation)->where('task_id', $row->id)->when(MonitoringAccess::role($userId) !== 'superadmin', fn ($q) => $q->where('user_id', $userId)), $connection, 'users', 'user_id')->orderBy('user_id')->pluck('user_id')->all();
                $details[$relation] = $ids;
                $result[$relation === 'assignees' ? 'assigned_to_me' : 'followed_by_me'] = in_array($userId, $ids, true);
            }
            $result['due_at'] = $row->due_date && $row->due_time ? Carbon::parse($row->due_date.' '.$row->due_time, 'Europe/Rome')->toIso8601String() : $row->due_date;
            if ($row->google_cancelled_at || $row->teamleader_cancelled_at) $result['status'] = 'cancelled';
            if ($module === 'tasks') {
                if ($loaded === null) {
                    $authorized = $this->query($connection, 'tasks')->select('id');
                    $deps = DB::table('task_dependencies')->where('task_id', $row->id);
                    $visibleIds = (clone $deps)->whereIn('depends_on_task_id', $authorized)->orderBy('depends_on_task_id')->pluck('depends_on_task_id')->all();
                    $blocked = DB::table('tasks')->whereIn('id', $visibleIds)->where('status', '!=', 'done')->exists();
                    $total = $blocked ? null : $deps->count();
                } else {
                    $visibleIds = $loaded['dependency_ids'];
                    $blocked = $loaded['blocked_dependency'];
                    $total = $loaded['dependency_total'];
                }
                $details['dependency_ids'] = $visibleIds;
                if ($blocked) {
                    $result['blocked'] = true;
                    $result['blocker_reason'] = 'Dipendenza autorizzata non conclusa';
                    $details['blocker_source'] = 'derived_from_dependencies';
                } elseif ($total === count($visibleIds)) {
                    $result['blocked'] = false;
                }
            }
        }
        if ($module === 'projects' && ($loaded !== null ? isset($loaded['task_counts']) : in_array('tasks', MonitoringAccess::allowedModules($connection, $userId), true))) {
            $taskQuery = $loaded === null ? $this->query($connection, 'tasks')->where('project_id', $row->id) : null;
            $details['task_counts'] = $loaded !== null ? $loaded['task_counts'] : [
                'open' => (clone $taskQuery)->where('status', '!=', 'done')->count(),
                'completed' => (clone $taskQuery)->where('status', 'done')->count(),
                'overdue' => (clone $taskQuery)->where('status', '!=', 'done')->where('due_date', '<', now('Europe/Rome')->toDateString())->count(),
            ];
        }
        if ($module === 'client_contacts') $result['title'] = trim($row->first_name.' '.$row->last_name);
        if ($module === 'password_summary') $result['title'] = 'Riepilogo rotazioni dichiarate';
        if ($module === 'documents') {
            $result['title'] = $row->title;
            $result['status'] = $row->read_at ? 'read' : 'unread';
        }
        if ($module === 'calendar') {
            $details['source'] = $row->google_event_id ? 'google_calendar' : ($row->teamleader_meeting_id ? 'teamleader' : 'centro');
            $details['starts_at'] = $row->google_starts_at ?? $row->teamleader_starts_at;
            $details['ends_at'] = $row->google_ends_at ?? $row->teamleader_ends_at;
        }
        if ($module === 'licenses') $result['due_at'] = $row->renewal_date;
        if (in_array($module, ['airmail', 'video'])) $result['due_at'] = $row->expires_at;
        if ($module === 'availability') $result['title'] = 'Indisponibilità programmata';
        if ($module === 'inventory') {
            $item = $loaded !== null ? ($loaded['inventory_item'] ?? null) : DB::table('inventory_items')->where('id', $row->item_id)->first(['name', 'category']);
            $result['title'] = $item?->name;
            $result['status'] = $row->condition;
            $result['due_at'] = $row->warranty_until;
            $details['category'] = $item?->category;
        }
        if ($module === 'notifications') $result['status'] = $row->read ? 'read' : 'unread';
        $result['url'] = match ($module) {
            'tasks', 'clients', 'projects' => route($module.'.show', $row->id),
            'calendar' => route('calendar.index'),
            'inventory' => route('inventory.index'),
            default => null,
        };
        $result['details'] = $details;
        return $result;
    }
}
