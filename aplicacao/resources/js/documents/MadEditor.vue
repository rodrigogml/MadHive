<script setup lang="ts">
import { computed, defineAsyncComponent, inject, nextTick, ref, shallowReactive, watch } from 'vue'
import { iconFor } from '../iconography/symbols'
import type { DocumentTarget } from './documentFormats'
import { protectEditsKey, type DocumentEdit, type DocumentId, type DocumentSession, type OpenDocument } from './useDocumentWindows'
import DocumentTabs from './DocumentTabs.vue'
import DocumentWindow from './DocumentWindow.vue'

const EditorReview = defineAsyncComponent(() => import('./EditorReview.vue'))
const ConflictEditor = defineAsyncComponent(() => import('./ConflictEditor.vue'))
const props = defineProps<{ session: DocumentSession; active: boolean; projectId?: string }>()
defineEmits<{ openDocument: [target: DocumentTarget]; browse: []; selectProject: [] }>()
const protect = inject(protectEditsKey)!
const { tabs, current, dirty, saving, savingAll } = props.session
const canSaveAll = computed(() => dirty.value && !saving.value)
const feedback = ref('')
const failed = ref<{ id: DocumentId; title: string; error: string }>()
const strip = ref<InstanceType<typeof DocumentTabs>>()
const start = ref<HTMLButtonElement>()
const visited = shallowReactive(new Set<DocumentId>())
const Editor = iconFor('mad-editor')
const New = iconFor('new-document')
const Files = iconFor('project-files')
const Project = iconFor('project-picker')
const Warning = iconFor('warning')
const notices: Record<NonNullable<OpenDocument['issue']>, string> = {
  missing: 'O arquivo não está mais disponível neste caminho.',
  collision: 'O destino da movimentação já está aberto em outra aba.',
  uncertain: 'A operação pode ter substituído o arquivo desta aba.',
  format: 'O novo nome do arquivo exige outra forma de leitura.',
}

// Ao reabrir a janela, a lista é restaurada imediatamente e cada leitor só nasce na primeira visita.
watch([props.session.selected, () => props.active], ([tab, active]) => {
  if (active && tab && !tab.document.issue) visited.add(tab.id)
}, { immediate: true })

function editing(id: DocumentId, edit?: DocumentEdit) {
  props.session.initial.delete(id)
  if (edit) props.session.edits.set(id, edit)
  else props.session.edits.delete(id)
}

function newDocument() {
  if (props.projectId) props.session.newDraft(props.projectId)
}

async function saveAll() {
  if (!canSaveAll.value) return
  feedback.value = ''
  failed.value = undefined
  const result = await props.session.savePending()
  if (!result) return
  if (result.stopped?.error) {
    // Na própria aba, o editor já mostra o erro ao lado do texto.
    if (result.stopped.id !== current.value) failed.value = result.stopped
    return
  }
  const saved = result.saved === 1 ? '1 arquivo salvo.' : result.saved + ' arquivos salvos.'
  feedback.value = result.stopped ? 'Salvamento cancelado. ' + (result.saved ? saved : '') : saved
}

watch(feedback, (text, _, cleanup) => {
  if (!text) return
  const timer = window.setTimeout(() => { feedback.value = '' }, 3000)
  cleanup(() => clearTimeout(timer))
})
watch([current, tabs], () => {
  const id = failed.value?.id
  if (id && (id === current.value || !props.session.edits.get(id)?.dirty)) failed.value = undefined
})

watch(() => props.active, (active, _, cleanup) => {
  if (!active) return
  function shortcut(event: KeyboardEvent) {
    if (event.defaultPrevented || event.isComposing || event.shiftKey || !event.altKey || !(event.ctrlKey || event.metaKey)
      || (event.code !== 'KeyS' && event.key.toLowerCase() !== 's') || document.querySelector('dialog[open]')) return
    if (event.target instanceof Element && event.target.closest('.workspace-tools, [popover]')) return
    event.preventDefault()
    if (!event.repeat) void saveAll()
  }
  window.addEventListener('keydown', shortcut)
  cleanup(() => window.removeEventListener('keydown', shortcut))
}, { immediate: true })

async function closeTab(id: DocumentId) {
  if (!await protect('fechar a aba', (_, candidate) => candidate === id)) return
  if (!props.session.documents.has(id)) return
  await removeTab(id)
}

async function removeTab(id: DocumentId) {
  props.session.remove(id)
  visited.delete(id)
  await nextTick()
  if (current.value) strip.value?.focusSelected()
  else start.value?.focus()
}
</script>

