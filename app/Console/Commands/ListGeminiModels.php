<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class ListGeminiModels extends Command
{
    protected $signature = 'scrum:gemini-models';

    protected $description = 'List Gemini models available to your GEMINI_API_KEY that support text generation';

    public function handle(): int
    {
        $apiKey = trim((string) config('services.gemini.api_key', ''));

        if ($apiKey === '') {
            $this->error('GEMINI_API_KEY is empty in .env.');

            return self::FAILURE;
        }

        $response = Http::timeout(15)
            ->withHeaders(['x-goog-api-key' => $apiKey])
            ->get('https://generativelanguage.googleapis.com/v1beta/models');

        if (! $response->successful()) {
            $this->error('Gemini API returned HTTP ' . $response->status() . ': ' . $response->body());

            return self::FAILURE;
        }

        $rows = [];
        foreach ($response->json('models', []) as $model) {
            $methods = $model['supportedGenerationMethods'] ?? [];
            if (! in_array('generateContent', $methods, true)) {
                continue;
            }

            $id = preg_replace('#^models/#', '', (string) ($model['name'] ?? ''));
            $rows[] = [
                $id,
                $model['displayName'] ?? $id,
                $id === config('services.gemini.model') ? 'ACTIVE (.env)' : '',
            ];
        }

        $this->info('Configured GEMINI_MODEL: ' . config('services.gemini.model'));
        $this->table(['Model ID (for GEMINI_MODEL)', 'Display Name', 'Current'], $rows);

        return self::SUCCESS;
    }
}
