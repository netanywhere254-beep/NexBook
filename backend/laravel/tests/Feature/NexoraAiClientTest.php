<?php

namespace Tests\Feature;

use App\Services\NexoraAiClient;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NexoraAiClientTest extends TestCase
{
    public function test_document_sharing_is_disabled_by_default(): void
    {
        config([
            'services.nexora_ai.enabled' => true,
            'services.nexora_ai.document_sharing_enabled' => false,
            'services.nexora_ai.base_url' => 'https://ai.example.test',
            'services.nexora_ai.token' => 'test-token',
        ]);

        Http::fake();

        try {
            app(NexoraAiClient::class)->analyzeDocument(10, 20, 'Invoice text', 'Extract invoice fields');
            $this->fail('Expected document sharing to be blocked.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('not enabled', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_document_analysis_is_tenant_scoped_and_disables_model_training(): void
    {
        config([
            'services.nexora_ai.enabled' => true,
            'services.nexora_ai.document_sharing_enabled' => true,
            'services.nexora_ai.base_url' => 'https://ai.example.test/',
            'services.nexora_ai.token' => 'test-token',
            'services.nexora_ai.timeout' => 12,
        ]);

        Http::fake([
            'https://ai.example.test/v1/ai/analyze' => Http::response(['summary' => 'Invoice detected'], 200),
        ]);

        $result = app(NexoraAiClient::class)->analyzeDocument(
            10,
            20,
            'Invoice INV-100 total KES 5,000',
            'Extract invoice fields',
            ['source' => 'uploaded_file'],
        );

        $this->assertNotEmpty($result['request_id']);
        $this->assertSame(['summary' => 'Invoice detected'], $result['result']);

        Http::assertSent(function ($request): bool {
            return $request->url() === 'https://ai.example.test/v1/ai/analyze'
                && $request->hasHeader('Authorization', 'Bearer test-token')
                && $request->hasHeader('X-Product-ID', 'nexbook')
                && $request['tenant_id'] === 10
                && $request['document_id'] === 20
                && $request['privacy']['training_opt_in'] === false
                && $request['product'] === 'nexbook';
        });
    }

    public function test_invalid_tenant_context_is_rejected_before_network_request(): void
    {
        config([
            'services.nexora_ai.enabled' => true,
            'services.nexora_ai.document_sharing_enabled' => true,
            'services.nexora_ai.base_url' => 'https://ai.example.test',
            'services.nexora_ai.token' => 'test-token',
        ]);

        Http::fake();

        try {
            app(NexoraAiClient::class)->analyzeDocument(0, 20, 'Invoice text', 'Extract fields');
            $this->fail('Expected invalid tenant context to be rejected.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('tenant', $exception->getMessage());
        }

        Http::assertNothingSent();
    }
}
