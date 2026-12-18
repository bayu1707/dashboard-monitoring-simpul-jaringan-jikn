<?php

namespace App\Services;

use App\Exceptions\SiknUnavailable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Klien baca-saja (GET) untuk API SIKN.
 *
 * Jawaban disimpan sementara di cache file (SIKN_API_CACHE_TTL detik) agar peta tidak
 * memanggil SIKN pada setiap request. Pesan galat tidak pernah memuat key.
 */
final class SiknApiClient
{
    private ?SiknApiSettings $settings = null;

    public function settings(): SiknApiSettings
    {
        return $this->settings ??= SiknApiSettings::load();
    }

    /** @return array<string, mixed>|null JSON utuh, atau null bila API menjawab 404. */
    public function get(string $service, string $path, array $query = []): ?array
    {
        return $this->cached('get|'.$service.'|'.$path.'|'.http_build_query($query), fn () => $this->request($service, $path, $query));
    }

    /**
     * Semua halaman sebuah daftar berdasarkan pageSummary.totalPages.
     *
     * @return array{items: list<mixed>, total: int, fetchedAt: string}
     */
    public function all(string $service, string $path, array $query = [], int $limit = 500, int $maxPages = 40): array
    {
        return $this->cached('all|'.$service.'|'.$path.'|'.http_build_query($query).'|'.$limit, function () use ($service, $path, $query, $limit, $maxPages) {
            $items = [];
            $page = 1;
            $total = null;
            do {
                $json = $this->request($service, $path, [...$query, 'page' => $page, 'limit' => $limit]);
                $data = $json['data'] ?? null;
                if (! is_array($data) || ! array_is_list($data)) {
                    throw new SiknUnavailable('Format daftar dari API SIKN tidak sesuai dokumentasi (data bukan daftar).');
                }
                array_push($items, ...$data);
                $summary = is_array($json['pageSummary'] ?? null) ? $json['pageSummary'] : [];
                $total = is_int($summary['total'] ?? null) ? $summary['total'] : $total;
                $totalPages = max(1, (int) ($summary['totalPages'] ?? 1));
                $page++;
            } while ($page <= $totalPages && $page <= $maxPages);

            return ['items' => $items, 'total' => $total ?? count($items), 'fetchedAt' => now('UTC')->format('Y-m-d\TH:i:s\Z')];
        });
    }

    /**
     * Beberapa GET sekaligus, dikirim paralel; yang sudah ada di cache tidak diminta lagi.
     * Hasil per nama: JSON, null (404), atau SiknUnavailable bila permintaan itu gagal.
     *
     * @param  array<string, array{0: string, 1: string, 2: array, 3?: int}>  $requests  nama => [layanan, path, query, ttl cache opsional]
     * @return array<string, array|SiknUnavailable|null>
     */
    public function getMany(array $requests): array
    {
        $settings = $this->settings();
        $results = [];
        $missing = [];
        foreach ($requests as $name => $spec) {
            [$service, $path, $query] = $spec;
            $key = $this->cacheKey('get|'.$service.'|'.$path.'|'.http_build_query($query));
            $hit = $key !== null ? Cache::store('file')->get($key) : null;
            if (is_array($hit) && array_key_exists('value', $hit)) {
                $results[$name] = $hit['value'];
            } else {
                $missing[$name] = [$service, $path, $query, $key, (int) ($spec[3] ?? $settings->cacheTtl)];
            }
        }
        if ($missing === []) {
            return $results;
        }
        if (! $settings->configured()) {
            throw new SiknUnavailable('SIKN_API_KEY belum diisi di backend/.env.');
        }
        $responses = Http::pool(function (Pool $pool) use ($missing, $settings) {
            foreach ($missing as $name => [$service, $path, $query]) {
                $this->configure($pool->as((string) $name), $settings)->get($settings->url($service).$path, $query);
            }
        });
        foreach ($missing as $name => [$service, $path, $query, $key, $ttl]) {
            try {
                $response = $responses[$name] ?? null;
                // Koneksi putus di jalur paralel: ulangi lewat jalur biasa yang punya retry.
                $value = $response instanceof Response ? $this->interpret($response) : $this->request($service, $path, $query);
                if ($key !== null) {
                    Cache::store('file')->put($key, ['value' => $value], $ttl);
                }
                $results[$name] = $value;
            } catch (SiknUnavailable $exception) {
                $results[$name] = $exception;
            }
        }

        return $results;
    }

    private function cacheKey(string $key): ?string
    {
        $settings = $this->settings();

        return $settings->cacheTtl > 0
            ? 'sikn-api:'.hash('sha256', $settings->repositoriesUrl.'|'.$settings->coreUrl.'|'.hash('sha256', (string) $settings->key).'|'.$key)
            : null;
    }

    private function cached(string $key, callable $fetch): mixed
    {
        $cacheKey = $this->cacheKey($key);
        if ($cacheKey === null) {
            return $fetch();
        }
        $store = Cache::store('file');
        $hit = $store->get($cacheKey);
        if (is_array($hit) && array_key_exists('value', $hit)) {
            return $hit['value'];
        }
        $value = $fetch();
        $store->put($cacheKey, ['value' => $value], $this->settings()->cacheTtl);

        return $value;
    }

    /** Header, identitas aplikasi, dan batas waktu yang sama untuk semua permintaan ke SIKN. */
    private function configure(PendingRequest $request, SiknApiSettings $settings): PendingRequest
    {
        return $request->withHeaders([SiknApiSettings::HEADER => (string) $settings->key])
            ->withUserAgent(SiknApiSettings::USER_AGENT)
            ->acceptJson()
            ->connectTimeout(min(5, $settings->timeout))
            ->timeout($settings->timeout)
            ->withoutRedirecting();
    }

    private function request(string $service, string $path, array $query): ?array
    {
        $settings = $this->settings();
        if (! $settings->configured()) {
            throw new SiknUnavailable('SIKN_API_KEY belum diisi di backend/.env.');
        }
        try {
            $response = $this->configure(Http::retry(2, 250, fn ($exception) => $exception instanceof ConnectionException, throw: false), $settings)
                ->get($settings->url($service).$path, $query);
        } catch (ConnectionException) {
            throw new SiknUnavailable('API SIKN tidak dapat dihubungi (jaringan, VPN, atau batas waktu).');
        }

        return $this->interpret($response);
    }

    /** @return array<string, mixed>|null JSON, atau null untuk 404. */
    private function interpret(Response $response): ?array
    {
        $status = $response->status();
        if ($status === 404) {
            return null;
        }
        if ($status === 401 || $status === 403) {
            if (! is_array($response->json())) {
                throw new SiknUnavailable('Firewall SIKN menolak permintaan dari server ini (HTTP '.$status.', jawaban bukan JSON). Minta pengelola SIKN mengizinkan akses server-ke-server.');
            }
            throw new SiknUnavailable('API SIKN menolak key (HTTP '.$status.'). Periksa SIKN_API_KEY, status client, dan modul yang di-assign di Manajemen API SIKN.');
        }
        if ($status === 429) {
            throw new SiknUnavailable('API SIKN membatasi jumlah permintaan (HTTP 429). Coba lagi beberapa saat.');
        }
        if (! $response->successful()) {
            throw new SiknUnavailable('API SIKN sedang bermasalah (HTTP '.$status.').');
        }
        $json = $response->json();
        if (! is_array($json)) {
            throw new SiknUnavailable('Jawaban API SIKN bukan JSON.');
        }

        return $json;
    }
}
