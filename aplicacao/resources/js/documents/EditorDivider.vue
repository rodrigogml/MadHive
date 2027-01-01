<script setup lang="ts">
import { computed } from 'vue'
import { splitRatio, type Split } from './editorSplit'

const props = defineProps<{ split: Split }>()
const ratio = defineModel<number>({ required: true })
const vertical = computed(() => props.split === 'vertical')

function move(event: PointerEvent) {
  const handle = event.currentTarget as HTMLElement
  if (!handle.hasPointerCapture(event.pointerId)) return
  const bounds = handle.parentElement!.getBoundingClientRect()
  const fraction = vertical.value ? (event.clientX - bounds.left) / bounds.width : (event.clientY - bounds.top) / bounds.height
  ratio.value = splitRatio(100 * fraction)
}

function resize(event: KeyboardEvent) {
  const directions = vertical.value ? ['ArrowLeft', 'ArrowRight'] : ['ArrowUp', 'ArrowDown']
  if (event.key === 'Home') ratio.value = 20
  else if (event.key === 'End') ratio.value = 80
  else if (event.key === 'Enter') ratio.value = 50
  else if (directions.includes(event.key)) ratio.value = splitRatio(ratio.value + (directions[0] === event.key ? -5 : 5))
  else return
  event.preventDefault()
}
</script>

<template>
  <div role="separator" tabindex="0" aria-label="Redimensionar divisão" :aria-orientation="split"
    :aria-valuenow="ratio" aria-valuemin="20" aria-valuemax="80" title="Arraste para ajustar ou clique duas vezes para centralizar"
    @pointerdown.left="($event.currentTarget as HTMLElement).setPointerCapture($event.pointerId)"
    @pointermove="move" @dblclick="ratio = 50" @keydown="resize"></div>
</template>

<style scoped>
div { flex: none; display: grid; place-items: center; background: var(--surface); touch-action: none; user-select: none }
div::after { content: ''; background: var(--muted); border-radius: var(--radius-sm) }
[aria-orientation=vertical] { width: 9px; cursor: col-resize; border-inline: 1px solid var(--line) }
[aria-orientation=vertical]::after { width: 3px; height: 2rem }
[aria-orientation=horizontal] { height: 9px; cursor: row-resize; border-block: 1px solid var(--line) }
[aria-orientation=horizontal]::after { height: 3px; width: 2rem }
div:is(:hover,:focus-visible,:active) { background: var(--wash); outline-offset: -2px }
div:is(:hover,:focus-visible,:active)::after { background: var(--accent) }
@media (pointer: coarse) {
  [aria-orientation=vertical] { width: 16px }
  [aria-orientation=horizontal] { height: 16px }
}
</style>
