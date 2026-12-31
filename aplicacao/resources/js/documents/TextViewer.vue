<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue'
import type { Fold, HighlightSpan, Span } from './analysis/types'
import { colorSpans } from './textColors'
import { firstIndex, textChunks, textPositions } from './textPositions'
import { foldGroups, generatedAt, lineAt, projectText } from './textProjection'

const props = withDefaults(defineProps<{
  text: string; numbers: boolean; wrap: boolean; marks: boolean; active?: boolean; firstLine?: number; formatted?: boolean
  highlights?: HighlightSpan[]; generated?: Span[]; folds?: Fold[]; collapsed?: ReadonlySet<number>
}>(), { active: true, firstLine: 1 })
const emit = defineEmits<{ toggleFold: [id: number] }>()
const area = ref<HTMLElement>()
const source = ref<HTMLElement>()
const complete = computed(() => textPositions(props.text))
const positions = computed(() => projectText(complete.value, props.folds, props.collapsed))
const groups = computed(() => foldGroups(positions.value, props.folds ?? []))
const tokens = computed(() => {
  const spans = props.highlights ?? []
  const view = positions.value
  return view.hidden.length ? spans.filter(span => !view.containing(span.from)) : spans
})
const hasNbsp = computed(() => props.text.includes('\u00a0'))
const hasZwsp = computed(() => props.text.includes('\u200b'))
type LineLabel = { number: number; top: number; folds?: Fold[] }
const labels = shallowRef<LineLabel[]>([])
const controls = computed(() => labels.value.filter((line): line is LineLabel & { folds: Fold[] } => !!line.folds))
const placeholders = shallowRef<{ fold: Fold; top: number; left: number }[]>([])
const highlighted = shallowRef<{ line: number; index: number; top: number; height: number }>()
type Mark = NonNullable<ReturnType<typeof positions.value.markAt>>
const markers = shallowRef<{ offset: number; type: Mark; top: number; left: number; generated: boolean }[]>([])
const gutter = computed(() => Math.max(3, String(props.firstLine + complete.value.lines.length - 1).length + 1) + 'ch')
const colors = new Map<string, Range[]>()
type Cue = 'document-match' | 'document-target'
const cues = new Map<Cue, { range: Range; span: Span }>()
let starts: number[] = []
let nodes: Text[] = []
let frame: number | undefined

/** Particiona só o DOM, sem inserir separadores entre os nós, mesmo em linhas minificadas. */
function display(previous?: typeof positions.value) {
  const view = positions.value
  const same = previous?.source === view.source
  if (same && !previous.hidden.length && !view.hidden.length) return schedule()
  const selection = same ? selected(previous) : undefined
  const previousCues = same ? [...cues] : []
  const line = same ? highlighted.value?.line : undefined
  clearMatch()
  clearColors()
  if (!same) {
    markers.value = []
    labels.value = []
    placeholders.value = []
  }
  const { text } = view
  starts = textChunks(text)
  nodes = starts.map((start, i) => document.createTextNode(text.slice(start, starts[i + 1])))
  source.value!.replaceChildren(...nodes)
  if (selection) {
    const from = view.displayOffset(selection.from)
    const to = view.displayOffset(selection.to, true)
    const range = locate(document.createRange(), from, to)
    window.getSelection()?.removeAllRanges()
    window.getSelection()?.addRange(range)
  }
  for (const [name, { span }] of previousCues) markCue(name, span)
  if (line !== undefined) highlightLine(line)
  schedule()
}

function locate(range: Range, start: number, end = start + 1) {
  const first = firstIndex(0, starts.length, i => starts[i] > start) - 1
  const last = end === start + 1 ? first : firstIndex(first, starts.length, i => starts[i] >= end) - 1
  range.setStart(nodes[first], start - starts[first])
  range.setEnd(nodes[last], end - starts[last])
  return range
}

function selectAll() {
  if (source.value) window.getSelection()?.selectAllChildren(source.value)
}

