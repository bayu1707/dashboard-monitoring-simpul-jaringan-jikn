<?php

namespace App\Repositories;

use App\Exceptions\InvalidDataset;
use App\Exceptions\SiknUnavailable;
use App\Services\DatasetValidator;
use App\Services\InstitutionContacts;
use App\Services\SiknApiClient;
use Illuminate\Support\Facades\Cache;
use Normalizer;

/**
 * Mode ?data=sikn dengan sumber API SIKN resmi (layanan svc-repositories, hanya GET).
 *
 * Katalog simpul, jenis, kode wilayah, koordinat, kontak, tahun bergabung, landing page, dan
 * statistik berasal dari API. Referensi wilayah dan geometri peta tetap dari katalog dashboard
 * (kode Kemendagri); kode wilayah SIKN dipetakan ke sana berdasarkan kode dan nama.
 */
final class SiknApiRepository
{
    private const REPOSITORY_LIST = '/api/repository';

    /** Provinsi lama di SIKN (34 provinsi) => provinsi hasil pemekaran di peta (38 provinsi). */
    private const PROVINCE_SUCCESSORS = ['91' => ['93', '94', '95'], '92' => ['96']];

    private const JIKN = 'https://jikn.anri.go.id';

    /** Titik di luar semua batas wilayah (pantai/laut) masih diberi kab/kota terdekat bila jaraknya ≤ ±5 km. */
    private const NEAREST_LIMIT = 0.05;

    private const REGION_CACHE_TTL = 2_592_000;

    /** Statistik massal semua simpul (±4 detik di SIKN) cukup diperbarui tiap jam untuk total nasional. */
    private const NATIONAL_CACHE_TTL = 3600;

    private const DEFINITIONS = [
        'jumlahArsip' => 'Jumlah arsip (deskripsi arsip) berstatus published yang tidak dihapus, dari API SIKN (repository-stats).',
        'penciptaArsip' => 'Jumlah pencipta arsip pada arsip berstatus published, dari API SIKN (repository-creators, totalCreators).',
        'kopiDigital' => 'Jumlah objek digital (berkas digital) pada arsip berstatus published, dari API SIKN (repository-stats).',
    ];

    private ?array $snapshot = null;

    private ?array $references = null;

    /** @var array<string, true> */
    private array $ids = [];

    /** @var array<string, list<array>> fitur batas kab/kota per provinsi (memo per request) */
    private array $features = [];

    /** @var array<string, array<string, array|SiknUnavailable|null>> hasil GET detail per simpul (memo per request) */
    private array $prepared = [];

    public function __construct(private SiknApiClient $client, private JsonSnapshotRepository $json, private DatasetValidator $validator) {}

