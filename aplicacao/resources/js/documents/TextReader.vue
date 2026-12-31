<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue'
import { ArrowDown, ArrowUp, ChevronFirst, ChevronLast, ChevronLeft, ChevronRight, X } from '@lucide/vue'
import { fileSize } from '../workspace/projectFileSelection'
import { readDocument, type DocumentContent } from './documentsApi'
import { findInSections, findLine, moveSection, textMatches, type ReadSection, type SectionMove, type TextSection } from './textNavigation'
import type { OpenDocument } from './useDocumentWindows'
import type { SourceView } from './analysis/layout'
import TextEncoding from './TextEncoding.vue'
import TextViewer from './TextViewer.vue'

const props = defineProps<{
  document: OpenDocument
  content: Exclude<DocumentContent, { kind: 'pdf' }>
  view: SourceView
  formatted: boolean
  active: boolean
  pending: boolean
  wrap: boolean
  marks: boolean
  encoding: string
}>()
const emit = defineEmits<{ encoding: [encoding: string]; location: [offset: number] }>()
const collapsed = defineModel<Set<number>>('collapsed', { required: true })
const numbers = defineModel<boolean>('numbers', { required: true })
const navigation = defineModel<'find' | 'line' | null>('navigation', { required: true })
const viewer = ref<InstanceType<typeof TextViewer>>()
const input = ref<HTMLInputElement>()
const initial = props.content
const section = shallowRef<TextSection | undefined>(initial.kind === 'text' && initial.page
  ? { ...initial, page: initial.page, firstLine: 1 } : undefined)
const page = computed(() => section.value?.page)
const text = computed(() => section.value?.text ?? props.view.text)
const term = ref('')
const line = ref('')
const index = ref(0)
const notice = ref('')
const error = ref('')
const progress = ref('')
let request: AbortController | undefined

const matches = computed(() => navigation.value === 'find' ? textMatches(text.value, term.value) : [])
const result = computed(() => {
  if (notice.value) return notice.value
  if (!term.value || navigation.value !== 'find') return ''
  const count = matches.value.length
  const label = count ? (index.value + 1) + ' de ' + count : 'Nenhum resultado'
  return label + (page.value ? ' no trecho' : '')
})

function cancel() {
  request?.abort()
  request = undefined
  progress.value = ''
}

async function traverse(task: (read: ReadSection) => Promise<void>) {
  if (request || props.pending) return
  error.value = notice.value = ''
  const controller = request = new AbortController()
  const read: ReadSection = async options => {
    if (props.document.issue) throw new Error('O arquivo não está disponível para ler outro trecho.')
    const pos = options.offset ?? options.before ?? 0
    progress.value = 'Lendo ' + fileSize(pos) + ' de ' + fileSize(page.value!.size)
    const part = await readDocument(props.document, controller.signal, { ...options, encoding: props.encoding || undefined })
    controller.signal.throwIfAborted()
    if (part.kind !== 'text' || !part.page) throw new Error('O arquivo mudou. Atualize para retomar a leitura.')
    return { ...part, page: part.page }
  }
  try {
    await task(read)
  } catch (reason) {
    if (!controller.signal.aborted) error.value = reason instanceof Error && !(reason instanceof TypeError || reason instanceof SyntaxError)
      ? reason.message : 'Não foi possível ler o trecho. Verifique a conexão.'
  } finally {
    if (controller === request) cancel()
  }
}

function toggleFold(id: number) {
  const next = new Set(collapsed.value)
  if (!next.delete(id)) next.add(id)
  collapsed.value = next
}

/** Pode haver mais de um bloco fechado em torno do mesmo destino. */
function expand(from: number, to = from + 1) {
  if (!collapsed.value.size) return false
  const next = new Set(collapsed.value)
  for (const fold of props.view.folds) {
    if (from < fold.to && to > fold.from) next.delete(fold.id)
  }
  if (next.size === collapsed.value.size) return false
  collapsed.value = next
  return true
}

async function goToOffset(offset: number) {
  if (expand(offset)) await nextTick()
  viewer.value?.goToOffset(offset)
}

defineExpose({
  goToOffset, visibleOffset: () => viewer.value?.visibleOffset() ?? 0,
  isOffsetVisible: (offset: number) => viewer.value?.isOffsetVisible(offset),
})

