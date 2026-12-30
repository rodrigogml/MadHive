<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue'

const props = defineProps<{ text: string; numbers: boolean; wrap: boolean }>()
const area = ref<HTMLElement>()
const source = ref<HTMLElement>()
const text = computed(() => props.text.replace(/\r\n?/g, '\n'))
const starts = computed(() => {
  const offsets = [0]
  for (let index = text.value.indexOf('\n'); index !== -1; index = text.value.indexOf('\n', index + 1)) {
    if (index + 1 < text.value.length) offsets.push(index + 1)
  }
  return offsets
})
const labels = shallowRef<{ number: number; top: number }[]>([])
const observer = new ResizeObserver(measure)

// Um único nó de texto preserva a seleção e a cópia. Só as linhas visíveis ganham números na margem.
function measure() {
  const viewport = area.value
  const pre = source.value
  const node = pre?.firstChild
  if (!props.numbers || !viewport?.clientHeight || !pre || !node) return
  const lines = starts.value
  const range = document.createRange()
  const bounds = viewport.getBoundingClientRect()
  const { top: origin, height: fullHeight } = pre.getBoundingClientRect()
  const height = props.wrap ? parseFloat(getComputedStyle(pre).lineHeight) : fullHeight / lines.length
  const characterTop = (index: number) => {
    range.setStart(node, index)
    range.setEnd(node, index + 1)
    return range.getBoundingClientRect().top
  }
  const first = props.wrap ? characterTop(0) : 0
  const top = (line: number) => {
    if (!props.wrap || line === 0) return line * height
    return characterTop(lines[line]) - first
  }
  let start = 0
  let end = lines.length
  while (start < end) {
    const mid = Math.floor((start + end) / 2)
    if (origin + top(mid) + height < bounds.top) start = mid + 1
    else end = mid
  }
  const visible = []
  for (let i = start; i < lines.length; i++) {
    const y = top(i)
    if (origin + y > bounds.bottom) break
    visible.push({ number: i + 1, top: y })
  }
  labels.value = visible
}

watch([text, () => props.wrap, () => props.numbers], measure, { flush: 'post' })
onMounted(() => {
  observer.observe(area.value!)
  observer.observe(source.value!)
})
onBeforeUnmount(() => observer.disconnect())
</script>

<template>
  <div ref="area" class="text-viewer" tabindex="0" role="region" aria-label="Texto original" @scroll.passive="measure">
    <div v-if="numbers" class="numbers" aria-hidden="true" :style="{ width: Math.max(3, String(starts.length).length + 1) + 'ch' }">
      <span v-for="line in labels" :key="line.number" :style="{ top: line.top + 'px' }">{{ line.number }}</span>
    </div>
    <pre ref="source" :class="{ wrap }">{{ text }}</pre>
  </div>
</template>

<style scoped>
.text-viewer {
  display: flex; flex: 1; align-items: flex-start; min-height: 0; padding: var(--space-4);
  overflow: auto; overscroll-behavior: contain; outline-offset: -2px; font: var(--font-size-base)/1.7 var(--mono);
}
pre { flex: 1; margin: 0; font: inherit; tab-size: 4; white-space: pre }
pre.wrap { white-space: pre-wrap; overflow-wrap: anywhere; min-width: 0 }
.numbers {
  flex: none; position: relative; margin-right: var(--space-3); color: var(--muted);
  user-select: none; pointer-events: none; font-variant-numeric: tabular-nums;
}
.numbers span { position: absolute; right: 0; padding-right: 1ch; border-right: 1px solid var(--line) }
@container (max-width: 36rem) {
  .text-viewer { padding: var(--space-3); font-size: var(--font-size-sm) }
}
</style>