    public function snapshot(): array
    {
        if ($this->snapshot !== null) {
            return $this->snapshot;
        }
        $catalog = $this->client->all('repositories', self::REPOSITORY_LIST);
        $base = $this->json->references('pilot');
        $provincesByCode = array_column($base['provinces'], null, 'id');
        $citiesById = array_column($base['kabKota'], null, 'id');
        $citiesByProvince = [];
        foreach ($base['kabKota'] as $city) {
            $citiesByProvince[$city['provinceId']][] = $city;
        }

        $items = [];
        $kinds = [];
        $counts = ['skipped' => 0, 'noProvince' => 0, 'noCity' => 0, 'mapped' => 0, 'badCoordinates' => 0, 'byCoordinates' => 0];
        $regionCache = $this->regionCache($base);
        $cachedRegions = $regionCache['map'];
        foreach ($catalog['items'] as $row) {
            $id = is_array($row) ? $this->uuid($row['id'] ?? null) : null;
            $name = is_array($row) ? $this->text($row['name'] ?? null) : null;
            if ($id === null || $name === null || isset($this->ids[$id]) || ($row['is_active'] ?? true) === false || ($row['deleted_at'] ?? null) !== null) {
                $counts['skipped']++;

                continue;
            }
            [$province, $city] = $this->region($row, $provincesByCode, $citiesById, $citiesByProvince, $base['provinces']);

            $jenisId = null;
            $type = is_array($row['type'] ?? null) ? $row['type'] : null;
            $typeName = $type ? $this->text($type['name'] ?? null) : null;
            if ($typeName !== null && (is_int($type['id'] ?? null) || is_string($type['id'] ?? null)) && preg_match('/^[A-Za-z0-9_-]{1,40}$/D', (string) $type['id'])) {
                $jenisId = 'sikn-'.$type['id'];
                $kinds[$jenisId] = $typeName;
            }

            $coordinates = $this->coordinates($row['latitude'] ?? null, $row['longitude'] ?? null);
            if ($coordinates === null && ($row['latitude'] ?? null) !== null) {
                $counts['badCoordinates']++;
            }
            $counts['mapped'] += $coordinates !== null ? 1 : 0;
            // API belum menyertakan provinsi/kab-kota: wilayah diambil dari letak koordinat kantor di batas wilayah peta.
            if ($city === null && $coordinates !== null) {
                $point = sprintf('%.6f,%.6f', $coordinates[0], $coordinates[1]);
                $cachedRegions[$point] ??= $this->locate($coordinates[0], $coordinates[1], $base, $citiesById);
                [$pid, $cid] = $cachedRegions[$point];
                $located = $cid !== null ? ($citiesById[$cid] ?? null) : null;
                $locatedProvince = $pid !== null ? ($provincesByCode[$pid] ?? null) : null;
                $sameArea = $province === null || ($locatedProvince !== null && ($locatedProvince['id'] === $province['id'] || in_array($locatedProvince['id'], self::PROVINCE_SUCCESSORS[$province['id']] ?? [], true)));
                if ($sameArea && ($located !== null || $province === null)) {
                    [$province, $city] = [$locatedProvince, $located];
                    $counts['byCoordinates'] += $located !== null ? 1 : 0;
                }
            }
            $counts['noProvince'] += $province === null ? 1 : 0;
            $counts['noCity'] += $province !== null && $city === null ? 1 : 0;

            $item = [
                'id' => $id,
                'name' => $name,
                'kode' => $this->text($row['code'] ?? null),
                'jenisId' => $jenisId,
                'provinceId' => $province['id'] ?? null,
                'kabKotaId' => $city['id'] ?? null,
                'provinceName' => $province['name'] ?? null,
                'kabKotaName' => $city['name'] ?? null,
                'email' => null,
                'phone' => null,
                'status' => null,
                'logoUrl' => null,
                'joinedYear' => null,
                'coordinates' => $coordinates,
                'sourceUpdatedAt' => $this->timestamp($row['updated_at'] ?? null),
                'source' => 'API SIKN — Daftar Simpul Jaringan/Instansi (repository-list); wilayah dipetakan ke referensi peta dashboard.',
            ];
            if ($coordinates !== null) {
                $item['coordinateSource'] = 'API SIKN — koordinat instansi (WGS84)';
            }
            $items[] = $item;
            $this->ids[$id] = true;
        }

        if ($cachedRegions !== $regionCache['map']) {
            $this->saveRegionCache($regionCache['key'], $cachedRegions);
        }
        asort($kinds, SORT_NATURAL | SORT_FLAG_CASE);
        $total = count($items);
        $metadata = [
            'id' => 'sikn-api-'.substr(hash('sha256', json_encode(array_map(fn ($i) => [$i['id'], $i['sourceUpdatedAt']], $items))), 0, 12),
            'datasetKind' => 'api',
            'coverage' => 'full',
            'capturedAt' => $catalog['fetchedAt'],
            'referenceDate' => substr($catalog['fetchedAt'], 0, 10),
            'sources' => [
                'API SIKN (svc-repositories): repository-list, repository-detail, repository-stats, repository-archive-trend, repository-archive-distribution, repository-creators',
                'Referensi dan geometri wilayah peta: katalog dashboard (kode Kemendagri), dipetakan dari kode dan nama wilayah SIKN',
            ],
            'metricDefinitions' => self::DEFINITIONS,
            'nationalTotal' => null,
            'coverageDescription' => sprintf(
                '%d simpul jaringan terdaftar di SIKN; %d berkoordinat, %d tanpa koordinat; %d tanpa provinsi yang cocok dan %d tanpa kabupaten/kota yang cocok di peta.',
                $total, $counts['mapped'], $total - $counts['mapped'], $counts['noProvince'], $counts['noCity'],
            ),
            'verificationNotes' => [
                'Dibaca langsung dari API SIKN resmi dengan metode GET saja; jawaban disimpan sementara '.max(0, $this->client->settings()->cacheTtl).' detik.',
                'Hanya instansi yang sudah selesai proses pendaftaran di SIKN. Statistik menghitung arsip berstatus published (bawaan API).',
                'Koordinat berasal dari SIKN; simpul tanpa koordinat tetap tersedia di Daftar dan pencarian.',
                'Provinsi dan kab/kota ditentukan dari letak koordinat kantor di batas wilayah peta ('.$counts['byCoordinates'].' simpul), karena daftar API belum menyertakan wilayah; bila API menyertakan kode wilayah, kode itu dipakai lebih dulu.'
                    .($counts['badCoordinates'] ? ' '.$counts['badCoordinates'].' koordinat di luar wilayah Indonesia tidak dipakai.' : ''),
            ],
        ];

        $references = [...$base, 'jenisInstansi' => array_map(fn ($id, $name) => ['id' => $id, 'name' => $name], array_keys($kinds), $kinds), 'archiveCategories' => [], 'metadata' => $metadata];
        $snapshot = ['metadata' => $metadata, 'instansi' => $items, 'statistics' => []];
        try {
            $this->validator->snapshot($snapshot, $references, 'api');
        } catch (InvalidDataset $exception) {
            throw new SiknUnavailable('Data API SIKN belum lolos validasi dashboard ('.$exception->reason.').');
        }
        $this->references = $references;

        return $this->snapshot = $snapshot;
    }