function selected(view: typeof positions.value) {
  const selection = window.getSelection()
  const pre = source.value
  if (!pre || !selection?.rangeCount || selection.isCollapsed) return
  const range = selection.getRangeAt(0)
  if (!pre.contains(range.startContainer) || !pre.contains(range.endContainer)) return
  const { text, originalOffset } = view
  function offset(node: Node, index: number) {
    if (node === pre) return starts[index] ?? text.length
    return starts[nodes.indexOf(node as Text)] + index
  }
  const from = originalOffset(offset(range.startContainer, range.startOffset))
  const to = originalOffset(offset(range.endContainer, range.endOffset))
  return { from, to }
}

/** A cópia recupera o texto do modo ativo, inclusive o conteúdo recolhido dentro da seleção. */
function copy(event: ClipboardEvent) {
  const selection = selected(positions.value)
  if (!event.clipboardData || !selection) return
  event.clipboardData.setData('text/plain', props.text.slice(selection.from, selection.to))
  event.preventDefault()
}

function schedule() {
  if (frame !== undefined) return
  if (!(props.numbers || props.marks || highlighted.value || markers.value.length || labels.value.length
    || props.folds?.length || props.highlights?.length || colors.size || placeholders.value.length)) return
  frame = requestAnimationFrame(measure)
}

/** O registro de realce é global. Cada janela libera somente os intervalos que ela criou. */
function clearColors() {
  for (const [name, ranges] of colors) {
    const highlight = CSS.highlights.get(name)
    if (!highlight) continue
    for (const range of ranges) highlight.delete(range)
    if (!highlight.size) CSS.highlights.delete(name)
  }
  colors.clear()
}

function colorize(start: number, end: number) {
  if (!tokens.value.length || !CSS.highlights || typeof Highlight === 'undefined') return
  const { originalOffset, displayOffset } = positions.value
  for (const span of colorSpans(tokens.value, originalOffset(start), originalOffset(end))) {
    const from = displayOffset(span.from)
    const to = displayOffset(span.to, true)
    if (from >= to) continue
    const range = locate(document.createRange(), from, to)
    const ranges = colors.get(span.color)
    if (ranges) ranges.push(range)
    else colors.set(span.color, [range])
  }
}

/** As marcas seguem a posição real do texto após tabulações, quebra visual e troca de fonte. */
function measure() {
  frame = undefined
  clearColors()
  const viewport = area.value
  const pre = source.value
  if (props.active && viewport?.clientHeight && highlighted.value) highlightLine(highlighted.value.line)
  if (!props.active || !pre || !viewport?.clientHeight || !nodes.length
    || !(props.numbers || props.marks || groups.value.size || tokens.value.length)) {
    labels.value = []
    markers.value = []
    placeholders.value = []
    return
  }
  const { lines, text, markAt, hidden, sourceLine, originalOffset } = positions.value
  const range = document.createRange()
  const rect = (i: number) => locate(range, i).getBoundingClientRect()
  const bounds = viewport.getBoundingClientRect()
  const left = pre.getBoundingClientRect().left
  const top = rect(0).top
  const first = firstIndex(0, text.length, i => rect(i).bottom >= bounds.top)
  const end = firstIndex(first, text.length, i => rect(i).top > bounds.bottom)
  const visible: typeof labels.value = []
  const signs: typeof markers.value = []
  const buttons: typeof placeholders.value = []
  const whitespace = /[ \t\n\u00a0]|\u200b+/g
  const firstLine = lineAt(lines, first)
  for (let line = firstLine; line < lines.length && lines[line] < end; line++) {
    const folds = groups.value.get(line)
    if ((props.numbers || folds) && lines[line] >= first) {
      visible.push({ number: props.firstLine + sourceLine(line), top: rect(lines[line]).top - top, folds })
    }
    if (!props.marks && !tokens.value.length && !hidden.length) continue
    let start = Math.max(lines[line], first)
    let limit = Math.min(lines[line + 1] ?? end, end)
    // Em linhas muito largas sem quebra visual, só medir as colunas que cabem na janela.
    if (!props.wrap && limit - start > 512) {
      start = firstIndex(start, limit, i => rect(i).right >= bounds.left)
      limit = firstIndex(start, limit, i => rect(i).left > bounds.right)
    }
    colorize(start, limit)
    let marker = firstIndex(0, hidden.length, i => hidden[i].at >= start)
    while (marker < hidden.length && hidden[marker].at < limit) {
      const { at, fold } = hidden[marker++]
      const box = rect(at)
      buttons.push({ fold, top: box.top - top, left: box.left - left })
    }
    if (!props.marks) continue
    const slice = text.slice(start, limit)
    for (const hit of slice.matchAll(whitespace)) {
      const offset = start + hit.index
      const cell = rect(offset)
      if (cell.left > bounds.right || cell.right < bounds.left) continue
      const generated = !!props.generated?.length && generatedAt(props.generated, originalOffset(offset))
      signs.push({ offset, type: markAt(offset)!, top: cell.top - top, left: cell.left - left, generated })
    }
  }
  for (const [name, ranges] of colors) {
    const paint = CSS.highlights.get(name) ?? new Highlight()
    for (const range of ranges) paint.add(range)
    CSS.highlights.set(name, paint)
  }
  labels.value = visible
  markers.value = signs
  placeholders.value = buttons
}

