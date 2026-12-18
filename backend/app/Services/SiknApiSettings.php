<?php

namespace App\Services;

/**
 * Pengaturan API SIKN (sikn.anri.go.id → API → Modul API).
 *
 * Header dan alamat layanan mengikuti dokumentasi Katalog Modul API SIKN. Hanya key yang
 * wajib diisi di backend/.env. Alamat dari .env dipakai bila berupa URL http(s) yang sah
 * dan tidak memuat key; selain itu diabaikan agar key tidak pernah dipakai sebagai nama host.
 */
final class SiknApiSettings
{
    public const HEADER = 'X-API-Key';

    /** Identitas aplikasi yang jujur untuk server SIKN (bukan meniru browser). */
    public const USER_AGENT = 'DashboardSimpulJIKN/1.0 (+https://jikn.anri.go.id)';

    public const DEFAULT_REPOSITORIES_URL = 'https://svc-repositories-sikn.anri.go.id';

    public const DEFAULT_CORE_URL = 'https://svc-core-sikn.anri.go.id';

    /** @param list<string> $notes */
    public function __construct(
        public readonly ?string $key,
        public readonly string $repositoriesUrl,
        public readonly string $coreUrl,
        public readonly int $timeout,
        public readonly int $cacheTtl,
        public readonly bool $public,
        public readonly array $notes,
    ) {}

    public static function load(): self
    {
        $config = config('dashboard.sikn_api', []);
        $key = trim((string) ($config['key'] ?? ''));
        $notes = [];
        $repositories = self::address($config['base_url'] ?? null, $key);
        if ($repositories === null && trim((string) ($config['base_url'] ?? '')) !== '') {
            $notes[] = 'SIKN_API_BASE_URL bukan alamat http(s) yang sah atau memuat key, sehingga diabaikan; memakai alamat bawaan layanan repositories.';
        }
        $core = self::address($config['core_url'] ?? null, $key);
        if ($core === null && trim((string) ($config['core_url'] ?? '')) !== '') {
            $notes[] = 'SIKN_API_CORE_URL bukan alamat http(s) yang sah atau memuat key, sehingga diabaikan; memakai alamat bawaan layanan core.';
        }

        return new self(
            $key === '' ? null : $key,
            rtrim($repositories ?? self::DEFAULT_REPOSITORIES_URL, '/'),
            rtrim($core ?? self::DEFAULT_CORE_URL, '/'),
            max(1, (int) ($config['timeout'] ?? 15)),
            max(0, (int) ($config['cache_ttl'] ?? 600)),
            (bool) ($config['public'] ?? false),
            $notes,
        );
    }

    public function configured(): bool
    {
        return $this->key !== null;
    }

    public function url(string $service): string
    {
        return $service === 'core' ? $this->coreUrl : $this->repositoriesUrl;
    }

    private static function address(mixed $value, string $key): ?string
    {
        $value = trim((string) $value);
        if ($value === '' || ! preg_match('~^https?://[^/\s?#]+~i', $value) || ($key !== '' && str_contains($value, $key))) {
            return null;
        }

        return $value;
    }
}
