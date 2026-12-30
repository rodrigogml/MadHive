<script setup lang="ts">
const { size = 24, strokeWidth = 1.8 } = defineProps<{ size?: number | string; strokeWidth?: number | string }>()
</script>

<template>
  <svg class="lucide mh-folder-move" :width="size" :height="size" viewBox="0 0 24 24" fill="none"
    stroke="currentColor" :stroke-width="strokeWidth" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <path d="M18 9V7a2 2 0 0 0-2-2h-5L9 3H4a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-1" />
    <path d="M12 13h10m-4-4 4 4-4 4" />
  </svg>
</template>
