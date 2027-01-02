<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { ChevronRight, X } from '@lucide/vue'
import { iconFor } from '../iconography/symbols'
import IconWithChanges, { changesHint } from '../iconography/IconWithChanges.vue'
import ProjectFiles from './ProjectFiles.vue'
import GitPanel from '../git/GitPanel.vue'
import DatabasePanel from '../databases/DatabasePanel.vue'
import type { FileHistory } from '../git/gitWorkspace'
import type { GitComparison } from '../git/gitApi'
import type { DocumentChanges } from '../documents/documentChanges'
import type { DocumentComparison } from '../documents/useDocumentWindows'
import type { DocumentTarget } from '../documents/documentFormats'
import { chatTool, menuTools, workspaceTools as tools, type ToolId } from './workspaceTools'

const props = defineProps<{
  phone: boolean
  mobileTool?: ToolId
  editorActive?: boolean
  editorDirty?: boolean
  dirtyPaths: readonly string[]
  openComparison: (request: GitComparison, signal: AbortSignal) => Promise<void>
  projectId?: string
  projectName?: string
  projectRevision: number
}>()
const emit = defineEmits<{
  open: [id: ToolId]
  openDocument: [target: DocumentTarget]
  compareDocuments: [comparison: DocumentComparison]
  newDocument: [path: string]
  documentChanges: [changes: DocumentChanges]
  openEditor: []
  openChat: []
  dismissMobile: []
}>()

const ToolsIcon = iconFor('workspace-tools')
const EditorIcon = iconFor('mad-editor')
const PinIcon = iconFor('pin-tools')
const UnpinIcon = iconFor('unpin-tools')
const tool = ref<ToolId>(tools[0].id)
const selectedTool = computed(() => tools.find(item => item.id === tool.value) ?? tools[0])
const projectKey = computed(() => (props.projectId ?? '') + ':' + props.projectRevision)
const pinned = ref(false)
const preview = ref(false)
const expanded = computed(() => pinned.value || preview.value)
const rail = ref<HTMLElement>()
const railFocused = ref(false)
const files = ref<InstanceType<typeof ProjectFiles>>()
const git = ref<InstanceType<typeof GitPanel>>()
const gitCount = ref<number>()
const databaseActive = computed(() => props.phone ? props.mobileTool === 'databases' : expanded.value && tool.value === 'databases')
const databaseTarget = computed(() => {
  if (!props.phone) return '#tool-section-databases'
  return databaseActive.value ? '#window-tool-databases .file-surface' : '#inactive-databases'
})
const gitActive = computed(() => props.phone ? props.mobileTool === 'git' : expanded.value && tool.value === 'git')
const gitTarget = computed(() => {
  if (!props.phone) return '#tool-section-git'
  return gitActive.value ? '#window-tool-git .file-surface' : '#inactive-git'
})
const gitHint = computed(() => !gitCount.value ? 'Git' :
  gitCount.value === 1 ? 'Git · 1 arquivo alterado' : 'Git · ' + gitCount.value + ' arquivos alterados')
watch(projectKey, () => { gitCount.value = undefined })
function refreshGit() {
  git.value?.refresh()
}
const filesActive = computed(() => props.phone ? props.mobileTool === 'files' : expanded.value && tool.value === 'files')
const filesTarget = computed(() => {
  if (!props.phone) return '#tool-section-files'
  return filesActive.value ? '#window-tool-files .file-surface' : '#inactive-files'
})
const handlesBack = computed(() => props.phone ? !!props.mobileTool : expanded.value && railFocused.value)
const sheet = ref<HTMLDialogElement>()
const sheetOpen = ref(false)

const viewport = ref(window.innerWidth)
const maxWidth = computed(() => Math.floor(viewport.value * (pinned.value ? 0.5 : 0.8)))
const minWidth = computed(() => Math.min(240, maxWidth.value))
const manualWidth = ref<number>()
const width = computed(() => clampWidth(manualWidth.value ?? viewport.value * 0.3))
let dragStart: { x: number; width: number } | undefined

function clampWidth(value: number) {
  return Math.min(maxWidth.value, Math.max(minWidth.value, Math.round(value)))
}
function startDrag(event: PointerEvent) {
  if (!event.isPrimary || event.button !== 0) return
  const handle = event.currentTarget as HTMLElement
  handle.focus({ preventScroll: true })
  handle.setPointerCapture(event.pointerId)
  dragStart = { x: event.clientX, width: width.value }
}
function resize(event: PointerEvent) {
  if (dragStart && (event.currentTarget as HTMLElement).hasPointerCapture(event.pointerId)) {
    manualWidth.value = clampWidth(dragStart.width + dragStart.x - event.clientX)
  }
}
function resizeWithKeyboard(event: KeyboardEvent) {
  const widths: Record<string, number> = {
    ArrowLeft: width.value + 20,
    ArrowRight: width.value - 20,
    Home: minWidth.value,
    End: maxWidth.value,
  }
  if (!Object.hasOwn(widths, event.key)) return
  event.preventDefault()
  manualWidth.value = clampWidth(widths[event.key])
}

