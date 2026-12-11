<?php

namespace App\Http\Controllers;

use App\Services\MonitoringAccess;
use App\Services\MonitoringBrowserRemember;
use App\Services\MonitoringDottaAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class MonitoringDottaController extends Controller
{
    public function __construct(private MonitoringDottaAccess $access) {}

    private function secure(Request $r): void
    {
        abort_unless($r->isSecure() || app()->environment('local', 'testing'), 403);
    }

    private function page(string $mode, array $data = [], int $status = 200)
    {
        $nonce = bin2hex(random_bytes(16));
        return response()->view('monitoring-dotta', ['mode' => $mode, 'nonce' => $nonce] + $data, $status)
            ->header('Content-Security-Policy', "default-src 'none'; script-src 'nonce-$nonce'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'")
            ->withHeaders($this->headers());
    }

    private function headers(): array
    {
        return ['Cache-Control' => 'private, no-store, max-age=0', 'Pragma' => 'no-cache', 'Referrer-Policy' => 'no-referrer', 'X-Content-Type-Options' => 'nosniff', 'X-Frame-Options' => 'DENY', 'X-Robots-Tag' => 'noindex, nofollow, noarchive'];
    }

    private function cookiePath(Request $r): string
    {
        return $r->getBaseUrl().'/monitoring/dotta';
    }

    private function renewBrowser(Request $r): void
    {
        if(!$r->cookie(MonitoringBrowserRemember::DOTTA_COOKIE))return;
        try{$this->access->context($r);}
        catch(HttpExceptionInterface $e){
            if($e->getStatusCode()===401 && ($id=config('monitoring.dotta.connection_id'))) app(MonitoringBrowserRemember::class)->restore($r,true,$id);
        }
    }

    public function index(Request $r)
    {
        $this->secure($r);
        $this->renewBrowser($r);
        try { [$c, $user] = $this->access->context($r); }
        catch (HttpExceptionInterface $e) {
            if ($e->getStatusCode() !== 401) throw $e;
            return $this->page('login');
        }
        return $this->page('dashboard', ['modules' => MonitoringAccess::allowedModules($c, $user)]);
    }

    public function login(Request $r)
    {
        $this->secure($r);
        $key = 'monitoring:dotta:login:'.hash('sha256', (string) $r->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) return $this->page('login', ['message' => 'Troppi tentativi. Riprova tra qualche minuto.'], 429);
        RateLimiter::hit($key, 300);
        $password = $r->input('password');
        $id = is_string($password) && strlen($password) <= 72 ? $this->access->login($r, $password) : null;
        if (!$id) return $this->page('login', ['message' => 'Accesso non valido o non configurato.'], 401);
        RateLimiter::clear($key);
        $identity=$this->access->rememberIdentity();
        if($identity){
            app(MonitoringBrowserRemember::class)->forget($r,true,$identity[0]->id);
            if(in_array($r->request->get('remember_agent'),[true,1,'1'],true)){
                if(!hash_equals($identity[1],(string)$r->attributes->get('dotta_login_fingerprint')))return $this->page('login',['message'=>'Accesso non valido.'],401);
                \Illuminate\Support\Facades\Cache::forget('monitoring:dotta:'.hash('sha256',$id));
                app(MonitoringBrowserRemember::class)->start($r,true,$identity[0],$identity[1]);
                return redirect()->route('monitoring.dotta.index')->withHeaders($this->headers());
            }
        }
        return redirect()->route('monitoring.dotta.index')->withHeaders($this->headers())->cookie(MonitoringDottaAccess::COOKIE, $id, MonitoringDottaAccess::ABSOLUTE, $this->cookiePath($r), null, true, true, false, 'strict');
    }

    public function logout(Request $r)
    {
        $this->secure($r);
        $this->access->logout($r);
        if($id=config('monitoring.dotta.connection_id'))app(MonitoringBrowserRemember::class)->forget($r,true,$id);
        return redirect()->route('monitoring.dotta.index')->withHeaders($this->headers())->withCookie(cookie()->forget(MonitoringDottaAccess::COOKIE, $this->cookiePath($r)));
    }

    public function data(Request $r, MonitoringController $monitoring, string $endpoint, ?string $type = null, ?string $id = null)
    {
        $this->secure($r);
        $this->renewBrowser($r);
        try {
            $response = match ($endpoint) {
                'snapshot' => $monitoring->snapshot($r),
                'events' => $monitoring->events($r),
                'health' => $monitoring->health($r),
                'items' => $monitoring->item($r, $type, $id),
                default => abort(404),
            };
            if($r->cookie(MonitoringBrowserRemember::DOTTA_COOKIE))$this->access->context($r);
            return $response->withHeaders($this->headers());
        } catch (\Illuminate\Validation\ValidationException) {
            return response()->json(['error' => 'Parametri non validi.'], 422, $this->headers());
        } catch (HttpExceptionInterface $e) {
            $status = $e->getStatusCode();
            return response()->json(['error' => match ($status) {401 => 'Sessione scaduta o revocata. Accedi di nuovo.', 403 => 'Ambito non autorizzato.', 404 => 'Risorsa non disponibile.', 410 => 'Cursore scaduto o non valido. Riparti dalla prima pagina.', 503 => 'Registro eventi non inizializzato.', default => 'Richiesta non disponibile.'}], $status, $this->headers());
        } catch (\Throwable) {
            return response()->json(['error' => 'Servizio temporaneamente non disponibile.'], 500, $this->headers());
        }
    }

    private function owner(Request $r)
    {
        $this->secure($r);
        $c = $this->access->connection();
        abort_unless($c && $r->user()?->id === $c->created_by, 403);
        return $c;
    }

    public function setup(Request $r)
    {
        $this->owner($r);
        return $this->page('setup', ['configured' => (bool) $this->access->credential()]);
    }

    public function configure(Request $r)
    {
        $c = $this->owner($r);
        $current = $r->input('current_password');
        if (!is_string($current) || !Hash::check($current, $r->user()->password)) return $this->page('setup', ['configured' => (bool) $this->access->credential(), 'message' => 'Password Centro non valida.'], 403);
        if ($r->input('action') === 'revoke') {
            $this->access->revoke();
            return $this->page('setup', ['configured' => false, 'message' => 'Accesso Dotta revocato.']);
        }
        $password = $r->input('password');
        if (!is_string($password) || strlen($password) < 20 || strlen($password) > 72 || $password !== $r->input('password_confirmation') || Hash::check($password, $r->user()->password)) {
            return $this->page('setup', ['configured' => (bool) $this->access->credential(), 'message' => 'Scegli una password distinta da Centro, di 20–72 byte, e confermala.'], 422);
        }
        $this->access->configure($c, $password);
        return $this->page('setup', ['configured' => true, 'message' => 'Password Dotta impostata. Le sessioni precedenti sono invalidate.']);
    }
}
