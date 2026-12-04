<?php
namespace App\Http\Controllers;

use App\Services\SmtpServerInventory;
use App\Services\SmtpTestSender;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class SmtpTestController extends Controller
{
    private function operation(Request $request, string $id): object
    {
        abort_unless(DB::table('user_roles')->where('user_id', $request->user()->id)->where('role', 'superadmin')->exists(), 403);
        $op = DB::table('smtp_provision_operations')->where('id', $id)->where('user_id', (string) $request->user()->id)->first();
        abort_unless($op, 404);
        return $op;
    }

    private function json(array $data, int $status = 200)
    {
        $format = function ($attempt) {
            foreach (['created_at', 'updated_at'] as $key) {
                if (!empty($attempt->$key)) $attempt->$key = \Illuminate\Support\Carbon::parse($attempt->$key)->toIso8601String();
            }
            return $attempt;
        };
        if (isset($data['attempt'])) $data['attempt'] = $format($data['attempt']);
        if (isset($data['attempts'])) $data['attempts'] = $data['attempts']->map($format);
        return response()->json($data, $status)->header('Cache-Control', 'no-store');
    }

    public function index(Request $request, string $id)
    {
        $this->operation($request, $id);
        return $this->json(['attempts' => DB::table('smtp_test_attempts')->where('operation_id', $id)->where('user_id', (string) $request->user()->id)->latest('created_at')->limit(10)->get(['id', 'recipient', 'status', 'message_id', 'smtp_code', 'created_at'])]);
    }

    public function send(Request $request, string $id, SmtpServerInventory $inventory, SmtpTestSender $sender)
    {
        $op = $this->operation($request, $id);
        $validator = Validator::make($request->all(), ['recipient' => ['required', 'string', 'email:rfc', 'max:254'], 'attemptId' => ['required', 'uuid'], 'confirmed' => ['required', 'accepted']]);
        if ($validator->fails() || $request->input('confirmed') !== true) return $this->json(['message' => 'Indicare un destinatario valido e confermare l\'invio.'], 422);
        $data = $validator->validated();
        $existing = DB::table('smtp_test_attempts')->where('id', $data['attemptId'])->first();
        if ($existing) {
            abort_unless($existing->operation_id === $id && $existing->user_id === (string) $request->user()->id && $existing->recipient === $data['recipient'], 409);
            return $this->json(['attempt' => $existing]);
        }
        $created = json_decode($op->result ?? '{}', true)['created'] ?? [];
        if ($op->status !== 'complete' || !in_array('mailbox', $created, true)) return $this->json(['message' => 'Nessuna credenziale disponibile per una casella creata da questa operazione.'], 409);
        $current = $inventory->inspect($op->domain, $op->local_part);
        $db = $current['database'] ?? [];
        if (($db['state'] ?? '') !== 'checked' || empty($db['domainExists']) || empty($db['domainActive']) || empty($db['mailboxExists']) || empty($db['mailboxActive']) || ($current['dkim']['state'] ?? '') !== 'present') {
            return $this->json(['message' => 'Casella, dominio o DKIM assenti, non attivi o non verificabili. Nessuna email inviata.'], 409);
        }
        // Reserve before SMTP. Duplicate submissions cannot send twice, even after a timeout.
        $inserted = DB::table('smtp_test_attempts')->insertOrIgnore(['id' => $data['attemptId'], 'operation_id' => $id, 'user_id' => (string) $request->user()->id,
            'recipient' => $data['recipient'], 'status' => 'sending', 'created_at' => now(), 'updated_at' => now()]);
        if (!$inserted) {
            $existing = DB::table('smtp_test_attempts')->where('id', $data['attemptId'])->first();
            abort_unless($existing && $existing->operation_id === $id && $existing->user_id === (string) $request->user()->id && $existing->recipient === $data['recipient'], 409);
            return $this->json(['attempt' => $existing]);
        }
        try {
            $messageId = $sender->send($op->local_part.'@'.$op->domain, Crypt::decryptString($op->password_encrypted), $data['recipient']);
            $update = ['status' => 'accepted', 'message_id' => substr($messageId, 0, 255)];
        } catch (\Throwable $e) {
            $code = (int) $e->getCode();
            $update = ['status' => 'unknown', 'smtp_code' => $code >= 400 && $code <= 599 ? $code : null];
        }
        DB::table('smtp_test_attempts')->where('id', $data['attemptId'])->update($update + ['updated_at' => now()]);
        return $this->json(['attempt' => DB::table('smtp_test_attempts')->where('id', $data['attemptId'])->first()]);
    }
}