    public function references(): array
    {
        $this->snapshot();

        return $this->references;
    }

    /**
     * Ambil semua data detail satu simpul sekaligus (paralel). Ringkas = untuk popup: hanya statistik dan profil;
     * lengkap = juga pencipta, tren, dan distribusi untuk halaman detail.
     */
    public function prepareDetail(string $id, bool $summary): void
    {
        $this->snapshot();
        if (! isset($this->ids[$id])) {
            return;
        }
        $base = '/api/repository/'.$id;
        $requests = ['stats' => ['repositories', $base.'/stats', []], 'profile' => ['repositories', $base, []]];
        if (! $summary) {
            $requests += [
                'creators' => ['repositories', $base.'/creators', ['limit' => 10]],
                'trend' => ['repositories', $base.'/trend', ['granularity' => 'year']],
                'distribution' => ['repositories', $base.'/distribution', ['by' => 'level']],
                'national' => ['repositories', self::REPOSITORY_LIST.'/stats', [], max(self::NATIONAL_CACHE_TTL, $this->client->settings()->cacheTtl)],
            ];
        }
        $this->prepared[$id] = $this->client->getMany($requests);
    }

    public function detailStatistics(string $id): ?array
    {
        $metadata = $this->snapshot()['metadata'];
        if (! isset($this->ids[$id])) {
            return null;
        }
        if (! isset($this->prepared[$id])) {
            $this->prepareDetail($id, false);
        }
        $fetched = $this->prepared[$id];
        if ($fetched['stats'] instanceof SiknUnavailable) {
            throw $fetched['stats'];
        }
        $data = is_array($fetched['stats']['data'] ?? null) ? $fetched['stats']['data'] : [];
        // Bagian tambahan boleh gagal; bagian yang tidak diminta (mode ringkas) juga null.
        $optional = fn (string $name) => is_array($fetched[$name] ?? null) ? $fetched[$name] : null;
        $creators = $optional('creators');
        $trend = $optional('trend');
        $distribution = $optional('distribution');
        $metric = fn (string $key, mixed $value) => ['value' => $this->count($value), 'definition' => $metadata['metricDefinitions'][$key],
            'scope' => 'instansi', 'snapshotId' => $metadata['id'], 'referenceDate' => $metadata['referenceDate']];
        $year = (int) substr($metadata['referenceDate'], 0, 4);

        return [
            'statistik' => [
                'jumlahArsip' => $metric('jumlahArsip', $data['total_archives'] ?? null),
                'penciptaArsip' => $metric('penciptaArsip', $creators['pageSummary']['totalCreators'] ?? null),
                'kopiDigital' => $metric('kopiDigital', $data['total_digital_objects'] ?? null),
            ],
            'trenInput' => $this->series($trend['data']['items'] ?? null, function ($item) use ($year) {
                $period = is_string($item['period'] ?? null) || is_int($item['period'] ?? null) ? (string) $item['period'] : '';

                return preg_match('/^\d{4}$/D', $period) && (int) $period > 0 && (int) $period <= $year
                    ? ['year' => (int) $period, 'count' => $this->count($item['total_archives'] ?? null)] : null;
            }, 'year'),
            'distribusiArsip' => $this->series($distribution['data']['items'] ?? null, function ($item) {
                $label = $this->text($item['name'] ?? null);
                $key = $this->text((string) ($item['code'] ?? $item['category_id'] ?? ''));

                return $label && $key ? ['categoryId' => $key, 'label' => $label, 'count' => $this->count($item['total_archives'] ?? null)] : null;
            }, 'categoryId'),
            'penciptaArsip' => $this->series($creators['data'] ?? null, function ($item) {
                $name = $this->text($item['name'] ?? null);
                $creatorId = $this->text((string) ($item['id'] ?? ''));

                return $name && $creatorId ? ['id' => $creatorId, 'name' => $name, 'count' => $this->count($item['total_archives'] ?? null)] : null;
            }, 'id'),
            'multiCreator' => null,
            'monthlyAdded' => null,
            // Dipindahkan DashboardService ke metadata detail: penyebut "Kontribusi terhadap JIKN".
            'nationalTotal' => $this->nationalTotal($optional('national'), $metric),
        ];
    }

