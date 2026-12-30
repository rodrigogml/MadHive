<script setup lang="ts">
const { size = 24, strokeWidth = 1.75 } = defineProps<{ size?: number | string; strokeWidth?: number | string }>()
</script>

<template>
  <svg class="lucide mh-control-scale" :width="size" :height="size" viewBox="0 0 24 24" fill="none"
    stroke="currentColor" :stroke-width="strokeWidth" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <rect x="2" y="14" width="7" height="7" rx="1.5" />
    <rect x="12" y="3" width="10" height="10" rx="2.3" />
    <path d="m3 10 5-5M3.7 5H8v4.3" />
  </svg>
</template>
