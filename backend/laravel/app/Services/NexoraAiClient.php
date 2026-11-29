<?php

namespace App\\Services;

use Illuminate\\Support\\Facades\\Http;
use Illuminate\\Support\\Str;
use RuntimeException;

class NexoraAiClient
{
    /**
     * Send extracted document text to the separately hosted Nexora AI Core.
     *
     * The caller must supply the organization resolved by the authenticated
     * server-side tenant middleware. Document text sharing is disabled by
     * default and must be explicitly enabled by deployment configuration.
     *
     * @return array<string, mixed>
     */
    public function analyzeDocument(
        int $organizationId,
        int $documentId,
        string $content,
        string $task,
        array $metadata = [],
    ): array {
        if ($organizationId < 1 || $documentId < 1) {
            throw new RuntimeException('A valid tenant and document context is required.');
        }

        if (trim($content) === '' || mb_strlen($content) > 200_000) {
            throw new RuntimeException('Document text must contain between 1 and 200,000 characters.');
        }

        if (trim($task) === '' || mb_strlen($task) > 2_000) {
            throw new RuntimeException('A task between 1 and 2,000 characters is required.');
        }

        $enabled = (bool) config('services.nexora_ai.enabled', false);
        $sharingEnabled = (bool) config('services.nexora_ai.document_sharing_enabled', false);
        $baseUrl = rtrim((string) config('services.nexora_ai.base_url', ''), '/');
        $token = (string) config('services.nexora_ai.token', '');

        if (!$enabled || !$sharingEnabled || $baseUrl === '' || $token === '') {
            throw new RuntimeException('Nexora AI Core is unavailable or document sharing is not enabled.');
        }

        $requestId = (string) Str::uuid();
        $response = Http::acceptJson()
            ->asJson()
            ->withToken($token)
            ->withHeaders([
                'X-Request-ID' => $requestId,
                'X-Product-ID' => 'nexbook',
            ])
            ->timeout((int) config('services.nexora_ai.timeout', 30))
            ->post($baseUrl . '/v1/ai/analyze', [
                'request_id' => $requestId,
                'product' => 'nexbook',
                'tenant_id' => $organizationId,
                'document_id' => $documentId,
                'task' => $task,
                'content' => $content,
                'metadata' => $metadata,
                'privacy' => [
                    'training_opt_in' => false,
                    'purpose' => 'document_analysis',
                ],
            ]);

        if ($response->failed()) {
            throw new RuntimeException('Nexora AI Core returned an unsuccessful response.');
        }

        $result = $response->json();
        if (!is_array($result)) {
            throw new RuntimeException('Nexora AI Core returned an invalid response.');
        }

        return [
            'request_id' => $requestId,
            'result' => $result,
        ];
    }
}
