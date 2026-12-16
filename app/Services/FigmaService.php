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

        $response = $this->client($settings, $token)
            ->withoutRedirecting()
            ->get("https://api.figma.com/v1/teams/{$teamId}/projects")
            ->throw();
        if (! $response->successful() || ! is_array($response->json('projects'))) {
            throw new RuntimeException('Figma non ha restituito un elenco di progetti valido.');
        }

        return $response->json('projects');
    }

    public function files(string $projectId): array
    {
        return $this->client($this->settings())
            ->get("https://api.figma.com/v1/projects/{$projectId}/files")
            ->throw()
            ->json('files', []);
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
            ->retry(2, 250);
    }
}