function tab(id: ToolId) {
  return rail.value?.querySelector<HTMLButtonElement>('#tool-tab-' + id)
}
function activateTool(id: ToolId) {
  tool.value = id
  preview.value = true
  tab(id)?.focus({ preventScroll: true })
}
function moveTab(event: KeyboardEvent) {
  const current = tools.findIndex(item => item.id === tool.value)
  const last = tools.length - 1
  const indices: Record<string, number> = {
    ArrowUp: (current + last) % tools.length,
    ArrowDown: (current + 1) % tools.length,
    Home: 0,
    End: last,
  }
  if (!Object.hasOwn(indices, event.key)) return
  event.preventDefault()
  activateTool(tools[indices[event.key]].id)
}
function togglePin(event: MouseEvent) {
  (event.currentTarget as HTMLElement).focus({ preventScroll: true })
  preview.value = true
  pinned.value = !pinned.value
}
function dismissPreview(restoreFocus = false) {
  if (rail.value?.querySelector('dialog[open]')) return false
  if (pinned.value || !preview.value) return false
  if (restoreFocus) tab(tool.value)?.focus({ preventScroll: true })
  preview.value = false
  return true
}
function openEditor() {
  dismissPreview()
  emit('openEditor')
}
function openDocument(target: DocumentTarget) {
  dismissPreview()
  emit('openDocument', target)
}
function fileCreated(path: string, name: string) {
  refreshGit()
  return files.value?.fileCreated(path, name)
}
function documentChanges(changes: DocumentChanges) {
  emit('documentChanges', changes)
  refreshGit()
}
function escapePreview(event: KeyboardEvent) {
  if (rail.value?.querySelector('[popover]:popover-open')) return
  if (!event.defaultPrevented && dismissPreview(true)) {
    event.preventDefault()
    event.stopPropagation()
  }
}
function dismissOutside(event: Event) {
  if (!rail.value?.contains(event.target as Node)) dismissOnBlur()
}
function dismissOnBlur() {
  // O diálogo central recebe o foco. Cancelar deve devolver o usuário à mesma lista.
  if (!document.querySelector('#document-destination[open], dialog[open] #edits-title, .db-dialog[open]')) dismissPreview()
}
function onFocusOut(event: FocusEvent) {
  if (rail.value?.contains(event.relatedTarget as Node | null)) return
  railFocused.value = false
  // Ao atualizar a árvore, a própria linha pode ser substituída. O clique externo continua tratado por dismissOutside.
  if ((gitActive.value || databaseActive.value) && !event.relatedTarget) return
  dismissOnBlur()
}
function handleBack() {
  if (!handlesBack.value) return false
  if (filesActive.value) files.value?.goBack()
  if (gitActive.value) git.value?.goBack()
  if (databaseActive.value) {
    if (props.phone) emit('dismissMobile')
    else if (!dismissPreview(true)) return false
  }
  return true
}
function measureViewport() {
  viewport.value = window.innerWidth
}
function openSheet(event: MouseEvent) {
  (event.currentTarget as HTMLElement).focus({ preventScroll: true })
  sheet.value?.showModal()
  sheetOpen.value = true
}
function chooseMobileTool(id: ToolId) {
  sheet.value?.close()
  sheetOpen.value = false
  emit('open', id)
}
watch(() => props.phone, () => {
  sheet.value?.close()
  sheetOpen.value = false
  preview.value = false
  railFocused.value = false
})
onMounted(() => {
  window.addEventListener('resize', measureViewport)
  window.addEventListener('blur', dismissOnBlur)
  document.addEventListener('pointerdown', dismissOutside, true)
})
onUnmounted(() => {
  window.removeEventListener('resize', measureViewport)
  window.removeEventListener('blur', dismissOnBlur)
  document.removeEventListener('pointerdown', dismissOutside, true)
})

defineExpose({ handleBack, handlesBack, activateTool, fileCreated, dismissPreview, refreshGit,
  investigate: (request: FileHistory) => git.value?.investigate(request),
  refreshAfterGit: () => files.value?.refreshAfterGit() })
</script>

