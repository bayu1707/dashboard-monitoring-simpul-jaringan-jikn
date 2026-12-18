<?php

namespace Tests\Feature;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class SiknApiProbeTest extends TestCase
{
    private const KEY = 'sikn_kunci_uji_bukan_asli_123';

    private function configure(array $overrides = []): void
    {
        config(['dashboard.sikn_api' => [...[
            'key' => self::KEY,
            'base_url' => null,
            'core_url' => null,
            'timeout' => 5,
            'cache_ttl' => 0,
            'public' => false,
        ], ...$overrides]]);
    }

    public function test_missing_key_is_reported_without_requests(): void
    {
        $this->configure(['key' => '']);
        Http::fake();

        $this->getJson('/api/v1/sikn-api/coba?path=/api/repository')
            ->assertStatus(503)
            ->assertJsonPath('missing', ['SIKN_API_KEY']);
        Http::assertNothingSent();
    }

    public function test_uses_documented_host_and_x_api_key_header_and_never_returns_the_key(): void
    {
        $this->configure();
        Http::fake(['svc-repositories-sikn.anri.go.id/*' => Http::response([
            'code' => 200, 'message' => 'OK', 'echo' => self::KEY,
            'data' => [['id' => '0b9c6e1e-0000-0000-0000-000000000000', 'name' => 'Arsip Nasional Republik Indonesia']],
            'pageSummary' => ['page' => 1, 'limit' => 5, 'total' => 1, 'totalPages' => 1],
        ], 200, ['X-RateLimit-Remaining' => '59'])]);

        $response = $this->getJson('/api/v1/sikn-api/coba?path=/api/repository?limit=5')
            ->assertOk()
            ->assertJsonPath('status', 200)
            ->assertJsonPath('url', 'https://svc-repositories-sikn.anri.go.id/api/repository?limit=5')
            ->assertJsonPath('json.data.0.name', 'Arsip Nasional Republik Indonesia')
            ->assertJsonPath('headers.X-RateLimit-Remaining', '59');

        $this->assertStringNotContainsString(self::KEY, $response->getContent());
        Http::assertSent(fn (ClientRequest $request) => $request->method() === 'GET'
            && $request->header('X-API-Key') === [self::KEY]
            && ! $request->hasHeader('Authorization'));
    }

    public function test_core_service_uses_core_host(): void
    {
        $this->configure();
        Http::fake(['svc-core-sikn.anri.go.id/*' => Http::response(['code' => 200, 'data' => []], 200)]);

        $this->getJson('/api/v1/sikn-api/coba?service=core&path=/api/regions/province')
            ->assertOk()
            ->assertJsonPath('url', 'https://svc-core-sikn.anri.go.id/api/regions/province');
    }

    public function test_base_url_holding_the_key_or_no_address_is_ignored_and_never_contacted(): void
    {
        Http::fake(['svc-repositories-sikn.anri.go.id/*' => Http::response(['code' => 200, 'data' => []], 200)]);

        foreach ([self::KEY, 'sikn.test/api', 'https://'.self::KEY.'.test'] as $baseUrl) {
            $this->configure(['base_url' => $baseUrl]);
            $response = $this->getJson('/api/v1/sikn-api/coba?path=/api/repository')
                ->assertOk()
                ->assertJsonPath('url', 'https://svc-repositories-sikn.anri.go.id/api/repository');
            $this->assertNotEmpty($response->json('notes'));
            $this->assertStringNotContainsString(self::KEY, $response->getContent());
        }
        Http::assertSent(fn (ClientRequest $request) => str_starts_with($request->url(), 'https://svc-repositories-sikn.anri.go.id/'));
        Http::assertNotSent(fn (ClientRequest $request) => str_contains($request->url(), self::KEY) || str_contains($request->url(), 'sikn.test'));
    }

    public function test_valid_custom_base_url_is_respected(): void
    {
        $this->configure(['base_url' => 'https://staging-sikn.test/']);
        Http::fake(['staging-sikn.test/*' => Http::response('ok', 200)]);

        $this->getJson('/api/v1/sikn-api/coba?path=/ping')
            ->assertOk()
            ->assertJsonPath('url', 'https://staging-sikn.test/ping')
            ->assertJsonPath('bodyPreview', 'ok');
    }

    public function test_rejects_absolute_or_traversal_paths(): void
    {
        $this->configure();
        Http::fake();

        foreach (['https://evil.test/x', '//evil.test/x', '/../admin', 'simpul', '/a b'] as $path) {
            $this->getJson('/api/v1/sikn-api/coba?path='.urlencode($path))->assertStatus(422);
        }
        Http::assertNothingSent();
    }

    public function test_only_loopback_clients(): void
    {
        $this->configure();
        Http::fake();

        $this->withServerVariables(['REMOTE_ADDR' => '10.1.2.3'])->getJson('/api/v1/sikn-api/coba?path=/api/repository')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_connection_failure_is_reported_without_the_key(): void
    {
        $this->configure();
        Http::fake(fn () => throw new ConnectionException('cURL error 6: Could not resolve host with '.self::KEY));

        $response = $this->getJson('/api/v1/sikn-api/coba?path=/api/repository')->assertStatus(502);
        $this->assertStringNotContainsString(self::KEY, $response->getContent());
    }
}
