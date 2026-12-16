<?php

namespace App\Http\Controllers;

use App\Services\FigmaService;
use App\Services\FigmaDesignSystemService;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class FigmaIntegrationController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $this->ensureSuperadmin($request);

        $payload = $request->validate([
            'team_id' => ['required', 'string', 'max:255'],
            'token' => ['nullable', 'string', 'max:4000'],
        ]);
        $existing = DB::table('figma_settings')->first();

        if (! $existing && blank($payload['token'])) {
            throw ValidationException::withMessages(['token' => 'Inserisci il token personale Figma.']);
        }

        $values = [
            'team_id' => trim($payload['team_id']),
            'updated_at' => now(),
            'created_at' => $existing->created_at ?? now(),
        ];
        if (filled($payload['token'])) {
            $values['encrypted_token'] = Crypt::encryptString(trim($payload['token']));
            $values['token_expires_at'] = now('Europe/Rome')->addDays(90)->toDateString();
        }

        DB::table('figma_settings')->updateOrInsert(
            ['id' => $existing->id ?? (string) str()->uuid()],
            $values,
        );

        return back()->with('status', 'Connessione Figma salvata.');
    }

    public function test(Request $request, FigmaService $figma): RedirectResponse
    {
        $this->ensureSuperadmin($request);

        $input = validator($request->only('team_id', 'token'), [
            'team_id' => ['sometimes', 'required', 'string', 'regex:/^[0-9]+$/D', 'max:255'],
            'token' => ['nullable', 'string', 'max:4000', 'regex:/^\S+$/uD'],
        ]);
        if ($input->fails()) {
            return back()->withErrors(['figma_test' => $input->errors()->has('team_id')
                ? 'Inserisci solo il Team ID numerico di Figma.'
                : 'Inserisci il token personale senza spazi o prefissi.']);
        }

        try {
            $count = count($figma->projects($request->input('team_id'), $request->input('token')));
        } catch (Throwable $exception) {
            $source = $request->filled('token') ? 'Test del token appena inserito.' : 'Test del token salvato.';

            return back()->withErrors(['figma_test' => $source.' '.$this->friendlyError($exception)]);
        }

        $note = $request->filled('token') ? ' Premi Salva Figma per usare il nuovo token.' : '';

        return back()->with('status', "Connessione Figma riuscita. Progetti trovati: {$count}.".$note);
    }

    public function projects(Request $request, FigmaService $figma): JsonResponse
    {
        $this->ensureAdmin($request);

        try {
            return response()->json(['projects' => $figma->projects()]);
        } catch (Throwable $exception) {
            return response()->json(['message' => $this->friendlyError($exception)], 422);
        }
    }

    public function files(Request $request, string $projectId, FigmaService $figma): JsonResponse
    {
        $this->ensureAdmin($request);

        try {
            return response()->json(['files' => $figma->files($projectId)]);
        } catch (Throwable $exception) {
            return response()->json(['message' => $this->friendlyError($exception)], 422);
        }
    }

    public function designSystem(Request $request, string $projectId, FigmaDesignSystemService $designSystem): JsonResponse
    {
        $this->ensureAdmin($request);
        $this->project($projectId);

        return response()->json(['design_system' => $designSystem->current($projectId)]);
    }

    public function analyzeDesignSystem(Request $request, string $projectId, FigmaDesignSystemService $designSystem): JsonResponse
    {
        $this->ensureAdmin($request);
        $project = $this->project($projectId);

        if (blank($project->figma_file_key)) {
            return response()->json(['message' => 'Collega prima un file Figma al progetto.'], 422);
        }

        try {
            return response()->json([
                'design_system' => $designSystem->analyze($project, $request->user()->id),
            ]);
        } catch (Throwable $exception) {
            return response()->json(['message' => $this->friendlyError($exception)], 422);
        }
    }

    public function applyDesignSystem(Request $request, string $projectId, FigmaDesignSystemService $designSystem): JsonResponse
    {
        $this->ensureAdmin($request);
        $project = $this->project($projectId);
        $payload = $request->validate([
            'colors' => ['required', 'array'],
            'colors.primary' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'colors.secondary' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'colors.text' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'colors.accent' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'typography' => ['required', 'array'],
            'typography.primary.family' => ['required', 'string', 'max:120'],
            'typography.primary.weight' => ['required', 'integer', 'between:100,900'],
            'typography.secondary.family' => ['required', 'string', 'max:120'],
            'typography.secondary.weight' => ['required', 'integer', 'between:100,900'],
            'typography.text.family' => ['required', 'string', 'max:120'],
            'typography.text.weight' => ['required', 'integer', 'between:100,900'],
            'typography.accent.family' => ['required', 'string', 'max:120'],
            'typography.accent.weight' => ['required', 'integer', 'between:100,900'],
        ]);
        $provisioning = DB::table('wordpress_provisionings')
            ->where('project_id', $projectId)
            ->where('status', 'completed')
            ->first();

        if (! $provisioning) {
            return response()->json(['message' => 'Completa prima la preparazione WordPress del progetto.'], 422);
        }
        if (! $designSystem->current($projectId)) {
            return response()->json(['message' => 'Analizza prima il design system Figma.'], 422);
        }

        try {
            $applied = $designSystem->apply(
                $project,
                $provisioning,
                $payload['colors'],
                $payload['typography'],
                $request->user()->id,
            );
            $message = $applied['application_message']
                ?? 'Design system applicato a Elementor.';
            unset($applied['application_message']);

            return response()->json([
                'design_system' => $applied,
                'message' => $message.' Ricarica l’editor Elementor se era già aperto.',
            ]);
        } catch (Throwable $exception) {
            return response()->json(['message' => $this->friendlyError($exception)], 422);
        }
    }

    private function ensureSuperadmin(Request $request): void
    {
        abort_unless($this->role($request) === 'superadmin', 403);
    }

    private function ensureAdmin(Request $request): void
    {
        abort_unless(in_array($this->role($request), ['admin', 'superadmin'], true), 403);
    }

    private function role(Request $request): ?string
    {
        return DB::table('user_roles')->where('user_id', $request->user()->id)->value('role');
    }

    private function project(string $projectId): object
    {
        $project = DB::table('projects')->where('id', $projectId)->first([
            'id',
            'figma_file_key',
            'figma_file_name',
        ]);
        abort_if(! $project, 404);

        return $project;
    }

    private function scopeError(RequestException $exception): string
    {
        $message = $exception->response->json('message') ?? $exception->response->json('err');
        $message = is_string($message) ? strtolower($message) : '';
        $generic = 'Figma ha rifiutato i permessi del token senza indicare quale autorizzazione manca.';

        // Figma lists granted scopes before the endpoint requirements.
        if (! preg_match('/invalid scope\b(.*?)this endpoint requires\b(.*)/s', $message, $parts)) {
            return preg_match('/\brequired\s+projects:read\b/', $message)
                ? 'Figma indica projects:read come requisito per leggere i progetti del team.'
                : $generic;
        }

        if (! str_contains($parts[2], 'projects:read') || ! preg_match('/\b[a-z_]+:read\b/', $parts[1])) {
            return $generic;
        }

        if (preg_match('/\b(?:projects:read|files:read|file_read)\b/', $parts[1])) {
            return 'Figma elenca un permesso di lettura compatibile ma ha rifiutato la richiesta. Non è confermato che manchi projects:read.';
        }

        return 'Figma non elenca projects:read tra i permessi ricevuti. Verifica di aver copiato il token generato dopo aver selezionato Projects → Read.';
    }

    private function friendlyError(Throwable $exception): string
    {
        $status = $exception instanceof RequestException ? $exception->response->status() : null;

        if (in_array($status, [401, 403], true)) {
            // Do not forward the upstream body to the browser.
            $reason = strtolower($exception->response->body());

            return match (true) {
                str_contains($reason, 'expired') => 'Figma segnala che il token è scaduto.',
                str_contains($reason, 'scope') => $this->scopeError($exception),
                $status === 401, str_contains($reason, 'invalid token') => 'Figma non riconosce il token. Verifica di aver copiato il Personal Access Token completo.',
                default => 'Figma ha negato l’accesso (403). Verifica il Team ID e che l’account del token possa accedere alla risorsa richiesta.',
            };
        }

        return match ($status) {
            404 => 'Team o progetto Figma non trovato.',
            429 => 'Figma ha temporaneamente limitato le richieste. Riprova tra poco.',
            default => $exception instanceof RequestException
                ? 'Figma ha restituito un errore ('.$status.').'
                : $exception->getMessage(),
        };
    }
}
