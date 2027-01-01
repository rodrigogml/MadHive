<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue'
import {
  ArrowDown, ArrowUp, CaseSensitive, ChevronDown, ChevronRight, ListChecks, Regex, Replace, ReplaceAll,
  TextSelect, WholeWord, X,
} from '@lucide/vue'
import { EditorSelection } from '@codemirror/state'
import { EditorView, type ViewUpdate } from '@codemirror/view'
import { searchDocument, type SearchMatch, type SearchRange } from './editorSearch'
import { markResults, replaceMatches } from './editorReplacements'
import { maxCursors } from './editorSelections'

const props = defineProps<{ view: EditorView; text: string; active: boolean; saving: boolean; replace: boolean }>()
const emit = defineEmits<{ close: [] }>()
const term = defineModel<string>('term', { required: true })
const input = ref<HTMLInputElement>()
const replacement = ref('')
const replacing = ref(props.replace)
const caseSensitive = ref(false)
const wholeWord = ref(false)
const regex = ref(false)
const matches = shallowRef<SearchMatch[]>([])
const index = ref(0)
const error = ref('')
const busy = ref(false)
const feedback = ref('')
const count = computed(() => matches.value.length)
const total = computed(() => count.value ? (index.value + 1) + ' de ' + count.value : 'Nenhum resultado')
const result = computed(() => error.value || (busy.value ? 'Buscando…' : feedback.value || (term.value ? total.value : '')))
const initial = props.view.state
const scope = shallowRef<SearchRange[]>(initial.selection.ranges.filter(range => !range.empty))
const restricted = ref(scope.value.length > 1 || scope.value.some(range =>
  initial.doc.lineAt(range.from).number !== initial.doc.lineAt(range.to).number))
const selected = scope.value[0]
if (!restricted.value && selected && selected.to - selected.from <= 512) {
  term.value = initial.sliceDoc(selected.from, selected.to)
}
let origin = initial.selection.main.from
let resume: number | undefined
let searchedText = ''
let pending: AbortController | undefined

/** Os resultados podem trocar a seleção ativa. O recorte original acompanha as edições até fechar a busca. */
function update(update: ViewUpdate) {
  if (!update.docChanged) {
    if (!restricted.value && update.transactions.some(tr => tr.selection && !tr.isUserEvent('select.search'))) {
      scope.value = update.state.selection.ranges.filter(range => !range.empty)
      origin = update.state.selection.main.from
    }
    return
  }
  origin = update.changes.mapPos(origin, -1)
  scope.value = scope.value.map(({ from, to }) => ({
    from: update.changes.mapPos(from, -1), to: update.changes.mapPos(to, 1),
  }))
}

function select(at: number, mark = false) {
  const match = matches.value[at]
  if (!match) return
  index.value = at
  const effects = [EditorView.scrollIntoView(match.from, { y: 'center' })]
  if (mark) effects.push(markResults.of(matches.value))
  props.view.dispatch({ selection: { anchor: match.from, head: match.to }, effects, userEvent: 'select.search' })
}

function move(step: number) {
  if (!count.value) return
  feedback.value = ''
  select((index.value + step + count.value) % count.value)
}

function selectAll() {
  if (!count.value || count.value > maxCursors) return
  const ranges = matches.value.map(item => EditorSelection.range(item.from, item.to))
  props.view.dispatch({ selection: EditorSelection.create(ranges, index.value), userEvent: 'select.search' })
  emit('close')
}

function replace(all: boolean) {
  if (!props.active || props.saving || !count.value || busy.value || searchedText !== props.text) return
  const targets = all ? matches.value : [matches.value[index.value]]
  const tr = replaceMatches(props.view.state, targets)
  if (!tr) return
  if (all) feedback.value = targets.length === 1 ? '1 substituição' : targets.length + ' substituições'
  const { from, to } = targets[0]
  resume = all ? undefined : tr.changes.mapPos(to, 1) + Number(from === to)
  props.view.dispatch(tr)
  if (!tr.docChanged || tr.newDoc.eq(tr.startState.doc)) {
    resume = undefined
    if (!all) move(1)
  }
}

async function refresh(follow: boolean) {
  pending?.abort()
  pending = new AbortController()
  const { signal } = pending
  matches.value = []
  error.value = ''
  busy.value = !!term.value
  index.value = 0
  const text = props.text
  const options = { term: term.value, caseSensitive: caseSensitive.value, wholeWord: wholeWord.value, regex: regex.value }
  const found = await searchDocument(text, options, restricted.value ? scope.value : undefined,
    replacing.value ? replacement.value : undefined, signal)
  if (signal.aborted) return
  searchedText = text
  busy.value = false
  error.value = found.error ?? ''
  matches.value = found.matches
  const at = resume ?? origin
  resume = undefined
  const current = found.matches.findIndex(item => item.from >= at)
  index.value = current < 0 ? 0 : current
  if (count.value && follow && props.active) select(index.value, true)
  else props.view.dispatch({ effects: markResults.of(found.matches) })
}

function open(withReplace: boolean) {
  replacing.value = withReplace
  input.value?.focus()
  input.value?.select()
}

watch([term, caseSensitive, wholeWord, regex, restricted], () => {
  feedback.value = ''
  void refresh(true)
})
watch([replacing, replacement], () => {
  feedback.value = ''
  resume = matches.value[index.value]?.from ?? props.view.state.selection.main.from
  void refresh(true)
})
watch(() => props.text, () => {
  const follow = resume !== undefined
  if (!follow && props.view.hasFocus) feedback.value = ''
  void refresh(follow)
})
onMounted(() => {
  open(props.replace)
  void nextTick(() => refresh(true))
})
onBeforeUnmount(() => pending?.abort())
defineExpose({ update, open })
</script>

