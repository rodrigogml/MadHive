<script setup lang="ts">
import { computed } from 'vue'
import type { EditorDiff } from './editorDiff'

const props = defineProps<{ diff: EditorDiff; index: number }>()
const emit = defineEmits<{ jump: [index: number] }>()
// A soma das linhas das duas versões também avança em trechos apenas removidos.
const length = computed(() => Math.max(1, props.diff.a.length + props.diff.b.length - 2))
const positions = computed(() => props.diff.chunks.map(chunk => (chunk.fromA + chunk.fromB) / length.value))
const marks = computed(() => {
  const plus = new Set<number>(), minus = new Set<number>()
  props.diff.chunks.forEach((chunk, i) => {
    const y = Math.floor(positions.value[i] * 998)
    if (chunk.toA > chunk.fromA) minus.add(y)
    if (chunk.toB > chunk.fromB) plus.add(y)
  })
  return [minus, plus].map((items, i) => [...items].map(y => 'M' + i * 5 + ' ' + y + 'h5').join(' '))
})
function jump(event: PointerEvent) {
  const area = event.currentTarget as HTMLElement
  if (event.type === 'pointerdown') area.setPointerCapture(event.pointerId)
  else if (!area.hasPointerCapture(event.pointerId)) return
  const rect = area.getBoundingClientRect()
  const value = (event.clientY - rect.top) / rect.height
  let low = 0, high = positions.value.length - 1
  while (low < high) {
    const mid = (low + high) >> 1
    if ((positions.value[mid] + positions.value[mid + 1]) / 2 < value) low = mid + 1
    else high = mid
  }
  emit('jump', low)
}
</script>

<template>
  <div class="map" role="slider" tabindex="0" aria-label="Mapa de alterações" aria-orientation="vertical"
    aria-valuemin="1" :aria-valuenow="index + 1" :aria-valuemax="positions.length"
    @pointerdown.prevent="jump" @pointermove="jump"
    @keydown.up.prevent="emit('jump', Math.max(0, index - 1))"
    @keydown.down.prevent="emit('jump', Math.min(positions.length - 1, index + 1))"
    @keydown.home.prevent="emit('jump', 0)" @keydown.end.prevent="emit('jump', positions.length - 1)">
    <svg viewBox="0 0 10 1000" preserveAspectRatio="none" aria-hidden="true">
      <path v-for="(mark, i) in marks" :key="i" :d="mark" vector-effect="non-scaling-stroke"
        :stroke="i ? 'var(--green)' : 'var(--red)'" stroke-width="4" />
    </svg>
    <span :style="{ top: 'calc((100% - 12px) * ' + positions[index] + ')' }"></span>
  </div>
</template>

<style scoped>
.map { position: relative; width: 1.125rem; background: var(--surface); cursor: pointer; touch-action: none; border-left: 1px solid var(--line) }
.map:focus-visible { outline-offset: -2px }
svg { height: 100%; width: 100%; position: absolute; inset: 0 }
span { height: 12px; position: absolute; width: 100%; border: 2px solid var(--accent); background: color-mix(in srgb, var(--accent) 15%, transparent) }
@media (pointer: coarse) { .map { width: 1.625rem } }
</style>
