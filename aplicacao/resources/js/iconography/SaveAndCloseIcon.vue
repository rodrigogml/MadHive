<script setup lang="ts">
const { size = 24, strokeWidth = 2 } = defineProps<{ size?: number | string; strokeWidth?: number | string }>()
</script>

<template>
  <svg class="lucide mh-save-and-close" :width="size" :height="size" viewBox="0 0 24 24" fill="none"
    stroke="currentColor" :stroke-width="strokeWidth" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <!-- Os traços do disquete terminam antes do círculo para preservar o fundo de cada botão. -->
    <path d="M21 9.6V8.8a2 2 0 0 0-.6-1.4l-3.8-3.8a2 2 0 0 0-1.4-.6H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h4.6" />
    <path d="M7 21v-7a1 1 0 0 1 1-1h2.1M7 3v4a1 1 0 0 0 1 1h7" />
    <g :stroke-width="Number(strokeWidth) * 0.9">
      <circle cx="17.5" cy="17.5" r="5.5" />
      <path d="m15.6 15.6 3.8 3.8m0-3.8-3.8 3.8" />
    </g>
  </svg>
</template>
