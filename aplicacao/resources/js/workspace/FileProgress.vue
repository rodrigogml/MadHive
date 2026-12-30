<script setup lang="ts">
defineProps<{ label: string; value: number; total: number }>()
</script>

<template>
  <div class="file-progress" role="status">
    <span>{{ label }}</span>
    <progress :aria-label="label" :max="total || 1" :value="total ? value : undefined"></progress>
  </div>
</template>

<style scoped>
.file-progress { margin-top: var(--space-3); overflow-wrap: anywhere; font-variant-numeric: tabular-nums }
progress { display: block; width: 100%; margin-top: var(--space-1); accent-color: var(--accent) }
</style>
