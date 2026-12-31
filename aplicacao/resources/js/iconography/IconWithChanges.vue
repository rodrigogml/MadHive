<script lang="ts">
/** Mantém o nome do comando estável e descreve o estado no botão que recebe foco. */
export function changesHint(title: string, dirty?: boolean) {
  const description = dirty ? 'Alterações não salvas' : undefined
  return { title: description ? title + ' · ' + description : title, 'aria-description': description }
}
</script>

<script setup lang="ts">
defineProps<{ dirty?: boolean }>()
</script>

<template>
  <span class="icon-state" aria-hidden="true">
    <slot />
    <span v-if="dirty" class="changed"></span>
  </span>
</template>

<style scoped>
.icon-state { position: relative; display: inline-grid; place-items: center; flex: none }
.changed {
  position: absolute; top: 0; right: 0; transform: translate(40%, -40%); pointer-events: none;
  width: max(7px, var(--space-2)); aspect-ratio: 1; border-radius: 50%;
  background: var(--red); box-shadow: 0 0 0 1px var(--paper);
}
@media (forced-colors: active) {
  .changed { forced-color-adjust: none; background: Highlight; outline: 1px solid Canvas }
}
</style>
