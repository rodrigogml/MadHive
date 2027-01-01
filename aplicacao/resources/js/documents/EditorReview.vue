<script setup lang="ts">
import { computed, onMounted, ref, shallowRef, watch } from 'vue'
import { ArrowDown, ArrowUp, Check, Columns2, Rows2, Undo2, X } from '@lucide/vue'
import { restoreChange, reviewPage, type EditorDiff } from './editorDiff'

const props = defineProps<{
  original: string; draft: string; disk?: string; formatted?: string; saving?: boolean
}>()
const emit = defineEmits<{ close: []; apply: []; restore: [from: number, to: number, insert: string] }>()
const root = ref<HTMLElement>()
const scroll = ref<HTMLElement>()
const comparison = ref<'original' | 'disk' | 'external'>('original')
const preview = computed(() => props.formatted !== undefined)
const title = computed(() => preview.value ? 'Prévia da formatação' : 'Revisão de alterações')
const result = shallowRef<EditorDiff>()
const failed = ref(false)
const index = ref(0)
const page = ref(0)
const unified = ref(false)
const versions = computed(() => {
  if (props.formatted !== undefined) {
    return { left: 'Rascunho', right: 'Formatado', before: props.draft, after: props.formatted }
  }
  if (props.disk !== undefined) {
    if (comparison.value === 'external') return { left: 'Original', right: 'Disco', before: props.original, after: props.disk }
    if (comparison.value === 'disk') return { left: 'Disco', right: 'Rascunho', before: props.disk, after: props.draft }
  }
  return { left: 'Original', right: 'Rascunho', before: props.original, after: props.draft }
})
const count = computed(() => result.value?.chunks.length ?? 0)
const current = computed(() => result.value && count.value
  ? reviewPage(result.value, versions.value.before, versions.value.after, index.value, page.value, unified.value)
  : undefined)

onMounted(() => {
  unified.value = root.value!.clientWidth < 680
  root.value!.focus({ preventScroll: true })
})
watch(() => props.disk, value => { comparison.value = value === undefined ? 'original' : 'disk' }, { immediate: true })
watch([preview, comparison], () => { index.value = 0 })

// Uma resposta tardia de outra comparação nunca pode oferecer um trecho para restaurar.
watch(versions, ({ before, after }, _, cleanup) => {
  result.value = undefined
  failed.value = false
  page.value = 0
  const controller = new AbortController()
  cleanup(() => controller.abort())
  try {
    const worker = new Worker(new URL('./editorDiff.worker.ts', import.meta.url), { type: 'module' })
    const timer = setTimeout(fail, 6000)
    controller.signal.addEventListener('abort', () => {
      clearTimeout(timer)
      worker.terminate()
    })
    function fail() {
      if (!controller.signal.aborted) failed.value = true
      controller.abort()
    }
    worker.onerror = event => { event.preventDefault(); fail() }
    worker.onmessage = ({ data }: MessageEvent<EditorDiff>) => {
      if (controller.signal.aborted) return
      controller.abort()
      index.value = Math.min(index.value, Math.max(0, data.chunks.length - 1))
      result.value = data
    }
    worker.postMessage([before, after])
  } catch {
    controller.abort()
    failed.value = true
  }
}, { immediate: true })

watch(current, () => {
  const area = scroll.value
  const selected = area?.querySelector<HTMLElement>('.active')
  if (area && selected) area.scrollTop = Math.max(0, selected.offsetTop - area.clientHeight / 3)
}, { flush: 'post' })

function move(step: number) {
  page.value = 0
  index.value = (index.value + step + count.value) % count.value
}

function restore() {
  if (!result.value || !count.value || props.saving || versions.value.right !== 'Rascunho') return
  const change = restoreChange(result.value, versions.value.before, index.value)
  root.value?.focus({ preventScroll: true })
  emit('restore', change.from, change.to, change.insert)
}
</script>

