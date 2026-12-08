<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class CheckQwenConnection extends Command
{
    protected $signature = 'qwen:check';

    protected $description = 'Verify connectivity and model availability on the configured Qwen VM API';

    public function handle(): int
    {
        $driver = (string) config('services.ai_ocr.driver', 'qwen');
        $strict = (bool) config('services.qwen.strict', true);
        $protocol = strtolower((string) config('services.qwen.protocol', 'ollama'));
        $baseUrl = rtrim((string) config('services.qwen.base_url', 'http://127.0.0.1:11434'), '/');
        $model = (string) config('services.qwen.model', 'qwen3.5:9b');
        $apiKey = (string) (config('services.qwen.api_key') ?? '');

        $this->line("AI Driver    : {$driver}");
        $this->line('Strict Mode  : ' . ($strict ? 'ON (Gemini Cloud diblokir)' : 'OFF'));
        $this->line("Protocol     : {$protocol}");
        $this->line("Base URL     : {$baseUrl}");
        $this->line("Target Model : {$model}");

        if (! preg_match('#^https?://#i', $baseUrl)) {
            $this->error("QWEN_API_BASE_URL tidak valid: {$baseUrl}");
            return self::FAILURE;
        }

        $endpoint = $protocol === 'openai'
            ? (str_ends_with($baseUrl, '/v1') ? "{$baseUrl}/models" : "{$baseUrl}/v1/models")
            : "{$baseUrl}/api/tags";

        $headers = [];
        if ($apiKey !== '') {
            $headers['Authorization'] = "Bearer {$apiKey}";
        }

        try {
            $response = Http::withHeaders($headers)->timeout(8)->get($endpoint);
        } catch (\Throwable $e) {
            $this->error("Gagal terhubung ke {$endpoint}: " . $e->getMessage());
            return self::FAILURE;
        }

        if (! $response->successful()) {
            $this->error("Endpoint {$endpoint} merespons HTTP {$response->status()}.");
            return self::FAILURE;
        }

        $availableModels = $protocol === 'openai'
            ? collect($response->json('data', []))->pluck('id')->filter()->values()->all()
            : collect($response->json('models', []))->pluck('name')->filter()->values()->all();

        $this->info('Koneksi ke VM Qwen BERHASIL. Model tersedia: ' . (empty($availableModels) ? '(kosong)' : implode(', ', $availableModels)));

        if (! in_array($model, $availableModels, true)) {
            $this->warn("Model '{$model}' belum terdaftar di {$endpoint}. Jalankan 'ollama pull {$model}' pada VM Ollama.");
            return self::FAILURE;
        }

        $this->info("Model '{$model}' siap digunakan.");
        return self::SUCCESS;
    }
}
