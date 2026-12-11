<?php

namespace App\Services;

use App\Models\ApiConnection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class MonitoringDottaAccess
{
    public const COOKIE = 'centro_dotta_session';
    public const IDLE = 30;
    public const ABSOLUTE = 480;

    protected function path(): string
    {
        return storage_path('app/monitoring-dotta/credential.json');
    }

    public function connection(): ?ApiConnection
    {
        $id = config('monitoring.dotta.connection_id');
        $c = $id ? ApiConnection::find($id) : null;
        return $c && $c->kind === 'general' && in_array('monitoring:read', $c->scopes, true)
            && !array_diff($c->scopes, MonitoringAccess::SCOPES)
            && app(CommonApiAccess::class)->ownerEnabled($c) ? $c : null;
    }

    public function credential(): ?array
    {
        // Not under the public or the signed-download filesystem disk.
        if (!is_file($this->path())) return null;
        $value = json_decode(file_get_contents($this->path()), true);
        return is_array($value) && isset($value['hash'], $value['version'], $value['connection_id']) ? $value : null;
    }

    public function configure(ApiConnection $c, string $password): void
    {
        $dir = dirname($this->path());
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) throw new \RuntimeException('Portal storage unavailable.');
        $temp = tempnam($dir, '.credential-');
        if ($temp === false) throw new \RuntimeException('Portal storage unavailable.');
        try {
            chmod($temp, 0600);
            $value = json_encode(['connection_id' => $c->id, 'hash' => Hash::make($password), 'version' => bin2hex(random_bytes(32))], JSON_THROW_ON_ERROR);
            if (file_put_contents($temp, $value, LOCK_EX) === false || !rename($temp, $this->path())) throw new \RuntimeException('Portal storage unavailable.');
            app(MonitoringBrowserRemember::class)->revokeDotta($c->id);
        } finally {
            if (is_file($temp)) unlink($temp);
        }
    }

    public function revoke(): void
    {
        $credential=$this->credential();
        if (is_file($this->path()) && !unlink($this->path())) throw new \RuntimeException('Portal storage unavailable.');
        if($credential)app(MonitoringBrowserRemember::class)->revokeDotta($credential['connection_id']);
    }

    private function referenceUser(): ?string
    {
        $user = DB::table('users')->where('email', MonitoringAccess::EMAIL)->where('account_status', 'active')->value('id');
        return $user && MonitoringAccess::role($user) ? $user : null;
    }

    public function rememberIdentity(): ?array
    {
        $c=$this->connection();$credential=$this->credential();$user=$this->referenceUser();
        if(!$c||!$user||!$credential||$credential['connection_id']!==$c->id)return null;
        return [$c,$this->rememberFingerprint($c,$credential,$user),$user];
    }

    private function rememberFingerprint(ApiConnection $c,array $credential,string $user): string
    {
        $access=app(AiMonitoringAccess::class);
        return hash('sha256',json_encode([MonitoringCapture::fingerprint($c,$user),$credential['version'],$access->permissionFingerprint($user),$access->permissionFingerprint($c->created_by)]));
    }

    public function login(Request $r, string $password): ?string
    {
        $c = $this->connection();
        $credential = $this->credential();
        $user = $this->referenceUser();
        if (!$c || !$user || !$credential || $credential['connection_id'] !== $c->id || !Hash::check($password, $credential['hash'])) return null;
        if(in_array($r->request->get('remember_agent'),[true,1,'1'],true))$r->attributes->set('dotta_login_fingerprint',$this->rememberFingerprint($c,$credential,$user));
        $this->logout($r);
        $id = bin2hex(random_bytes(32));
        Cache::put('monitoring:dotta:'.hash('sha256', $id), [
            'connection_id' => $c->id, 'version' => $credential['version'],
            'fingerprint' => MonitoringCapture::fingerprint($c, $user),
            'expires' => now()->addMinutes(self::ABSOLUTE)->timestamp,
        ], now()->addMinutes(self::IDLE));
        return $id;
    }

    public function context(Request $r): array
    {
        abort_unless($r->isSecure() || app()->environment('local', 'testing'), 403);
        $remembered=app(MonitoringBrowserRemember::class)->dottaShort($r);
        if($remembered)return $remembered;
        $id = $r->cookie(self::COOKIE);
        abort_unless(is_string($id) && preg_match('/^[a-f0-9]{64}$/D', $id), 401);
        $key = 'monitoring:dotta:'.hash('sha256', $id);
        $session = Cache::get($key);
        $c = $this->connection();
        $credential = $this->credential();
        $user = $this->referenceUser();
        if (!$session || !$c || !$credential || !$user || $session['expires'] <= now()->timestamp
            || $session['connection_id'] !== $c->id || $credential['connection_id'] !== $c->id
            || $session['version'] !== $credential['version']
            || $session['fingerprint'] !== MonitoringCapture::fingerprint($c, $user)) {
            Cache::forget($key);
            abort(401);
        }
        Cache::put($key, $session, min(self::IDLE * 60, $session['expires'] - now()->timestamp));
        return [$c, $user];
    }

    public function logout(Request $r): void
    {
        $id = $r->cookie(self::COOKIE);
        if (is_string($id) && preg_match('/^[a-f0-9]{64}$/D', $id)) Cache::forget('monitoring:dotta:'.hash('sha256', $id));
    }
}