    /**
     * Total arsip terpublikasi seluruh simpul di katalog, dari statistik massal SIKN (/api/repository/stats).
     * Hanya simpul yang ada di katalog dashboard yang dijumlahkan, jadi tiap simpul selalu bagian dari total.
     */
    private function nationalTotal(?array $bulk, callable $metric): ?array
    {
        $rows = is_array($bulk['data'] ?? null) && array_is_list($bulk['data']) ? $bulk['data'] : [];
        $sum = 0;
        $matched = 0;
        foreach ($rows as $row) {
            $id = is_array($row) ? $this->uuid($row['repository_id'] ?? null) : null;
            $count = is_array($row) ? $this->count($row['total_archives'] ?? null) : null;
            if ($id !== null && $count !== null && isset($this->ids[$id])) {
                $sum += $count;
                $matched++;
            }
        }
        if ($matched === 0 || $sum <= 0) {
            return null;
        }

        return [...$metric('jumlahArsip', $sum), 'scope' => 'nasional'];
    }

    /** Kolom tambahan dari detail instansi; digabung ke instansi pada endpoint detail dashboard. */
    public function detailContacts(string $id): ?array
    {
        $metadata = $this->snapshot()['metadata'];
        if (! isset($this->ids[$id])) {
            return null;
        }
        if (! isset($this->prepared[$id]['profile'])) {
            try {
                $this->prepared[$id]['profile'] = $this->client->get('repositories', '/api/repository/'.$id);
            } catch (SiknUnavailable $exception) {
                $this->prepared[$id]['profile'] = $exception;
            }
        }
        $json = is_array($this->prepared[$id]['profile']) ? $this->prepared[$id]['profile'] : null;
        $data = is_array($json['data'] ?? null) ? $json['data'] : null;
        if ($data === null) {
            return ['email' => null, 'phone' => null, 'contactSource' => 'API SIKN — Detail Simpul Jaringan/Instansi',
                'contactVerificationStatus' => 'unavailable', 'contactNotes' => 'Detail instansi belum dapat dibaca dari API SIKN.'];
        }
        $email = InstitutionContacts::email($data['email'] ?? null);
        $phone = InstitutionContacts::phone($data['phone'] ?? null);
        $joined = $this->timestamp($data['joined_at'] ?? null);
        $joinedYear = $joined ? (int) substr($joined, 0, 4) : null;
        $landing = $this->landingUrl($data['landing_page_url'] ?? null);
        $logo = is_string($data['logo'] ?? null) && preg_match('#^https://[^\s]+$#D', $data['logo']) ? $data['logo'] : null;
        $result = [
            'email' => $email,
            'phone' => $phone,
            'contactSource' => 'API SIKN — Detail Simpul Jaringan/Instansi',
            'contactVerificationStatus' => $email !== null || $phone !== null ? 'needs-review' : 'unavailable',
            'contactNotes' => 'Kontak dari profil instansi di SIKN; belum dikonfirmasi sebagai kontak publik terbaru.',
            'logoUrl' => $logo,
            'joinedYear' => $joinedYear !== null && $joinedYear > 0 && $joinedYear <= (int) substr($metadata['referenceDate'], 0, 4) ? $joinedYear : null,
            'joinedYearSource' => 'API SIKN — tanggal bergabung (joined_at)',
        ];
        if ($address = $this->text($data['address'] ?? null)) {
            $result['address'] = $address;
        }
        if ($landing !== null) {
            $result += ['landingPageUrl' => $landing, 'landingPageSource' => 'API SIKN — landing_page_url profil instansi',
                'landingPageVerificationStatus' => 'verified', 'landingPageVerifiedAt' => $metadata['capturedAt']];
        }

        return $result;
    }

