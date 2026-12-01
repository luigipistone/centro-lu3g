<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class TestingSiteDeletions
{
    public function __construct(private TestingSiteDeletionRunner $runner, private TestingSiteAccess $access) {}

    public function process(): void
    {
        $lock = Cache::lock('testing-site-deletions', 3900);
        if (! $lock->get()) return;
        try {
            // Reconcile an interrupted worker without ever re-running a deletion.
            foreach (DB::table('testing_site_deletions')->where('status', 'running')->get() as $row) {
                try {
                    $result = $this->runner->result($row->id);
                    if (in_array($result['status'] ?? '', ['complete', 'failed', 'partial'], true)) $this->finish($row->id, $result);
                    elseif ($row->updated_at < now()->subMinutes(70)->toDateTimeString()) $this->finish($row->id, ['status' => 'partial', 'message' => 'Verifica manuale necessaria: operazione interrotta. Nessun nuovo tentativo automatico.']);
                } catch (\Throwable) {
                    // Keep the site locked until its outcome can be reconciled.
                }
            }
            $row = DB::table('testing_site_deletions')->where('status', 'pending')->orderBy('created_at')->first();
            if (! $row) return;
            $user = User::find($row->requested_by);
            if (! $user || ($user->account_status ?? 'active') !== 'active' || ! $this->access->allowed($user)) {
                $this->finish($row->id, ['status' => 'failed', 'message' => 'Autorizzazione revocata: nessuna eliminazione eseguita.']);
                return;
            }
            if (! $this->runner->ready()) {
                $this->finish($row->id, ['status' => 'failed', 'message' => 'Servizio server non disponibile: nessuna eliminazione avviata.']);
                return;
            }
            if (! DB::table('testing_site_deletions')->where('id', $row->id)->where('status', 'pending')->update(['status' => 'running', 'updated_at' => now()])) return;
            try {
                $this->finish($row->id, $this->runner->delete($row));
            } catch (\Throwable) {
                // Leave running so the next worker reads the root-owned outcome ledger.
                DB::table('testing_site_deletions')->where('id', $row->id)->update(['message' => 'Verifica dell’esito in corso. Non ripetere l’operazione.']);
            }
        } finally {
            $lock->release();
        }
    }

    private function finish(string $id, array $result): void
    {
        $status = in_array($result['status'] ?? '', ['complete', 'failed', 'partial'], true) ? $result['status'] : 'partial';
        $data = ['status' => $status, 'message' => mb_substr($result['message'] ?? 'Verifica manuale necessaria.', 0, 2000), 'backup_reference' => $result['backup_reference'] ?? null, 'finished_at' => now(), 'updated_at' => now()];
        // Partial failures keep the folder locked against new requests.
        if ($status !== 'partial') $data['active_folder'] = null;
        DB::table('testing_site_deletions')->where('id', $id)->update($data);
    }
}
