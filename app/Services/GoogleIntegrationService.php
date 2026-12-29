<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class GoogleIntegrationService
{
    private const SESSION_TOKEN_KEY = 'google_oauth_tokens_encrypted';

    public const SCOPES = [
        'https://www.googleapis.com/auth/spreadsheets',
        'https://www.googleapis.com/auth/drive.file',
    ];

    public function isConfigured(): bool
    {
        return filled(config('services.google.client_id'))
            && filled(config('services.google.client_secret'))
            && filled(config('services.google.redirect_uri'));
    }

    public function buildAuthUrl(string $state): string
    {
        $query = http_build_query([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => config('services.google.redirect_uri'),
            'response_type' => 'code',
            'scope' => implode(' ', self::SCOPES),
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ]);

        return "https://accounts.google.com/o/oauth2/v2/auth?{$query}";
    }

    public function exchangeCodeForTokens(string $code): ?array
    {
        try {
            $response = Http::asForm()
                ->timeout(15)
                ->post('https://oauth2.googleapis.com/token', [
                    'code' => $code,
                    'client_id' => config('services.google.client_id'),
                    'client_secret' => config('services.google.client_secret'),
                    'redirect_uri' => config('services.google.redirect_uri'),
                    'grant_type' => 'authorization_code',
                ]);

            if (! $response->successful()) {
                Log::warning('Google OAuth token exchange failed.', ['status' => $response->status()]);

                return null;
            }

            $data = $response->json();
            if (empty($data['access_token'])) {
                return null;
            }

            $tokens = [
                'access_token' => $data['access_token'],
                'refresh_token' => $data['refresh_token'] ?? null,
                'expires_at' => now()->addSeconds(max(60, (int) ($data['expires_in'] ?? 3600) - 60))->timestamp,
            ];

            $this->storeTokens($tokens);

            return $tokens;
        } catch (\Throwable $e) {
            Log::warning('Google OAuth token exchange exception.', ['error' => $e->getMessage()]);

            return null;
        }
    }

    public function getValidAccessToken(): ?string
    {
        $tokens = $this->readTokens();
        if (! $tokens || empty($tokens['access_token'])) {
            return null;
        }

        if (time() < (int) ($tokens['expires_at'] ?? 0)) {
            return (string) $tokens['access_token'];
        }

        if (empty($tokens['refresh_token'])) {
            $this->clearTokens();

            return null;
        }

        try {
            $response = Http::asForm()
                ->timeout(15)
                ->post('https://oauth2.googleapis.com/token', [
                    'client_id' => config('services.google.client_id'),
                    'client_secret' => config('services.google.client_secret'),
                    'refresh_token' => $tokens['refresh_token'],
                    'grant_type' => 'refresh_token',
                ]);

            if (! $response->successful()) {
                $this->clearTokens();

                return null;
            }

            $data = $response->json();
            if (empty($data['access_token'])) {
                $this->clearTokens();

                return null;
            }

            $tokens['access_token'] = $data['access_token'];
            $tokens['expires_at'] = now()->addSeconds(max(60, (int) ($data['expires_in'] ?? 3600) - 60))->timestamp;
            $this->storeTokens($tokens);

            return (string) $tokens['access_token'];
        } catch (\Throwable $e) {
            Log::warning('Google OAuth refresh failed.', ['error' => $e->getMessage()]);

            return null;
        }
    }

    public function hasValidSession(): bool
    {
        return $this->getValidAccessToken() !== null;
    }

    public function clearTokens(): void
    {
        session()->forget(self::SESSION_TOKEN_KEY);
    }

    /**
     * Create a new Google Sheet and populate one or more tabs.
     *
     * @param  array<string, array<int, array<int, string|int|float|null>>>  $sheetsMap
     */
    public function createSpreadsheet(string $accessToken, string $title, array $sheetsMap): ?string
    {
        $sheetDefinitions = [];
        foreach (array_keys($sheetsMap) as $tabTitle) {
            $sheetDefinitions[] = [
                'properties' => [
                    'title' => Str::limit($tabTitle, 90, ''),
                ],
            ];
        }

        try {
            $createResponse = Http::withToken($accessToken)
                ->timeout(20)
                ->post('https://sheets.googleapis.com/v4/spreadsheets', [
                    'properties' => ['title' => $title],
                    'sheets' => $sheetDefinitions,
                ]);

            if (! $createResponse->successful()) {
                Log::warning('Google Sheets create failed.', ['status' => $createResponse->status()]);

                return null;
            }

            $spreadsheetId = (string) $createResponse->json('spreadsheetId');
            $spreadsheetUrl = (string) $createResponse->json('spreadsheetUrl');

            if ($spreadsheetId === '') {
                return null;
            }

            $valueRanges = [];
            foreach ($sheetsMap as $tabTitle => $rows) {
                $safeTab = str_replace("'", "''", Str::limit($tabTitle, 90, ''));
                $valueRanges[] = [
                    'range' => "'{$safeTab}'!A1",
                    'values' => array_map(
                        fn (array $row) => array_map(fn ($cell) => $cell === null ? '' : (string) $cell, $row),
                        $rows
                    ),
                ];
            }

            $updateResponse = Http::withToken($accessToken)
                ->timeout(20)
                ->post("https://sheets.googleapis.com/v4/spreadsheets/{$spreadsheetId}/values:batchUpdate", [
                    'valueInputOption' => 'USER_ENTERED',
                    'data' => $valueRanges,
                ]);

            if (! $updateResponse->successful()) {
                Log::warning('Google Sheets value update failed.', ['status' => $updateResponse->status()]);

                return null;
            }

            return $spreadsheetUrl !== ''
                ? $spreadsheetUrl
                : "https://docs.google.com/spreadsheets/d/{$spreadsheetId}/edit";
        } catch (\Throwable $e) {
            Log::warning('Google Sheets API exception.', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Upload a local private storage file to the authenticated user's Google Drive.
     *
     * @return array{id: string, name: string, webViewLink: string}|null
     */
    public function uploadLocalFileToDrive(
        string $accessToken,
        string $storagePath,
        string $fileName,
        ?string $mimeType = null
    ): ?array {
        if (! Storage::disk('local')->exists($storagePath)) {
            return null;
        }

        $contents = Storage::disk('local')->get($storagePath);
        $resolvedMime = $mimeType ?: 'application/octet-stream';
        $boundary = 'scrum_' . Str::random(24);

        $metadataJson = json_encode(['name' => $fileName], JSON_UNESCAPED_SLASHES);

        $multipartBody = "--{$boundary}\r\n"
            . "Content-Type: application/json; charset=UTF-8\r\n\r\n"
            . "{$metadataJson}\r\n"
            . "--{$boundary}\r\n"
            . "Content-Type: {$resolvedMime}\r\n\r\n"
            . $contents . "\r\n"
            . "--{$boundary}--";

        try {
            $response = Http::withToken($accessToken)
                ->timeout(45)
                ->withBody($multipartBody, "multipart/related; boundary={$boundary}")
                ->post('https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart&fields=id,name,webViewLink');

            if (! $response->successful()) {
                Log::warning('Google Drive upload failed.', ['status' => $response->status()]);

                return null;
            }

            $id = (string) $response->json('id');
            if ($id === '') {
                return null;
            }

            $link = (string) $response->json('webViewLink');

            return [
                'id' => $id,
                'name' => (string) ($response->json('name') ?? $fileName),
                'webViewLink' => $link !== '' ? $link : "https://drive.google.com/file/d/{$id}/view",
            ];
        } catch (\Throwable $e) {
            Log::warning('Google Drive upload exception.', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $tokens
     */
    private function storeTokens(array $tokens): void
    {
        $tokens['user_id'] = auth()->id();

        session([self::SESSION_TOKEN_KEY => Crypt::encryptString(json_encode($tokens))]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function readTokens(): ?array
    {
        $encrypted = session(self::SESSION_TOKEN_KEY);
        if (! is_string($encrypted) || $encrypted === '') {
            return null;
        }

        try {
            $decoded = json_decode(Crypt::decryptString($encrypted), true);

            if (! is_array($decoded)) {
                return null;
            }

            if (($decoded['user_id'] ?? null) !== auth()->id()) {
                $this->clearTokens();

                return null;
            }

            return $decoded;
        } catch (\Throwable) {
            $this->clearTokens();

            return null;
        }
    }
}
