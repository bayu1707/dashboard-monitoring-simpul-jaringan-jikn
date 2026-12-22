import { computed } from 'vue';
import { createError, useRoute, useRuntimeConfig, useNuxtApp } from '#app';
import {
  createApiRepository,
  dataQueryValue,
  defaultDataMode,
  type DatasetMode,
} from '../services/apiRepository';
import type { InstansiRepository } from '../types/domain';

export function useInstansiRepository() {
  const route = useRoute();
  const config = useRuntimeConfig();
  const app = useNuxtApp();
  // Instance per Nuxt app/request: cache tidak bocor antarpengguna SSR.
  const holder = app as typeof app & {
    _jiknRepositories?: Map<string, InstansiRepository>;
  };
  holder._jiknRepositories ??= new Map();
  const defaultMode = defaultDataMode(config.public.defaultData);
  const mode = computed<DatasetMode>(() =>
    route.query.demo === '1'
      ? 'demo'
      : route.query.data === 'excel'
        ? 'excel'
        : route.query.data === 'dev'
          ? 'dev'
          : route.query.data === 'sikn'
          ? 'sikn'
          : route.query.data === 'pilot'
            ? 'pilot'
            : defaultMode,
  );
  const get = () => {
    const key = `${config.public.apiBase}:${mode.value}`;
    let repository = holder._jiknRepositories!.get(key);
    if (!repository) {
      repository = createApiRepository(
        String(config.public.apiBase),
        mode.value,
        async (url) => {
          const response = await fetch(url, {
            headers: { Accept: 'application/json' },
            signal: AbortSignal.timeout(15000),
          });
          if (!response.ok) {
            // Mode sikn: tampilkan alasan dari backend (key ditolak, API tidak terjangkau, dsb.).
            const reason =
              mode.value === 'sikn' && response.status === 503
                ? await response
                    .json()
                    .then((body: { message?: unknown }) =>
                      typeof body?.message === 'string' ? body.message : null,
                    )
                    .catch(() => null)
                : null;
            // createError (galat HTTP): di produksi Nuxt hanya meneruskan pesan galat jenis ini
            // ke halaman hasil SSR; Error biasa disamarkan menjadi "Internal Server Error".
            throw createError({
              statusCode: response.status,
              message:
                mode.value === 'sikn' && response.status === 503
                  ? (reason ?? 'Mode data SIKN belum tersedia. Periksa SIKN_API_KEY di backend/.env atau salinan database lokal.')
                  : mode.value === 'sikn' && response.status === 403
                    ? 'Mode data SIKN belum aktif di server API. Isi SIKN_API_KEY pada server API lalu deploy ulang.'
                    : `Layanan data belum dapat dimuat (HTTP ${response.status}).`,
            });
          }
          return response.json() as Promise<unknown>;
        },
      );
      holder._jiknRepositories!.set(key, repository);
    }
    return repository;
  };
  // Facade tidak memegang mode lama ketika query sumber berubah.
  const repository: InstansiRepository = {
    getReferenceData: () => get().getReferenceData(),
    listInstansi: (filters) => get().listInstansi(filters),
    getInstansiDetail: (id, options) => get().getInstansiDetail(id, options),
    getKabKotaGeometry: (id) => get().getKabKotaGeometry!(id),
  };
  return {
    repository,
    mode,
    defaultMode,
    /** Query untuk tautan ke peta yang mempertahankan sumber data yang sedang dipakai. */
    mapSearch: computed(() => {
      if (mode.value === 'demo') return '?demo=1';
      const source = dataQueryValue(mode.value, defaultMode, route.query.data);
      return source ? `?data=${source}` : '';
    }),
    demo: computed(() => mode.value === 'demo'),
    pilot: computed(() => mode.value === 'pilot'),
    query: computed(() =>
      route.fullPath.includes('?')
        ? route.fullPath.slice(route.fullPath.indexOf('?'))
        : '',
    ),
  };
}
