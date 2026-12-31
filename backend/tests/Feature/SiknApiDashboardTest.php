<?php

namespace Tests\Feature;

use App\Services\SiknApiSettings;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Mode ?data=sikn dengan API SIKN; bentuk jawaban mengikuti contoh di Katalog Modul API SIKN. */
final class SiknApiDashboardTest extends TestCase
{
    private const KEY = 'sikn_kunci_uji_bukan_asli_456';

    private const ANRI = '0b9c6e1e-0000-4000-8000-000000000001';

    private const BUMBU = '0b9c6e1e-0000-4000-8000-000000000002';

    private const PAPUA = '0b9c6e1e-0000-4000-8000-000000000003';

    private const NOPIN = '0b9c6e1e-0000-4000-8000-000000000004';

    private const BOGOR = '0b9c6e1e-0000-4000-8000-000000000005';

    private const MERAUKE = '0b9c6e1e-0000-4000-8000-000000000006';

    private const MAYBRAT = '0b9c6e1e-0000-4000-8000-000000000007';

    private const PANGKEP = '0b9c6e1e-0000-4000-8000-000000000008';

    private const OKI = '0b9c6e1e-0000-4000-8000-00000000000a';

    private const DOCS = '0b9c6e1e-0000-4000-8000-00000000000b';

    private const BANYUASIN = '3d7b7603-8c7f-431f-a1cf-1369f061166a';

    private const DENPASAR = '6916b9b6-dbfe-4bc5-b620-e93a054c12e1';

    private const PESISIR = '0b9c6e1e-0000-4000-8000-00000000000c';