function reveal(offset: number, line = false) {
  const viewport = area.value!
  const target = locate(document.createRange(), offset).getBoundingClientRect()
  const bounds = viewport.getBoundingClientRect()
  viewport.scrollTop += target.top - bounds.top - viewport.clientHeight / 3
  if (line) viewport.scrollLeft = 0
  else if (target.left < bounds.left || target.right > bounds.right) {
    viewport.scrollLeft += target.left - bounds.left - viewport.clientWidth / 3
  }
}

/** Inclui as continuações visuais e dá altura inclusive a uma linha vazia. */
function highlightLine(line: number) {
  const { lines, visibleLine } = positions.value
  const index = visibleLine(line)
  const range = document.createRange()
  const origin = locate(range, 0).getBoundingClientRect().top
  const top = locate(range, lines[index]).getBoundingClientRect().top - origin
  const bottom = index + 1 < lines.length
    ? locate(range, lines[index + 1]).getBoundingClientRect().top - origin
    : source.value!.getBoundingClientRect().height
  highlighted.value = { line, index, top, height: bottom - top }
  return lines[index]
}

/** A numeração de um trecho pode ter deslocamento. A navegação sempre começa em 1 no próprio trecho. */
function goToLine(line: number) {
  if (!Number.isInteger(line) || line < 1 || line > complete.value.lines.length || !nodes.length) return false
  clearMatch()
  reveal(highlightLine(line - 1), true)
  return true
}

function removeCue(name: Cue) {
  const cue = cues.get(name)
  if (!cue) return
  cues.delete(name)
  const highlight = CSS.highlights?.get(name)
  if (highlight?.delete(cue.range) && !highlight.size) CSS.highlights.delete(name)
  const selection = window.getSelection()
  if (selection?.rangeCount && selection.getRangeAt(0) === cue.range) selection.removeRange(cue.range)
}

function clearMatch() {
  highlighted.value = undefined
  for (const name of cues.keys()) removeCue(name)
}

function markCue(name: Cue, span: Span) {
  const { displayOffset } = positions.value
  const range = locate(document.createRange(), displayOffset(span.from), displayOffset(span.to, true))
  cues.set(name, { range, span })
  if (CSS.highlights && typeof Highlight !== 'undefined') {
    const highlight = CSS.highlights.get(name) ?? new Highlight()
    highlight.priority = name === 'document-match' ? 2 : 1
    highlight.add(range)
    CSS.highlights.set(name, highlight)
  } else if (name === 'document-match') {
    const selection = window.getSelection()
    selection?.removeAllRanges()
    selection?.addRange(range)
  }
}

