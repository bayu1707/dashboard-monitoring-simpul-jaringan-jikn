<script setup lang="ts">
import { computed } from 'vue';
import { ArrowLeft, RefreshCw, SearchX, TriangleAlert } from '@lucide/vue';
import type { NuxtError } from '#app';
import SiteHeader from './components/layout/SiteHeader.vue';

const props = defineProps<{ error: NuxtError }>();
const { demo, pilot, mode, mapSearch } = useInstansiRepository();
const notFound = computed(() => Number(props.error?.statusCode) === 404);
useHead({
  title: computed(() =>
    notFound.value
      ? 'Halaman tidak ditemukan · JIKN'
      : 'Terjadi kesalahan · JIKN',
  ),
});
const mapUrl = computed(() => `/simpul-jaringan${mapSearch.value}`);
// Pesan teknis dari server tidak ditampilkan: pengguna cukup tahu apa yang bisa dilakukan.
// Tautan biasa tetap berfungsi sebelum JavaScript siap; setelah siap, error dibersihkan tanpa muat ulang.
function backToMap() {
  void clearError({ redirect: mapUrl.value });
}
function reload() {
  window.location.reload();
}
</script>

<template>
  <SiteHeader
    :demo="demo"
    :pilot="pilot"
    :database="mode === 'sikn'"
    :development="mode === 'dev'"
    :map-search="mapSearch"
  />
  <main id="konten" class="error-page">
    <section class="error-card" aria-labelledby="error-title">
      <SearchX v-if="notFound" :size="40" aria-hidden="true" />
      <TriangleAlert v-else :size="40" aria-hidden="true" />
      <p class="error-code">{{ notFound ? '404' : error.statusCode || 'Galat' }}</p>
      <h1 id="error-title">
        {{ notFound ? 'Halaman tidak ditemukan' : 'Terjadi kesalahan' }}
      </h1>
      <p>
        {{
          notFound
            ? 'Alamat yang Anda buka tidak ada atau sudah dipindahkan. Silakan kembali ke peta Simpul Jaringan untuk mencari instansi.'
            : 'Halaman belum dapat ditampilkan. Coba muat ulang beberapa saat lagi, atau kembali ke peta Simpul Jaringan.'
        }}
      </p>
      <div class="error-actions">
        <a class="button" :href="mapUrl" @click.prevent="backToMap">
          <ArrowLeft :size="16" aria-hidden="true" />Kembali ke peta Simpul
          Jaringan
        </a>
        <button
          v-if="!notFound"
          class="button secondary"
          type="button"
          @click="reload"
        >
          <RefreshCw :size="16" aria-hidden="true" />Muat ulang
        </button>
      </div>
    </section>
  </main>
</template>

<style scoped>
.error-page {
  display: grid;
  place-items: center;
  min-height: calc(100vh - 160px);
  padding: 48px 20px;
  background: var(--surface-soft);
}
.error-card {
  max-width: 560px;
  padding: 40px 36px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  background: var(--surface);
  box-shadow: var(--shadow);
  color: var(--ink);
  text-align: center;
}
.error-card > svg {
  color: var(--blue);
}
.error-code {
  margin: 12px 0 4px;
  color: var(--muted);
  font-size: 0.9rem;
  font-weight: 700;
  letter-spacing: 0.08em;
}
.error-card h1 {
  margin: 0 0 12px;
  font-size: 1.6rem;
}
.error-card p {
  margin: 0 0 24px;
  color: var(--muted);
  line-height: 1.6;
}
.error-actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 12px;
}
@media (max-width: 480px) {
  .error-card {
    padding: 32px 20px;
  }
  .error-actions .button {
    width: 100%;
    justify-content: center;
  }
}
</style>
