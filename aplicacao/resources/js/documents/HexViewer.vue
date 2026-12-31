<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { bytePosition, byteRows, type HexContent } from './binaryPreview'

const props = defineProps<{ unavailable: boolean; content: HexContent }>()
const emit = defineEmits<{ request: [page: { offset: number }] }>()
const scroll = ref<HTMLElement>()
const width = ref<4 | 8 | 16 | 32>(16)
const input = ref('')
const target = ref<number>()
const rows = computed(() => byteRows(props.content, width.value))
const end = computed(() => props.content.offset + props.content.bytes.length / 2)
const position = computed(() => bytePosition(input.value, props.content.size))
const outside = computed(() => position.value !== undefined && (position.value < props.content.offset || position.value >= end.value))
const invalid = computed(() => input.value !== '' && position.value === undefined)
const last = computed(() => Math.max(0, Math.ceil(props.content.size / props.content.limit) - 1) * props.content.limit)

function reveal() {
  const root = scroll.value
  if (!root) return
  const hit = root.querySelector('mark')
  if (hit) hit.scrollIntoView({ block: 'center', inline: 'nearest' })
  else root.scrollTop = 0
}

async function jump() {
  const value = position.value
  if (value === undefined || (props.unavailable && outside.value)) return
  target.value = value
  if (outside.value) {
    emit('request', { offset: value - value % props.content.limit })
  } else {
    await nextTick()
    reveal()
  }
}

function page(offset: number) {
  target.value = undefined
  input.value = ''
  emit('request', { offset })
}

watch(() => props.content, () => {
  if (target.value !== undefined && (target.value < props.content.offset || target.value >= end.value)) {
    target.value = undefined
    input.value = ''
  }
  reveal()
}, { flush: 'post' })
const observer = new ResizeObserver(([entry]) => {
  const available = entry.contentRect.width
  if (available) width.value = available >= 1220 ? 32 : available >= 680 ? 16 : available >= 420 ? 8 : 4
})
onMounted(() => { if (scroll.value) observer.observe(scroll.value) })
onBeforeUnmount(() => observer.disconnect())
</script>

<template>
  <section class="hex-viewer" aria-label="Inspeção hexadecimal">
    <div v-if="content.size" class="controls">
      <form @submit.prevent="jump">
        <label>Posição
          <input v-model="input" aria-label="Posição do byte" placeholder="0 ou 0x00" spellcheck="false"
            :aria-invalid="invalid" title="Posição em decimal ou hexadecimal, a partir de zero">
        </label>
        <button type="submit" :disabled="position === undefined || (unavailable && outside)">Ir</button>
      </form>
      <span role="status">{{ content.offset }}–{{ end - 1 }} de {{ content.size }} bytes</span>
      <div class="pages">
        <button type="button" :disabled="unavailable || !content.offset" aria-label="Primeira página" @click="page(0)">«</button>
        <button type="button" :disabled="unavailable || !content.offset" @click="page(content.offset - content.limit)">Anterior</button>
        <button type="button" :disabled="unavailable || end === content.size" @click="page(end)">Próxima</button>
        <button type="button" :disabled="unavailable || end === content.size" aria-label="Última página" @click="page(last)">»</button>
      </div>
      <small v-if="invalid" role="alert">Informe uma posição de 0 a {{ content.size - 1 }} em decimal ou com prefixo 0x.</small>
    </div>
    <div ref="scroll" class="hex-scroll" tabindex="0">
      <p v-if="!content.size" role="status">Este arquivo está vazio.</p>
      <table v-else aria-label="Bytes por posição">
        <thead><tr><th scope="col">Posição</th><th scope="col">Bytes</th><th scope="col">ASCII</th></tr></thead>
        <tbody>
          <tr v-for="row in rows" :key="row.start">
            <th scope="row">{{ row.label }}</th>
            <template v-if="target !== undefined && target >= row.start && target < row.start + width">
              <td v-for="(values, column) in [row.hex, row.ascii]" :key="column">
                <template v-for="(part, i) in values" :key="i">{{ !column && i ? ' ' : '' }}<mark
                  v-if="row.start + i === target">{{ part }}</mark><template v-else>{{ part }}</template></template>
              </td>
            </template>
            <template v-else>
              <td>{{ row.hex.join(' ') }}</td><td>{{ row.ascii.join('') }}</td>
            </template>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>

<style scoped>
.hex-viewer { display: flex; flex-direction: column; flex: 1; min-height: 0; min-width: 0; font-size: var(--font-size-sm) }
.controls, form, label, .pages { display: flex; align-items: center; gap: var(--space-1) }
.controls { gap: var(--space-2); flex-wrap: wrap; background: var(--surface); padding: var(--space-2) var(--space-3); border-bottom: 1px solid var(--line); color: var(--sub) }
form { margin-right: auto }
input, button { padding-inline: var(--space-2); min-height: var(--control-md) }
input { width: 9em; background: var(--paper); border: 1px solid var(--line); border-radius: var(--radius-md); color: var(--text) }
button { color: var(--accent); font-weight: 550 }
button:hover:enabled { background: var(--hover) }
button:disabled { color: var(--muted) }
small { width: 100%; color: var(--text) }
.hex-scroll { flex: 1; overflow: auto; overscroll-behavior: contain; background: var(--paper) }
p { margin: var(--space-4) }
table { border-spacing: 0; width: 100%; text-align: left; font: 0.875rem/1.75 ui-monospace, Consolas, monospace }
thead th { position: sticky; top: 0; background: var(--surface); border-bottom: 1px solid var(--line); font: 550 var(--font-size-sm)/2.3 system-ui }
th, td { padding: 0 var(--space-3); white-space: pre }
th { color: var(--sub); font-weight: 400 }
td { user-select: text }
td + td { color: var(--sub); border-left: 1px solid var(--line) }
tbody th { color: var(--accent); border-right: 1px solid var(--line); width: 1% }
tr:hover, tr:has(mark) { background: var(--wash) }
mark { background: var(--primary); color: var(--on-primary); border-radius: 2px }
@container (max-width: 43rem) {
  .pages { margin-left: auto }
  th, td { padding-inline: var(--space-1-5) }
  table { font-size: .8125rem }
}
@media (pointer: coarse) { button, input { min-height: 40px } }
</style>
