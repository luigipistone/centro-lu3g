<?php

namespace App\Http\Controllers;

use App\Services\SmtpProvisioner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class SmtpProvisionController extends Controller
{
    private function authorizeUser(Request $request): void
    {
        abort_unless(DB::table('user_roles')->where('user_id', $request->user()->id)->where('role', 'superadmin')->exists(), 403);
    }

    private function json(array $data, int $status = 200)
    {
        return response()->json($data, $status)->header('Cache-Control', 'no-store');
    }

    public function plan(Request $request, SmtpProvisioner $server)
    {
        $this->authorizeUser($request);
        $normalize = fn ($value) => is_string($value) ? strtolower(trim($value)) : $value;
        $input = ['domain' => $normalize($request->input('domain')), 'localPart' => $normalize($request->input('localPart', 'smtp'))];
        $validator = Validator::make($input, [
            'domain' => ['required', 'string', 'max:253', 'regex:/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/D'],
            'localPart' => ['required', 'string', 'regex:/^[a-z0-9][a-z0-9._+-]{0,63}$/D'],
        ]);
        if ($validator->fails()) return $this->json(['message' => 'Dominio o casella non validi.'], 422);
        try {
            $plan = $server->call(['action' => 'plan'] + $input);
            if (($plan['status'] ?? '') !== 'ready' || !preg_match('/^[a-f0-9]{64}$/D', $plan['fingerprint'] ?? '') || !is_array($plan['actions'] ?? null) || array_diff($plan['actions'], ['domain', 'mailbox', 'dkim'])) throw new \RuntimeException('Piano non valido.');
            $payload = $input + ['id' => (string) Str::uuid(), 'user' => (string) $request->user()->id, 'expires' => time() + 300, 'fingerprint' => $plan['fingerprint'], 'actions' => $plan['actions']];
            return $this->json($input + ['actions' => $plan['actions'], 'expiresAt' => date(DATE_ATOM, $payload['expires']), 'token' => Crypt::encryptString(json_encode($payload))]);
        } catch (\Throwable $e) {
            return $this->json(['message' => $e->getMessage()], 409);
        }
    }

    public function create(Request $request, SmtpProvisioner $server)
    {
        $this->authorizeUser($request);
        try { $plan = json_decode(Crypt::decryptString((string) $request->input('token')), true); }
        catch (\Throwable) { return $this->json(['message' => 'Conferma non valida. Ripetere la verifica.'], 422); }
        if (($plan['user'] ?? '') !== (string) $request->user()->id) return $this->json(['message' => 'Conferma non valida per questo account.'], 422);
        if (($plan['expires'] ?? 0) < time()) return $this->json(['code' => 'plan_expired', 'message' => 'Piano scaduto dopo 5 minuti. Aggiorna il piano e conferma di nuovo. Nessuna creazione avviata.'], 422);
        if ($request->input('confirmation') !== $plan['domain'] || $request->input('acknowledged') !== true || empty($plan['actions'])) {
            return $this->json(['message' => 'Scrivi il dominio esatto e spunta la conferma delle operazioni.'], 422);
        }
        // The unique operation ID is reserved before SSH. A retry never launches provisioning twice.
        $inserted = DB::table('smtp_provision_operations')->insertOrIgnore([
            'id' => $plan['id'], 'user_id' => $plan['user'], 'domain' => $plan['domain'], 'local_part' => $plan['localPart'],
            'password_encrypted' => Crypt::encryptString(Str::random(24)), 'status' => 'running', 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($inserted) {
            $operation = DB::table('smtp_provision_operations')->where('id', $plan['id'])->first();
            try {
                $result = $server->call(['action' => 'create', 'id' => $plan['id'], 'domain' => $plan['domain'], 'localPart' => $plan['localPart'], 'fingerprint' => $plan['fingerprint'], 'password' => Crypt::decryptString($operation->password_encrypted)]);
                $this->storeResult($plan['id'], $result);
            } catch (\Throwable) {
                DB::table('smtp_provision_operations')->where('id', $plan['id'])->update(['status' => 'unknown', 'updated_at' => now()]);
            }
        }
        return $this->json($this->present($request, $plan['id']));
    }

    private function storeResult(string $id, array $result): void
    {
        if (($result['id'] ?? '') !== $id || !in_array($result['status'] ?? '', ['running', 'complete', 'needs_review'], true)) throw new \RuntimeException('invalid response');
        $safe = array_intersect_key($result, array_flip(['id', 'status', 'created', 'phase', 'dkimRecord']));
        DB::table('smtp_provision_operations')->where('id', $id)->update(['status' => $safe['status'], 'result' => json_encode($safe), 'updated_at' => now()]);
    }

    private function present(Request $request, string $id): array
    {
        $operation = DB::table('smtp_provision_operations')->where('id', $id)->where('user_id', (string) $request->user()->id)->first();
        abort_unless($operation, 404);
        return ['id' => $id, 'domain' => $operation->domain, 'localPart' => $operation->local_part, 'mailbox' => $operation->local_part.'@'.$operation->domain, 'status' => $operation->status, 'result' => json_decode($operation->result ?? '{}', true)];
    }

    public function status(Request $request, string $id, SmtpProvisioner $server)
    {
        $this->authorizeUser($request);
        $current = $this->present($request, $id);
        if ($current['status'] !== 'complete') {
            try { $this->storeResult($id, $server->call(['action' => 'result', 'id' => $id])); } catch (\Throwable) {}
        }
        return $this->json($this->present($request, $id));
    }

    public function password(Request $request, string $id)
    {
        $this->authorizeUser($request);
        $current = $this->present($request, $id);
        abort_unless(in_array('mailbox', $current['result']['created'] ?? [], true), 409);
        $operation = DB::table('smtp_provision_operations')->where('id', $id)->first();
        return $this->json(['password' => Crypt::decryptString($operation->password_encrypted)]);
    }

    public function history(Request $request)
    {
        $this->authorizeUser($request);
        $page = max(1, (int) $request->query('page', 1));
        $items = DB::table('smtp_provision_operations')->where('user_id', (string) $request->user()->id)->orderByDesc('created_at')->orderByDesc('id')->simplePaginate(20, ['id', 'domain', 'local_part', 'status', 'created_at'], 'page', $page);
        $operations = array_map(function ($item) { $item->created_at = \Illuminate\Support\Carbon::parse($item->created_at)->toIso8601String(); return $item; }, $items->items());
        return $this->json(['operations' => $operations, 'page' => $items->currentPage(), 'hasMore' => $items->hasMorePages()]);
    }
}