<template>
  <template v-if="tabs.length">
    <DocumentTabs ref="strip" :tabs="tabs" :current="current" :active="active" :can-save-all="canSaveAll"
      :saving-all="savingAll" @select="session.select" @close="closeTab" @create="newDocument" @save-all="saveAll" />
    <div v-if="failed" class="file-warning" role="alert">
      <Warning :size="18" aria-hidden="true" />
      <span><bdi>{{ failed.title }}</bdi> — {{ failed.error }}</span>
      <button type="button" @click="session.select(failed.id)">Ver arquivo</button>
    </div>
    <div v-if="feedback" class="save-feedback" role="status"><span>{{ feedback }}</span></div>
    <div v-for="tab in tabs" v-show="tab.id === current" :id="'panel-' + tab.id" :key="tab.id"
      class="document-panel" role="tabpanel" :aria-labelledby="'tab-' + tab.id">
      <div v-if="tab.document.issue" class="file-warning" role="status">
        <Warning :size="18" aria-hidden="true" />
        <span>{{ notices[tab.document.issue] }} Feche a aba e abra o arquivo desejado pelo explorador.</span>
      </div>
      <ConflictEditor v-if="visited.has(tab.id) && tab.document.comparison?.conflict" :key="tab.document.comparison.key"
        :conflict="tab.document.comparison.conflict"
        :tab-id="tab.id" :active="active && tab.id === current" :saving-all="savingAll" @editing="editing(tab.id, $event)" />
      <EditorReview v-else-if="visited.has(tab.id) && tab.document.comparison" :source="tab.document.comparison" />
      <DocumentWindow v-else-if="visited.has(tab.id)" :key="tab.document.readerKey"
        :tab-id="tab.id" :initial="session.initial.get(tab.id)" :saving-all="savingAll" @discard-draft="removeTab(tab.id)"
        @editing="editing(tab.id, $event)" @cancel-edit="protect('sair da edição', (_, id) => id === tab.id)"
        :document="tab.document" :active="active && tab.id === current" @open-document="$emit('openDocument', $event)" />
    </div>
  </template>
  <div v-else class="empty-editor">
    <Editor :size="46" aria-hidden="true" />
    <h2>{{ projectId ? 'Nenhum arquivo aberto' : 'Selecione um projeto para abrir arquivos' }}</h2>
    <button v-if="projectId" type="button" @click="newDocument">
      <New :size="18" aria-hidden="true" /> Novo arquivo
    </button>
    <button v-if="projectId" ref="start" class="browse" type="button" @click="$emit('browse')">
      <Files :size="18" aria-hidden="true" /> Abrir arquivos do projeto
    </button>
    <button v-else ref="start" type="button" @click="$emit('selectProject')">
      <Project :size="18" aria-hidden="true" /> Escolher projeto
    </button>
  </div>
</template>

<style scoped>
.document-panel { display: flex; flex-direction: column; flex: 1; min-height: 0; min-width: 0 }
.empty-editor {
  flex: 1; overflow: auto; display: grid; justify-items: center; align-content: safe center;
  text-align: center; gap: var(--space-4); padding: var(--space-5); color: var(--muted);
}
.empty-editor h2 { color: var(--text); font-size: var(--font-size-lg) }
.empty-editor button {
  display: flex; align-items: center; gap: var(--space-2); font-weight: 600;
  min-height: var(--control-lg); padding-inline: var(--space-4); background: var(--primary); color: var(--on-primary);
}
.empty-editor .browse { background: var(--surface); color: var(--text); border: 1px solid var(--line) }
.empty-editor button:hover { box-shadow: inset 0 0 0 1px var(--accent) }
.file-warning { display: flex; align-items: center; gap: var(--space-2); padding: var(--space-3); background: var(--wash) }
.file-warning svg { color: var(--accent); flex: none }
.file-warning span { overflow-wrap: anywhere }
.file-warning button { flex: none; margin-left: auto; font-weight: 600; color: var(--accent); min-height: var(--control-md) }
.save-feedback { position: relative; z-index: 4; height: 0; pointer-events: none }
.save-feedback span {
  position: absolute; right: var(--space-3); top: var(--space-2); background: var(--paper); color: var(--text);
  padding: var(--space-2) var(--space-3); border: 1px solid var(--line); border-radius: var(--radius-md);
  box-shadow: var(--shadow-card); font-size: var(--font-size-sm);
}
</style>