<template>
  <section ref="root" class="review" :aria-label="title" tabindex="-1" @keydown.esc.stop.prevent="emit('close')">
    <div class="controls">
      <div class="tools">
        <strong :class="{ conflict: disk !== undefined && !preview }">{{ title }}</strong>
        <select v-if="disk !== undefined && !preview" v-model="comparison" aria-label="Versões comparadas">
          <option value="original">Original × Rascunho</option>
          <option value="disk">Disco × Rascunho</option>
          <option value="external">Original × Disco</option>
        </select>
        <div v-if="result && count" class="summary">
          <span class="plus" :aria-label="result.added + ' linhas adicionadas'">+{{ result.added }}</span>
          <span class="minus" :aria-label="result.removed + ' linhas removidas'">−{{ result.removed }}</span>
        </div>
        <div class="group layout">
          <button type="button" aria-label="Lado a lado" title="Lado a lado" :aria-pressed="!unified" @click="unified = false">
            <Columns2 :size="17" />
          </button>
          <button type="button" aria-label="Unificada" title="Unificada" :aria-pressed="unified" @click="unified = true">
            <Rows2 :size="17" />
          </button>
        </div>
        <button v-if="preview" type="button" class="apply" :disabled="!count || saving" @click="emit('apply')">
          <Check :size="16" /> Aplicar formatação
        </button>
        <button type="button" :title="preview ? 'Cancelar (Esc)' : 'Voltar à edição (Esc)'"
          :aria-label="preview ? 'Cancelar' : 'Voltar à edição'" @click="emit('close')">
          <X :size="16" /><span :class="{ detail: !preview }">{{ preview ? 'Cancelar' : 'Voltar à edição' }}</span>
        </button>
      </div>
      <div v-if="current" class="tools">
        <div class="group">
          <button type="button" title="Alteração anterior" aria-label="Alteração anterior" :disabled="count < 2" @click="move(-1)">
            <ArrowUp :size="16" />
          </button>
          <output>Alteração {{ index + 1 }} de {{ count }}</output>
          <button type="button" title="Próxima alteração" aria-label="Próxima alteração" :disabled="count < 2" @click="move(1)">
            <ArrowDown :size="16" />
          </button>
        </div>
        <div v-if="current.pages > 1" class="group">
          <button type="button" aria-label="Página anterior" :disabled="!page" @click="page--">‹</button>
          <output>Página {{ page + 1 }} de {{ current.pages }}</output>
          <button type="button" aria-label="Próxima página" :disabled="page + 1 >= current.pages" @click="page++">›</button>
        </div>
        <button v-if="versions.right === 'Rascunho'" type="button" class="restore" :disabled="saving"
          :aria-label="comparison === 'disk' ? 'Usar trecho do disco' : 'Restaurar trecho do original'" @click="restore">
          <Undo2 :size="16" /><span v-if="comparison === 'disk'">Usar<span class="detail"> trecho</span> do disco</span>
          <span v-else>Restaurar<span class="detail"> trecho do original</span></span>
          <span v-if="current.pages > 1">(todas as páginas)</span>
        </button>
      </div>
    </div>
    <div class="labels">
      <div><span class="minus">−</span> {{ versions.left }}</div>
      <div><span class="plus">+</span> {{ versions.right }}</div>
    </div>
    <div v-if="failed" role="alert" class="message">Não foi possível comparar estas versões. O rascunho foi mantido.</div>
    <div v-else-if="!current" role="status" class="message">{{ result ? 'Nenhuma alteração.' : 'Comparando…' }}</div>
    <div v-else ref="scroll" class="rows" :class="{ unified }" tabindex="0" role="region" aria-label="Trecho em revisão">
      <div v-for="(row, i) in current.rows" :key="i" class="row" :class="{ active: row.chunk === index, gap: row.gap }"
        @click="row.chunk !== undefined && (index = row.chunk)">
        <span v-if="row.gap">⋯</span>
        <template v-for="(line, side) in (unified ? [row.left ?? row.right] : [row.left, row.right])" :key="side">
          <div v-if="line" class="line" :class="line.kind">
            <span class="number">{{ unified ? row.left?.number : line.number }}</span>
            <span v-if="unified" class="number">{{ row.right?.number }}</span>
            <span class="sign">{{ line.kind === 'removed' ? '−' : line.kind ? '+' : '' }}</span>
            <code><span v-for="(piece, j) in line.pieces" :key="j" :class="{ changed: piece.changed }">{{ piece.text }}</span><small v-if="line.ending">{{ line.ending }}</small></code>
          </div>
          <div v-else-if="!unified && !row.gap" class="blank"></div>
        </template>
      </div>
    </div>
  </section>
