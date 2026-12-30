<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, useId, watch } from 'vue'
import { Check, ChevronDown } from '@lucide/vue'

const props = defineProps<{
  label: string
  options: readonly string[]
  placeholder?: string
  required?: boolean
  disabled?: boolean
}>()
const value = defineModel<string>({ required: true })
const id = useId()
const input = ref<HTMLInputElement>()
const list = ref<HTMLElement>()
const expanded = ref(false)
const query = ref('')
const active = ref(-1)
let listeners: AbortController | undefined

function normalize(text: string) {
  return text.normalize('NFD').replace(/\p{M}/gu, '').toLocaleLowerCase().trim()
}

const matches = computed(() => props.options.filter(item => normalize(item).includes(query.value)))

/** O popover fica no diálogo, fora do recorte da área rolável e junto ao campo mesmo com o teclado virtual. */
function locate() {
  const anchor = input.value?.getBoundingClientRect()
  if (!anchor || !list.value) return
  const viewport = window.visualViewport
  const top = viewport?.offsetTop ?? 0
  const bottom = top + (viewport?.height ?? window.innerHeight)
  if (anchor.bottom < top || anchor.top > bottom) return close()
  const above = anchor.top - top
  const below = bottom - anchor.bottom
  const upwards = below < 200 && above > below
  Object.assign(list.value.style, {
    left: anchor.left + 'px',
    width: anchor.width + 'px',
    top: (upwards ? anchor.top - 4 : anchor.bottom + 4) + 'px',
    maxHeight: Math.min(320, (upwards ? above : below) - 12) + 'px',
    transform: upwards ? 'translateY(-100%)' : 'none',
  })
}

function close() {
  listeners?.abort()
  listeners = undefined
  list.value?.hidePopover()
  expanded.value = false
  active.value = -1
  query.value = ''
}

function open() {
  const field = input.value
  const panel = list.value
  if (expanded.value || props.disabled || !field || !panel || !matches.value.length) return
  expanded.value = true
  panel.showPopover()
  listeners = new AbortController()
  const { signal } = listeners
  const outside = (event: Event) => {
    if (!field.parentElement?.contains(event.target as Node)) close()
  }
  document.addEventListener('pointerdown', outside, { signal, capture: true })
  document.addEventListener('focusin', outside, { signal })
  window.addEventListener('resize', locate, { signal })
  window.addEventListener('scroll', locate, { signal, capture: true })
  window.visualViewport?.addEventListener('resize', locate, { signal })
  window.visualViewport?.addEventListener('scroll', locate, { signal })
  field.closest('dialog')?.addEventListener('close', close, { signal })
  locate()
}

function toggle() {
  input.value?.focus()
  if (expanded.value) close()
  else open()
}

function filter(event: Event) {
  const text = (event.target as HTMLInputElement).value
  query.value = normalize(text)
  active.value = -1
  // O texto livre também é válido. Não cubra as ações do formulário após colar um valor completo.
  if (!matches.value.length || props.options.includes(text.trim())) return close()
  open()
  if (list.value) list.value.scrollTop = 0
}

function choose(item: string) {
  value.value = item
  close()
  input.value?.focus({ preventScroll: true })
}

async function keydown(event: KeyboardEvent) {
  if (event.isComposing) return
  if (event.key === 'Tab') return close()
  if (expanded.value && event.key === 'Escape') {
    event.preventDefault()
    event.stopPropagation()
    return close()
  }
  if (expanded.value && event.key === 'Enter') {
    event.preventDefault()
    const item = matches.value[active.value]
    return item === undefined ? close() : choose(item)
  }
  if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return
  event.preventDefault()
  open()
  if (!expanded.value) return
  const last = matches.value.length - 1
  if (event.key === 'ArrowDown') active.value = Math.min(last, active.value + 1)
  else active.value = active.value < 0 ? last : Math.max(0, active.value - 1)
  await nextTick()
  list.value?.children[active.value]?.scrollIntoView({ block: 'nearest' })
}

watch(() => props.disabled, disabled => { if (disabled) close() })
onBeforeUnmount(close)
</script>

<template>
  <div class="field">
    <label :for="id">{{ label }}</label>
    <div class="combo">
      <input :id="id" ref="input" v-model.trim="value" role="combobox" aria-autocomplete="list"
        :aria-expanded="expanded" :aria-controls="id + '-list'" :aria-activedescendant="active < 0 ? undefined : id + '-' + active"
        :disabled="disabled" :required="required" :placeholder="placeholder" autocomplete="off" autocapitalize="none" spellcheck="false"
        @click="open" @input="filter" @keydown="keydown" />
      <button v-if="options.length" type="button" tabindex="-1" :disabled="disabled"
        :aria-label="expanded ? 'Ocultar opções' : 'Mostrar opções'" :aria-expanded="expanded" :aria-controls="id + '-list'"
        @mousedown.prevent @click="toggle">
        <ChevronDown :size="16" aria-hidden="true" />
      </button>
      <div :id="id + '-list'" ref="list" popover="manual" role="listbox" aria-label="Opções disponíveis"
        @toggle="expanded && !list?.matches(':popover-open') && close()">
        <div v-for="(item, index) in matches" :id="id + '-' + index" :key="item" role="option"
          :aria-selected="value === item" :class="{ active: index === active }" @mousedown.prevent @click="choose(item)">
          <span dir="auto"><template v-for="(part, i) in item.split(/(?<=[\\/])/)" :key="i">{{ part }}<wbr></template></span>
          <Check v-if="value === item" :size="16" aria-hidden="true" />
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.combo { position: relative; min-width: 0 }
.combo input { padding-inline-end: var(--control-lg) }
.combo button {
  position: absolute; inset-block: 1px; inset-inline-end: 1px; display: grid; place-items: center;
  width: var(--control-lg); color: var(--muted);
}
.combo button:hover { color: var(--text); background: var(--hover) }
.combo button[aria-expanded="true"] svg { transform: rotate(180deg) }
[role="listbox"] {
  position: fixed; inset: auto; margin: 0; padding: var(--space-1); overflow: auto; overscroll-behavior: contain;
  border-radius: var(--radius-md); border: 1px solid var(--edge); background: var(--raised); color: var(--text);
  box-shadow: var(--shadow-float); font-weight: 400;
}
[role="option"] {
  display: flex; align-items: center; justify-content: space-between; gap: var(--space-2);
  min-height: var(--control-md); padding: var(--space-2) var(--space-2-5);
  border-radius: var(--radius-sm); cursor: pointer; overflow-wrap: anywhere;
}
[role="option"][aria-selected="true"], [role="option"]:hover { background: var(--hover) }
[role="option"] svg { color: var(--accent) }
[role="option"].active { outline: 1px solid var(--accent); outline-offset: -1px }
@media (pointer: coarse) {
  [role="option"] { min-height: 44px }
}
</style>
