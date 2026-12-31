<script setup lang="ts">
import { onBeforeUnmount, ref, useId } from 'vue'

const id = useId()
const tooltip = ref<HTMLElement>()
let anchor: HTMLButtonElement | undefined
let hold: { id: number; x: number; y: number } | undefined
let timer: number | undefined
let listeners: AbortController | undefined
let consumed: HTMLButtonElement | undefined

function command(event: Event) {
  return event.target instanceof Element ? event.target.closest<HTMLButtonElement>('button:not([role="tab"])') : null
}

function hide() {
  clearTimeout(timer)
  hold = undefined
  listeners?.abort()
  listeners = undefined
  if (anchor?.getAttribute('aria-describedby') === id) anchor.removeAttribute('aria-describedby')
  anchor = undefined
  tooltip.value?.hidePopover()
}

function show() {
  const tip = tooltip.value
  const button = anchor
  if (!tip || !button?.getClientRects().length) return
  const label = button.dataset.hint || button.getAttribute('aria-label')
  if (!label) return
  tip.textContent = label
  if (button.dataset.hint) button.setAttribute('aria-describedby', id)
  tip.showPopover()

  const rect = button.getBoundingClientRect()
  const center = hold?.x ?? rect.left + rect.width / 2
  const above = Math.min(rect.top - 8, hold ? hold.y - 58 : rect.top) - tip.offsetHeight
  const below = Math.max(rect.bottom + 8, hold ? hold.y + 58 : rect.bottom)
  tip.style.left = Math.max(8, Math.min(center - tip.offsetWidth / 2, innerWidth - tip.offsetWidth - 8)) + 'px'
  tip.style.top = Math.max(8, above >= 8 ? above : Math.min(below, innerHeight - tip.offsetHeight - 8)) + 'px'

  if (hold) consumed = button
  listeners = new AbortController()
  const { signal } = listeners
  document.addEventListener('keydown', event => { if (event.key === 'Escape') hide() }, { signal })
  document.addEventListener('scroll', hide, { signal, capture: true })
  window.addEventListener('blur', hide, { signal })
  window.addEventListener('resize', hide, { signal })
}

function hover(event: PointerEvent) {
  if (event.pointerType !== 'mouse' || event.buttons || hold) return
  const button = command(event)
  if (!button || button === anchor) return
  hide()
  anchor = button
  timer = window.setTimeout(show, 350)
}

function leave(event: PointerEvent) {
  if (event.pointerType === 'mouse' && !anchor?.contains(event.relatedTarget as Node | null)) hide()
}

function focus(event: FocusEvent) {
  const button = command(event)
  if (hold || consumed === button || !button?.matches(':focus-visible')) return
  hide()
  anchor = button
  show()
}

function press(event: PointerEvent) {
  hide()
  consumed = undefined
  const button = command(event)
  if (!button || !event.isPrimary || event.button !== 0) return
  anchor = button
  hold = { id: event.pointerId, x: event.clientX, y: event.clientY }
  timer = window.setTimeout(show, 500)
}

function move(event: PointerEvent) {
  if (hold?.id === event.pointerId && Math.hypot(event.clientX - hold.x, event.clientY - hold.y) > 8) hide()
}

// O clique sintetizado pelo navegador chega depois de pointerup, quando a dica já saiu da tela.
function activate(event: MouseEvent) {
  hide()
  if (consumed && consumed === command(event) && event.detail !== 0) {
    event.preventDefault()
    event.stopPropagation()
  }
  consumed = undefined
}

onBeforeUnmount(hide)
</script>

<template>
  <div class="command-bar" @pointerover="hover" @pointerout="leave" @focusin="focus" @focusout="command($event) === anchor && hide()"
    @pointerdown="press" @pointermove="move" @pointercancel="hide" @pointerup="hide"
    @contextmenu="hold && $event.preventDefault()" @click.capture="activate">
    <slot />
    <span :id="id" ref="tooltip" role="tooltip" popover="manual" />
  </div>
</template>

<style scoped>
.command-bar :deep(button) {
  touch-action: manipulation; user-select: none; -webkit-user-select: none; -webkit-touch-callout: none;
}
[role="tooltip"] {
  position: fixed; inset: auto; margin: 0; pointer-events: none; max-width: calc(100vw - 16px);
  padding: var(--space-1-5) var(--space-2-5); border: 1px solid var(--edge); border-radius: var(--radius-md);
  background: var(--raised); color: var(--text); font: 550 var(--font-size-sm)/1.4 var(--sans);
  overflow-wrap: anywhere; box-shadow: var(--shadow-float);
}
</style>