<template>
  <section class="find" aria-label="Buscar e substituir" @keydown.esc.stop.prevent="emit('close')">
    <div class="row">
      <button type="button" aria-label="Mostrar substituição" title="Mostrar substituição (Ctrl+H)"
        :aria-expanded="replacing" @click="replacing = !replacing">
        <component :is="replacing ? ChevronDown : ChevronRight" :size="17" />
      </button>
      <div class="field">
        <input ref="input" v-model="term" type="search" autocomplete="off" maxlength="2048" placeholder="Buscar no texto"
          aria-label="Buscar no texto" @keydown.enter.prevent="move($event.shiftKey ? -1 : 1)" />
        <button type="button" title="Diferenciar maiúsculas" aria-label="Diferenciar maiúsculas"
          :aria-pressed="caseSensitive" @click="caseSensitive = !caseSensitive"><CaseSensitive :size="18" /></button>
        <button type="button" title="Palavra inteira" aria-label="Palavra inteira"
          :aria-pressed="wholeWord" @click="wholeWord = !wholeWord"><WholeWord :size="17" /></button>
        <button type="button" title="Expressão regular" aria-label="Expressão regular"
          :aria-pressed="regex" @click="regex = !regex"><Regex :size="16" /></button>
      </div>
      <button type="button" class="close" aria-label="Fechar navegação no texto" title="Fechar (Esc)"
        @click="emit('close')"><X :size="16" /></button>
      <div class="navigation">
        <output aria-live="polite" :class="{ error }">{{ result }}</output>
        <button type="button" aria-label="Ocorrência anterior" title="Anterior (Shift+Enter)" :disabled="!count"
          @click="move(-1)"><ArrowUp :size="16" /></button>
        <button type="button" aria-label="Próxima ocorrência" title="Próxima (Enter)" :disabled="!count"
          @click="move(1)"><ArrowDown :size="16" /></button>
        <button type="button" aria-label="Selecionar todas as ocorrências" :disabled="!count || count > maxCursors"
          :title="count > maxCursors ? 'Limite de ' + maxCursors + ' cursores' : 'Selecionar todas as ocorrências'"
          @click="selectAll"><ListChecks :size="17" /></button>
        <button type="button" aria-label="Na seleção" title="Buscar somente na seleção" :disabled="!scope.length"
          :aria-pressed="restricted" @click="restricted = !restricted">
          <TextSelect :size="17" /><span v-if="restricted">Na seleção</span>
        </button>
      </div>
    </div>
    <div v-if="replacing" class="row replace">
      <div class="field">
        <input v-model="replacement" autocomplete="off" maxlength="4096" aria-label="Substituir por"
          :placeholder="regex ? 'Substituir por · $1, $2, …' : 'Substituir por'" @keydown.enter.prevent="replace(false)" />
      </div>
      <div class="actions">
        <button type="button" aria-label="Substituir" title="Substituir (Enter)" :disabled="!count || saving"
          @click="replace(false)"><Replace :size="16" />Substituir</button>
        <button type="button" class="replace-all" aria-label="Substituir tudo" :disabled="!count || saving"
          @click="replace(true)"><ReplaceAll :size="16" />Substituir tudo{{ count ? ' (' + count + ')' : '' }}</button>
      </div>
    </div>
  </section>
</template>

<style scoped>
.find {
  container-type: inline-size; flex: none; padding: var(--space-1) var(--space-2); border-bottom: 1px solid var(--line);
  background: var(--surface); color: var(--sub); max-height: 55%; overflow-y: auto;
}
.row, .field, .navigation, .actions, button { display: flex; align-items: center; gap: var(--space-1) }
.row { flex-wrap: wrap }
.replace { margin-top: var(--space-1); margin-left: calc(var(--control-md) + var(--space-1)) }
.field {
  flex: 1; min-width: 0; border: 1px solid var(--field-edge); border-radius: var(--radius-md); padding: 0 var(--space-1);
  gap: 0; background: var(--field);
}
.field:focus-within { outline: 2px solid var(--accent); outline-offset: -1px }
.field input {
  min-width: 0; min-height: var(--control-md); flex: 1; padding: var(--space-1); border: none; outline: none;
  background: transparent; color: var(--text); box-shadow: none;
}
button { min-width: var(--control-md); min-height: var(--control-md); padding-inline: var(--space-1); justify-content: center }
button:enabled:hover { background: var(--hover); color: var(--text) }
button[aria-pressed="true"], .replace-all:enabled { background: var(--wash); color: var(--accent) }
.close { order: 1 }
output { flex: 1; min-width: 4em; max-width: 18rem; font-size: var(--font-size-xs); overflow-wrap: anywhere }
.error { color: var(--red) }
@container (max-width: 46rem) {
  .navigation { flex: 1 0 100%; min-width: 0; gap: 0 }
  .actions { margin-left: auto }
  .replace { margin-left: 0 }
  .close { order: 0 }
  .replace .field { flex-basis: 100% }
  output { max-width: none }
}
@media (pointer: coarse) {
  button { min-width: 38px; min-height: 40px }
  .field input { font-size: max(1rem, var(--font-size-sm)) }
}
@container (max-width: 22rem) {
  .actions { flex-wrap: wrap }
  .actions button { font-size: var(--font-size-xs) }
  .navigation span { max-width: 4rem }
}
</style>
