<?php

namespace App\Services;

use App\Models\AiMonitoringContext;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AiMonitoringAccess
{
    public const COOKIE = 'centro_ai_monitoring';

    public function ownerContext(string $owner, array $scopes = MonitoringAccess::SCOPES): AiMonitoringContext
    {
        return new AiMonitoringContext(['id' => $owner, 'created_by' => $owner, 'kind' => 'general', 'scopes' => $scopes,
            'access_policy' => ['clients' => ['all' => true], 'projects' => ['all' => true], 'users' => ['all' => MonitoringAccess::role($owner) === 'superadmin', 'ids' => [$owner]]],
            'expires_at' => now()->addDay()]);
    }

    public function connection(string $id): ?object
    {
        return DB::table('ai_monitoring_connections')->where('id', $id)->first();
    }

    public function effective(object $row): ?AiMonitoringContext
    {
        if ($row->revoked_at || ($row->expires_at !== null && Carbon::parse($row->expires_at)->lte(now())) || ! MonitoringAccess::role($row->owner_id)) {
            return null;
        }
        $owner = DB::table('ai_monitoring_owners')->where('owner_id', $row->owner_id)->first();
        if (! $owner) {
            return null;
        }
        $scopes = json_decode($row->scopes, true);
        if (! is_array($scopes) || ! in_array('monitoring:read', $scopes, true) || array_diff($scopes, MonitoringAccess::SCOPES)) {
            return null;
        }

        return new AiMonitoringContext(['id' => $row->id, 'created_by' => $row->owner_id, 'kind' => 'general', 'scopes' => $scopes,
            'access_policy' => json_decode($row->policy, true), 'expires_at' => $row->expires_at, 'capture_id' => $owner->capture_id, 'version' => $row->version]);
    }

    public function permissionFingerprint(string $owner): string
    {
        $role = MonitoringAccess::role($owner);
        $permissions = $role ? app(RolePermissionService::class)->permissionsForRole($role) : [];
        sort($permissions);

        return hash('sha256', json_encode([$role, $permissions, DB::table('user_roles')->where('user_id', $owner)->orderBy('id')->pluck('id')->all(), app(SectionAvailabilityService::class)->statuses(),
            DB::table('users')->where('id', $owner)->value('updated_at'),
            DB::table('role_permissions')->where('role', $role)->orderBy('permission')->get(['permission', 'updated_at'])->all(),
            DB::table('section_availability')->orderBy('section_key')->get(['section_key', 'updated_at'])->all(),
            DB::table('project_followers')->where('user_id', $owner)->orderBy('project_id')->get(['id', 'project_id', 'updated_at'])->all()]));
    }

    public function fingerprint(AiMonitoringContext $c): string
    {
        return hash('sha256', json_encode([$c->id, $c->version, $c->scopes, $c->access_policy, $this->permissionFingerprint($c->created_by)]));
    }

    public function shared(string $owner): ?AiMonitoringContext
    {
        if (! MonitoringAccess::role($owner)) {
            return null;
        }
        $key = DB::table('ai_monitoring_owners')->where('owner_id', $owner)->value('capture_id');
        if (! $key) {
            return null;
        }
        $scopes = ['monitoring:read'];
        $policy = array_fill_keys(['clients', 'projects', 'users'], ['all' => false, 'ids' => []]);
        foreach (DB::table('ai_monitoring_connections')->where('owner_id', $owner)->whereNull('revoked_at')->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))->get(['scopes', 'policy']) as $agent) {
            $scopes = array_merge($scopes, json_decode($agent->scopes, true) ?: []);
            $granted = json_decode($agent->policy, true);
            foreach ($policy as $resource => &$entry) {
                $entry['all'] = $entry['all'] || ($granted[$resource]['all'] ?? false);
                $entry['ids'] = array_values(array_unique(array_merge($entry['ids'], $granted[$resource]['ids'] ?? [])));
                sort($entry['ids']);
            }
            unset($entry);
        }
        if (count($scopes) === 1) {
            return null;
        }
        $c = $this->ownerContext($owner, array_values(array_intersect(MonitoringAccess::SCOPES, array_unique($scopes))));
        $c->id = $key;
        foreach ($policy as &$entry) {
            if ($entry['all']) {
                $entry['ids'] = [];
            }
        }
        unset($entry);
        $c->access_policy = $policy;

        return $c;
    }

    public function captureContext(AiMonitoringContext $c): ?AiMonitoringContext
    {
        return $this->shared($c->created_by);
    }

    public function createOrUpdate(string $owner, array $data, ?object $old = null): string
    {
        $base = $this->ownerContext($owner);
        abort_if(array_diff($data['modules'], MonitoringAccess::allowedModules($base, $owner)), 403);
        $policy = [];
        foreach (['clients', 'projects'] as $resource) {
            $ids = array_values(array_unique($data[$resource] ?? []));
            $all = (bool) ($data[$resource.'_all'] ?? false);
            // A selected ID must itself be inspectable by this owner.
            if ($ids) {
                $visible = app(MonitoringRecords::class)->query($base, $resource)->whereIn('id', $ids)->pluck('id')->all();
                abort_if(array_diff($ids, $visible), 403);
            }
            $policy[$resource] = ['all' => $all, 'ids' => $ids];
        }
        // Default is own user only; superadmin may explicitly authorize all team metadata.
        $policy['users'] = ['all' => MonitoringAccess::role($owner) === 'superadmin' && ! empty($data['team_all']), 'ids' => [$owner]];
        $id = $old?->id ?? (string) Str::uuid();
        DB::transaction(function () use ($owner, $data, $old, $id, $policy) {
            $current = null;
            if ($old) {
                $current = DB::table('ai_monitoring_connections')->where('id', $id)->where('owner_id', $owner)
                    ->whereNull('revoked_at')->lockForUpdate()->first();
                abort_if($current === null, 404);
            }

            $withoutExpiry = ($data['expiration_mode'] ?? 'dated') === 'never';
            if ($withoutExpiry && ! config('monitoring.ai.allow_no_expiration') && ($current === null || $current->expires_at !== null)) {
                throw ValidationException::withMessages(['expiration_mode' => 'La modalità senza scadenza è disattivata.']);
            }

            DB::table('ai_monitoring_owners')->insertOrIgnore(['owner_id' => $owner, 'capture_id' => (string) Str::uuid()]);
            $values = ['name' => $data['name'], 'scopes' => json_encode(['monitoring:read', ...array_map(fn ($m) => "monitoring:$m:read", $data['modules'])]),
                'policy' => json_encode($policy), 'version' => (string) Str::uuid(), 'expires_at' => $withoutExpiry ? null : Carbon::parse($data['expires_at'])->endOfDay(), 'updated_at' => now()];
            // The existing column is NOT NULL. An empty value disables password login.
            if (!$old && !empty($data['mcp_only'])) {
                $values['password_hash'] = '';
            } elseif (! empty($data['password'])) {
                $values['password_hash'] = Hash::make($data['password']);
            }
            if ($old) {
                DB::table('ai_monitoring_connections')->where('id', $id)->where('owner_id', $owner)->update($values);
                DB::table('ai_monitoring_grants')->where('connection_id', $id)->delete();
            } else {
                DB::table('ai_monitoring_connections')->insert($values + ['id' => $id, 'owner_id' => $owner, 'created_at' => now()]);
            }
        });

        return $id;
    }

    public function revoke(string $id, string $owner): void
    {
        DB::transaction(function () use ($id, $owner) {
            abort_unless(DB::table('ai_monitoring_connections')->where('id', $id)->where('owner_id', $owner)->update(['revoked_at' => now(), 'version' => (string) Str::uuid()]), 404);
            DB::table('ai_monitoring_grants')->where('connection_id', $id)->delete();
        });
    }

    public function issue(AiMonitoringContext $c, string $kind, ?int $minutes, ?string $client = null, ?string $family = null, array $context = []): string
    {
        if ($minutes === null && $kind !== 'refresh') {
            throw new \InvalidArgumentException('Only a refresh grant can have no expiry.');
        }
        $expires = $minutes === null ? null : now()->addMinutes($minutes);
        if ($c->expires_at !== null) {
            $expires = $expires === null ? $c->expires_at : min($expires, $c->expires_at);
        }
        $secret = bin2hex(random_bytes(32));
        DB::table('ai_monitoring_grants')->insert(['digest' => hash('sha256', $secret), 'connection_id' => $c->id, 'client_id' => $client, 'family' => $family ?? (string) Str::uuid(), 'kind' => $kind, 'fingerprint' => $this->fingerprint($c), 'context' => json_encode($context), 'expires_at' => $expires]);

        return $secret;
    }

    public function grant(?string $secret, string $kind): ?object
    {
        if (! $secret || ! preg_match('/^[a-f0-9]{64}$/D', $secret)) {
            return null;
        }

        return DB::table('ai_monitoring_grants')->where('digest', hash('sha256', $secret))->where('kind', $kind)->first();
    }

    public function grantContext(?object $grant): ?AiMonitoringContext
    {
        if (! $grant || $grant->used_at || ($grant->expires_at === null && $grant->kind !== 'refresh') || ($grant->expires_at !== null && Carbon::parse($grant->expires_at)->lte(now()))) {
            return null;
        }
        $row = $this->connection($grant->connection_id);
        $c = $row ? $this->effective($row) : null;
        if (! $c || ! hash_equals($grant->fingerprint, $this->fingerprint($c))) {
            DB::table('ai_monitoring_grants')->where('family', $grant->family)->delete();

            return null;
        }

        return $c;
    }

    public function browserContext(Request $r): array
    {
        $grant = $this->grant($r->cookie(self::COOKIE), 'browser');
        $c = $this->grantContext($grant);
        abort_unless($c && $c->id === $r->route('connection'), 401);
        $context = json_decode($grant->context, true);
        if (($context['last_seen'] ?? 0) < now()->subMinutes(30)->timestamp) {
            DB::table('ai_monitoring_grants')->where('digest', $grant->digest)->delete();
            abort(401);
        }
        DB::table('ai_monitoring_grants')->where('digest', $grant->digest)->update(['context' => json_encode(['last_seen' => now()->timestamp])]);

        return [$c, $c->created_by];
    }

    // Only pass constant operation codes. Refusals must not update last_access_at.
    public function denied(?object $grant, string $channel, string $operation, int $status): void
    {
        try {
            if ($grant) {
                DB::table('ai_monitoring_access_logs')->insert([
                    'connection_id' => $grant->connection_id, 'channel' => $channel,
                    'operation' => $operation, 'status' => $status, 'created_at' => now(),
                ]);
            } else {
                // A missing grant cannot safely be attributed to an agent.
                \Illuminate\Support\Facades\Log::notice('monitoring.denied', compact('channel', 'operation', 'status'));
            }
        } catch (\Throwable) {
            // Diagnostics must never roll back a revocation or disclose request data.
        }
    }

    public function log(AiMonitoringContext $c, string $channel, string $operation, int $status): void
    {
        DB::table('ai_monitoring_access_logs')->insert(['connection_id' => $c->id, 'channel' => $channel, 'operation' => $operation, 'status' => $status, 'created_at' => now()]);
        DB::table('ai_monitoring_connections')->where('id',$c->id)->update(['last_access_at' => now()]);
    }
}
