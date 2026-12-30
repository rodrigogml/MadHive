<script setup lang="ts">
const { size = 24, strokeWidth = 1.75 } = defineProps<{ size?: number | string; strokeWidth?: number | string }>()
</script>

<template>
  <svg class="lucide mh-web-globe" :width="size" :height="size" viewBox="0 0 24 24" fill="none"
    stroke="currentColor" :stroke-width="strokeWidth" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <circle cx="12" cy="12" r="10" />
    <ellipse cx="12" cy="12" rx="4.2" ry="10" />
    <path d="M2 12h20" />
  </svg>
</template>
