<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import EditorCommandBar from './EditorCommandBar.vue'
import { iconFor, fileIconFor } from '../iconography/symbols'
import IconWithChanges, { changesHint } from '../iconography/IconWithChanges.vue'
import type { DocumentId, DocumentSession, OpenDocument } from './useDocumentWindows'

const props = defineProps<{
  tabs: DocumentSession['tabs']['value']; current?: DocumentId; active: boolean; canSaveAll: boolean; savingAll: boolean
}>()
const emit = defineEmits<{ select: [id: DocumentId]; close: [id: DocumentId]; create: []; saveAll: [] }>()
const New = iconFor('new-document')
const Loading = iconFor('loading')
const SaveAll = iconFor('save-all-documents')
const Draft = iconFor('text-document')
const Comparison = iconFor('compare-changes')
const List = iconFor('list-view')
const Close = iconFor('close')
const Warning = iconFor('warning')
const strip = ref<HTMLElement>()
const dialog = ref<HTMLDialogElement>()
const filter = ref('')
const term = computed(() => filter.value.trim().toLocaleLowerCase('pt-BR'))
const results = computed(() => props.tabs.filter(tab => tab.title.toLocaleLowerCase('pt-BR').includes(term.value)))

function tabIcon(file: OpenDocument) {
  return file.comparison ? Comparison : file.untitled ? Draft : fileIconFor(file.name)
}

function selected() {
  return strip.value?.querySelector<HTMLButtonElement>('[aria-selected="true"]')
}
function edges() {
  const row = strip.value
  if (!row) return
  row.toggleAttribute('data-before', row.scrollLeft > 1)
  row.toggleAttribute('data-after', row.scrollLeft + row.clientWidth < row.scrollWidth - 1)
}
function reveal() {
  if (!props.active) return
  selected()?.parentElement?.scrollIntoView({ block: 'nearest', inline: 'nearest' })
  edges()
}
function focusSelected() {
  selected()?.focus({ preventScroll: true })
  reveal()
}
function showList() {
  filter.value = ''
  dialog.value?.showModal()
}
async function select(id: DocumentId) {
  dialog.value?.close()
  emit('select', id)
  await nextTick()
  focusSelected()
}
function move(event: KeyboardEvent, index: number) {
  const last = props.tabs.length - 1
  const positions: Record<string, number> = {
    Home: 0, End: last, ArrowLeft: index ? index - 1 : last, ArrowRight: index === last ? 0 : index + 1,
  }
  if (!Object.hasOwn(positions, event.key)) return
  event.preventDefault()
  void select(props.tabs[positions[event.key]].id)
}
function scroll(event: WheelEvent) {
  const row = strip.value
  if (!row || event.ctrlKey || event.deltaX || !event.deltaY || row.scrollWidth <= row.clientWidth) return
  event.preventDefault()
  row.scrollLeft += event.deltaY * (event.deltaMode === 1 ? 16 : 1)
}

const resize = new ResizeObserver(reveal)
onMounted(() => { if (strip.value) resize.observe(strip.value) })
onBeforeUnmount(() => resize.disconnect())
watch([() => props.current, () => props.active, () => props.tabs], reveal, { flush: 'post' })
defineExpose({ focusSelected })
</script>

<template>
  <EditorCommandBar class="editor-tabs">
    <div ref="strip" class="strip" role="tablist" aria-label="Arquivos abertos" @wheel="scroll" @scroll="edges">
      <div v-for="(tab, index) in tabs" :key="tab.id" class="tab" :class="{ selected: tab.id === current }"
        role="presentation" @auxclick.middle.prevent="emit('close', tab.id)">
        <button :id="'tab-' + tab.id" type="button" role="tab" :aria-selected="tab.id === current"
          :aria-controls="'panel-' + tab.id" :tabindex="tab.id === current ? 0 : -1" v-bind="changesHint(tab.title, tab.dirty)"
          :aria-label="tab.title" @click="select(tab.id)" @keydown="move($event, index)"
          @keydown.delete.prevent="emit('close', tab.id)">
          <IconWithChanges :dirty="tab.dirty">
            <component :is="tabIcon(tab.document)" :size="17" />
          </IconWithChanges>
          <span class="label"><bdi>{{ tab.label }}</bdi></span>
          <Warning v-if="tab.document.issue" class="attention" :size="15" aria-hidden="true" />
        </button>
        <button type="button" class="close" :aria-label="'Fechar ' + tab.title"
          :tabindex="tab.id === current ? 0 : -1" @click="emit('close', tab.id)">
          <Close :size="14" aria-hidden="true" />
        </button>
      </div>
    </div>
    <button type="button" class="create" aria-label="Novo arquivo" @click="emit('create')">
      <New :size="18" aria-hidden="true" />
    </button>
    <button type="button" class="save-all" aria-label="Salvar todos" data-hint="Salvar todos (Ctrl+Alt+S)"
      aria-keyshortcuts="Control+Alt+s Meta+Alt+s" :disabled="!canSaveAll" :aria-busy="savingAll" @click="emit('saveAll')">
      <Loading v-if="savingAll" :size="18" aria-hidden="true" />
      <SaveAll v-else :size="18" aria-hidden="true" />
    </button>
    <button type="button" class="show-list" aria-label="Listar abas" :data-hint="'Listar abas (' + tabs.length + ')'"
      aria-haspopup="dialog" @click="showList">
      <List :size="18" aria-hidden="true" /> {{ tabs.length }}
    </button>
  </EditorCommandBar>
  <dialog ref="dialog" aria-labelledby="open-tabs-title" @click.self="dialog?.close()">
    <div class="list-body">
      <header>
        <h2 id="open-tabs-title">Abas abertas</h2>
        <button type="button" class="icon" aria-label="Fechar lista de abas" @click="dialog?.close()">
          <Close :size="18" aria-hidden="true" />
        </button>
      </header>
      <input v-model="filter" type="search" aria-label="Filtrar abas" placeholder="Filtrar por nome ou pasta"
        spellcheck="false" autofocus @keydown.enter.prevent="results.length && select(results[0].id)">
      <div class="results">
        <p v-if="!results.length" role="status">Nenhuma aba encontrada.</p>
        <button v-for="tab in results" :key="tab.id" type="button" :aria-label="tab.title"
          v-bind="changesHint(tab.title, tab.dirty)" :aria-current="tab.id === current || undefined" @click="select(tab.id)">
          <IconWithChanges :dirty="tab.dirty">
            <component :is="tabIcon(tab.document)" :size="19" />
          </IconWithChanges>
          <span class="label">
            <bdi>{{ tab.document.name }}</bdi>
            <small v-if="tab.document.comparison"><bdi>{{ tab.title }}</bdi></small>
            <small v-else>{{ tab.document.untitled ? 'Rascunho local' : tab.document.path || 'Raiz do projeto' }}</small>
          </span>
          <Warning v-if="tab.document.issue" class="attention" :size="16" aria-hidden="true" />
        </button>
      </div>
    </div>
  </dialog>