    private function series(mixed $items, callable $map, string $key): ?array
    {
        if (! is_array($items) || ! array_is_list($items)) {
            return null;
        }
        $result = [];
        foreach ($items as $item) {
            $value = is_array($item) ? $map($item) : null;
            if ($value !== null && ! isset($result[(string) $value[$key]])) {
                $result[(string) $value[$key]] = $value;
            }
        }

        return array_values($result);
    }

    /**
     * Wilayah peta untuk satu simpul SIKN.
     *
     * Kode SIKN berformat Kemendagri ("31.74"); nol di belakang kadang hilang ("73.1" = 73.10). SIKN masih
     * memakai 34 provinsi, jadi kab/kota di provinsi hasil pemekaran Papua dicari juga di provinsi barunya.
     * Kode hanya dipakai bila namanya juga cocok; yang ragu dibiarkan tanpa wilayah.
     *
     * @return array{0: array|null, 1: array|null}
     */
    private function region(array $row, array $provincesByCode, array $citiesById, array $citiesByProvince, array $provinces): array
    {
        $p = is_array($row['province'] ?? null) ? $row['province'] : [];
        $c = is_array($row['city'] ?? null) ? $row['city'] : [];
        $pCode = is_string($p['code'] ?? null) || is_int($p['code'] ?? null) ? trim((string) $p['code']) : '';
        $province = null;
        $candidate = preg_match('/^\d{2}$/D', $pCode) ? ($provincesByCode[$pCode] ?? null) : null;
        if ($candidate && $this->sameRegion($p['name'] ?? null, $candidate['name'])) {
            $province = $candidate;
        } elseif ($this->text($p['name'] ?? null)) {
            $matches = array_values(array_filter($provinces, fn ($r) => $this->regionKey($r['name']) === $this->regionKey($p['name'])));
            $province = count($matches) === 1 ? $matches[0] : null;
        }
        if ($province === null) {
            return [null, null];
        }

        $cityName = $this->text($c['name'] ?? null);
        $kind = $cityName !== null ? $this->regionKind($cityName) : null;
        $compatible = fn (array $r) => $kind === null || $this->regionKind($r['name']) === null || $this->regionKind($r['name']) === $kind;
        $code = $this->cityCode($c['code'] ?? null);
        $candidate = $code !== null ? ($citiesById[$code] ?? null) : null;
        if ($candidate && $candidate['provinceId'] === $province['id'] && $this->sameRegion($cityName, $candidate['name'], true) && $compatible($candidate)) {
            return [$province, $candidate];
        }
        if ($cityName === null) {
            return [$province, null];
        }
        foreach ([[$province['id']], self::PROVINCE_SUCCESSORS[$province['id']] ?? []] as $scope) {
            $matches = [];
            foreach ($scope as $provinceId) {
                foreach ($citiesByProvince[$provinceId] ?? [] as $r) {
                    if ($this->regionKey($r['name']) === $this->regionKey($cityName) && $compatible($r)) {
                        $matches[] = $r;
                    }
                }
            }
            if (count($matches) === 1) {
                return [$provincesByCode[$matches[0]['provinceId']] ?? $province, $matches[0]];
            }
            if ($matches !== []) {
                break;
            }
        }

        return [$province, null];
    }

