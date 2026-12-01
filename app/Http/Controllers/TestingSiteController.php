<?php

namespace App\Http\Controllers;

use App\Services\TestingSiteAccess;
use App\Services\TestingSiteInventory;
use App\Services\TestingSiteDeletionRunner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class TestingSiteController extends Controller
{
    public function index(Request $request, TestingSiteAccess $access, TestingSiteInventory $inventory, TestingSiteDeletionRunner $runner)
    {
        abort_unless($access->allowed($request->user()), 403);
        $rows = [];
        $error = null;
        try {
            $rows = $inventory->scan();
        } catch (\Throwable) {
            $error = 'Impossibile leggere la cartella testing sul server.';
        }
        foreach ($rows as &$row) {
            if ($row['status'] === 'verified' && isset($row['fingerprint']) && preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,79}$/D', $row['folder']) && strtolower($row['folder']) !== 'uploads') {
                $row['confirmation_token'] = Crypt::encryptString(json_encode(['id' => (string) Str::uuid(), 'user' => $request->user()->id, 'folder' => $row['folder'], 'database' => $row['database'], 'fingerprint' => $row['fingerprint'], 'expires' => now()->addMinutes(15)->timestamp]));
            }
            unset($row['fingerprint']);
        }
        unset($row);
        return Inertia::render('Centro/TestingSites', ['sites' => $rows, 'error' => $error, 'deletionReady' => $runner->ready(), 'operations' => $this->operations()]);
    }

    private function operations()
    {
        return DB::table('testing_site_deletions')->leftJoin('users', 'users.id', '=', 'testing_site_deletions.requested_by')
            ->orderByDesc('testing_site_deletions.created_at')
            ->get(['testing_site_deletions.id', 'folder', 'database_name', 'status', 'message', 'backup_reference', 'active_folder', 'testing_site_deletions.created_at', 'users.name as requested_by_name']);
    }

    public function status(Request $request, TestingSiteAccess $access)
    {
        abort_unless($access->allowed($request->user()), 403);
        return response()->json(['operations' => $this->operations()])->header('Cache-Control', 'no-store');
    }

    public function destroy(Request $request, TestingSiteAccess $access, TestingSiteInventory $inventory, TestingSiteDeletionRunner $runner)
    {
        abort_unless($access->allowed($request->user()), 403);
        $data = $request->validate(['confirmation_token' => ['required', 'string'], 'confirmation' => ['required', 'string'], 'backup_acknowledged' => ['accepted']]);
        try {
            $token = json_decode(Crypt::decryptString($data['confirmation_token']), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['confirmation' => 'Conferma non valida. Aggiorna l’elenco.']);
        }
        if (($token['user'] ?? null) !== $request->user()->id || ($token['expires'] ?? 0) < now()->timestamp || ($token['folder'] ?? null) !== $data['confirmation']) {
            throw ValidationException::withMessages(['confirmation' => 'Scrivi il nome esatto della cartella; se la conferma è scaduta, aggiorna l’elenco.']);
        }
        if (DB::table('testing_site_deletions')->where('id', $token['id'])->exists()) return back();
        if (! $runner->ready()) throw ValidationException::withMessages(['confirmation' => 'Servizio di eliminazione non ancora abilitato sul server.']);
        $site = collect($inventory->scan())->firstWhere('folder', $token['folder']);
        if (! $site || $site['status'] !== 'verified' || ($site['fingerprint'] ?? null) !== $token['fingerprint'] || $site['database'] !== $token['database']) {
            throw ValidationException::withMessages(['confirmation' => 'Il sito è cambiato o non supera le verifiche. Aggiorna l’elenco.']);
        }
        try {
            DB::table('testing_site_deletions')->insert(['id' => $token['id'], 'requested_by' => $request->user()->id, 'folder' => $token['folder'], 'database_name' => $token['database'], 'fingerprint' => $token['fingerprint'], 'active_folder' => $token['folder'], 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['confirmation' => 'Esiste già una richiesta per questa cartella. Controlla lo storico.']);
        }
        $request->attributes->set('audit_subject_id', $token['id']);
        $request->attributes->set('audit_state_after', ['folder' => $token['folder'], 'database' => $token['database'], 'status' => 'pending']);
        return back()->with('status', 'Eliminazione richiesta. Verifiche e backup partiranno entro un minuto.');
    }

    public function settings(Request $request)
    {
        abort_unless(DB::table('user_roles')->where('user_id', $request->user()->id)->value('role') === 'superadmin', 403);
        $data = $request->validate(['managers_enabled' => ['required', 'boolean']]);
        DB::table('testing_site_settings')->updateOrInsert(['id' => 1], ['managers_enabled' => $data['managers_enabled'], 'updated_at' => now()]);
        return back()->with('status', 'Accesso ai siti di test aggiornato.');
    }
}
