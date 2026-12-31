<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue'
import { firstIndex, textChunks, textPositions } from './textPositions'

const props = withDefaults(defineProps<{
  text: string; numbers: boolean; wrap: boolean; marks: boolean; active?: boolean; firstLine?: number
}>(), { active: true, firstLine: 1 })
const area = ref<HTMLElement>()
const source = ref<HTMLElement>()
const positions = computed(() => textPositions(props.text))
const hasNbsp = computed(() => props.text.includes('\u00a0'))
const hasZwsp = computed(() => props.text.includes('\u200b'))
const labels = shallowRef<{ number: number; top: number }[]>([])
const highlighted = shallowRef<{ index: number; top: number; height: number }>()
type Mark = NonNullable<ReturnType<typeof positions.value.markAt>>
const markers = shallowRef<{ offset: number; type: Mark; top: number; left: number }[]>([])
const gutter = computed(() => Math.max(3, String(props.firstLine + positions.value.lines.length - 1).length + 1) + 'ch')
let starts: number[] = []
let nodes: Text[] = []
let match: Range | undefined
let frame: number | undefined

/** Particiona só o DOM, sem inserir separadores entre os nós, mesmo em linhas minificadas. */
function display() {
  clearMatch()
  const { text } = positions.value
  starts = textChunks(text)
  nodes = starts.map((start, i) => document.createTextNode(text.slice(start, starts[i + 1])))
  source.value!.replaceChildren(...nodes)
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

/** O clipboard recebe o recorte original, preservando espaços finais e terminações mistas. */
function copy(event: ClipboardEvent) {
  const selection = window.getSelection()
  const pre = source.value
  if (!event.clipboardData || !pre || !selection?.rangeCount || selection.isCollapsed) return
  const range = selection.getRangeAt(0)
  if (!pre.contains(range.startContainer) || !pre.contains(range.endContainer)) return
  const { text, originalOffset } = positions.value
  function offset(node: Node, index: number) {
    if (node === pre) return starts[index] ?? text.length
    return starts[nodes.indexOf(node as Text)] + index
  }
  const from = originalOffset(offset(range.startContainer, range.startOffset))
  const to = originalOffset(offset(range.endContainer, range.endOffset))
  event.clipboardData.setData('text/plain', props.text.slice(from, to))
  event.preventDefault()
}

function schedule() {
  if (frame !== undefined) return
  if (!(props.numbers || props.marks || highlighted.value || markers.value.length || labels.value.length)) return
  frame = requestAnimationFrame(measure)
}

/** As marcas seguem a posição real do texto após tabulações, quebra visual e troca de fonte. */
function measure() {
  frame = undefined
  const viewport = area.value
  const pre = source.value
  if (props.active && viewport?.clientHeight && highlighted.value) highlightLine(highlighted.value.index)
  if (!props.active || !pre || !viewport?.clientHeight || !nodes.length || !(props.numbers || props.marks)) {
    labels.value = []
    markers.value = []
    return
  }
  const { lines, text, markAt } = positions.value
  const range = document.createRange()
  const rect = (i: number) => locate(range, i).getBoundingClientRect()
  const bounds = viewport.getBoundingClientRect()
  const left = pre.getBoundingClientRect().left
  const top = rect(0).top
  const first = firstIndex(0, text.length, i => rect(i).bottom >= bounds.top)
  const end = firstIndex(first, text.length, i => rect(i).top > bounds.bottom)
  const visible: typeof labels.value = []
  const signs: typeof markers.value = []
  const whitespace = /[ \t\n\u00a0]|\u200b+/g
  const firstLine = firstIndex(0, lines.length, i => lines[i] > first) - 1
  for (let line = firstLine; line < lines.length && lines[line] < end; line++) {
    if (props.numbers && lines[line] >= first) {
      visible.push({ number: props.firstLine + line, top: rect(lines[line]).top - top })
    }
    if (!props.marks) continue
    let start = Math.max(lines[line], first)
    let limit = Math.min(lines[line + 1] ?? end, end)
    // Em linhas muito largas sem quebra visual, só medir as colunas que cabem na janela.
    if (!props.wrap && limit - start > 512) {
      start = firstIndex(start, limit, i => rect(i).right >= bounds.left)
      limit = firstIndex(start, limit, i => rect(i).left > bounds.right)
    }
    const slice = text.slice(start, limit)
    for (const hit of slice.matchAll(whitespace)) {
      const offset = start + hit.index
      const cell = rect(offset)
      if (cell.left > bounds.right || cell.right < bounds.left) continue
      signs.push({ offset, type: markAt(offset)!, top: cell.top - top, left: cell.left - left })
    }
  }
  labels.value = visible
  markers.value = signs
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
function highlightLine(index: number) {
  const { lines } = positions.value
  const range = document.createRange()
  const origin = locate(range, 0).getBoundingClientRect().top
  const top = locate(range, lines[index]).getBoundingClientRect().top - origin
  const bottom = index + 1 < lines.length
    ? locate(range, lines[index + 1]).getBoundingClientRect().top - origin
    : source.value!.getBoundingClientRect().height
  highlighted.value = { index, top, height: bottom - top }
}

/** A numeração de um trecho pode ter deslocamento. A navegação sempre começa em 1 no próprio trecho. */
function goToLine(line: number) {
  if (!Number.isInteger(line) || line < 1 || line > positions.value.lines.length || !nodes.length) return false
  clearMatch()
  highlightLine(line - 1)
  reveal(positions.value.lines[line - 1], true)
  return true
}

function clearMatch() {
  highlighted.value = undefined
  if (!match) return
  const highlight = CSS.highlights?.get('document-match')
  if (highlight?.delete(match) && !highlight.size) CSS.highlights.delete('document-match')
  const selection = window.getSelection()
  if (selection?.rangeCount && selection.getRangeAt(0) === match) selection.removeRange(match)
  match = undefined
}

/** Intervalo UTF-16 do original com fim exclusivo. O destaque pertence apenas a esta janela. */
function goToMatch(start: number, end: number) {
  clearMatch()
  if (!Number.isInteger(start) || !Number.isInteger(end) || start < 0 || end > props.text.length || start >= end || !nodes.length) return
  const { displayOffset } = positions.value
  const from = displayOffset(start)
  match = locate(document.createRange(), from, displayOffset(end, true))
  if (CSS.highlights && typeof Highlight !== 'undefined') {
    const highlight = CSS.highlights.get('document-match') ?? new Highlight()
    highlight.add(match)
    CSS.highlights.set('document-match', highlight)
  } else {
    const selection = window.getSelection()
    selection?.removeAllRanges()
    selection?.addRange(match)
  }
  reveal(from)
}

function goToEdge(end: boolean) {
  if (area.value) area.value.scrollTo(0, end ? area.value.scrollHeight : 0)
}

defineExpose({ goToLine, goToMatch, clearMatch, goToEdge })

const observer = new ResizeObserver(schedule)
watch(positions, display, { flush: 'post' })
watch(() => [props.wrap, props.numbers, props.marks, props.active, props.firstLine], schedule, { flush: 'post' })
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
})
</script>