async function highlight() {
  const start = matches.value[index.value]
  if (start === undefined) viewer.value?.clearMatch()
  else {
    const end = start + term.value.length
    if (expand(start, end)) await nextTick()
    viewer.value?.goToMatch(start, end)
    emit('location', start)
  }
}

function move(direction: SectionMove) {
  const current = section.value!
  void traverse(async read => {
    section.value = await moveSection(current, direction, read)
    index.value = direction === 'end' ? Math.max(0, matches.value.length - 1) : 0
    await nextTick()
    highlight()
    if (direction === 'end' || !matches.value.length) viewer.value?.goToEdge(direction === 'end')
  })
}

function find(reverse: boolean) {
  if (!term.value) return
  notice.value = ''
  const count = matches.value.length
  const target = index.value + (reverse ? -1 : 1)
  const current = section.value
  if (!current || (target >= 0 && target < count)) {
    if (count) index.value = (target + count) % count
    highlight()
    return
  }
  void traverse(async read => {
    const located = await findInSections(current, term.value, reverse, read)
    if (!located) {
      notice.value = reverse ? 'Início do arquivo' : 'Fim do arquivo'
      return
    }
    section.value = located.part
    index.value = located.index
    await nextTick()
    highlight()
  })
}

function jump() {
  const target = Number(line.value)
  const current = section.value
  if (!Number.isSafeInteger(target) || target < 1) {
    notice.value = 'Informe uma linha a partir de 1.'
    return
  }
  void traverse(async read => {
    const located = current ? await findLine(current, target, read) : { local: target, part: undefined }
    if (located) {
      section.value = located.part
      numbers.value = true
      let offset = 0
      if (props.view.folds.length) {
        const br = /\r\n?|\n/g
        for (let n = 1; n < target && br.test(text.value); n++) offset = br.lastIndex
        expand(offset)
      }
      await nextTick()
      if (viewer.value?.goToLine(located.local)) {
        if (props.view.folds.length) emit('location', offset)
        return
      }
    }
    notice.value = 'Linha não encontrada.'
  })
}

function shortcut(event: KeyboardEvent) {
  if (!props.active || props.pending || document.querySelector('dialog[open]') || event.defaultPrevented) return
  if (!(event.ctrlKey || event.metaKey) || event.altKey || event.shiftKey) return
  const key = event.key.toLowerCase()
  if (key !== 'f' && key !== 'g') return
  if (event.target instanceof Element && event.target.closest('.workspace-tools, [popover], [contenteditable], textarea')) return
  event.preventDefault()
  navigation.value = key === 'f' ? 'find' : 'line'
  input.value?.focus()
  input.value?.select()
}

watch([navigation, term], () => {
  cancel()
  notice.value = ''
  index.value = 0
  highlight()
}, { flush: 'post' })
watch(navigation, () => {
  input.value?.focus()
  input.value?.select()
}, { flush: 'post' })
watch(() => props.document.issue, issue => { if (issue) cancel() })
watch(() => [props.active, props.pending], () => {
  if (!props.active || props.pending) cancel()
}, { flush: 'post' })
onMounted(() => window.addEventListener('keydown', shortcut))
onBeforeUnmount(() => {
  cancel()
  window.removeEventListener('keydown', shortcut)
})
</script>