    /** "31.74", "73.1" (nol hilang, = 73.10) atau "3174" menjadi ID kab/kota peta. */
    private function cityCode(mixed $code): ?string
    {
        if (! is_string($code) && ! is_int($code)) {
            return null;
        }
        $code = trim((string) $code);
        if (preg_match('/^(\d{2})\.(\d{1,2})$/D', $code, $m)) {
            return $m[1].'.'.str_pad($m[2], 2, '0');
        }

        return preg_match('/^\d{4}$/D', $code) ? substr($code, 0, 2).'.'.substr($code, 2, 2) : null;
    }

    private function sameRegion(mixed $apiName, string $referenceName, bool $allowPrefix = false): bool
    {
        if (! $this->text($apiName)) {
            return true;
        }
        $a = $this->regionKey($apiName);
        $b = $this->regionKey($referenceName);
        if ($a === $b) {
            return true;
        }
        // Dipakai hanya bila kodenya sudah sama: nama referensi peta ada yang terpotong ("Ogan Komering" untuk 16.02 Ogan Komering Ilir).
        if ($allowPrefix) {
            [$short, $long] = mb_strlen($a) <= mb_strlen($b) ? [$a, $b] : [$b, $a];
            if (str_contains($short, ' ') && str_starts_with($long, $short.' ')) {
                return true;
            }
        }
        $longest = max(mb_strlen($a), mb_strlen($b));

        return $longest > 0 && levenshtein($a, $b) / $longest <= 0.2;
    }

    private function regionKind(string $name): ?string
    {
        $n = ' '.mb_strtolower($name).' ';

        return match (true) {
            str_contains($n, ' kota ') => 'kota',
            str_contains($n, ' kabupaten ') || str_contains($n, ' kab ') || str_contains($n, ' kab. ') => 'kabupaten',
            default => null,
        };
    }

