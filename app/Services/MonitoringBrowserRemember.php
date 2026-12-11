<?php

namespace App\Services;

use App\Models\ApiConnection;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** Browser-only grants; no ordinary Centro session, OAuth token or schema change. */
class MonitoringBrowserRemember
{
    public const SHORT_MINUTES = 10;
    public const AI_COOKIE = 'centro_ai_monitoring_remember';
    public const DOTTA_COOKIE = 'centro_dotta_remember';

    private function kinds(bool $dotta): array
    {
        return $dotta ? ['dotta_remember', 'dotta_browser'] : ['browser_remember', 'browser'];
    }

    private function cookies(bool $dotta): array
    {
        return $dotta ? [self::DOTTA_COOKIE, MonitoringDottaAccess::COOKIE] : [self::AI_COOKIE, AiMonitoringAccess::COOKIE];
    }

    private function path(Request $r, bool $dotta, string $connection): string
    {
        return $r->getBaseUrl().($dotta ? '/monitoring/dotta' : '/monitoring/ai/agents/'.$connection);
    }

    private function digest(mixed $secret): ?string
    {
        return is_string($secret) && preg_match('/^[a-f0-9]{64}$/D', $secret) ? hash('sha256', $secret) : null;
    }

    private function insert(string $kind, ApiConnection $c, string $fingerprint, string $family, ?Carbon $expires, array $context = []): string
    {
        $secret = bin2hex(random_bytes(32));
        DB::table('ai_monitoring_grants')->insert(['digest'=>hash('sha256',$secret),'connection_id'=>$c->id,'client_id'=>null,
            'family'=>$family,'kind'=>$kind,'fingerprint'=>$fingerprint,'context'=>json_encode($context, JSON_THROW_ON_ERROR),'expires_at'=>$expires]);
        return $secret;
    }

    private function pair(ApiConnection $c, string $fingerprint, bool $dotta, string $family): array
    {
        [$rememberKind,$shortKind] = $this->kinds($dotta);
        $expires = $c->expires_at;
        $shortExpires = now()->addMinutes(self::SHORT_MINUTES);
        $remember = $this->insert($rememberKind,$c,$fingerprint,$family,$expires);
        $short = $this->insert($shortKind,$c,$fingerprint,$family,$expires === null ? $shortExpires : min($shortExpires, $expires),['last_seen'=>now()->timestamp]);
        return [$remember,$short];
    }

    private function sendCookies(Request $r, bool $dotta, ApiConnection $c, array $pair): void
    {
        [$rememberName,$shortName]=$this->cookies($dotta);
        $path=$this->path($r,$dotta,$c->id);
        // Browsers cap persistent cookies. Renew this lifetime on each rotation.
        $minutes = $c->expires_at === null
            ? 365 * 24 * 60
            : max(1, (int) floor(($c->expires_at->timestamp - now()->timestamp) / 60));
        Cookie::queue(cookie($rememberName,$pair[0],$minutes,$path,null,true,true,false,'strict'));
        Cookie::queue(cookie($shortName,$pair[1],min(self::SHORT_MINUTES,$minutes),$path,null,true,true,false,'strict'));
        // The current request uses the freshly rotated short credential, not the refresh secret.
        $r->cookies->set($shortName,$pair[1]);
        $r->cookies->set($rememberName,$pair[0]);
    }

    public function start(Request $r, bool $dotta, ApiConnection $c, string $fingerprint): void
    {
        $pair=DB::transaction(fn()=> $this->pair($c,$fingerprint,$dotta,(string)Str::uuid()));
        $this->sendCookies($r,$dotta,$c,$pair);
    }

    public function restore(Request $r, bool $dotta, string $connection): bool
    {
        if (!$r->isSecure() && !app()->environment('local','testing')) return false;
        [$rememberName]=$this->cookies($dotta);
        [$rememberKind,$shortKind]=$this->kinds($dotta);
        $digest=$this->digest($r->cookie($rememberName));
        if (!$digest) return false;
        $result=DB::transaction(function()use($dotta,$connection,$digest,$rememberKind,$shortKind){
            $g=DB::table('ai_monitoring_grants')->where('digest',$digest)->where('kind',$rememberKind)->where('connection_id',$connection)->lockForUpdate()->first();
            if (!$g) return null;
            $identity=$dotta ? app(MonitoringDottaAccess::class)->rememberIdentity() : $this->aiIdentity($connection);
            if ($g->used_at || ($g->expires_at !== null && Carbon::parse($g->expires_at)->lte(now())) || !$identity || $identity[0]->id!==$connection || !hash_equals($g->fingerprint,$identity[1])) {
                DB::table('ai_monitoring_grants')->where('family',$g->family)->where('connection_id',$connection)->whereIn('kind',[$rememberKind,$shortKind])->delete();
                return null;
            }
            // Lock and consume once. A replay revokes the whole browser family.
            DB::table('ai_monitoring_grants')->where('digest',$digest)->update(['used_at'=>now()]);
            DB::table('ai_monitoring_grants')->where('family',$g->family)->where('connection_id',$connection)->where('kind',$shortKind)->delete();
            return [$identity[0],$this->pair($identity[0],$identity[1],$dotta,$g->family)];
        });
        if (!$result) {
            Cookie::queue(cookie()->forget($rememberName,$this->path($r,$dotta,$connection)));
            return false;
        }
        $this->sendCookies($r,$dotta,$result[0],$result[1]);
        return true;
    }

    private function aiIdentity(string $id): ?array
    {
        $access=app(AiMonitoringAccess::class);
        $row=$access->connection($id);
        $c=$row?$access->effective($row):null;
        return $c?[$c,$access->fingerprint($c)]:null;
    }

    public function forget(Request $r, bool $dotta, string $connection): void
    {
        [$rememberName,$shortName]=$this->cookies($dotta);
        [$rememberKind,$shortKind]=$this->kinds($dotta);
        foreach([[$rememberName,$rememberKind],[$shortName,$shortKind]] as [$name,$kind]) {
            $digest=$this->digest($r->cookie($name));
            if(!$digest)continue;
            DB::transaction(function()use($digest,$kind,$connection,$rememberKind,$shortKind){
                $g=DB::table('ai_monitoring_grants')->where('digest',$digest)->where('kind',$kind)->where('connection_id',$connection)->lockForUpdate()->first();
                if($g)DB::table('ai_monitoring_grants')->where('family',$g->family)->where('connection_id',$connection)->whereIn('kind',[$rememberKind,$shortKind])->delete();
            });
        }
        Cookie::queue(cookie()->forget($rememberName,$this->path($r,$dotta,$connection)));
    }

    public function dottaShort(Request $r): ?array
    {
        $digest=$this->digest($r->cookie(MonitoringDottaAccess::COOKIE));
        if(!$digest)return null;
        $g=DB::table('ai_monitoring_grants')->where('digest',$digest)->where('kind','dotta_browser')->first();
        if(!$g)return null;
        $identity=app(MonitoringDottaAccess::class)->rememberIdentity();
        if(!$identity||$identity[0]->id!==$g->connection_id||!hash_equals($g->fingerprint,$identity[1])||$g->used_at||$g->expires_at === null||Carbon::parse($g->expires_at)->lte(now()))abort(401);
        return [$identity[0],$identity[2]];
    }

    public function revokeDotta(string $connection): void
    {
        DB::table('ai_monitoring_grants')->where('connection_id',$connection)->whereIn('kind',$this->kinds(true))->delete();
    }
}
