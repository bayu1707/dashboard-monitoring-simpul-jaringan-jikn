import { afterEach, describe, expect, it, vi } from 'vitest';
import {
  createApiRepository,
  dataQueryValue,
  defaultDataMode,
  SIKN_DETAIL_TTL_MS,
} from '../app/services/apiRepository';
import { getReturnMapUrl } from '../app/services/session';
import { makeFixture } from './fixtures/data';

describe('Mode database lokal tetap terpisah', () => {
  it('mengirim sumber sikn untuk katalog, detail dan geometri tanpa mengganti ID', async () => {
    const { references, snapshot } = makeFixture();
    references.metadata = { ...references.metadata, datasetKind: 'database', nationalTotal: null };
    const transport = vi.fn(async (raw: string) => {
      const url = new URL(raw);
      expect(url.searchParams.get('mode')).toBe('sikn');
      if (url.pathname.endsWith('reference-data')) return { data: references };
      if (url.pathname.endsWith('institutions')) return { data: snapshot.instansi, metadata: references.metadata, meta: { total: 7, page: 1, perPage: 250, lastPage: 1 } };
      return { data: { instansi: snapshot.instansi[0], metadata: references.metadata } };
    });
    const repository = createApiRepository('http://127.0.0.1/api/v1', 'sikn', transport);
    expect((await repository.getReferenceData()).metadata.datasetKind).toBe('database');
    expect((await repository.listInstansi()).items).toEqual(snapshot.instansi);
    await repository.getInstansiDetail(snapshot.instansi[0].id);
    expect(transport.mock.calls[2][0]).toContain(encodeURIComponent(snapshot.instansi[0].id));
  });

  it('menerima data SIKN dari API (datasetKind api) dengan jenis instansi dari SIKN', async () => {
    const { references, snapshot } = makeFixture();
    references.metadata = { ...references.metadata, datasetKind: 'api', coverage: 'full', nationalTotal: null };
    references.jenisInstansi = [{ id: 'sikn-1', name: 'Lembaga Negara' }];
    references.archiveCategories = [];
    const items = snapshot.instansi.map((item) => ({ ...item, jenisId: 'sikn-1' }));
    const transport = vi.fn(async (raw: string) => {
      const url = new URL(raw);
      if (url.pathname.endsWith('reference-data')) return { data: references };
      return { data: items, metadata: references.metadata, meta: { total: items.length, page: 1, perPage: 250, lastPage: 1 } };
    });
    const repository = createApiRepository('http://127.0.0.1/api/v1', 'sikn', transport);
    const data = await repository.getReferenceData();
    expect(data.metadata.datasetKind).toBe('api');
    expect(data.jenisInstansi).toEqual([{ id: 'sikn-1', name: 'Lembaga Negara' }]);
    expect((await repository.listInstansi()).items).toHaveLength(items.length);
  });

  it('popup meminta data ringkas hanya di mode sikn; mode lain tetap detail lengkap', async () => {
    const { snapshot } = makeFixture();
    const id = snapshot.instansi[0].id;
    const urls: string[] = [];
    const transport = vi.fn(async (raw: string) => {
      urls.push(raw);
      return { data: { instansi: snapshot.instansi[0] } };
    });
    await createApiRepository('http://127.0.0.1/api/v1', 'sikn', transport).getInstansiDetail(id, { summary: true });
    await createApiRepository('http://127.0.0.1/api/v1', 'pilot', transport).getInstansiDetail(id, { summary: true });
    expect(new URL(urls[0]).searchParams.get('ringkas')).toBe('1');
    expect(new URL(urls[1]).searchParams.has('ringkas')).toBe(false);
  });

  it('tampilan bawaan mengikuti NUXT_PUBLIC_DEFAULT_DATA; nilai asing kembali ke pilot', () => {
    expect(defaultDataMode('sikn')).toBe('sikn');
    expect(defaultDataMode('pilot')).toBe('pilot');
    expect(defaultDataMode('dev')).toBe('pilot');
    expect(defaultDataMode(undefined)).toBe('pilot');
  });

  it('URL peta mempertahankan sumber pilihan pengguna, termasuk pilot saat bawaan SIKN', () => {
    // Bawaan SIKN: ?data=pilot tidak boleh hilang (dulu peta kembali ke SIKN).
    expect(dataQueryValue('pilot', 'sikn', 'pilot')).toBe('pilot');
    expect(dataQueryValue('excel', 'sikn', 'excel')).toBe('excel');
    expect(dataQueryValue('sikn', 'sikn')).toBeNull();
    expect(dataQueryValue('sikn', 'sikn', 'sikn')).toBe('sikn');
    // Bawaan pilot: perilaku lama tetap (sikn/excel/dev dibawa, tanpa pilihan URL bersih).
    expect(dataQueryValue('sikn', 'pilot', 'sikn')).toBe('sikn');
    expect(dataQueryValue('dev', 'pilot', 'dev')).toBe('dev');
    expect(dataQueryValue('pilot', 'pilot')).toBeNull();
    // Demo memakai ?demo=1 dan mengalahkan ?data.
    expect(dataQueryValue('demo', 'sikn', 'sikn')).toBeNull();
  });

  it('pilihan ?data=pilot ikut dibawa kembali ke peta saat tampilan bawaan SIKN', () => {
    const { snapshot } = makeFixture();
    const url = new URL(getReturnMapUrl('?data=pilot', snapshot.instansi[0]), 'http://localhost');
    expect(url.searchParams.get('data')).toBe('pilot');
  });

  describe('cache detail mode sikn', () => {
    afterEach(() => {
      vi.useRealTimers();
    });

    it('membuka ulang popup tidak meminta lagi selama masa simpan, lalu meminta ulang setelahnya', async () => {
      vi.useFakeTimers();
      vi.setSystemTime(new Date('2026-12-17T07:00:00Z'));
      const { snapshot } = makeFixture();
      const id = snapshot.instansi[0].id;
      const transport = vi.fn(async () => ({ data: { instansi: snapshot.instansi[0] } }));
      const repository = createApiRepository('http://127.0.0.1/api/v1', 'sikn', transport);
      await repository.getInstansiDetail(id, { summary: true });
      await repository.getInstansiDetail(id, { summary: true });
      expect(transport).toHaveBeenCalledTimes(1);
      // Data ringkas popup tidak dipakai untuk halaman detail lengkap.
      await repository.getInstansiDetail(id);
      expect(transport).toHaveBeenCalledTimes(2);
      vi.setSystemTime(Date.now() + SIKN_DETAIL_TTL_MS + 1);
      await repository.getInstansiDetail(id, { summary: true });
      expect(transport).toHaveBeenCalledTimes(3);
    });

    it('kegagalan tidak disimpan sehingga popup berikutnya mencoba lagi', async () => {
      const { snapshot } = makeFixture();
      const id = snapshot.instansi[0].id;
      const transport = vi
        .fn()
        .mockRejectedValueOnce({ statusCode: 503 })
        .mockResolvedValueOnce({ data: { instansi: snapshot.instansi[0] } });
      const repository = createApiRepository('http://127.0.0.1/api/v1', 'sikn', transport);
      await expect(repository.getInstansiDetail(id, { summary: true })).rejects.toEqual({ statusCode: 503 });
      await expect(repository.getInstansiDetail(id, { summary: true })).resolves.toMatchObject({ instansi: { id } });
      expect(transport).toHaveBeenCalledTimes(2);
    });
  });

  it('kembali dari detail tidak jatuh ke sumber Excel/pilot dan parameter lain tetap disaring', () => {
    const { snapshot } = makeFixture();
    const item = snapshot.instansi[0];
    const url = new URL(getReturnMapUrl('?data=sikn&jenis=asing', item), 'http://localhost');
    expect(url.searchParams.get('data')).toBe('sikn');
    expect(url.searchParams.get('provinsi')).toBe(item.provinceId);
    expect(url.searchParams.get('jenis')).toBeNull();
  });
});
