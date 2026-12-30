<script setup lang="ts">
const { size = 24, strokeWidth = 1.75 } = defineProps<{ size?: number | string; strokeWidth?: number | string }>()
</script>

<template>
  <svg class="lucide mh-definition-card" :width="size" :height="size" viewBox="0 0 24 24" fill="none"
    stroke="currentColor" :stroke-width="strokeWidth" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <rect x="2" y="4" width="20" height="16" rx="2.5" />
    <path d="m9 7.6 3.8 2.2v4.4L9 16.4l-3.8-2.2V9.8Zm7.2 2.5h2.6m-2.6 3.8h2.6" />
  </svg>
</template>
