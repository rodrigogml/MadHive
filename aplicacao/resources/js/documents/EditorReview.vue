<script setup lang="ts">
import { computed, onMounted, ref, shallowRef, watch } from 'vue'
import { ArrowDown, ArrowUp, Check, Columns2, ExternalLink, Pilcrow, Rows2, Undo2, WholeWord, X } from '@lucide/vue'
import { restoreChange, reviewPage, type EditorDiff } from './editorDiff'
import type { DocumentComparison } from './useDocumentWindows'
import ReviewPreparation from './ReviewPreparation.vue'
import EditorCommandBar from './EditorCommandBar.vue'
import ReviewMap from './ReviewMap.vue'
import ReviewImages from './ReviewImages.vue'

type DraftReview = { original: string; draft: string; disk?: string; formatted?: string }
const props = defineProps<{ source: DraftReview | DocumentComparison; saving?: boolean }>()
const emit = defineEmits<{ close: []; apply: []; restore: [from: number, to: number, insert: string] }>()
const root = ref<HTMLElement>()
const scroll = ref<HTMLElement>()
const comparison = ref<'original' | 'disk' | 'external'>('original')
const snapshot = computed(() => 'before' in props.source ? props.source : undefined)
const disk = computed(() => 'disk' in props.source ? props.source.disk : undefined)
const preview = computed(() => 'formatted' in props.source && props.source.formatted !== undefined)
const title = computed(() => snapshot.value ? 'Comparação de arquivos' : preview.value ? 'Prévia da formatação' : 'Revisão de alterações')
const sides = computed(() => snapshot.value ? [snapshot.value.before, snapshot.value.after] : [])
const images = computed(() => sides.value.some(side => side.image))
const words = ref(false)
const spaces = ref(false)
const external = ref(false)
const output = ref('')
const externalError = ref('')
const blocked = computed(() => sides.value.some(side => side.notice))
const preparation = computed(() => !!snapshot.value?.preparation && !blocked.value)
const selectedLines = ref(new Set<number>())
function toggleLine(key: number) {
  if (!selectedLines.value.delete(key)) selectedLines.value.add(key)
}
const noChanges = computed(() => {
  if (!snapshot.value) return 'Nenhuma alteração.'
  const { before, after } = snapshot.value
  if (before.text === null && after.text === null) return 'Arquivo ausente nas duas versões.'
  if (before.text === null) return 'Arquivo vazio adicionado.'
  if (after.text === null) return 'Arquivo vazio removido.'
  return 'O conteúdo das duas versões é idêntico.'
})
const result = shallowRef<EditorDiff>()
const failed = ref(false)
const index = ref(0)
const page = ref(0)
const unified = ref(!!snapshot.value)
const versions = computed(() => {
  if ('before' in props.source) {
    const { before, after } = props.source
    return { left: before.label, right: after.label, before: before.text ?? '', after: after.text ?? '' }
  }
  const { original, draft, formatted, disk } = props.source
  if (formatted !== undefined) {
    return { left: 'Rascunho', right: 'Formatado', before: draft, after: formatted }
  }
  if (disk !== undefined) {
    if (comparison.value === 'external') return { left: 'Original', right: 'Disco', before: original, after: disk }
    if (comparison.value === 'disk') return { left: 'Disco', right: 'Rascunho', before: disk, after: draft }
  }
  return { left: 'Original', right: 'Rascunho', before: original, after: draft }
})
const count = computed(() => result.value?.chunks.length ?? 0)
const current = computed(() => result.value && count.value
  ? reviewPage(result.value, versions.value.before, versions.value.after, index.value, page.value, unified.value, words.value, spaces.value)
  : undefined)