<template>
  <aside v-if="!phone" ref="rail" class="workspace-tools" :class="{ pinned }"
    :style="{ '--tools-width': width + 'px' }" aria-label="Painel de ferramentas"
    @focusin="railFocused = true" @focusout="onFocusOut" @keydown.esc="escapePreview">
    <div class="tool-rail">
      <button type="button" class="tool-button pin" aria-label="Fixar painel de ferramentas"
        :title="pinned ? 'Desafixar painel' : 'Fixar painel'" :aria-pressed="pinned" @click="togglePin">
        <component :is="pinned ? UnpinIcon : PinIcon" :size="18" aria-hidden="true" />
      </button>
      <div class="tool-shortcuts">
        <div class="tool-tabs" role="tablist" aria-label="Ferramentas" aria-orientation="vertical" @keydown="moveTab">
          <template v-for="item in tools" :key="item.id">
            <button :id="'tool-tab-' + item.id" type="button" class="tool-button" role="tab"
              :title="item.id === 'git' ? gitHint : item.label" :aria-label="item.label" :aria-selected="expanded && tool === item.id"
              :aria-controls="'tool-section-' + item.id" :tabindex="tool === item.id ? 0 : -1" @click="activateTool(item.id)">
              <component :is="item.icon" :size="18" aria-hidden="true" />
              <span v-if="item.id === 'git' && gitCount" class="git-count" aria-hidden="true">{{ gitCount > 99 ? '99+' : gitCount }}</span>
            </button>
            <span v-if="item.id === chatTool.id" class="tool-divider" aria-hidden="true"></span>
          </template>
        </div>
        <button id="show-mad-editor" type="button" class="tool-button" aria-label="MadEditor"
          v-bind="changesHint('MadEditor', editorDirty)" :aria-current="editorActive ? 'page' : undefined" @click="openEditor">
          <IconWithChanges :dirty="editorDirty"><EditorIcon :size="18" /></IconWithChanges>
        </button>
      </div>
    </div>
    <div v-show="expanded" class="tool-panel" tabindex="-1">
      <div class="tool-resize" role="separator" aria-label="Largura do painel de ferramentas" aria-orientation="vertical"
        :aria-valuenow="width" :aria-valuemin="minWidth" :aria-valuemax="maxWidth" tabindex="0"
        @pointerdown="startDrag" @pointermove="resize" @lostpointercapture="dragStart = undefined"
        @keydown="resizeWithKeyboard"></div>
      <h2>{{ selectedTool.label }}</h2>
      <section v-for="item in tools" v-show="tool === item.id" :id="'tool-section-' + item.id" :key="item.id"
        class="tool-content" :class="{ 'file-surface': item.id !== 'chat' }"
        role="tabpanel" :aria-labelledby="'tool-tab-' + item.id" tabindex="0">
        <component v-if="item.id === 'chat'" :is="item.view" :key="projectKey" :active="expanded && tool === item.id"
          :project-id="projectId" :project-name="projectName" @open-chat="activateTool('chat')" />
      </section>
    </div>
  </aside>

  <template v-else>
    <Teleport defer to="#mobile-tools">
      <button id="show-chat" type="button" :aria-label="chatTool.label" :title="chatTool.label"
        :aria-current="mobileTool === chatTool.id ? 'page' : undefined" @click="emit('open', chatTool.id)">
        <component :is="chatTool.icon" :size="22" aria-hidden="true" />
      </button>
      <button id="show-mad-editor" type="button" aria-label="MadEditor"
        v-bind="changesHint('MadEditor', editorDirty)" :aria-current="editorActive ? 'page' : undefined" @click="openEditor">
        <IconWithChanges :dirty="editorDirty"><EditorIcon :size="22" /></IconWithChanges>
      </button>
      <button id="show-tools" type="button" aria-label="Ferramentas" aria-haspopup="dialog"
        aria-controls="tool-sheet" :aria-expanded="sheetOpen" @click="openSheet">
        <ToolsIcon :size="22" aria-hidden="true" />
      </button>
    </Teleport>
    <dialog id="tool-sheet" ref="sheet" class="workspace-sheet" aria-labelledby="tool-sheet-title"
      @close="sheetOpen = false" @click.self="sheet?.close()">
      <div class="sheet-body">
        <button type="button" class="icon dismiss" autofocus aria-label="Fechar ferramentas" @click="sheet?.close()">
          <X :size="18" aria-hidden="true" />
        </button>
        <h2 id="tool-sheet-title"><ToolsIcon :size="22" aria-hidden="true" /> Ferramentas</h2>
        <button v-for="item in menuTools" :key="item.id" class="choice" type="button" @click="chooseMobileTool(item.id)">
          <component :is="item.icon" :size="18" aria-hidden="true" />
          <span>{{ item.label }}</span>
          <ChevronRight :size="16" aria-hidden="true" />
        </button>
      </div>
    </dialog>
  </template>
  <!-- A mesma lista acompanha a rotação da tela, inclusive durante a leitura de um documento. -->
  <div id="inactive-files" hidden></div>
  <Teleport defer :to="filesTarget">
    <ProjectFiles ref="files" :key="projectKey" :active="filesActive" :project-id="projectId" :project-name="projectName"
      @open-chat="emit('openChat')" @open-document="openDocument" @new-document="emit('newDocument', $event)"
      @document-changes="documentChanges" @compare-documents="emit('compareDocuments', $event)" />
  </Teleport>
  <div id="inactive-git" hidden></div>
  <Teleport defer :to="gitTarget">
    <GitPanel ref="git" :key="projectKey" :active="gitActive" :project-id="projectId" :project-name="projectName"
      :open-comparison="openComparison" :dirty-paths="dirtyPaths" @count="gitCount = $event" @open-document="openDocument"
      @open-conflict="emit('compareDocuments', $event)" />
  </Teleport>
  <div id="inactive-databases" hidden></div>
  <Teleport defer :to="databaseTarget">
    <DatabasePanel :key="projectKey" :active="databaseActive" :phone="phone"
      :project-id="projectId" :project-name="projectName" />
  </Teleport>
