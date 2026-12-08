<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class QwenOcrClient
{
    public static function shouldUseQwen(): bool
    {
        return (bool) config('services.qwen.strict', true)
            || strtolower((string) config('services.ai_ocr.driver', 'qwen')) === 'qwen';
    }

    public static function strictCloudBlockError(): array
    {
        Log::warning('Strict Qwen VM-only mode aktif: panggilan ke Google Gemini Cloud diblokir.');

        return [
            'success' => false,
            'error' => 'Mode VM Qwen-only aktif; panggilan ke Google Gemini Cloud dinonaktifkan.',
        ];
    }

    /**
     * Send a text and/or image extraction request to the configured Qwen API (Ollama or OpenAI-compatible).
     *
     * @param  string  $prompt
     * @param  array<int, array{data: string, mime_type?: string}>  $images  Raw binary image payloads.
     */
    public function requestJson(string $prompt, array $images = []): array
    {
        $protocol = strtolower((string) config('services.qwen.protocol', 'ollama'));
        $baseUrl = rtrim((string) config('services.qwen.base_url', 'http://127.0.0.1:11434'), '/');
        $model = (string) config('services.qwen.model', 'qwen3.5:9b');
        $apiKey = (string) (config('services.qwen.api_key') ?? '');
        $timeout = max(15, (int) config('services.qwen.timeout', 120));
        $numCtx = max(2048, (int) config('services.qwen.num_ctx', 8192));

        if ($baseUrl === '' || $model === '') {
            return ['success' => false, 'error' => 'Konfigurasi QWEN_API_BASE_URL atau QWEN_MODEL belum diatur.'];
        }

        if (! preg_match('#^https?://#i', $baseUrl)) {
            return ['success' => false, 'error' => "QWEN_API_BASE_URL tidak valid ({$baseUrl}). Gunakan skema http:// atau https://."];
        }

        if ($protocol === 'openai') {
            return $this->sendOpenAiRequest($baseUrl, $model, $apiKey, $timeout, $prompt, $images);
        }

        return $this->sendOllamaRequest($baseUrl, $model, $apiKey, $timeout, $numCtx, $prompt, $images);
    }

    /**
     * Call Ollama native /api/chat endpoint with think=false and format=json.
     */
    private function sendOllamaRequest(
        string $baseUrl,
        string $model,
        string $apiKey,
        int $timeout,
        int $numCtx,
        string $prompt,
        array $images
    ): array {
        $message = [
            'role' => 'user',
            'content' => $prompt,
        ];

        $encodedImages = [];
        foreach ($images as $img) {
            $bytes = $img['data'] ?? '';
            if ($bytes !== '') {
                $encodedImages[] = base64_encode($bytes);
            }
        }
        if (!empty($encodedImages)) {
            $message['images'] = $encodedImages;
        }

        $payload = [
            'model' => $model,
            'stream' => false,
            'think' => false,
            'format' => 'json',
            'options' => [
                'temperature' => 0.1,
                'num_ctx' => $numCtx,
            ],
            'messages' => [$message],
        ];

        $headers = ['Content-Type' => 'application/json'];
        if ($apiKey !== '') {
            $headers['Authorization'] = "Bearer {$apiKey}";
        }

        try {
            $response = Http::withHeaders($headers)
                ->timeout($timeout)
                ->post("{$baseUrl}/api/chat", $payload);

            if (!$response->successful()) {
                Log::error('Qwen Ollama API Error: ' . $response->body());
                return ['success' => false, 'error' => 'Gagal menghubungi API Qwen VM (' . $baseUrl . ', HTTP ' . $response->status() . ').'];
            }

            $content = (string) ($response->json('message.content') ?? $response->json('response') ?? '');
            return $this->parseJsonResponse($content);
        } catch (ConnectionException $e) {
            Log::error('Qwen Ollama Connection/Timeout: ' . $e->getMessage());
            return ['success' => false, 'error' => 'Koneksi ke API Qwen VM timeout atau belum aktif (' . $baseUrl . ').'];
        } catch (\Throwable $e) {
            Log::error('Qwen Ollama Exception: ' . $e->getMessage());
            return ['success' => false, 'error' => 'Terjadi kesalahan saat memproses AI Qwen: ' . $e->getMessage()];
        }
    }

    /**
     * Call OpenAI-compatible /v1/chat/completions endpoint (for vLLM / llama.cpp server deployments).
     */
    private function sendOpenAiRequest(
        string $baseUrl,
        string $model,
        string $apiKey,
        int $timeout,
        string $prompt,
        array $images
    ): array {
        $endpoint = str_ends_with($baseUrl, '/v1') ? "{$baseUrl}/chat/completions" : "{$baseUrl}/v1/chat/completions";

        $contentParts = [['type' => 'text', 'text' => $prompt]];
        foreach ($images as $img) {
            $bytes = $img['data'] ?? '';
            if ($bytes === '') {
                continue;
            }
            $mime = $img['mime_type'] ?? 'image/jpeg';
            $contentParts[] = [
                'type' => 'image_url',
                'image_url' => [
                    'url' => "data:{$mime};base64," . base64_encode($bytes),
                ],
            ];
        }

        $payload = [
            'model' => $model,
            'temperature' => 0.1,
            'response_format' => ['type' => 'json_object'],
            'chat_template_kwargs' => ['enable_thinking' => false],
            'messages' => [
                [
                    'role' => 'user',
                    'content' => count($contentParts) === 1 ? $prompt : $contentParts,
                ],
            ],
        ];

        $headers = ['Content-Type' => 'application/json'];
        if ($apiKey !== '') {
            $headers['Authorization'] = "Bearer {$apiKey}";
        }

        try {
            $response = Http::withHeaders($headers)
                ->timeout($timeout)
                ->post($endpoint, $payload);

            if (!$response->successful()) {
                Log::error('Qwen OpenAI API Error: ' . $response->body());
                return ['success' => false, 'error' => 'Gagal menghubungi API Qwen (HTTP ' . $response->status() . ').'];
            }

            $content = (string) ($response->json('choices.0.message.content') ?? '');
            return $this->parseJsonResponse($content);
        } catch (ConnectionException $e) {
            Log::error('Qwen OpenAI Connection/Timeout: ' . $e->getMessage());
            return ['success' => false, 'error' => 'Koneksi ke API Qwen timeout atau tidak dapat dijangkau.'];
        } catch (\Throwable $e) {
            Log::error('Qwen OpenAI Exception: ' . $e->getMessage());
            return ['success' => false, 'error' => 'Terjadi kesalahan saat memproses AI Qwen: ' . $e->getMessage()];
        }
    }

    /**
     * Strip optional thinking blocks / code fences and decode the JSON object returned by Qwen.
     */
    public function parseJsonResponse(string $rawOutput): array
    {
        $text = preg_replace('/<think>.*?<\/think>/is', '', $rawOutput);
        $text = preg_replace('/```json|```/i', '', (string) $text);

        $start = strpos((string) $text, '{');
        $end = strrpos((string) $text, '}');
        if ($start !== false && $end !== false && $end >= $start) {
            $text = substr((string) $text, $start, ($end - $start) + 1);
        }

        $extracted = json_decode(trim((string) $text), true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($extracted)) {
            return ['success' => true, 'data' => $extracted];
        }

        Log::error('Failed to parse Qwen JSON output: ' . json_last_error_msg(), ['output' => $rawOutput]);
        return ['success' => false, 'error' => 'Gagal memproses JSON dari AI Qwen.'];
    }
}