onMounted(() => {
  if (snapshot.value) return
  unified.value = root.value!.clientWidth < 680
  root.value!.focus({ preventScroll: true })
})
watch(disk, value => { comparison.value = value === undefined ? 'original' : 'disk' }, { immediate: true })
watch([preview, comparison], () => { index.value = 0 })
watch([external, snapshot], async ([visible, value], _, cleanup) => {
  output.value = ''
  externalError.value = ''
  if (!visible || !value?.external) return
  const controller = new AbortController()
  cleanup(() => controller.abort())
  try {
    const text = await value.external(controller.signal)
    if (!controller.signal.aborted) output.value = text || 'Sem diferenças.'
  } catch (failure) {
    if (!controller.signal.aborted) externalError.value = failure instanceof Error ? failure.message : 'Falha no comparador externo.'
  }
})

function resume(data: EditorDiff) {
  const key = snapshot.value?.positionKey
  if (!key) return
  try {
    const stored = JSON.parse(localStorage.getItem(key) ?? 'null')
    if (!stored || !Number.isInteger(stored.index) || !Number.isInteger(stored.page)) return
    const chunk = data.chunks[stored.index]
    if (!chunk) return
    index.value = stored.index
    const pages = Math.ceil(Math.max(chunk.toA - chunk.fromA, chunk.toB - chunk.fromB) / 100)
    page.value = Math.max(0, Math.min(pages - 1, stored.page))
  } catch { /* O armazenamento do navegador é opcional. */ }
}

watch([index, page, result], () => {
  const key = snapshot.value?.positionKey
  if (!key || !result.value) return
  try { localStorage.setItem(key, JSON.stringify({ index: index.value, page: page.value })) } catch { /* Só nesta aba. */ }
})