    private function regionKey(string $name): string
    {
        $name = class_exists(Normalizer::class) ? Normalizer::normalize($name, Normalizer::FORM_KC) : $name;
        $name = ' '.trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($name))).' ';
        $name = str_replace([' dki ', ' d i ', ' di ', ' kep '], [' daerah khusus ibukota ', ' daerah istimewa ', ' daerah istimewa ', ' kepulauan '], $name);
        $name = preg_replace('/ (provinsi|prov|kabupaten|kab|kota|administrasi|adm|dan) /u', ' ', $name);
        $name = preg_replace('/ (provinsi|prov|kabupaten|kab|kota|administrasi|adm|dan) /u', ' ', $name);

        return trim(preg_replace('/\s+/', ' ', $name));
    }

    /**
     * Provinsi dan kab/kota tempat sebuah titik berada (titik-dalam-poligon pada batas wilayah peta).
     *
     * @return array{0: string|null, 1: string|null} ID provinsi dan kab/kota
     */
    private function locate(float $lat, float $lng, array $base, array $citiesById): array
    {
        $province = null;
        foreach ($base['provinces'] as $candidate) {
            if ($this->inBounds($lat, $lng, $candidate['bounds'] ?? null, 0.01) && $this->inGeometry($lng, $lat, $candidate['geometry'] ?? null)) {
                $province = $candidate;
                break;
            }
        }
        $provinceIds = $province !== null ? [$province['id']]
            : array_column(array_filter($base['provinces'], fn ($p) => $this->inBounds($lat, $lng, $p['bounds'] ?? null, 0.1)), 'id');
        $candidates = [];
        foreach ($provinceIds as $provinceId) {
            foreach ($this->features($provinceId) as $feature) {
                $city = $citiesById[$feature['properties']['id'] ?? ''] ?? null;
                if ($city !== null && $this->inBounds($lat, $lng, $city['bounds'] ?? null, 0.1)) {
                    $candidates[] = [$city, $feature['geometry'] ?? null];
                }
            }
        }
        foreach ($candidates as [$city, $geometry]) {
            if ($this->inGeometry($lng, $lat, $geometry)) {
                return [$city['provinceId'], $city['id']];
            }
        }
        $nearest = null;
        $distance = self::NEAREST_LIMIT;
        foreach ($candidates as [$city, $geometry]) {
            $d = $this->distanceToGeometry($lng, $lat, $geometry);
            if ($d < $distance) {
                [$nearest, $distance] = [$city, $d];
            }
        }

        return $nearest !== null ? [$nearest['provinceId'], $nearest['id']] : [$province['id'] ?? null, null];
    }

    /** @return list<array> */
    private function features(string $provinceId): array
    {
        if (! isset($this->features[$provinceId])) {
            try {
                $this->features[$provinceId] = $this->json->geometry('pilot', $provinceId)['features'] ?? [];
            } catch (InvalidDataset) {
                $this->features[$provinceId] = [];
            }
        }

        return $this->features[$provinceId];
    }

    private function inBounds(float $lat, float $lng, mixed $bounds, float $margin): bool
    {
        return is_array($bounds) && isset($bounds[0][0], $bounds[0][1], $bounds[1][0], $bounds[1][1])
            && $lat >= $bounds[0][0] - $margin && $lat <= $bounds[1][0] + $margin
            && $lng >= $bounds[0][1] - $margin && $lng <= $bounds[1][1] + $margin;
    }

    /** @return list<array> cincin-cincin tiap poligon GeoJSON ([lng, lat]) */
    private function polygons(mixed $geometry): array
    {
        return match (is_array($geometry) ? ($geometry['type'] ?? null) : null) {
            'Polygon' => [$geometry['coordinates']],
            'MultiPolygon' => $geometry['coordinates'],
            default => [],
        };
    }

    private function inGeometry(float $x, float $y, mixed $geometry): bool
    {
        foreach ($this->polygons($geometry) as $rings) {
            if (! is_array($rings) || ! isset($rings[0]) || ! $this->inRing($x, $y, $rings[0])) {
                continue;
            }
            $inHole = false;
            foreach (array_slice($rings, 1) as $ring) {
                if ($this->inRing($x, $y, $ring)) {
                    $inHole = true;
                    break;
                }
            }
            if (! $inHole) {
                return true;
            }
        }

        return false;
    }

    private function inRing(float $x, float $y, array $ring): bool
    {
        $inside = false;
        $n = count($ring);
        for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
            [$xi, $yi] = $ring[$i];
            [$xj, $yj] = $ring[$j];
            if (($yi > $y) !== ($yj > $y) && $x < ($xj - $xi) * ($y - $yi) / (($yj - $yi) ?: 1e-12) + $xi) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }

    /** Jarak terdekat ke garis batas, dalam derajat lintang (bujur diskalakan cos lintang). */
    private function distanceToGeometry(float $x, float $y, mixed $geometry): float
    {
        $k = cos(deg2rad($y));
        $best = INF;
        foreach ($this->polygons($geometry) as $rings) {
            foreach ((array) $rings as $ring) {
                for ($i = 1, $n = count($ring); $i < $n; $i++) {
                    [$x1, $y1] = $ring[$i - 1];
                    [$x2, $y2] = $ring[$i];
                    $dx = ($x2 - $x1) * $k;
                    $dy = $y2 - $y1;
                    $px = ($x - $x1) * $k;
                    $py = $y - $y1;
                    $length = $dx * $dx + $dy * $dy;
                    $t = $length > 0 ? max(0.0, min(1.0, ($px * $dx + $py * $dy) / $length)) : 0.0;
                    $best = min($best, hypot($px - $t * $dx, $py - $t * $dy));
                }
            }
        }

        return $best;
    }

    /** @return array{key: string|null, map: array<string, array{0: string|null, 1: string|null}>} */
    private function regionCache(array $base): array
    {
        if ($this->client->settings()->cacheTtl <= 0) {
            return ['key' => null, 'map' => []];
        }
        $key = 'sikn-api:regions:v1:'.substr(hash('sha256', json_encode([$base['metadata']['id'] ?? null, count($base['kabKota'])])), 0, 16);
        $map = Cache::store('file')->get($key);

        return ['key' => $key, 'map' => is_array($map) ? $map : []];
    }

    private function saveRegionCache(?string $key, array $map): void
    {
        if ($key !== null) {
            Cache::store('file')->put($key, $map, self::REGION_CACHE_TTL);
        }
    }

    private function coordinates(mixed $latitude, mixed $longitude): ?array
    {
        $lat = $this->number($latitude);
        $lng = $this->number($longitude);
        if ($lat === null || $lng === null) {
            return null;
        }
        // Batas kasar wilayah Indonesia; menolak 0,0 dan koordinat tertukar.
        if ($lat < -11.5 || $lat > 6.5 || $lng < 94.5 || $lng > 141.5) {
            return null;
        }

        return [$lat, $lng];
    }

    /** Angka koordinat; API SIKN mengirimkannya sebagai teks ("-2.9186366"). */
    private function number(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return is_finite((float) $value) ? (float) $value : null;
        }

        return is_string($value) && preg_match('/^\s*-?\d{1,3}(?:\.\d+)?\s*$/D', $value) ? (float) trim($value) : null;
    }

    private function landingUrl(mixed $url): ?string
    {
        if (! is_string($url)) {
            return null;
        }
        // API SIKN mengirim path relatif ("/deskripsi-arsip/sj/<slug>") terhadap portal publik JIKN.
        $url = trim($url);
        $url = str_starts_with($url, '/') && ! str_starts_with($url, '//') ? self::JIKN.$url : $url;
        $parsed = parse_url($url);

        return is_array($parsed) && ($parsed['scheme'] ?? null) === 'https' && ($parsed['host'] ?? null) === 'jikn.anri.go.id'
            && ! isset($parsed['user']) && ! isset($parsed['pass']) && ! isset($parsed['port']) && ! isset($parsed['query']) && ! isset($parsed['fragment'])
            && strlen($parsed['path'] ?? '') <= 220
            && preg_match('#^/deskripsi-arsip/sj/(?:[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}|[a-z0-9]+(?:-[a-z0-9]+)*)$#iD', $parsed['path'] ?? '') ? $url : null;
    }

    private function uuid(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $value) ? strtolower($value) : null;
    }

    private function text(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $value = trim(preg_replace('/\s+/u', ' ', $value));

        return $value === '' ? null : $value;
    }

    private function count(mixed $value): ?int
    {
        return is_int($value) && $value >= 0 ? $value : (is_float($value) && $value >= 0 && floor($value) === $value ? (int) $value : null);
    }

    private function timestamp(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $value = trim($value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/D', $value) && strtotime($value) !== false) {
            return $value;
        }
        // API SIKN: "2026-11-23 15:42:57" tanpa zona waktu; hanya tanggalnya yang dipakai agar tidak salah zona.
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T]\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?)?$/D', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return $m[1].'-'.$m[2].'-'.$m[3];
        }

        return null;
    }
}