</template>

<style scoped>
.editor-tabs, .strip, .tab, button, header { display: flex; align-items: center }
.editor-tabs {
  flex: none; min-width: 0; background: var(--bg); color: var(--sub); border-bottom: 1px solid var(--line);
  font-size: var(--font-size-sm); --tab-height: max(42px, var(--control-lg));
}
.strip {
  min-width: 0; flex: 1; overflow-x: auto; overscroll-behavior-x: contain; scrollbar-width: none; scroll-padding-inline: 22px;
  mask-image: linear-gradient(to right, transparent, black var(--before, 0px), black calc(100% - var(--after, 0px)), transparent);
}
.strip[data-before] { --before: 22px }
.strip[data-after] { --after: 22px }
.tab { flex: none; max-width: min(19rem, 100% - 44px); border-right: 1px solid var(--line); padding-right: var(--space-1) }
button { font-weight: 550; gap: var(--space-2); border-radius: var(--radius-sm) }
button:focus-visible { outline-offset: -2px }
button :deep(svg) { flex: none }
.tab:hover, .create:hover, .save-all:enabled:hover, .show-list:hover, .results button:hover { color: var(--text); background: var(--hover) }
.tab.selected { color: var(--text); background: var(--paper); box-shadow: inset 0 3px var(--primary) }
.tab [role="tab"] { min-width: 0; height: var(--tab-height); padding: 0 var(--space-2-5) 0 var(--space-3) }
.tab .label { overflow: hidden; text-overflow: ellipsis; white-space: nowrap }
.selected [role="tab"], .attention { color: var(--accent) }
.selected [role="tab"] .label { color: var(--text) }
.close { flex: none; width: 26px; height: 28px; justify-content: center; color: var(--muted) }
.close:hover { background: var(--line); color: var(--text) }
.create, .save-all, .show-list { height: var(--tab-height); padding: 0 var(--space-3); border-left: 1px solid var(--line); border-radius: 0 }
.create, .save-all { color: var(--accent); min-width: var(--tab-height); justify-content: center }
.save-all:disabled { color: var(--muted); opacity: .65; cursor: default }
.save-all:enabled { background: var(--wash) }
@media (prefers-reduced-motion: no-preference) {
  .save-all[aria-busy="true"] :deep(svg) { animation: refresh-spin .9s linear infinite }
}
@container stage (max-width: 44rem) {
  .create, .save-all, .show-list { padding-inline: var(--space-2) }
}
dialog { width: min(30rem, 94vw); max-width: none; padding: 0; background: var(--paper); box-shadow: var(--shadow-float) }
dialog::backdrop { background: var(--backdrop) }
.list-body { max-height: 76dvh; display: flex; flex-direction: column; gap: var(--space-2); padding: var(--space-3) }
header { justify-content: space-between; gap: var(--space-2) }
h2 { font-size: var(--font-size-lg) }
input {
  flex: none; min-height: var(--control-lg); border: 1px solid var(--field-edge); border-radius: var(--radius-md);
  padding: var(--space-2) var(--space-3); background: var(--field);
}
.results { overflow-y: auto; overscroll-behavior: contain }
.results button { width: 100%; padding: var(--space-2); text-align: start; gap: var(--space-3) }
.results .label { min-width: 0; flex: 1; overflow-wrap: anywhere }
small { display: block; color: var(--muted); font-size: var(--font-size-xs); font-weight: 450 }
.results button[aria-current] { color: var(--accent); background: var(--wash) }
p { margin: var(--space-3); color: var(--muted) }
@media (pointer: coarse) {
  .editor-tabs { --tab-height: max(46px, var(--control-lg)) }
  .close { width: 36px; height: 40px }
  input { font-size: max(1rem, var(--font-size-md)) }
}
</style>
