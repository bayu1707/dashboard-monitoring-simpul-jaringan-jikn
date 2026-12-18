<script setup lang="ts">
import SiteHeader from './components/layout/SiteHeader.vue';
const { demo, pilot, mode, mapSearch } = useInstansiRepository();
</script>
<template>
  <SiteHeader :demo="demo" :pilot="pilot" :database="mode === 'sikn'" :development="mode === 'dev'" :map-search="mapSearch" /><NuxtPage
    :page-key="
      (route) =>
        String(route.query.demo ?? '') +
        ':' +
        String(route.query.data ?? '') +
        ':' +
        route.path
    "
  />
</template>