</template>

<style scoped>
.review {
  flex: 1; display: flex; flex-direction: column; min-width: 0; min-height: 0;
  container-type: inline-size; background: var(--paper); color: var(--sub); font-variant-numeric: tabular-nums;
}
.review:focus { outline: none }
.controls { padding: var(--space-1) var(--space-2); overflow: auto; flex: none; max-height: 52% }
.tools, .group, .summary, button { display: flex; align-items: center; gap: var(--space-1) }
.tools { flex-wrap: wrap; gap: var(--space-1) var(--space-2) }
.tools + .tools { margin-top: var(--space-1) }
strong { color: var(--text) }
.summary { font: 600 var(--font-size-sm)/1.5 var(--mono); gap: var(--space-2) }
.layout { margin-left: auto; gap: 0 }
select { width: auto; max-width: 100%; min-height: var(--control-md); padding-block: var(--space-1) }
button { min-width: var(--control-md); min-height: var(--control-md); justify-content: center; padding-inline: var(--space-1-5) }
button:enabled:hover { background: var(--hover); color: var(--text) }
button[aria-pressed="true"], .restore { color: var(--accent); background: var(--wash) }
.restore { margin-left: auto; flex-wrap: wrap; max-width: 100% }
.apply:enabled { background: var(--primary); color: var(--on-primary) }
.plus { color: var(--green) }
.minus { color: var(--red) }
.labels, .row { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)) }
.labels { font-weight: 600; border-block: 1px solid var(--line); background: var(--surface) }
.labels > div { padding: var(--space-1) var(--space-3) }
.labels > :nth-child(2), .row > :nth-child(2) { border-left: 1px solid var(--line) }
.message { padding: var(--space-3); text-align: center; color: var(--muted) }
.rows { position: relative; flex: 1; overflow: auto; overscroll-behavior: contain; font: var(--font-size-sm)/1.7 var(--mono) }
.unified .row { grid-template-columns: minmax(0, 1fr) }
.row.gap { display: block; text-align: center; color: var(--muted); background: var(--surface) }
.active > :first-child { box-shadow: inset 3px 0 var(--accent) }
.active > .line:first-child .number:first-child { box-shadow: inset 3px 0 var(--accent) }
.line { display: flex; min-width: 0 }
.number, .sign { user-select: none; text-align: right; flex: none }
.number { min-width: 5ch; padding-left: 1ch; color: var(--muted); background: var(--surface) }
.sign { color: var(--ink); width: 2ch; font-weight: 700 }
code { min-width: 0; font: inherit; color: var(--text); white-space: pre-wrap; overflow-wrap: anywhere; padding-inline: 1ch }
.blank { background: var(--surface) }
.added { --ink: var(--green) }
.removed { --ink: var(--red) }
.added, .removed { background: color-mix(in srgb, var(--ink) 11%, var(--paper)) }
.changed, small { background: color-mix(in srgb, var(--ink) 24%, transparent) }
small { color: var(--ink); font-size: .8em; margin-left: 1ch; padding-inline: .35ch; user-select: none }
@container (max-width: 38rem) {
  .tools, .rows { font-size: var(--font-size-xs) }
  .number { min-width: 3ch }
  .labels > div { padding-inline: var(--space-2) }
  .tools { gap: var(--space-1) }
  .detail, .conflict { display: none }
}
@media (pointer: coarse) {
  button { min-height: 40px; min-width: 40px }
}
</style>