// Uma resposta tardia de outra comparação nunca pode oferecer um trecho para restaurar.
watch(versions, ({ before, after }, _, cleanup) => {
  result.value = undefined
  selectedLines.value.clear()
  external.value = false
  failed.value = false
  page.value = 0
  if (snapshot.value) index.value = 0
  if (blocked.value) return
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
      resume(data)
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
  if (snapshot.value || !result.value || !count.value || props.saving || versions.value.right !== 'Rascunho') return
  const change = restoreChange(result.value, versions.value.before, index.value)
  root.value?.focus({ preventScroll: true })
  emit('restore', change.from, change.to, change.insert)
}

function escape(event: KeyboardEvent) {
  if (snapshot.value) return
  event.stopPropagation()
  event.preventDefault()
  emit('close')
}
</script>

<template>
  <section ref="root" class="review" :class="{ snapshot }" :aria-label="title" tabindex="-1" @keydown.esc="escape">
    <EditorCommandBar class="controls">
      <div class="tools">
        <strong :class="{ conflict: disk !== undefined && !preview }">{{ title }}</strong>
        <span v-if="snapshot" class="read-only">{{ preparation ? 'Preparo Git' : 'Somente leitura' }}</span>
        <select v-if="disk !== undefined && !preview" v-model="comparison" aria-label="Versões comparadas">
          <option value="original">Original × Rascunho</option>
          <option value="disk">Disco × Rascunho</option>
          <option value="external">Original × Disco</option>
        </select>
        <div v-if="result && count" class="summary">
          <span class="plus" :aria-label="result.added + ' linhas adicionadas'">+{{ result.added }}</span>
          <span class="minus" :aria-label="result.removed + ' linhas removidas'">−{{ result.removed }}</span>
        </div>
        <div v-if="!blocked || images" class="group layout">
          <button type="button" aria-label="Lado a lado" :aria-pressed="!external && !unified" @click="external = false; unified = false">
            <Columns2 :size="17" />
          </button>
          <button type="button" :aria-label="images ? 'Sobrepor imagens' : 'Unificada'" :aria-pressed="!external && unified" @click="external = false; unified = true">
            <Rows2 :size="17" />
          </button>
          <button v-if="snapshot && !images" type="button" aria-label="Destacar palavras inteiras" :aria-pressed="words" :disabled="external" @click="words = !words">
            <WholeWord :size="17" />
          </button>
          <button v-if="snapshot && !images" type="button" aria-label="Mostrar espaços, tabulações e finais de linha" :aria-pressed="spaces" :disabled="external" @click="spaces = !spaces">
            <Pilcrow :size="17" />
          </button>
          <button v-if="snapshot?.external" type="button" aria-label="Comparador externo autorizado" :aria-pressed="external" @click="external = !external">
            <ExternalLink :size="17" />
          </button>
        </div>
        <button v-if="preview" type="button" class="apply" :disabled="!count || saving" @click="emit('apply')">
          <Check :size="16" /> Aplicar formatação
        </button>
        <button v-if="!snapshot" type="button" :title="preview ? 'Cancelar (Esc)' : 'Voltar à edição (Esc)'"
          :aria-label="preview ? 'Cancelar' : 'Voltar à edição'" @click="emit('close')">
          <X :size="16" /><span :class="{ detail: !preview }">{{ preview ? 'Cancelar' : 'Voltar à edição' }}</span>
        </button>
      </div>
      <div v-if="current && !external" class="tools">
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
        <button v-if="!snapshot && versions.right === 'Rascunho'" type="button" class="restore" :disabled="saving"
          :aria-label="comparison === 'disk' ? 'Usar trecho do disco' : 'Restaurar trecho do original'" @click="restore">
          <Undo2 :size="16" /><span v-if="comparison === 'disk'">Usar<span class="detail"> trecho</span> do disco</span>
          <span v-else>Restaurar<span class="detail"> trecho do original</span></span>
          <span v-if="current.pages > 1">(todas as páginas)</span>
        </button>
      </div>
      <ReviewPreparation v-if="snapshot && preparation && !external" v-model:selected="selectedLines"
        :snapshot="snapshot" :diff="result" :chunk="index" :pages="current?.pages ?? 1" />
    </EditorCommandBar>
    <div v-if="snapshot" class="labels">
      <div v-for="(side, i) in sides" :key="i">
        <span :class="i ? 'plus' : 'minus'">{{ i ? '+' : '−' }}</span> <bdi>{{ side.label }}</bdi>
        <span v-if="side.text === null && !side.notice" class="meta"> · Ausente</span>
        <span v-else-if="side.size !== undefined" class="meta"> · {{ side.size.toLocaleString('pt-BR') }} bytes</span>
        <bdi class="path" :title="side.name">{{ side.name }}</bdi>
      </div>
    </div>
    <div v-else class="labels">
      <div><span class="minus">−</span> {{ versions.left }}</div>
      <div><span class="plus">+</span> {{ versions.right }}</div>
    </div>
    <ReviewImages v-if="images" :sides="sides" :unified="unified" />
    <pre v-else-if="external" class="external" :role="externalError ? 'alert' : 'status'">{{ externalError || output || 'Comparando as cópias…' }}</pre>
    <div v-else-if="blocked" role="status" class="message">
      <template v-for="(side, i) in sides" :key="i">
        <p v-if="side.notice"><bdi>{{ side.label }}</bdi> — {{ side.notice }}</p>
      </template>
    </div>
    <div v-else-if="failed" role="alert" class="message">
      Não foi possível comparar estas versões.<template v-if="!snapshot"> O rascunho foi mantido.</template>
    </div>
    <div v-else-if="!current" role="status" class="message">{{ result ? noChanges : 'Comparando…' }}</div>
    <div v-else class="changes">
      <div ref="scroll" class="rows" :class="{ unified }" tabindex="0" role="region" aria-label="Trecho em revisão">
        <div v-for="(row, i) in current.rows" :key="i" class="row" :class="{ active: row.chunk === index, gap: row.gap }"
          @click="row.chunk !== undefined && (index = row.chunk)">
          <span v-if="row.gap">⋯</span>
          <template v-for="(line, side) in (unified ? [row.left ?? row.right] : [row.left, row.right])" :key="side">
            <div v-if="line" class="line" :class="line.kind">
              <span v-if="preparation" class="gutter">
                <button v-if="line.kind" type="button" :aria-label="'Selecionar linha ' + (line.kind === 'removed' ? 'removida ' : 'adicionada ') + line.number"
                  :aria-pressed="selectedLines.has(line.kind === 'removed' ? -line.number : line.number)"
                  title="Marcar ou desmarcar a linha para o Git" @click="toggleLine(line.kind === 'removed' ? -line.number : line.number)">
                  <Check :size="13" aria-hidden="true" />
                </button>
              </span>
              <span class="number">{{ unified ? row.left?.number : line.number }}</span>
              <span v-if="unified" class="number">{{ row.right?.number }}</span>
              <span class="sign">{{ line.kind === 'removed' ? '−' : line.kind ? '+' : '' }}</span>
              <code><span v-for="(piece, j) in line.pieces" :key="j" :class="{ changed: piece.changed }">{{ spaces ? piece.text.replaceAll(' ', '·').replaceAll('\t', '→   ') : piece.text }}</span><small v-if="line.ending">{{ line.ending }}</small></code>
            </div>
            <div v-else-if="!unified && !row.gap" class="blank"></div>
          </template>
        </div>
      </div>
      <ReviewMap v-if="snapshot && result && count > 1" :diff="result" :index="index" @jump="page = 0; index = $event" />
    </div>
  </section>
</template>

<style scoped>
.review {
  flex: 1; display: flex; flex-direction: column; min-width: 0; min-height: 0;
  container-type: inline-size; background: var(--paper); color: var(--sub); font-variant-numeric: tabular-nums;
}
.review:focus { outline: none }
.changes { flex: 1; min-height: 0; display: flex }
.external { overflow: auto; flex: 1; color: var(--text); font: var(--font-size-sm)/1.6 var(--mono); padding: var(--space-3); margin: 0 }
.controls { padding: var(--space-1) var(--space-2); overflow: auto; flex: none; max-height: 52% }
.tools, .group, .summary, button { display: flex; align-items: center; gap: var(--space-1) }
.tools { flex-wrap: wrap; gap: var(--space-1) var(--space-2) }
.tools + .tools { margin-top: var(--space-1) }
strong { color: var(--text) }
.summary { font: 600 var(--font-size-sm)/1.5 var(--mono); gap: var(--space-2) }
.layout { margin-left: auto; gap: 0 }
.snapshot .layout { flex-wrap: wrap }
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
.snapshot .controls { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-1) }
.snapshot .tools + .tools { margin-top: 0 }
.snapshot .labels { overflow: auto; max-height: 30%; overflow-wrap: anywhere }
.snapshot .path { display: block; white-space: nowrap; overflow: hidden; text-overflow: ellipsis }
.path, .read-only, .meta { font-size: var(--font-size-xs); font-weight: 450; color: var(--muted) }
.message { padding: var(--space-3); text-align: center; color: var(--muted) }
.rows { position: relative; flex: 1; overflow: auto; overscroll-behavior: contain; font: var(--font-size-sm)/1.7 var(--mono) }
.unified .row { grid-template-columns: minmax(0, 1fr) }
.row.gap { display: block; text-align: center; color: var(--muted); background: var(--surface) }
.active > :first-child { box-shadow: inset 3px 0 var(--accent) }
.active > .line:first-child .number:first-child { box-shadow: inset 3px 0 var(--accent) }
.line { display: flex; min-width: 0 }
.gutter { width: 2rem; display: flex; flex: none; justify-content: center; background: var(--surface) }
.gutter button { width: 100%; min-width: 0; min-height: 1.4rem; padding: 0; color: var(--muted); border-radius: 0 }
.gutter button svg { border: 1px solid var(--field-edge); border-radius: 3px; stroke: transparent }
.gutter [aria-pressed=true] svg { background: var(--primary); border-color: var(--primary); stroke: var(--on-primary) }
@media (pointer: coarse) { .gutter button { min-height: 2rem } }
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
  .snapshot .labels { grid-template-columns: minmax(0, 1fr); font-size: var(--font-size-xs) }
  .snapshot .labels > :nth-child(2) { border-left: 0; border-top: 1px solid var(--line) }
  .number { min-width: 3ch }
  .labels > div { padding-inline: var(--space-2) }
  .tools { gap: var(--space-1) }
  .detail, .conflict { display: none }
}
@media (pointer: coarse) {
  button { min-height: 40px; min-width: 40px }
}
</style>