<template>
  <div class="reader">
    <form v-if="navigation" class="navigate" aria-label="Navegar no texto" @submit.prevent="navigation === 'find' ? find(false) : jump()"
      @keydown.esc.stop.prevent="navigation = null">
      <template v-if="navigation === 'find'">
        <input ref="input" v-model="term" type="search" autocomplete="off" maxlength="512" placeholder="Buscar no texto"
          aria-label="Buscar no texto" @keydown.shift.enter.prevent="find(true)" />
        <button type="button" class="icon" aria-label="Ocorrência anterior" title="Ocorrência anterior (Shift+Enter)"
          :disabled="!term || !!progress" @click="find(true)"><ArrowUp :size="17" /></button>
        <button class="icon" aria-label="Próxima ocorrência" title="Próxima ocorrência (Enter)"
          :disabled="!term || !!progress"><ArrowDown :size="17" /></button>
      </template>
      <template v-else>
        <input ref="input" v-model="line" type="number" min="1" step="1" placeholder="Número da linha" aria-label="Número da linha"
          @input="cancel(); notice = ''" />
        <button class="suggest" :disabled="!!progress">Ir</button>
      </template>
      <button type="button" class="icon" aria-label="Fechar navegação no texto" title="Fechar (Esc)" @click="navigation = null">
        <X :size="16" />
      </button>
      <output v-if="result" aria-live="polite">{{ result }}</output>
    </form>
    <div v-if="progress" class="info" role="status">
      <span>{{ progress }}</span>
      <button type="button" class="suggest" @click="cancel">Cancelar leitura</button>
    </div>
    <div v-if="error" class="info" role="alert">
      <span>{{ error }}</span>
      <button type="button" class="icon" aria-label="Fechar aviso" @click="error = ''"><X :size="16" /></button>
    </div>
    <TextViewer ref="viewer" :text="text" :active="active" :numbers="numbers" :wrap="wrap" :marks="marks" :formatted="formatted"
      :first-line="section?.firstLine ?? 1" :folds="view.folds" :generated="view.generated" :highlights="view.highlights"
      :collapsed="collapsed" @toggle-fold="toggleFold" />
    <div class="statusbar">
      <span v-if="formatted && marks" class="generated">↵ Quebra gerada · Recuo em destaque</span>
      <template v-if="page">
        <span class="range" :title="'Bytes ' + (page.start + 1) + ' a ' + page.end + ' de ' + page.size">
          {{ fileSize(page.start) }} – {{ fileSize(page.end) }} de {{ fileSize(page.size) }}
          <span v-if="numbers && !section?.firstLine"> · Linhas do trecho</span>
        </span>
        <div class="steps" role="group" aria-label="Trechos do arquivo">
          <button class="icon" type="button" title="Início do arquivo" aria-label="Início do arquivo" :disabled="!page.start || !!progress || !!document.issue" @click="move('start')">
            <ChevronFirst :size="17" />
          </button>
          <button class="icon" type="button" title="Trecho anterior" aria-label="Trecho anterior" :disabled="!page.start || !!progress || !!document.issue" @click="move('previous')">
            <ChevronLeft :size="17" />
          </button>
          <button class="icon" type="button" title="Próximo trecho" aria-label="Próximo trecho" :disabled="page.end >= page.size || !!progress || !!document.issue" @click="move('next')">
            <ChevronRight :size="17" />
          </button>
          <button class="icon" type="button" title="Fim do arquivo" aria-label="Fim do arquivo" :disabled="!!progress || !!document.issue" @click="move('end')">
            <ChevronLast :size="17" />
          </button>
        </div>
      </template>
      <TextEncoding :encoding="encoding" :detected="initial.encoding || 'utf-8'" :pending="pending || !!progress || !!document.issue" @select="$emit('encoding', $event)" />
    </div>
  </div>
</template>

<style scoped>
.reader { display: flex; flex: 1; flex-direction: column; min-height: 0; min-width: 0 }
.navigate, .info, .statusbar {
  display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1); flex: none; color: var(--sub);
  padding: var(--space-1) var(--space-3); background: var(--paper); border-bottom: 1px solid var(--line);
}
.navigate input { flex: 1 1 8rem; max-width: 28rem }
.navigate output, .statusbar { font-size: var(--font-size-xs) }
.navigate output { padding-inline: var(--space-2); overflow-wrap: anywhere }
.suggest { margin: 0 }
.info { background: var(--wash); justify-content: space-between }
.statusbar { border: 0; border-top: 1px solid var(--line); background: var(--surface); padding-block: 0; justify-content: flex-end }
.range { margin-right: auto; padding-block: var(--space-1) }
.steps { display: flex; flex-wrap: wrap }
.generated { margin-right: auto; color: var(--sub); font-size: var(--font-size-xs) }
@container (max-width: 36rem) {
  .navigate, .statusbar { padding-inline: var(--space-2) }
  .statusbar { justify-content: space-between }
  .range { width: 100%; padding-bottom: 0 }
  .navigate input { flex-basis: 6rem }
}
</style>