</template>

<style scoped>
.workspace-tools {
  --rail-target: max(36px, var(--control-md));
  --rail-width: calc(var(--rail-target) + 2 * var(--space-half) + 1px);
  position: relative; flex: none; width: var(--rail-width); min-height: 0; z-index: 1;
  isolation: isolate;
}
.workspace-tools.pinned { width: var(--tools-width) }
.tool-rail {
  position: absolute; z-index: 1; inset: 0 0 0 auto; width: var(--rail-width);
  display: flex; flex-direction: column; align-items: center; gap: var(--space-1);
  padding: var(--space-2) var(--space-half); overflow-y: auto; overscroll-behavior: contain;
  background: var(--paper); border-inline-start: 1px solid var(--line);
}
/* O editor ocupa a segunda posição da grade sem integrar a navegação por setas das abas do painel. */
.tool-shortcuts { display: grid; grid-template-columns: var(--rail-target); gap: var(--space-half) }
.tool-tabs { display: contents }
.tool-shortcuts #show-mad-editor { grid-row: 2 }
.tool-divider { height: 1px; margin-block: var(--space-half); background: var(--rail-divider) }
.tool-button {
  position: relative;
  display: grid; flex: none; place-items: center; width: var(--rail-target);
  height: var(--rail-target); color: var(--sub); border-radius: var(--radius-md);
}
.git-count {
  position: absolute; top: 0; right: 0; min-width: 15px; padding-inline: 3px;
  border-radius: 10px; background: var(--primary); color: var(--on-primary);
  font-size: 10px; font-weight: 700; line-height: 15px;
}
@media (pointer: coarse) {
  .workspace-tools { --rail-target: max(44px, var(--control-md)) }
}
.tool-button:focus-visible { outline-offset: -2px }
.tool-button:hover { background: var(--hover); color: var(--text) }
.tool-button:is([aria-pressed="true"], [aria-selected="true"]), #show-mad-editor[aria-current="page"] {
  background: var(--wash); color: var(--accent);
}
.tool-panel {
  position: absolute; inset: 0 var(--rail-width) 0 auto;
  width: calc(var(--tools-width) - var(--rail-width));
  display: flex; flex-direction: column; min-height: 0;
  background: var(--paper); border-inline-start: 1px solid var(--line); box-shadow: var(--shadow-float);
}
.pinned .tool-panel { box-shadow: none }
.tool-panel > h2 {
  padding: var(--space-3) var(--space-4); border-bottom: 1px solid var(--line);
  background: var(--surface); font-size: var(--font-size-lg); overflow-wrap: anywhere;
}
.tool-content {
  overflow: auto; overscroll-behavior: contain; min-height: 0; flex: 1; padding: var(--space-3);
}
.tool-content.file-surface { padding: 0 }
.tool-content:focus-visible { outline-offset: -2px }
.tool-resize {
  position: absolute; inset: 0 auto 0 -5px; width: 10px;
  cursor: col-resize; touch-action: none; z-index: 1;
}
.tool-resize:hover, .tool-resize:focus-visible { background: var(--wash) }
</style>
