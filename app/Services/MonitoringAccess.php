<?php

namespace App\Services;

use App\Models\ApiConnection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MonitoringAccess
{
    public const EMAIL = 'luigi.pistone@lu3g.it';
    public const LIVE = ['closures', 'attendance_reports'];
    public const MODULES = [...self::LIVE, 'clients', 'projects', 'tasks', 'calendar', 'holidays', 'availability', 'requests', 'inventory', 'comments', 'notifications', 'services', 'documents', 'airmail', 'video', 'smtp', 'smtp_tests', 'testing_sites', 'ai_agency', 'backups', 'report_sync', 'editorial', 'licenses', 'password_summary', 'wordpress', 'figma', 'project_files', 'client_contacts', 'project_sections', 'team_directory', 'ongoing', 'subtasks', 'unlinked_requests', 'drive'];
    public const SCOPES = ['monitoring:read', 'monitoring:closures:read', 'monitoring:attendance_reports:read', 'monitoring:clients:read', 'monitoring:projects:read', 'monitoring:tasks:read', 'monitoring:calendar:read', 'monitoring:holidays:read', 'monitoring:availability:read', 'monitoring:requests:read', 'monitoring:inventory:read', 'monitoring:comments:read', 'monitoring:notifications:read', 'monitoring:services:read', 'monitoring:documents:read', 'monitoring:airmail:read', 'monitoring:video:read', 'monitoring:smtp:read', 'monitoring:smtp_tests:read', 'monitoring:testing_sites:read', 'monitoring:ai_agency:read', 'monitoring:backups:read', 'monitoring:report_sync:read', 'monitoring:editorial:read', 'monitoring:licenses:read', 'monitoring:password_summary:read', 'monitoring:wordpress:read', 'monitoring:figma:read', 'monitoring:project_files:read', 'monitoring:client_contacts:read', 'monitoring:project_sections:read', 'monitoring:team_directory:read', 'monitoring:ongoing:read', 'monitoring:subtasks:read', 'monitoring:unlinked_requests:read', 'monitoring:drive:read'];
    public const PERMISSIONS = ['closures' => 'absences.manage', 'attendance_reports' => 'absences.reports.view', 'clients' => 'clients.view', 'projects' => 'projects.view', 'tasks' => 'tasks.view', 'calendar' => 'calendar.view', 'holidays' => 'calendar.view', 'availability' => 'absences.request', 'requests' => 'requests.manage', 'inventory' => 'inventory.view', 'comments' => 'tasks.view', 'notifications' => 'tasks.view', 'services' => 'clients.view', 'documents' => 'documents.view', 'airmail' => 'tools.view', 'video' => 'tools.view', 'smtp' => 'tools.view', 'smtp_tests' => 'tools.view', 'testing_sites' => 'tools.view', 'ai_agency' => 'ai_agency.view', 'backups' => 'settings.manage', 'report_sync' => 'settings.manage', 'editorial' => 'updates.view', 'licenses' => 'inventory.view', 'password_summary' => 'passwords.view', 'wordpress' => 'projects.view', 'figma' => 'projects.view', 'project_files' => 'projects.view', 'client_contacts' => 'clients.view', 'project_sections' => 'projects.view', 'team_directory' => 'users.view', 'ongoing' => 'tasks.view', 'subtasks' => 'tasks.view', 'unlinked_requests' => 'requests.manage', 'drive' => 'tools.view'];

    public static function validateScopes(array $scopes, array $previous = []): void
    {
        if ($previous && !array_intersect($previous, self::SCOPES) && array_intersect($scopes, self::SCOPES)) abort(422, 'Crea una nuova connessione dedicata.');
        if (array_intersect($scopes, self::SCOPES) || array_intersect($previous, self::SCOPES)) {
            abort_unless(in_array('monitoring:read', $scopes, true) && !array_diff($scopes, self::SCOPES), 422, 'La connessione monitoraggio deve avere esclusivamente scope dedicati.');
        }
    }

    public function context(Request $request): array
    {
        if ($request->routeIs('monitoring.ai.data.*')) return app(AiMonitoringAccess::class)->browserContext($request);
        if ($request->routeIs('monitoring.ai.mcp')) {
            $c = $request->attributes->get('ai_monitoring_context');
            abort_unless($c instanceof \App\Models\AiMonitoringContext, 401);
            return [$c, $c->created_by];
        }
        // Separate browser-only authentication; the Bearer API path remains unchanged.
        if ($request->routeIs('monitoring.dotta.data.*')) {
            return app(MonitoringDottaAccess::class)->context($request);
        }
        $connection = app(CommonApiAccess::class)->connection($request, 'monitoring:read');
        abort_unless($request->isSecure() || app()->environment('local', 'testing'), 403);
        abort_unless($request->attributes->get('api_token')->expires_at && !array_diff($connection->scopes, self::SCOPES) && !array_diff($connection->scopes, $request->attributes->get('api_token')->abilities) && !array_diff($request->attributes->get('api_token')->abilities, self::SCOPES), 403);
        $user = DB::table('users')->where('email', self::EMAIL)->where('account_status', 'active')->first(['id']);
        abort_unless($user && self::role($user->id), 403);
        return [$connection, $user->id];
    }

    public static function role(string $user): ?string
    {
        if (!DB::table('users')->where('id', $user)->where('account_status', 'active')->exists()) return null;
        $role = DB::table('user_roles')->where('user_id', $user)->value('role');
        return in_array($role, RolePermissionService::ROLES, true) ? $role : null;
    }

    public static function allowedModules(ApiConnection $connection, string $user): array
    {
        $role = self::role($user);
        if (!$role) return [];
        $permissions = app(RolePermissionService::class);
        $sections = app(SectionAvailabilityService::class)->statuses();
        return array_values(array_filter(self::MODULES, function ($m) use ($connection, $role, $permissions, $sections, $user) {
            if ($role === 'guest' && !in_array($m, ['projects', 'tasks', 'calendar', 'holidays', 'availability', 'documents', 'comments', 'notifications', 'project_files', 'project_sections', 'ongoing', 'subtasks', 'drive'], true)) return false;
            // These modules currently have an explicit superadmin-only guard in Centro.
            if (in_array($m, [...self::LIVE, 'smtp', 'smtp_tests', 'report_sync', 'backups', 'testing_sites'], true) && $role !== 'superadmin') return false;
            if (in_array($m, ['wordpress', 'figma', 'ai_agency', 'requests', 'unlinked_requests', 'team_directory'], true) && !in_array($role, ['admin', 'superadmin'], true)) return false;
            if (in_array($m, ['requests', 'unlinked_requests', 'notifications', 'documents', 'airmail', 'video', 'password_summary', 'smtp', 'smtp_tests', 'testing_sites'], true) && !app(CommonApiAccess::class)->allows($connection, 'users', $user)) return false;
            $section = explode('.', self::PERMISSIONS[$m])[0];
            if (!in_array($role, ['admin', 'superadmin'], true) && isset($sections[$section]) && !$sections[$section]) return false;
            return in_array("monitoring:$m:read", $connection->scopes, true) && $permissions->allows($role, self::PERMISSIONS[$m]);
        }));
    }

    public static function referenceUser(ApiConnection $connection): ?string
    {
        return $connection instanceof \App\Models\AiMonitoringContext ? $connection->created_by : DB::table('users')->where('email', self::EMAIL)->value('id');
    }

    public function modules(Request $request, ApiConnection $connection, ?array &$allowed = null): array
    {
        $user = self::referenceUser($connection);
        $allowed = $user ? self::allowedModules($connection, $user) : [];
        $request->validate(['modules' => 'sometimes|string|max:1000']);
        if (!$request->filled('modules')) return array_values(array_diff($allowed, self::LIVE));
        $requested = array_unique(explode(',', $request->query('modules')));
        abort_if(array_diff($requested, self::MODULES), 422);
        abort_if(array_diff($requested, $allowed), 403);
        return array_values($requested);
    }
}
