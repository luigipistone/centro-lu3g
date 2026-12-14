<?php

namespace App\Http\Controllers;

use App\Services\AiMonitoringAccess;
use App\Services\MonitoringAccess;
use App\Services\MonitoringBrowserRemember;
use App\Services\MonitoringRecords;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class AiMonitoringController extends Controller
{
    public function __construct(private AiMonitoringAccess $access) {}

    public static function headers(): array
    {
        return ['Cache-Control' => 'private, no-store, max-age=0', 'Referrer-Policy' => 'no-referrer', 'X-Content-Type-Options' => 'nosniff', 'X-Frame-Options' => 'DENY', 'X-Robots-Tag' => 'noindex, nofollow, noarchive'];
    }

    private function secure(Request $r): void
    {
        abort_unless($r->isSecure() || app()->environment('local', 'testing'), 403);
    }

    private function owner(Request $r): string
    {
        $this->secure($r);
        $id = $r->user()?->id;
        abort_unless($id && MonitoringAccess::role($id), 403);

        return $id;
    }

    private function page(string $view, array $data = [], int $status = 200)
    {
        $nonce = bin2hex(random_bytes(16));

        return response()->view($view, ['nonce' => $nonce] + $data, $status)->withHeaders(self::headers())
            ->header('Content-Security-Policy', "default-src 'none'; script-src 'nonce-$nonce'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
    }

    public function manage(Request $r)
    {
        $owner = $this->owner($r);
        $before = $r->validate(['logs_before' => 'sometimes|integer|min:1'])['logs_before'] ?? null;
        $logs = DB::table('ai_monitoring_access_logs as l')
            ->join('ai_monitoring_connections as c', 'c.id', '=', 'l.connection_id')
            ->where('c.owner_id', $owner)
            ->when($before, fn ($query) => $query->where('l.id', '<', $before))
            ->orderByDesc('l.id')
            ->simplePaginate($before ? 10 : 5, ['l.id', 'c.name as agent', 'l.created_at', 'l.channel', 'l.operation', 'l.status'], 'page', 1);
        $nextLog = $logs->hasMorePages() ? (string) $logs->last()->id : null;
        if ($before) {
            return response()->json(['logs' => $logs->items(), 'next' => $nextLog], 200, self::headers());
        }

        $base = $this->access->ownerContext($owner);
        $modules = MonitoringAccess::allowedModules($base, $owner);
        $records = app(MonitoringRecords::class);
        $clients = in_array('clients', $modules) ? $records->query($base, 'clients')->select('id','name')->orderBy('name')->get() : collect();
        $projects = in_array('projects', $modules) ? $records->query($base, 'projects')->select('id','name')->orderBy('name')->get() : collect();
        $connections = DB::table('ai_monitoring_connections')->where('owner_id', $owner)->orderByDesc('created_at')
            ->select(['id', 'name', 'scopes', 'policy', 'expires_at', 'revoked_at', 'last_access_at'])
            ->selectRaw("CASE WHEN password_hash = '' THEN 0 ELSE 1 END AS portal_enabled")->get();

        return $this->page('ai-monitoring-manage', compact('connections', 'modules', 'clients', 'projects', 'logs', 'nextLog') + ['owner' => $r->user()->name, 'superadmin' => MonitoringAccess::role($owner) === 'superadmin']);
    }

    public function save(Request $r, ?string $connection = null)
    {
        $owner = $this->owner($r);
        $old = $connection ? $this->access->connection($connection) : null;
        if ($connection) {
            abort_unless($old && $old->owner_id === $owner && ! $old->revoked_at, 404);
        }
        $data = $r->validate(['name' => 'required|string|max:120', 'modules' => 'required|array|min:1', 'modules.*' => ['distinct', Rule::in(MonitoringAccess::MODULES)],
            'clients' => 'sometimes|array|max:2000', 'clients.*' => 'uuid', 'projects' => 'sometimes|array|max:2000', 'projects.*' => 'uuid', 'clients_all' => 'sometimes|boolean', 'projects_all' => 'sometimes|boolean', 'team_all' => 'sometimes|boolean',
            'expiration_mode' => 'sometimes|required|in:dated,never',
            'expires_at' => 'exclude_if:expiration_mode,never|required|date_format:Y-m-d|after_or_equal:today|before_or_equal:'.now()->addYear()->toDateString(),
            'mcp_only' => $old ? 'prohibited' : 'sometimes|boolean',
            'password' => ($old ? 'nullable' : 'exclude_if:mcp_only,1|required').'|string|min:20|max:72|confirmed', 'current_password' => 'required|string']);
        abort_unless(Hash::check($data['current_password'], $r->user()->password), 403);
        if (! empty($data['password'])) {
            abort_if(strlen($data['password']) > 72 || Hash::check($data['password'], $r->user()->password), 422);
        }
        $this->access->createOrUpdate($owner, $data, $old);

        return redirect()->route('monitoring.ai.manage')->withHeaders(self::headers());
    }

    public function revoke(Request $r, string $connection)
    {
        $this->access->revoke($connection, $this->owner($r));

        return redirect()->route('monitoring.ai.manage')->withHeaders(self::headers());
    }

    private function cookiePath(Request $r, string $id): string
    {
        return $r->getBaseUrl().'/monitoring/ai/agents/'.$id;
    }

    private function renewBrowser(Request $r, string $connection): void
    {
        if(!$r->cookie(MonitoringBrowserRemember::AI_COOKIE))return;
        try{$this->access->browserContext($r);}
        catch(HttpExceptionInterface $e){if($e->getStatusCode()===401)app(MonitoringBrowserRemember::class)->restore($r,false,$connection);}
    }

    public function portal(Request $r, string $connection)
    {
        $this->secure($r);
        $this->renewBrowser($r,$connection);
        try {
            [$c,$user] = $this->access->browserContext($r);
        } catch (HttpExceptionInterface) {
            return $this->page('monitoring-dotta', ['mode' => 'login', 'aiConnection' => $connection]);
        }

        return $this->page('monitoring-dotta', ['mode' => 'dashboard', 'aiConnection' => $connection, 'modules' => MonitoringAccess::allowedModules($c, $user)]);
    }

    public function login(Request $r, string $connection)
    {
        $this->secure($r);
        $row = $this->access->connection($connection);
        $c = $row ? $this->access->effective($row) : null;
        $password = $r->input('password');
        if (! $c || $row->password_hash === '' || ! is_string($password) || strlen($password) > 72 || ! Hash::check($password, $row->password_hash)) {
            return $this->page('monitoring-dotta', ['mode' => 'login', 'aiConnection' => $connection, 'message' => 'Accesso non valido.'], 401);
        }
        app(MonitoringBrowserRemember::class)->forget($r,false,$connection);
        $old = $this->access->grant($r->cookie(AiMonitoringAccess::COOKIE), 'browser');
        if ($old && $old->connection_id === $connection) {
            DB::table('ai_monitoring_grants')->where('digest', $old->digest)->delete();
        }
        if(in_array($r->request->get('remember_agent'),[true,1,'1'],true)){
            app(MonitoringBrowserRemember::class)->start($r,false,$c,$this->access->fingerprint($c));
            $this->access->log($c,'browser','login',200);
            return redirect()->route('monitoring.ai.portal',$connection)->withHeaders(self::headers());
        }
        $secret = $this->access->issue($c, 'browser', 480, null, null, ['last_seen' => now()->timestamp]);
        $this->access->log($c, 'browser', 'login', 200);

        return redirect()->route('monitoring.ai.portal', $connection)->withHeaders(self::headers())->cookie(AiMonitoringAccess::COOKIE, $secret, 480, $this->cookiePath($r, $connection), null, true, true, false, 'strict');
    }

    public function logout(Request $r, string $connection)
    {
        $this->secure($r);
        app(MonitoringBrowserRemember::class)->forget($r,false,$connection);
        $old = $this->access->grant($r->cookie(AiMonitoringAccess::COOKIE), 'browser');
        if ($old && $old->connection_id === $connection) {
            DB::table('ai_monitoring_grants')->where('digest', $old->digest)->delete();
        }

        return redirect()->route('monitoring.ai.portal', $connection)->withHeaders(self::headers())->withCookie(cookie()->forget(AiMonitoringAccess::COOKIE, $this->cookiePath($r, $connection)));
    }

    public function data(Request $r, MonitoringController $monitoring, string $connection, string $endpoint, ?string $type = null, ?string $id = null)
    {
        $this->secure($r);
        $this->renewBrowser($r,$connection);
        try {
            [$c] = $this->access->browserContext($r);
        } catch (HttpExceptionInterface) {
            return response()->json(['error' => 'Sessione scaduta o revocata.'], 401, self::headers());
        }
        try {
            $response = match ($endpoint) {
                'snapshot' => $monitoring->snapshot($r),'events' => $monitoring->events($r),'health' => $monitoring->health($r),'items' => $monitoring->item($r, $type, $id),default => abort(404)
            };
        } catch (ValidationException) {
            $response = response()->json(['error' => 'Parametri non validi.'], 422);
        } catch (HttpExceptionInterface $e) {
            $response = response()->json(['error' => 'Richiesta non disponibile.'], $e->getStatusCode());
        } catch (\Throwable) {
            $response = response()->json(['error' => 'Servizio non disponibile.'], 500);
        }
        try {
            $this->access->browserContext($r);
        } catch (HttpExceptionInterface) {
            return response()->json(['error' => 'Sessione scaduta o revocata.'],401,self::headers());
        }
        $this->access->log($c,'browser',$endpoint,$response->getStatusCode());

        return $response->withHeaders(self::headers());
    }
}
