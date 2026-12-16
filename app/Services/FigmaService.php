<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class FigmaService
{
    public function projects(?string $teamId = null, ?string $token = null): array
    {
        $settings = blank($token) || $teamId === null ? $this->settings() : null;
        $teamId ??= $settings->team_id;
        if (blank($teamId)) {
            throw new RuntimeException('Inserisci il Team ID Figma nelle impostazioni.');
        }

        $teamId = rawurlencode(trim($teamId));

        // Keep the Centro project contract and the original Figma IDs.
        return $this->listing($this->client($settings, $token), "teams/{$teamId}/folders", 'folders');
    }

    public function files(string $projectId): array
    {
        $folderId = rawurlencode($projectId);

        return $this->listing($this->client($this->settings()), "folders/{$folderId}/files", 'files');
    }

    private function listing(PendingRequest $client, string $path, string $key): array
    {
        $response = $client->withoutRedirecting()
            ->get("https://api.figma.com/v2/{$path}")
            ->throw();
        $items = $response->json($key);

        if (! $response->successful() || ! is_array($items) || ! array_is_list($items)) {
            throw new RuntimeException('Figma non ha restituito un elenco valido.');
        }

        return $items;
    }

    public function file(string $fileKey): array
    {
        return $this->client($this->settings())
            ->timeout(60)
            ->get("https://api.figma.com/v1/files/{$fileKey}")
            ->throw()
            ->json();
    }

    public function fileMetadata(string $fileKey): array
    {
        return $this->client($this->settings())
            ->get("https://api.figma.com/v1/files/{$fileKey}/meta")
            ->throw()
            ->json('file', []);
    }

    private function settings(): object
    {
        $settings = DB::table('figma_settings')->first();

        if (! $settings || blank($settings->encrypted_token)) {
            throw new RuntimeException('Configura il token Figma nelle impostazioni.');
        }

        return $settings;
    }

    private function client(?object $settings, ?string $token = null): PendingRequest
    {
        return Http::acceptJson()
            ->withHeaders(['X-Figma-Token' => filled($token) ? trim($token) : Crypt::decryptString($settings->encrypted_token)])
            ->connectTimeout(8)
            ->timeout(20)
            ->retry(2, 250, fn ($error) => ! ($error instanceof \Illuminate\Http\Client\RequestException)
                || $error->response->serverError());
    }
}