<template>
  <div class="text-reader">
    <div ref="area" class="text-viewer" tabindex="0" role="region" aria-label="Texto original"
      @scroll.passive="(numbers || marks) && schedule()" @copy="copy"
      @keydown.ctrl.a.exact.prevent="selectAll" @keydown.meta.a.exact.prevent="selectAll">
      <div v-if="numbers" class="numbers" aria-hidden="true" :style="{ width: gutter }">
        <span v-for="line in labels" :key="line.number" :style="{ top: line.top + 'px' }">{{ line.number }}</span>
      </div>
      <div class="source" :class="{ wrap }">
        <div v-if="highlighted" class="line-highlight" aria-hidden="true" :data-line="firstLine + highlighted.index"
          :style="{ top: highlighted.top + 'px', height: highlighted.height + 'px' }"></div>
        <pre ref="source"></pre>
        <div v-if="marks" class="marks" aria-hidden="true">
          <span v-for="sign in markers" :key="sign.offset" :data-mark="sign.type"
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
.line-highlight {
  position: absolute; left: -.6ch; right: 0; pointer-events: none;
  background: color-mix(in srgb, var(--primary) 16%, transparent); border-left: 3px solid var(--accent);
}
.numbers, .marks, .legend { user-select: none; -webkit-user-select: none; pointer-events: none; color: var(--muted) }
.numbers { flex: none; position: relative; margin-right: var(--space-3); font-variant-numeric: tabular-nums }
.numbers span { position: absolute; right: 0; padding-right: 1ch; border-right: 1px solid var(--line) }
.marks { position: absolute; inset: 0; overflow: clip }
.marks span { position: absolute; white-space: nowrap }
[data-mark="SPACE"]::before { content: '·' }
[data-mark="TAB"]::before { content: '→' }
[data-mark="NBSP"]::before { content: '°'; color: var(--blue) }
[data-mark="ZWSP"]::before { content: '┆'; color: var(--blue); position: absolute; left: -.5ch }
:is([data-mark="CR"], [data-mark$="LF"])::before { content: '¶' }
:is([data-mark="CR"], [data-mark$="LF"])::after { content: attr(data-mark); font-size: .68em }
.legend {
  display: flex; flex-wrap: wrap; column-gap: var(--space-4); padding: var(--space-1) var(--space-3);
  font-size: var(--font-size-xs); border-top: 1px solid var(--line);
}
@container (max-width: 36rem) {
  .text-viewer { padding: var(--space-3); font-size: var(--font-size-sm) }
}
</style>