/** Intervalo UTF-16 do original com fim exclusivo. O destaque pertence apenas a esta janela. */
function goToMatch(start: number, end: number) {
  clearMatch()
  if (!Number.isInteger(start) || !Number.isInteger(end) || start < 0 || end > props.text.length || start >= end || !nodes.length) return
  markCue('document-match', { from: start, to: end })
  reveal(positions.value.displayOffset(start))
}

/** Foca o leitor e destaca a linha do símbolo, inclusive no meio de uma linha minificada. */
function goToOffset(offset: number) {
  if (!Number.isInteger(offset) || offset < 0 || offset >= props.text.length || !nodes.length) return false
  removeCue('document-target')
  const at = positions.value.displayOffset(offset)
  highlightLine(lineAt(complete.value.lines, complete.value.displayOffset(offset)))
  // Uma mesma linha pode conter vários símbolos. Identifica também a coluna do destino.
  const spans = tokens.value
  const token = spans[firstIndex(0, spans.length, i => spans[i].to > offset)]
  const end = offset + (props.text.codePointAt(offset)! > 0xffff ? 2 : 1)
  markCue('document-target', token?.from === offset ? token : { from: offset, to: end })
  area.value!.focus({ preventScroll: true })
  reveal(at)
  return true
}

/** Um destino recolhido ou fora das duas dimensões da janela não ancora a próxima troca de modo. */
function isOffsetVisible(offset: number) {
  const viewport = area.value
  if (!props.active || !viewport?.clientHeight || !nodes.length || !Number.isInteger(offset)
    || offset < 0 || offset >= props.text.length || positions.value.containing(offset)) return false
  const bounds = viewport.getBoundingClientRect()
  const rect = locate(document.createRange(), positions.value.displayOffset(offset)).getBoundingClientRect()
  return rect.bottom > bounds.top && rect.top < bounds.top + viewport.clientHeight
    && rect.right >= bounds.left && rect.left < bounds.left + viewport.clientWidth
}

/** Posição no modo ativo do primeiro caractere visível, para retomar a leitura em outro modo. */
function visibleOffset() {
  if (!area.value?.clientHeight || !nodes.length) return 0
  const bounds = area.value.getBoundingClientRect()
  const range = document.createRange()
  const { text, lines, originalOffset } = positions.value
  const rect = (i: number) => locate(range, i).getBoundingClientRect()
  const first = firstIndex(0, text.length, i => rect(i).bottom > bounds.top)
  if (!props.wrap && area.value.scrollLeft) {
    const end = lines[lineAt(lines, first) + 1] ?? text.length
    const column = firstIndex(first, end, i => rect(i).right > bounds.left)
    if (column < end) return originalOffset(column)
  }
  return originalOffset(first)
}

function goToEdge(end: boolean) {
  if (area.value) area.value.scrollTo(0, end ? area.value.scrollHeight : 0)
}

defineExpose({ goToLine, goToMatch, clearMatch, goToEdge, goToOffset, visibleOffset, isOffsetVisible })

function foldLabel(fold: Fold) {
  return (props.collapsed?.has(fold.id) ? 'Expandir ' : 'Recolher ') + fold.label
}

function chooseFold(event: Event) {
  const select = event.target as HTMLSelectElement
  emit('toggleFold', Number(select.value))
  select.value = ''
}

function openPlaceholder(id: number) {
  emit('toggleFold', id)
  nextTick(() => area.value?.focus({ preventScroll: true }))
}

