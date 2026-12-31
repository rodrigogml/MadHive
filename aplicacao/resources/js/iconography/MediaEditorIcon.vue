<script setup lang="ts">
const { size = 24, strokeWidth = 1.8 } = defineProps<{ size?: number | string; strokeWidth?: number | string }>()
</script>

<template>
  <svg class="lucide mh-media-editor" :width="size" :height="size" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
    <g fill="none" stroke="currentColor" :stroke-width="strokeWidth" stroke-linecap="round">
      <rect x="3.8" y="2" width="17.7" height="20" rx="2.6" />
      <path d="M2 6.5h3.8M2 12h3.8M2 17.5h3.8" />
    </g>
    <g transform="translate(13 12)">
      <path d="M-3-6.1q1.3.1 2.1 1.8a2.1 2.1 0 0 1 1.8 0Q1.7-6 3-6.1"
        fill="none" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" />
      <circle cy="-3.2" r="1.9" />
      <path d="M-1.7-1.1C-3-3-6.1-4.1-6.1-2c0 2.2 1.8 3.1 3 3.2Q-2.8-.3-1.7-1.1Z
               M1.7-1.1C3-3 6.1-4.1 6.1-2c0 2.2-1.8 3.1-3 3.2Q2.8-.3 1.7-1.1Z" />
      <path d="M-2.2 1.3Q-1.9-.6 0-.6t2.2 1.9ZM-2.35 2.4h4.7l-.4 1.5h-3.9ZM-1.5 5h3L0 7Z" />
    </g>
  </svg>
</template>
