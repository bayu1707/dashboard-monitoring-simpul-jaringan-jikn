<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\SiknApiSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Uji coba API SIKN dari laptop pengembang.
 *
 * Hanya GET, hanya dari 127.0.0.1 pada APP_ENV local/testing. Key dibaca dari
 * backend/.env (SIKN_API_KEY), dikirim sebagai header X-API-Key, dan tidak pernah
 * dikembalikan ke browser: jika API menggemakan key, nilainya disamarkan.
 * ?service=core memanggil layanan referensi (provinsi, kab/kota, jenis instansi).
 */
final class SiknApiProbeController extends Controller
{
    private const FULL_JSON_LIMIT = 100_000;

    private const RELEVANT_HEADERS = [
        'Content-Type', 'Location', 'Retry-After', 'X-RateLimit-Limit', 'X-RateLimit-Remaining',
        'X-RateLimit-Reset', 'X-Total-Count', 'X-Total-Pages', 'Link', 'WWW-Authenticate',
    ];

    public function __invoke(Request $request): JsonResponse
    {
        abort_unless(app()->environment(['local', 'testing']) && in_array($request->ip(), ['127.0.0.1', '::1'], true), 403);

        $settings = SiknApiSettings::load();
        if (! $settings->configured()) {
            return response()->json(['message' => 'Isi variabel berikut di backend/.env lalu ulangi.', 'missing' => ['SIKN_API_KEY']], 503);
        }

        $service = $request->query('service', 'repositories') === 'core' ? 'core' : 'repositories';
        $path = (string) $request->query('path', '/');
        if (! preg_match('#^/[A-Za-z0-9/_\-.~%?=&,:+]*$#', $path) || str_contains($path, '..') || str_contains($path, '//') || strlen($path) > 500) {
            return response()->json(['message' => 'Parameter path harus diawali "/" dan relatif terhadap alamat layanan.'], 422);
        }

        $key = (string) $settings->key;
        $url = $settings->url($service).$path;
        $started = hrtime(true);

        try {
            $response = Http::withHeaders([SiknApiSettings::HEADER => $key])
                ->withUserAgent(SiknApiSettings::USER_AGENT)
                ->acceptJson()
                ->timeout($settings->timeout)
                ->withoutRedirecting()
                ->get($url);
        } catch (ConnectionException $exception) {
            return response()->json([
                'url' => $url,
                'notes' => $settings->notes,
                'message' => 'Tidak bisa terhubung ke API SIKN (alamat salah, jaringan/VPN, atau timeout).',
                'error' => $this->redact($exception->getMessage(), $key),
            ], 502);
        }

        $raw = $response->body();
        $body = $this->redact($raw, $key);
        $json = json_decode($body, true);
        $headers = [];
        foreach (self::RELEVANT_HEADERS as $name) {
            if ($response->header($name) !== '') {
                $headers[$name] = $this->redact($response->header($name), $key);
            }
        }

        return response()->json([
            'url' => $url,
            'notes' => $settings->notes,
            'status' => $response->status(),
            'durationMs' => (int) round((hrtime(true) - $started) / 1_000_000),
            'bytes' => strlen($raw),
            'headers' => $headers,
            'json' => is_array($json) ? (strlen($body) <= self::FULL_JSON_LIMIT ? $json : $this->summarize($json)) : null,
            'jsonTruncated' => is_array($json) && strlen($body) > self::FULL_JSON_LIMIT,
            'bodyPreview' => is_array($json) ? null : mb_substr($body, 0, 2000),
        ]);
    }

    private function redact(string $text, string $key): string
    {
        return $key === '' ? $text : str_replace($key, '[KEY DISAMARKAN]', $text);
    }

    /** Ringkas JSON besar: daftar dipotong 3 item pertama beserta jumlah aslinya. */
    private function summarize(mixed $value, int $depth = 0): mixed
    {
        if (! is_array($value)) {
            return is_string($value) ? mb_substr($value, 0, 300) : $value;
        }
        if ($depth >= 4) {
            return '…';
        }
        if (array_is_list($value)) {
            $items = array_map(fn ($item) => $this->summarize($item, $depth + 1), array_slice($value, 0, 3));

            return count($value) > 3 ? [...$items, '… '.count($value).' item total'] : $items;
        }

        return array_map(fn ($item) => $this->summarize($item, $depth + 1), $value);
    }
}