const observer = new ResizeObserver(schedule)
// Ao recolher um bloco, a linha pode trocar um seletor por um botão ou vice-versa.
watch(controls, () => {
  const focused = document.activeElement
  const row = focused?.closest('.fold-gutter > div')
  if (!row || !area.value?.contains(row)) return
  nextTick(() => {
    if (focused?.isConnected) return
    const next = row.isConnected ? row.querySelector<HTMLElement>('button,select') : area.value
    next?.focus({ preventScroll: true })
  })
})
watch(positions, (_, previous) => display(previous), { flush: 'post' })
watch(() => [props.wrap, props.numbers, props.marks, props.active, props.firstLine,
  props.highlights, props.generated, props.folds], schedule, { flush: 'post' })
onMounted(() => {
  display()
  observer.observe(area.value!)
  observer.observe(source.value!)
  document.fonts.addEventListener('loadingdone', schedule)
})
onBeforeUnmount(() => {
  observer.disconnect()
  document.fonts.removeEventListener('loadingdone', schedule)
  if (frame !== undefined) cancelAnimationFrame(frame)
  clearMatch()
  clearColors()
})
</script>

<template>
  <div class="text-reader">
    <div ref="area" class="text-viewer" tabindex="0" role="region" :aria-label="formatted ? 'Texto formatado' : 'Texto original'"
      @scroll.passive="schedule" @copy="copy"
      @keydown.ctrl.a.exact.prevent="selectAll" @keydown.meta.a.exact.prevent="selectAll">
      <div v-if="numbers" class="numbers" aria-hidden="true" :style="{ width: gutter }">
        <span v-for="line in labels" :key="line.number" :style="{ top: line.top + 'px' }">{{ line.number }}</span>
      </div>
      <div v-if="groups.size" class="fold-gutter">
        <div v-for="line in controls" :key="line.number" :style="{ top: line.top + 'px' }">
          <button v-if="line.folds.length === 1" type="button" class="fold-toggle" :data-fold="line.folds[0].id"
            :title="foldLabel(line.folds[0])" :aria-label="foldLabel(line.folds[0])"
            :aria-expanded="!collapsed?.has(line.folds[0].id)" @mousedown.prevent @click="emit('toggleFold', line.folds[0].id)">
            {{ collapsed?.has(line.folds[0].id) ? '▸' : '▾' }}
          </button>
          <label v-else :title="'Blocos da linha ' + line.number">
            <span aria-hidden="true">⋯</span>
            <select class="fold-picker" :aria-label="'Blocos da linha ' + line.number" @change="chooseFold">
              <option value="" disabled selected>Blocos da linha {{ line.number }}</option>
              <option v-for="fold in line.folds" :key="fold.id" :value="fold.id">{{ foldLabel(fold) }}</option>
            </select>
          </label>
        </div>
      </div>
      <div class="source" :class="{ wrap }">
        <div v-if="highlighted" class="line-highlight" aria-hidden="true" :data-line="firstLine + positions.sourceLine(highlighted.index)"
          :style="{ top: highlighted.top + 'px', height: highlighted.height + 'px' }"></div>
        <pre ref="source"></pre>
        <button v-for="item in placeholders" :key="item.fold.id" type="button" class="fold-placeholder"
          :data-fold="item.fold.id" :aria-label="'Expandir trecho ' + item.fold.label" :title="'Expandir ' + item.fold.label"
          :style="{ left: item.left + 'px', top: item.top + 'px' }" @mousedown.prevent @click="openPlaceholder(item.fold.id)">…</button>
        <div v-if="marks" class="marks" aria-hidden="true">
          <span v-for="sign in markers" :key="sign.offset" :data-mark="sign.type" :data-generated="sign.generated || undefined"
            :style="{ left: sign.left + 'px', top: sign.top + 'px' }"></span>
        </div>
      </div>
    </div>
    <div v-if="marks && (hasNbsp || hasZwsp)" class="legend">
      <span v-if="hasNbsp">° NBSP · espaço não separável</span>
      <span v-if="hasZwsp">┆ ZWSP · espaço de largura zero</span>
    </div>
  </div>
</template>

