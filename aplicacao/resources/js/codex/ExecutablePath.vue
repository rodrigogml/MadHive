<script setup lang="ts">
import { onBeforeUnmount, ref, useId, watch } from 'vue'

const props = defineProps<{ path: string }>()
const id = useId()
const trigger = ref<HTMLElement>()
const tooltip = ref<HTMLElement>()
let hold: { timer: number; x: number; y: number } | undefined
let listeners: AbortController | undefined

function cancelHold() {
  window.clearTimeout(hold?.timer)
  hold = undefined
}

function close() {
  cancelHold()
  listeners?.abort()
  tooltip.value?.hidePopover()
}

function show() {
  const anchor = trigger.value
  const tip = tooltip.value
  if (!anchor || !tip || !anchor.getClientRects().length || tip.matches(':popover-open')) return

  tip.showPopover()
  const { top, bottom, right } = anchor.getBoundingClientRect()
  const x = Math.min(right, window.innerWidth - 8) - tip.offsetWidth
  const y = top >= tip.offsetHeight + 8 ? top - tip.offsetHeight : Math.min(bottom, window.innerHeight - tip.offsetHeight - 8)
  tip.style.left = Math.max(8, x) + 'px'
  tip.style.top = Math.max(8, y) + 'px'

  // O popover manual continua visível ao soltar o dedo depois do toque prolongado.
  listeners = new AbortController()
  const { signal } = listeners
  document.addEventListener('pointerdown', event => {
    if (!event.composedPath().includes(tip) && !event.composedPath().includes(anchor)) close()
  }, { signal })
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape') close()
  }, { signal })
  document.addEventListener('scroll', event => {
    if (event.target !== tip) close()
  }, { signal, capture: true })
  window.addEventListener('resize', close, { signal })
}

function startHold(event: PointerEvent) {
  cancelHold()
  if (event.pointerType === 'mouse' || !event.isPrimary) return
  hold = { timer: window.setTimeout(show, 500), x: event.clientX, y: event.clientY }
}

function move(event: PointerEvent) {
  if (hold && Math.hypot(event.clientX - hold.x, event.clientY - hold.y) > 8) cancelHold()
}

watch(() => props.path, close)
onBeforeUnmount(close)
</script>

<template>
  <span class="path" @pointerenter="$event.pointerType === 'mouse' && show()" @pointerleave="$event.pointerType === 'mouse' && close()">
    <span ref="trigger" class="executable-path" tabindex="0" :aria-describedby="id"
      @focus="trigger?.matches(':focus-visible') && show()" @blur="close"
      @pointerdown="startHold" @pointermove="move" @pointercancel="close" @pointerup="cancelHold"
      @contextmenu="hold && $event.preventDefault()">{{ path }}</span>
    <span :id="id" ref="tooltip" role="tooltip" popover="manual">
      <template v-for="(part, index) in path.split(/(?<=[\\/])/)" :key="index">{{ part }}<wbr></template>
    </span>
  </span>
</template>

<style scoped>
.path, .executable-path { display: block }
.executable-path {
  text-align: right; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
  cursor: help; -webkit-touch-callout: none;
}
@media (pointer: coarse) {
  .executable-path { -webkit-user-select: none; user-select: none }
}
[role="tooltip"] {
  position: fixed; inset: auto; margin: 0; width: max-content; max-width: min(30rem, 100vw - 16px);
  max-height: calc(100dvh - 16px); overflow: auto; overflow-wrap: anywhere; white-space: normal;
  text-align: left; font: var(--font-size-xs)/1.5 var(--mono); user-select: text;
  color: var(--text); background: var(--raised); box-shadow: var(--shadow-float);
  border: 1px solid var(--edge); border-radius: var(--radius-md); padding: var(--space-2) var(--space-3);
}
</style>