    private const LAUT = '0b9c6e1e-0000-4000-8000-00000000000d';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['dashboard.sikn_api' => ['key' => self::KEY, 'base_url' => null, 'core_url' => null, 'timeout' => 5, 'cache_ttl' => 0, 'public' => false]]);
    }

    private function repository(string $id, string $code, string $name, array $type, ?array $province, ?array $city, mixed $lat, mixed $lng, bool $active = true): array
    {
        return ['id' => $id, 'code' => $code, 'name' => $name, 'type' => $type, 'province' => $province, 'city' => $city,
            'latitude' => $lat, 'longitude' => $lng, 'is_active' => $active, 'deleted_at' => null, 'updated_at' => '2026-11-01T08:00:00.000000Z'];
    }

    private function fakeApi(array $overrides = []): void
    {
        $lembaga = ['id' => 1, 'name' => 'Lembaga Negara'];
        $daerah = ['id' => 7, 'name' => 'Lembaga Kearsipan Daerah Kabupaten'];
        $kabupaten = ['id' => 6, 'name' => 'Pemerintah Kabupaten'];
        $kota = ['id' => 5, 'name' => 'Pemerintah Kota'];
        // Bentuk wilayah mengikuti API core SIKN yang sebenarnya: id internal, code Kemendagri ("31.74", kadang "73.1"), nama kapital.
        $page1 = [
            $this->repository(self::ANRI, 'ANRI', 'Arsip Nasional Republik Indonesia', $lembaga, ['id' => 27530, 'code' => '31', 'name' => 'DKI JAKARTA'], ['id' => 27791, 'code' => '31.74', 'name' => 'KOTA ADM. JAKARTA SELATAN'], -6.2956, 106.8246),
            $this->repository(self::BUMBU, 'TB', 'Dinas Perpustakaan dan Kearsipan Kabupaten Tanah Bumbu', $daerah, ['id' => 64871, 'code' => '63', 'name' => 'KALIMANTAN SELATAN'], ['id' => 66900, 'code' => '63.10', 'name' => 'KAB. TANAH BUMBU'], -3.45, 115.98),
            $this->repository(self::PAPUA, 'PPA', 'Dinas Kearsipan Provinsi Papua', $daerah, ['id' => 94, 'code' => '94', 'name' => 'Papua'], null, null, null),
            $this->repository(self::MERAUKE, 'MRK', 'Dinas Arsip Kabupaten Merauke', $daerah, ['id' => 83096, 'code' => '91', 'name' => 'PAPUA'], ['id' => 83097, 'code' => '91.01', 'name' => 'KAB. MERAUKE'], -8.4932, 140.4018),
            $this->repository(self::MAYBRAT, 'MBR', 'Dinas Arsip Kabupaten Maybrat', $daerah, ['id' => 89213, 'code' => '92', 'name' => 'PAPUA BARAT'], ['id' => 89500, 'code' => '92.1', 'name' => 'KAB. MAYBRAT'], null, null),
        ];
        $page2 = [
            $this->repository(self::NOPIN, 'NP', 'Instansi Koordinat Nol', $daerah, ['id' => 27848, 'code' => '32', 'name' => 'JAWA BARAT'], ['id' => 34000, 'code' => '32.71', 'name' => 'KOTA BOGOR'], 0, 0),
            $this->repository(self::BOGOR, 'KB', 'Dinas Arsip Kabupaten Bogor', $daerah, ['id' => 27848, 'code' => '32', 'name' => 'JAWA BARAT'], ['id' => 34001, 'code' => '3299', 'name' => 'Kabupaten Bogor'], -6.48, 106.85),
            $this->repository(self::PANGKEP, 'PKP', 'Dinas Arsip Kabupaten Pangkep', $daerah, ['id' => 72978, 'code' => '73', 'name' => 'SULAWESI SELATAN'], ['id' => 73500, 'code' => '73.1', 'name' => 'KAB. PANGKAJENE KEPULAUAN'], -4.83, 119.55),
            $this->repository(self::OKI, 'OKI', 'Dinas Arsip Kabupaten Ogan Komering Ilir', $daerah, ['id' => 18536, 'code' => '16', 'name' => 'SUMATERA SELATAN'], ['id' => 18600, 'code' => '16.02', 'name' => 'KAB. OGAN KOMERING ILIR'], null, null),
            // Contoh di dokumentasi memakai kode 4 digit gaya BPS (3171 = Jakarta Selatan): kode beda nama, jadi dicocokkan dengan nama.
            $this->repository(self::DOCS, 'DOC', 'Kantor Arsip Contoh Dokumentasi', $lembaga, ['id' => 31, 'code' => '31', 'name' => 'DKI Jakarta'], ['id' => 3171, 'code' => '3171', 'name' => 'Jakarta Selatan'], null, null),
            // Bentuk daftar API SIKN yang sebenarnya (Desember 2026): province/city null, koordinat berupa teks, updated_at tanpa zona.
            [...$this->repository(self::BANYUASIN, '21607-5', 'Dinas Perpustakaan dan Kearsipan Daerah Kabupaten Banyuasin', $kabupaten, null, null, '-2.9186366', '104.4058811'), 'updated_at' => '2026-11-23 15:42:57'],
            $this->repository(self::DENPASAR, '25171-6', 'Dinas Perpustakaan dan Kearsipan Pemerintah Kota Denpasar', $kota, null, null, '-8.6566588', '115.2201415'),
            $this->repository(self::PESISIR, 'PSR', 'Instansi Titik di Laut Dekat Pantai Jakarta Utara', $lembaga, null, null, '-6.085', '106.80'),
            $this->repository(self::LAUT, 'LAUT', 'Instansi Titik di Tengah Laut Jawa', $lembaga, null, null, '-5.5', '110.0'),
            $this->repository('0b9c6e1e-0000-4000-8000-000000000009', 'OFF', 'Instansi Nonaktif', $daerah, ['id' => 27848, 'code' => '32', 'name' => 'JAWA BARAT'], null, null, null, false),
            ['id' => 'bukan-uuid', 'name' => 'Baris rusak'],
        ];
        $summary = fn ($page) => ['page' => $page, 'limit' => 500, 'total' => 16, 'totalPages' => 2];
        $base = 'https://svc-repositories-sikn.anri.go.id/api/repository';
        Http::fake($overrides + [
            $base.'?page=1&limit=500' => Http::response(['code' => 200, 'message' => 'OK', 'data' => $page1, 'pageSummary' => $summary(1)]),
            $base.'?page=2&limit=500' => Http::response(['code' => 200, 'message' => 'OK', 'data' => $page2, 'pageSummary' => $summary(2)]),
            // Statistik massal semua simpul: penyebut "Kontribusi terhadap JIKN" (id di luar katalog tidak dihitung).
            $base.'/stats' => Http::response(['code' => 200, 'data' => [
                ['repository_id' => self::ANRI, 'total_archives' => 1200, 'total_digital_objects' => 3400],
                ['repository_id' => self::BUMBU, 'total_archives' => 300, 'total_digital_objects' => 10],
                ['repository_id' => '0b9c6e1e-0000-4000-8000-0000000000ee', 'total_archives' => 999999, 'total_digital_objects' => 0],
            ]]),
            $base.'/'.self::ANRI.'/stats' => Http::response(['code' => 200, 'data' => ['repository_id' => self::ANRI, 'total_archives' => 1200, 'total_digital_objects' => 3400, 'definition' => 'published', 'as_of' => '2026-11-18T03:00:00+00:00']]),
            $base.'/'.self::ANRI.'/creators?limit=10' => Http::response(['code' => 200, 'data' => [['id' => '7d0f6c5a-0000-4000-8000-000000000000', 'name' => 'Sekretariat Negara', 'total_archives' => 42]], 'pageSummary' => ['page' => 1, 'limit' => 10, 'total' => 1, 'totalPages' => 1, 'totalCreators' => 5]]),
            $base.'/'.self::ANRI.'/trend?granularity=year' => Http::response(['code' => 200, 'data' => ['repository_id' => self::ANRI, 'granularity' => 'year', 'items' => [['period' => '2025', 'total_archives' => 80], ['period' => '2026', 'total_archives' => 120], ['period' => '2099', 'total_archives' => 1]]]]),
            $base.'/'.self::ANRI.'/distribution?by=level' => Http::response(['code' => 200, 'data' => ['repository_id' => self::ANRI, 'by' => 'level', 'items' => [['category_id' => 1, 'code' => 'fond', 'name' => 'Fond', 'total_archives' => 10]]]]),
            $base.'/'.self::ANRI => Http::response(['code' => 200, 'data' => [
                'id' => self::ANRI, 'name' => 'Arsip Nasional Republik Indonesia', 'address' => 'Jl. Ampera Raya No.7', 'logo' => 'repositories/logo.png',
                'website' => 'https://anri.go.id', 'email' => 'info@anri.go.id', 'phone' => '021-7805851', 'joined_at' => '2023-01-02 10:00:00',
                'landing_page_url' => '/deskripsi-arsip/sj/arsip-nasional-republik-indonesia', 'echo' => self::KEY,
            ]]),
        ]);
    }

    public function test_catalog_maps_sikn_simpul_to_dashboard_regions_and_pins(): void
    {
        $this->fakeApi();

        $response = $this->getJson('/api/v1/institutions?mode=sikn')
            ->assertOk()
            ->assertJsonPath('meta.total', 14)
            ->assertJsonPath('metadata.datasetKind', 'api');
        $items = collect($response->json('data'))->keyBy('id');
        $region = fn (string $id) => [$items[$id]['provinceId'], $items[$id]['kabKotaId']];

        $this->assertSame(['31', '31.74', 'Kota Administrasi Jakarta Selatan'], [$items[self::ANRI]['provinceId'], $items[self::ANRI]['kabKotaId'], $items[self::ANRI]['kabKotaName']]);
        $this->assertSame([-6.2956, 106.8246], $items[self::ANRI]['coordinates']);
        $this->assertSame('sikn-1', $items[self::ANRI]['jenisId']);
        $this->assertSame(['63', '63.10'], $region(self::BUMBU));
        // Kode provinsi 94 bernama "Papua" tidak dipaksa ke 94 Papua Tengah; dicocokkan dengan nama ke 91.
        $this->assertSame(['91', null], $region(self::PAPUA));
        $this->assertNull($items[self::PAPUA]['coordinates']);
        // SIKN masih 34 provinsi: kab/kota hasil pemekaran Papua pindah ke provinsi barunya di peta.
        $this->assertSame(['93', '93.01', 'Papua Selatan'], [...$region(self::MERAUKE), $items[self::MERAUKE]['provinceName']]);
        $this->assertSame(['96', '96.05'], $region(self::MAYBRAT));
        // "73.1" = 73.10; nama referensi peta "Ogan Komering" (terpotong) tetap cocok karena kodenya sama.
        $this->assertSame(['73', '73.10'], $region(self::PANGKEP));
        $this->assertSame(['16', '16.02'], $region(self::OKI));
        // Kode gaya BPS 3171 (beda nama dengan 31.71 Jakarta Pusat) dicocokkan dengan nama ke 31.74.
        $this->assertSame(['31', '31.74'], $region(self::DOCS));
        // Koordinat 0,0 ditolak, kota tetap cocok.
        $this->assertNull($items[self::NOPIN]['coordinates']);
        $this->assertSame(['32', '32.71'], $region(self::NOPIN));
        // Kode tidak dikenal: nama "Kabupaten Bogor" dipilih, bukan "Kota Bogor".
        $this->assertSame(['32', '32.01'], $region(self::BOGOR));
        $this->assertArrayNotHasKey('0b9c6e1e-0000-4000-8000-000000000009', $items->all());
        // Tanpa wilayah dari API: provinsi dan kab/kota dari letak koordinat (teks) di batas wilayah peta.
        $this->assertSame(['16', '16.07'], $region(self::BANYUASIN));
        $this->assertSame([-2.9186366, 104.4058811], $items[self::BANYUASIN]['coordinates']);
        $this->assertSame('2026-11-23', $items[self::BANYUASIN]['sourceUpdatedAt']);
        $this->assertSame(['51', '51.71'], $region(self::DENPASAR));
        // Titik di laut ±1 km dari pantai masuk kab/kota terdekat; titik di tengah laut tidak diberi wilayah, pinnya tetap ada.
        $this->assertSame(['31', '31.72'], $region(self::PESISIR));
        $this->assertSame([null, null], $region(self::LAUT));
        $this->assertEquals([-5.5, 110.0], $items[self::LAUT]['coordinates']);

        $jakarta = $this->getJson('/api/v1/institutions?mode=sikn&provinceId=31&kabKotaId=31.74')->assertOk()->assertJsonPath('meta.total', 2);
        $this->assertContains(self::ANRI, array_column($jakarta->json('data'), 'id'));
        $this->getJson('/api/v1/reference-data?mode=sikn')->assertOk()
            ->assertJsonPath('data.jenisInstansi.0', ['id' => 'sikn-7', 'name' => 'Lembaga Kearsipan Daerah Kabupaten'])
            ->assertJsonPath('data.jenisInstansi.1', ['id' => 'sikn-1', 'name' => 'Lembaga Negara'])
            ->assertJsonPath('data.metadata.datasetKind', 'api');
        $this->getJson('/api/v1/dashboard/statistics?mode=sikn')->assertOk()->assertJsonPath('data.institutions', 14)->assertJsonPath('data.mapped', 9);

        Http::assertSent(fn (ClientRequest $request) => $request->method() === 'GET' && $request->header('X-API-Key') === [self::KEY]
            && $request->header('User-Agent') === [SiknApiSettings::USER_AGENT]);
        Http::assertNotSent(fn (ClientRequest $request) => $request->method() !== 'GET');
    }

    public function test_detail_combines_stats_trend_distribution_creators_and_profile(): void
    {
        $this->fakeApi();

        $response = $this->getJson('/api/v1/institutions/'.self::ANRI.'?mode=sikn')
            ->assertOk()
            ->assertJsonPath('data.statistik.jumlahArsip.value', 1200)
            ->assertJsonPath('data.statistik.kopiDigital.value', 3400)
            ->assertJsonPath('data.statistik.penciptaArsip.value', 5)
            ->assertJsonPath('data.trenInput', [['year' => 2025, 'count' => 80], ['year' => 2026, 'count' => 120]])
            ->assertJsonPath('data.distribusiArsip', [['categoryId' => 'fond', 'label' => 'Fond', 'count' => 10]])
            ->assertJsonPath('data.penciptaArsip.0.name', 'Sekretariat Negara')
            ->assertJsonPath('data.instansi.email', 'info@anri.go.id')
            ->assertJsonPath('data.instansi.phone', '021-7805851')
            ->assertJsonPath('data.instansi.address', 'Jl. Ampera Raya No.7')
            ->assertJsonPath('data.instansi.joinedYear', 2023)
            ->assertJsonPath('data.instansi.logoUrl', null)
            ->assertJsonPath('data.instansi.landingPageUrl', 'https://jikn.anri.go.id/deskripsi-arsip/sj/arsip-nasional-republik-indonesia')
            ->assertJsonPath('data.instansi.landingPageVerificationStatus', 'verified')
            ->assertJsonPath('data.metadata.datasetKind', 'api')
            ->assertJsonPath('data.metadata.nationalTotal.value', 1500)
            ->assertJsonPath('data.metadata.nationalTotal.scope', 'nasional');
        $metadata = $response->json('data.metadata');
        $numerator = $response->json('data.statistik.jumlahArsip');
        // Syarat kartu kontribusi di frontend: definisi, snapshot, dan tanggal acuan sama.
        $this->assertSame([$numerator['definition'], $metadata['id'], $metadata['referenceDate']], [$metadata['nationalTotal']['definition'], $metadata['nationalTotal']['snapshotId'], $metadata['nationalTotal']['referenceDate']]);

        $this->assertStringNotContainsString(self::KEY, $response->getContent());
    }

    public function test_texts_shown_to_visitors_do_not_name_the_source_system(): void
    {
        $this->fakeApi();

        foreach (['institutions/'.self::ANRI, 'institutions', 'reference-data'] as $path) {
            $content = $this->getJson('/api/v1/'.$path.'?mode=sikn')->assertOk()->getContent();
            $this->assertStringNotContainsString('SIKN', $content, $path);
            $this->assertStringNotContainsStringIgnoringCase('real time', $content, $path);
        }
    }

    public function test_full_detail_requests_each_sikn_endpoint_once(): void
    {
        $this->fakeApi();
        $base = 'https://svc-repositories-sikn.anri.go.id/api/repository/'.self::ANRI;

        $this->getJson('/api/v1/institutions/'.self::ANRI.'?mode=sikn')->assertOk()->assertJsonPath('data.statistik.penciptaArsip.value', 5);

        foreach ([$base, $base.'/stats', $base.'/creators?limit=10', $base.'/trend?granularity=year', $base.'/distribution?by=level'] as $url) {
            Http::assertSentCount(2 + 5 + 1); // 2 halaman katalog + 5 endpoint detail + statistik massal
            $this->assertCount(1, Http::recorded(fn (ClientRequest $request) => $request->url() === $url), $url);
        }
    }

    public function test_popup_summary_only_needs_stats_and_profile(): void
    {
        $this->fakeApi();
        $base = 'https://svc-repositories-sikn.anri.go.id/api/repository/'.self::ANRI;

        $this->getJson('/api/v1/institutions/'.self::ANRI.'?mode=sikn&ringkas=1')
            ->assertOk()
            ->assertJsonPath('data.statistik.jumlahArsip.value', 1200)
            ->assertJsonPath('data.statistik.kopiDigital.value', 3400)
            ->assertJsonPath('data.statistik.penciptaArsip.value', null)
            ->assertJsonPath('data.trenInput', null)
            ->assertJsonPath('data.distribusiArsip', null)
            ->assertJsonPath('data.penciptaArsip', null)
            ->assertJsonPath('data.instansi.joinedYear', 2023)
            ->assertJsonPath('data.instansi.landingPageUrl', 'https://jikn.anri.go.id/deskripsi-arsip/sj/arsip-nasional-republik-indonesia')
            ->assertJsonPath('data.metadata.nationalTotal', null);

        Http::assertSentCount(2 + 2);
        Http::assertNotSent(fn (ClientRequest $request) => str_contains($request->url(), '/creators') || str_contains($request->url(), '/trend') || str_contains($request->url(), '/distribution'));
        $this->assertCount(1, Http::recorded(fn (ClientRequest $request) => $request->url() === $base));

        // Mode lain mengabaikan ringkas: detail pilot tetap lengkap seperti sebelumnya.
        $pilotId = $this->getJson('/api/v1/institutions?mode=pilot&per_page=1')->json('data.0.id');
        $this->assertSame(
            $this->getJson('/api/v1/institutions/'.$pilotId.'?mode=pilot')->assertOk()->json(),
            $this->getJson('/api/v1/institutions/'.$pilotId.'?mode=pilot&ringkas=1')->assertOk()->json(),
        );
        $this->getJson('/api/v1/institutions/'.self::ANRI.'?mode=sikn&ringkas=bukan')->assertStatus(422);
    }

    public function test_optional_sections_fail_soft_but_rejected_key_is_reported(): void
    {
        $base = 'https://svc-repositories-sikn.anri.go.id/api/repository/'.self::ANRI;
        $this->fakeApi([$base.'/trend?granularity=year' => Http::response(['code' => 500, 'message' => 'Error'], 500)]);
        $this->getJson('/api/v1/institutions/'.self::ANRI.'?mode=sikn')->assertOk()->assertJsonPath('data.trenInput', null)->assertJsonPath('data.statistik.jumlahArsip.value', 1200);
    }

    public function test_rejected_key_returns_503_with_reason_and_without_key(): void
    {
        Http::fake(['svc-repositories-sikn.anri.go.id/*' => Http::response(['code' => 401, 'message' => 'Unauthorized'], 401)]);

        $response = $this->getJson('/api/v1/institutions?mode=sikn')->assertStatus(503);
        $this->assertStringContainsString('menolak key', $response->json('message'));
        $this->assertStringNotContainsString(self::KEY, $response->getContent());
    }

    public function test_unknown_id_is_404_and_remote_clients_stay_blocked_unless_public(): void
    {
        $this->fakeApi();

        $this->getJson('/api/v1/institutions/0b9c6e1e-0000-4000-8000-0000000000ff?mode=sikn')->assertNotFound();
        $this->withServerVariables(['REMOTE_ADDR' => '10.1.2.3'])->getJson('/api/v1/institutions?mode=sikn')->assertForbidden();
        config(['dashboard.sikn_api.public' => true]);
        $this->withServerVariables(['REMOTE_ADDR' => '10.1.2.3'])->getJson('/api/v1/institutions?mode=sikn')->assertOk();
    }
}