<style scoped>
.text-reader { display: flex; flex-direction: column; flex: 1; min-height: 0; min-width: 0 }
.text-viewer {
  display: flex; flex: 1; align-items: flex-start; min-height: 0; padding: var(--space-4);
  overflow: auto; overscroll-behavior: contain; outline-offset: -2px; font: var(--font-size-base)/1.7 var(--mono);
}
.source { position: relative; flex: 1; padding-right: 4ch }
pre { position: relative; margin: 0; font: inherit; tab-size: 4; white-space: pre }
.wrap { min-width: 0 }
.wrap pre { white-space: break-spaces; overflow-wrap: anywhere }
pre::highlight(document-match) { background: var(--primary); color: var(--on-primary) }
pre::highlight(document-target) { background: var(--blue); color: var(--paper) }
pre::highlight(document-syntax-purple) { color: var(--purple) }
pre::highlight(document-syntax-blue) { color: var(--blue) }
pre::highlight(document-syntax-green) { color: var(--green) }
pre::highlight(document-syntax-accent) { color: var(--accent) }
pre::highlight(document-syntax-muted) { color: var(--muted) }
pre::highlight(document-syntax-red) { color: var(--red) }
pre::highlight(document-syntax-sub) { color: var(--sub) }
.line-highlight {
  position: absolute; left: -.6ch; right: 0; pointer-events: none;
  background: color-mix(in srgb, var(--primary) 16%, transparent); border-left: 3px solid var(--accent);
}
.numbers, .marks, .legend { user-select: none; -webkit-user-select: none; pointer-events: none; color: var(--muted) }
.numbers { flex: none; position: relative; margin-right: var(--space-3); font-variant-numeric: tabular-nums }
.numbers span { position: absolute; right: 0; padding-right: 1ch; border-right: 1px solid var(--line) }
.numbers:has(+ .fold-gutter) { margin-right: 0 }
.fold-gutter { flex: none; position: relative; width: 1.7em; margin-right: var(--space-2); user-select: none }
.fold-gutter > div, .fold-placeholder { position: absolute; height: 1lh }
.fold-gutter > div { width: 100% }
.fold-toggle, .fold-gutter label {
  display: grid; place-items: center; width: 100%; height: 100%; color: var(--muted); border-radius: var(--radius-sm);
}
.fold-picker { position: absolute; inset: 0; opacity: 0; width: 100%; height: 100%; cursor: pointer }
.fold-gutter label:focus-within { outline: 2px solid var(--accent) }
.fold-toggle[aria-expanded="false"], .fold-gutter :is(button, label):hover { color: var(--accent); background: var(--wash) }
.fold-placeholder { width: 1ch; color: var(--accent); background: var(--hover); user-select: none }
.marks { position: absolute; inset: 0; overflow: clip }
.marks span { position: absolute; white-space: nowrap }
[data-mark="SPACE"]::before { content: '·' }
[data-mark="TAB"]::before { content: '→' }
[data-mark="NBSP"]::before { content: '°'; color: var(--blue) }
[data-mark="ZWSP"]::before { content: '┆'; color: var(--blue); position: absolute; left: -.5ch }
:is([data-mark="CR"], [data-mark$="LF"])::before { content: '¶' }
:is([data-mark="CR"], [data-mark$="LF"])::after { content: attr(data-mark); font-size: .68em }
.marks [data-generated] { color: var(--blue); font-weight: 700 }
.marks [data-generated]:is([data-mark="CR"], [data-mark$="LF"])::before { content: '↵' }
.marks [data-generated]::after { content: none }
.legend {
  display: flex; flex-wrap: wrap; column-gap: var(--space-4); padding: var(--space-1) var(--space-3);
  font-size: var(--font-size-xs); border-top: 1px solid var(--line);
}
@container (max-width: 36rem) {
  .text-viewer { padding: var(--space-3); font-size: var(--font-size-sm) }
}
</style>
