<?php

namespace App\Http\Controllers;

use App\Services\AiMonitoringAccess;
use App\Services\MonitoringAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AiMonitoringOAuthController extends Controller
{
    public function __construct(private AiMonitoringAccess $access) {}

    private function secure(Request $r): void
    {
        abort_unless($r->isSecure() || app()->environment('local', 'testing'), 403);
    }

    private function json(array $data, int $status = 200)
    {
        return response()->json($data, $status, AiMonitoringController::headers());
    }

    private function error(string $code, int $status = 400)
    {
        return $this->json(['error' => $code], $status);
    }

    public function resource(Request $r)
    {
        $this->secure($r);

        return $this->json(['resource' => route('monitoring.ai.mcp'), 'authorization_servers' => [route('monitoring.ai.oauth.issuer')], 'scopes_supported' => MonitoringAccess::SCOPES, 'bearer_methods_supported' => ['header']]);
    }

    public function metadata(Request $r)
    {
        $this->secure($r);

        return $this->json(['issuer' => route('monitoring.ai.oauth.issuer'), 'authorization_endpoint' => route('monitoring.ai.oauth.authorize'),
            'token_endpoint' => route('monitoring.ai.oauth.token'), 'registration_endpoint' => route('monitoring.ai.oauth.register'), 'revocation_endpoint' => route('monitoring.ai.oauth.revoke'),
            'response_types_supported' => ['code'], 'grant_types_supported' => ['authorization_code', 'refresh_token'], 'token_endpoint_auth_methods_supported' => ['none'],
            'revocation_endpoint_auth_methods_supported' => ['none'], 'code_challenge_methods_supported' => ['S256'], 'scopes_supported' => MonitoringAccess::SCOPES]);
    }

    private function validRedirect(string $uri): bool
    {
        if (strlen($uri) > 2048 || preg_match('/[\x00-\x20\x7f]/', $uri)) {
            return false;
        }
        $p = parse_url($uri);
        if (! $p || empty($p['host']) || isset($p['fragment']) || isset($p['user']) || isset($p['pass'])) {
            return false;
        }

        return ($p['scheme'] ?? null) === 'https' || (($p['scheme'] ?? null) === 'http' && in_array($p['host'], ['127.0.0.1', '[::1]', 'localhost'], true));
    }

    public function register(Request $r)
    {
        $this->secure($r);
        $uris = $r->input('redirect_uris');
        $name = $r->input('client_name', 'MCP client');
        if (! is_array($uris) || count($uris) < 1 || count($uris) > 5 || ! is_string($name) || mb_strlen($name) > 120 || $r->input('token_endpoint_auth_method', 'none') !== 'none') {
            return $this->error('invalid_client_metadata');
        }
        foreach ($uris as $uri) {
            if (! is_string($uri) || ! $this->validRedirect($uri)) {
                return $this->error('invalid_redirect_uri');
            }
        }
        $id = (string) Str::uuid();
        DB::table('ai_monitoring_oauth_clients')->insert(['id' => $id, 'name' => $name, 'redirect_uris' => json_encode(array_values($uris)), 'created_at' => now()]);

        return $this->json(['client_id' => $id, 'client_id_issued_at' => now()->timestamp, 'client_name' => $name, 'redirect_uris' => array_values($uris), 'token_endpoint_auth_method' => 'none', 'grant_types' => ['authorization_code', 'refresh_token'], 'response_types' => ['code']], 201);
    }

    private function authorization(Request $r): ?array
    {
        $p = $r->only(['client_id', 'redirect_uri', 'response_type', 'code_challenge', 'code_challenge_method', 'state', 'scope', 'resource']);
        foreach ($p as $value) {
            if (! is_string($value) || strlen($value) > 4096) {
                return null;
            }
        }
        if (($p['response_type'] ?? '') !== 'code' || ($p['code_challenge_method'] ?? '') !== 'S256' || ! preg_match('/^[A-Za-z0-9_-]{43}$/D', $p['code_challenge'] ?? '')) {
            return null;
        }
        if (($p['resource'] ?? route('monitoring.ai.mcp')) !== route('monitoring.ai.mcp')) {
            return null;
        }
        $client = DB::table('ai_monitoring_oauth_clients')->where('id', $p['client_id'] ?? '')->first();
        if (! $client || ! in_array($p['redirect_uri'] ?? '', json_decode($client->redirect_uris, true), true)) {
            return null;
        }
        $scopes = array_values(array_unique(explode(' ', trim($p['scope'] ?? 'monitoring:read'))));
        if (array_diff($scopes, MonitoringAccess::SCOPES) || ! in_array('monitoring:read', $scopes, true)) {
            return null;
        }

        return [$p, $client, $scopes];
    }

    public function authorize(Request $r)
    {
        $this->secure($r);
        $auth = $this->authorization($r);
        if (! $auth) {
            return $this->error('invalid_request');
        }
        [$p,$client,$scopes] = $auth;
        $owner = $r->user()?->id;
        abort_unless($owner && MonitoringAccess::role($owner), 403);
        $connections = DB::table('ai_monitoring_connections')->where('owner_id', $owner)->whereNull('revoked_at')->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))->get(['id', 'name', 'scopes', 'policy', 'expires_at']);
        $connections = $connections->filter(fn ($c) => ! array_diff($scopes, json_decode($c->scopes, true)));
        if ($r->isMethod('GET')) {
            // After Inertia login the consent page must be a top-level document.
            if ($r->header('X-Inertia')) {
                return response('', 409, AiMonitoringController::headers() + [
                    'X-Inertia-Location' => route('monitoring.ai.oauth.authorize', $p),
                ]);
            }
            $nonce = bin2hex(random_bytes(16));
            return response()->view('ai-monitoring-consent', ['params' => $p, 'client' => $client, 'connections' => $connections, 'scopes' => $scopes, 'nonce' => $nonce])
                ->withHeaders(AiMonitoringController::headers())->header('Content-Security-Policy', "default-src 'none'; script-src 'nonce-$nonce'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
        }
        if ($r->input('decision') === 'deny') {
            return $this->callback($r, $p, ['error' => 'access_denied']);
        }
        if ($r->input('decision') !== 'allow') {
            return $this->error('invalid_request');
        }
        $row = $this->access->connection((string) $r->input('connection_id'));
        $c = $row && $row->owner_id === $owner ? $this->access->effective($row) : null;
        if (! $c || array_diff($scopes, $c->scopes)) {
            return $this->error('access_denied', 403);
        }
        // A generic discovery scope means the owner consents to the explicitly selected
        // agent's configured modules. Specific requested scopes restrict the grant.
        $authorized = count($scopes) === 1 ? $c->scopes : $scopes;
        $allowed = array_map(fn ($m) => "monitoring:$m:read", MonitoringAccess::allowedModules($c, $owner));
        $authorized = array_values(array_intersect($authorized, ['monitoring:read', ...$allowed]));
        if (count($authorized) < 2 || array_diff($scopes, $authorized)) {
            return $this->error('invalid_scope');
        }
        // Opt-in belongs to this explicit, authenticated consent, not OAuth discovery
        // or a normal Centro session. It never extends the configured connection.
        $remember = in_array($r->request->get('remember_agent'), [true, 1, '1'], true);
        $deadline = $remember ? $c->expires_at?->timestamp : now()->addDays(30)->timestamp;
        if (!$remember && $c->expires_at !== null) {
            $deadline = min($deadline, $c->expires_at->timestamp);
        }
        $code = $this->access->issue($c, 'code', 5, $client->id, null, ['challenge' => $p['code_challenge'], 'redirect_uri' => $p['redirect_uri'], 'scopes' => $authorized, 'resource' => route('monitoring.ai.mcp'), 'deadline' => $deadline, 'remember_agent' => $remember]);
        $this->access->log($c, 'oauth', 'authorize', 200);

        return $this->callback($r, $p, ['code' => $code]);
    }

    private function callback(Request $request, array $params, array $result)
    {
        if (isset($params['state'])) {
            $result['state'] = $params['state'];
        }

        $target = $params['redirect_uri'].(str_contains($params['redirect_uri'], '?') ? '&' : '?').http_build_query($result, '', '&', PHP_QUERY_RFC3986);
        // Chromium applies form-action to redirects too. End form submission on
        // this origin, then navigate to the exact previously validated callback.
        if ($request->header('Sec-Fetch-Mode') === 'navigate') {
            $nonce = bin2hex(random_bytes(16));

            return response()->view('ai-monitoring-return', compact('target', 'nonce'))
                ->withHeaders(AiMonitoringController::headers())
                ->header('Content-Security-Policy', "default-src 'none'; script-src 'nonce-$nonce'; form-action 'none'; frame-ancestors 'none'; base-uri 'none'");
        }

        return redirect()->away($target)->withHeaders(AiMonitoringController::headers());
    }

    private function refused(string $error, string $reason, ?object $grant = null)
    {
        $this->access->denied($grant, 'oauth', $reason, 400);

        return $this->error($error);
    }

    public function token(Request $r)
    {
        $this->secure($r);
        $client = $r->input('client_id');
        $type = $r->input('grant_type');
        if (! is_string($client) || ! DB::table('ai_monitoring_oauth_clients')->where('id', $client)->exists()) {
            return $this->refused('invalid_client', 'invalid_client');
        }
        if ($r->input('resource', route('monitoring.ai.mcp')) !== route('monitoring.ai.mcp')) {
            return $this->refused('invalid_target', 'invalid_target');
        }
        if (! in_array($type, ['authorization_code', 'refresh_token'], true)) {
            return $this->refused('unsupported_grant_type', 'unsupported_grant_type');
        }
        $kind = $type === 'authorization_code' ? 'code' : 'refresh';
        $secret = $r->input($kind === 'code' ? 'code' : 'refresh_token');
        if (! is_string($secret) || ! preg_match('/^[a-f0-9]{64}$/D', $secret)) {
            return $this->refused('invalid_grant', 'invalid_grant');
        }

        $digest = hash('sha256', $secret);
        $grant = DB::table('ai_monitoring_grants')->where('digest', $digest)->where('kind', $kind);
        // Observe on the primary BEFORE the locking read. Only a request which
        // saw this exact grant unused can have raced its rotation. No grace
        // period, client timestamps, token caching or second issuance.
        $overlapCandidate = $kind === 'refresh' && (clone $grant)->useWritePdo()
            ->where('client_id', $client)->whereNull('used_at')->exists();

        return DB::transaction(function () use ($r, $client, $kind, $grant, $overlapCandidate) {
            $g = $grant->lockForUpdate()->first();
            if (! $g || $g->client_id !== $client) {
                return $this->refused('invalid_grant', $kind.'_unmatched');
            }
            if ($g->used_at && $overlapCandidate) {
                return $this->refused('invalid_grant', 'refresh_overlap', $g);
            }
            if ($g->used_at) {
                if ($kind === 'refresh') {
                    DB::table('ai_monitoring_grants')->where('family', $g->family)->delete();
                }

                return $this->refused('invalid_grant', $kind.'_replay', $g);
            }
            if ($g->expires_at !== null && \Carbon\Carbon::parse($g->expires_at)->lte(now())) {
                return $this->refused('invalid_grant', $kind.'_expired', $g);
            }
            $c = $this->access->grantContext($g);
            if (! $c) {
                return $this->refused('invalid_grant', $kind.'_context', $g);
            }
            $context = json_decode($g->context, true);
            if (($context['resource'] ?? null) !== route('monitoring.ai.mcp')) {
                return $this->refused('invalid_target', $kind.'_target', $g);
            }
            if ($kind === 'code') {
                $verifier = $r->input('code_verifier');
                if (! is_string($verifier) || ! preg_match('/^[A-Za-z0-9._~-]{43,128}$/D', $verifier) || $r->input('redirect_uri') !== $context['redirect_uri'] ||
                    ! hash_equals($context['challenge'], rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='))) {
                    return $this->refused('invalid_grant', 'code_pkce', $g);
                }
            }
            $scopes = $context['scopes'];
            if ($r->filled('scope')) {
                $scope = $r->input('scope');
                if (! is_string($scope)) {
                    return $this->refused('invalid_scope', $kind.'_scope', $g);
                }
                $requested = array_values(array_unique(explode(' ', trim($scope))));
                if (array_diff($requested, $scopes) || ! in_array('monitoring:read', $requested, true)) {
                    return $this->refused('invalid_scope', $kind.'_scope', $g);
                }
                $scopes = $requested;
            }
            DB::table('ai_monitoring_grants')->where('digest', $g->digest)->update(['used_at' => now()]);
            if ($kind === 'refresh') {
                DB::table('ai_monitoring_grants')->where('family', $g->family)->where('kind', 'access')->delete();
            }
            // Fixed family limit from original owner consent (30 days by default;
            // connection expiry when explicitly remembered). Never extend or promote
            // an existing grant using parameters at the token endpoint.
            $remember = ($context['remember_agent'] ?? false) === true;
            $deadline = array_key_exists('deadline', $context) ? $context['deadline'] : now()->addDays(30)->timestamp;
            if ($deadline === null && !$remember) {
                return $this->refused('invalid_grant', 'refresh_deadline', $g);
            }
            if ($c->expires_at !== null) {
                $deadline = $deadline === null ? $c->expires_at->timestamp : min($deadline, $c->expires_at->timestamp);
            }
            $minutes = $deadline === null ? null : (int) floor(($deadline - now()->timestamp) / 60);
            if ($minutes !== null && $minutes < 1) {
                DB::table('ai_monitoring_grants')->where('family', $g->family)->delete();

                return $this->refused('invalid_grant', 'refresh_expired', $g);
            }
            $accessMinutes = min(10, $minutes ?? 10);
            $access = $this->access->issue($c, 'access', $accessMinutes, $client, $g->family, ['scopes' => $scopes, 'resource' => $context['resource']]);
            $refresh = $this->access->issue($c, 'refresh', $minutes, $client, $g->family, ['scopes' => $scopes, 'deadline' => $deadline, 'resource' => $context['resource'], 'remember_agent' => $remember]);
            $this->access->log($c, 'oauth', $kind === 'code' ? 'token' : 'refresh', 200);

            return $this->json(['access_token' => $access, 'token_type' => 'Bearer', 'expires_in' => $accessMinutes * 60, 'refresh_token' => $refresh, 'scope' => implode(' ', $scopes)]);
        });
    }

    public function revoke(Request $r)
    {
        $this->secure($r);
        $secret = $r->input('token');
        $client = $r->input('client_id');
        if (is_string($secret) && is_string($client) && preg_match('/^[a-f0-9]{64}$/D',$secret)) {
            $g = DB::table('ai_monitoring_grants')->where('digest',hash('sha256',$secret))->where('client_id',$client)->first();
            if ($g) {
                DB::table('ai_monitoring_grants')->where('family',$g->family)->delete();
            }
        }

        return $this->json([]);
    }
}
