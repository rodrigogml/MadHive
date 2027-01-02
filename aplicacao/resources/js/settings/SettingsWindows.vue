<script setup lang="ts">
import { computed, nextTick, provide, ref, watch, type Component } from 'vue'
import { Minus, X } from '@lucide/vue'
import { windows as systemWindows, type WindowCategory, type WindowId as SystemId } from '../workspace/systemWindows'
import { iconFor } from '../iconography/symbols'
import { documentFormat, type DocumentTarget } from '../documents/documentFormats'
import DocumentDestination from '../documents/DocumentDestination.vue'
import { useDocumentDestination } from '../documents/useDocumentDestination'
import PendingEdits from '../documents/PendingEdits.vue'
import { useDocumentWindows, protectEditsKey, type DocumentComparison, type ProtectEdits } from '../documents/useDocumentWindows'
import { applyDocumentChanges } from '../documents/documentChanges'
import { readGitComparison } from '../git/gitComparison'
import { createGitWorkspace, gitKey } from '../git/gitWorkspace'
import { gitQuery, type GitComparison } from '../git/gitApi'
import MadEditor from '../documents/MadEditor.vue'
import { createDatabaseWorkspace, databaseKey } from '../databases/databaseWorkspace'
import DatabaseWindow from '../databases/DatabaseWindow.vue'
import IconographyBrowser from '../iconography/IconographyBrowser.vue'
import ProjectsSettings from './ProjectsSettings.vue'
import CodexSettings from '../codex/CodexSettings.vue'
import KnowledgeBrowser from '../knowledge/KnowledgeBrowser.vue'
import ContentLoading from '../workspace/ContentLoading.vue'
import WorkspaceTools from '../workspace/WorkspaceTools.vue'
import WorkspaceWindowSwitcher from '../workspace/WorkspaceWindowSwitcher.vue'
import type { Project } from '../workspace/project'
import { workspaceTools, type ToolId } from '../workspace/workspaceTools'
import '../../css/settings.css'

const props = defineProps<{
  layout: 'phone' | 'tablet' | 'desktop'
  projects?: Project[]
  currentProject?: string
  projectRevision: number
  failed: boolean
}>()
const emit = defineEmits<{ retry: []; selectProject: []; catalog: [projects: Project[], moved?: string] }>()

type WindowId = SystemId | 'mad-editor' | 'databases'
type WindowInfo = { title: string; context: string; icon: Component; category: WindowCategory | 'document' }
const editor = useDocumentWindows()
const confirmation = ref<InstanceType<typeof PendingEdits>>()
const protect: ProtectEdits = (action, scope) => confirmation.value!.protect(action, scope)
provide(protectEditsKey, protect)
const EditorIcon = iconFor('mad-editor')
const projectKey = computed(() => (props.currentProject ?? '') + ':' + props.projectRevision)
const databases = createDatabaseWorkspace(() => props.currentProject, () => projectKey.value, () => {
  tools.value?.dismissPreview()
  open('databases')
}, () => {
  if (props.layout === 'phone') openTool('databases')
  else tools.value?.activateTool('databases')
})
provide(databaseKey, databases)
const windows = computed<Record<string, WindowInfo>>(() => ({
  ...systemWindows,
  databases: {
    title: 'Bancos de dados', icon: iconFor('database-explorer'), category: 'document',
    context: databases.title.value,
  },
  'mad-editor': {
    title: 'MadEditor', icon: EditorIcon, category: 'document',
    context: [projectName.value, editor.selected.value?.title].filter(Boolean).join(' · '),
  },
}))
const opened = ref<WindowId[]>([])
const openedTools = ref<ToolId[]>([])
const toolWindows = computed(() => workspaceTools.filter(item => openedTools.value.includes(item.id)))
const active = ref<WindowId>()
const mobileTool = ref<ToolId>()
const visibleWindow = computed(() => mobileTool.value ? undefined : active.value)
const category = computed(() => active.value ? windows.value[active.value].category : undefined)
const projectName = computed(() => props.projects?.find(project => project.id === props.currentProject)?.name)
const dirty = ref<Partial<Record<WindowId, boolean>>>({})
const busy = ref<Partial<Record<WindowId, boolean>>>({})
const tasks = computed(() => opened.value.map(id => {
  const { title, icon } = windows.value[id]
  return { id, icon, title, changed: id === 'mad-editor' ? editor.dirty.value : !!dirty.value[id] }
}))
const hasDrafts = computed(() => tasks.value.some(task => task.changed))
const editorDirty = editor.dirty
const stage = ref<HTMLElement>()
const tools = ref<InstanceType<typeof WorkspaceTools>>()
const git = createGitWorkspace(editor, protect, () => projectKey.value, () => tools.value?.refreshAfterGit(), request => {
  if (props.layout === 'phone') openTool('git')
  else tools.value?.activateTool('git')
  void nextTick(() => tools.value?.investigate(request))
})
provide(gitKey, git)
const toolHandlesBack = computed(() => !!tools.value?.handlesBack)
const knowledge = ref<InstanceType<typeof KnowledgeBrowser>[]>([])
const iconography = ref<InstanceType<typeof IconographyBrowser>[]>([])
let previous: WindowId[] = []

async function openDocument(target: DocumentTarget) {
  const format = documentFormat(target.name, target.asText, target.asHex)
  if (!props.currentProject || !format) return
  if (editor.edits.size && !await protect('trocar o modo de abertura', doc =>
    !doc.untitled && !doc.comparison && doc.path === target.path && doc.name === target.name && doc.format !== format)) return
  editor.register(props.currentProject, target, format)
  open('mad-editor')
}
async function openComparison(request: GitComparison, signal: AbortSignal) {
  const project = props.currentProject
  const key = projectKey.value
  if (!project) return
  const comparison = await compareVersions(project, request, signal)
  if (key !== projectKey.value || signal.aborted) return
  showComparison(comparison)
}

async function compareVersions(project: string, request: GitComparison, signal: AbortSignal) {
  const comparison = await readGitComparison(project, request, editor.readDraft, signal)
  const target = request.preparation
  if (target && !comparison.before.notice && !comparison.after.notice) {
    const { root, path } = request
    comparison.preparation = {
      source: target.source,
      async apply(text, restore) {
        const key = projectKey.value
        const action = restore ? 'restore-text' : 'index-text'
        const result = await git.execute(project, root, target.version, action, {
          source: target.source, path, base: comparison.before.text, current: comparison.after.text,
          text, confirmed: restore,
        })
        tools.value?.refreshGit()
        // Não reabrir uma aba fechada nem roubar o foco de outra durante a gravação.
        const tab = editor.tabs.value.find(item => item.document.comparison === comparison)
        if (tab) {
          try {
            const state = await gitQuery(project, 'status', { root })
            const next = { ...request, preparation: { ...target, version: state.version } }
            if (target.source === 'disk') {
              next.from = 'index'
              next.fromLabel = 'Preparado'
            }
            const updated = await compareVersions(project, next, new AbortController().signal)
            if (projectKey.value === key && editor.documents.get(tab.id)?.comparison === comparison) {
              editor.documents.set(tab.id, { ...tab.document, comparison: updated })
            }
          } catch {
            return 'Alteração aplicada. Reabra a comparação para conferir a nova versão.'
          }
        }
        return result.message ?? 'Alteração aplicada.'
      },
    }
  }
  return comparison
}
function showComparison(comparison: DocumentComparison) {
  if (comparison.projectId !== props.currentProject) return
  editor.openComparison(comparison)
  tools.value?.dismissPreview()
  open('mad-editor')
}
watch(editor.saving, saving => {
  if (!saving) tools.value?.refreshGit()
})
const { destination, newFileAt } = useDocumentDestination(editor, () => props.currentProject, (file, fromExplorer) => {
  tools.value?.fileCreated(file.path, file.name)
  if (fromExplorer) {
    tools.value?.dismissPreview()
    open('mad-editor', false)
  }
})

function browseFiles() {
  if (props.layout === 'phone') openTool('files')
  else tools.value?.activateTool('files')
}
function open(id: WindowId, focusTitle = true) {
  if (active.value && active.value !== id) {
    previous = [...previous.filter(item => item !== id), active.value]
  }
  mobileTool.value = undefined
  activate(id, focusTitle)
}
function activate(id: WindowId, focusTitle = true) {
  if (!opened.value.includes(id)) opened.value.push(id)
  active.value = id
  if (focusTitle) nextTick(() => {
    if (visibleWindow.value === id) stage.value?.querySelector<HTMLElement>('#title-' + id)?.focus({ preventScroll: true })
  })
}
function openTool(id: ToolId, focusTitle = true) {
  if (!openedTools.value.includes(id)) openedTools.value.push(id)
  mobileTool.value = id
  if (focusTitle) nextTick(() => stage.value?.querySelector<HTMLElement>('#title-tool-' + id)?.focus({ preventScroll: true }))
}
function openReviewChat() {
  if (props.layout === 'phone') openTool('chat', false)
  else tools.value?.activateTool('chat')
}
function dismissTools() {
  if (!mobileTool.value) return
  const trigger = mobileTool.value === 'chat' ? '#show-chat' : '#show-tools'
  mobileTool.value = undefined
  nextTick(() => stage.value?.querySelector<HTMLElement>(trigger)?.focus({ preventScroll: true }))
}
function toolBack() {
  return tools.value?.handleBack()
}
function minimize() {
  const id = active.value
  previous = []
  active.value = undefined
  if (id) nextTick(() => {
    const target = props.layout === 'phone' ? '#show-windows' : '#task-' + id
    stage.value?.querySelector<HTMLElement>(target)?.focus()
  })
}
function goBack() {
  if (!active.value) return false
  if (active.value === 'mad-editor' && editor.goBack()) {
    nextTick(() => stage.value?.querySelector<HTMLElement>('#tab-' + editor.current.value)?.focus({ preventScroll: true }))
    return true
  }
  if (active.value === 'knowledge' && knowledge.value[0]?.goBack()) return true
  if (active.value === 'iconography' && iconography.value[0]?.goBack()) return true
  const last = previous.pop()
  if (last) activate(last)
  else minimize()
  return true
}
async function close(id: WindowId) {
  if (id === 'mad-editor' && editor.edits.size && !await protect('fechar o MadEditor')) return
  if (busy.value[id]) return
  if (dirty.value[id] && !window.confirm('Fechar ' + windows.value[id].title + ' e descartar as alterações desta janela?')) return
  delete dirty.value[id]
  delete busy.value[id]
  opened.value = opened.value.filter(item => item !== id)
  if (id === 'mad-editor') editor.suspend()
  if (id === 'databases') databases.clearTabs()
  previous = previous.filter(item => item !== id)
  if (active.value !== id) return
  const other = opened.value.at(-1)
  previous = previous.filter(item => item !== other)
  if (other) activate(other)
  else active.value = undefined
}
// Uma mudança de raiz invalida inclusive as leituras minimizadas e seus vínculos no histórico.
watch([() => props.currentProject, () => props.projectRevision], (_, [previousProject]) => {
  editor.clear()
  if (opened.value.includes('databases')) close('databases')
  if (previousProject && opened.value.includes('mad-editor')) close('mad-editor')
})
watch(() => props.layout, layout => {
  if (layout === 'phone') return
  mobileTool.value = undefined
  openedTools.value = []
})
defineExpose({ open, goBack, toolBack, toolHandlesBack, active, category, hasDrafts, editorDirty, protect })
</script>

<template>
  <div ref="stage" class="stage" :class="{ flush: layout !== 'desktop' }">
    <div v-show="!active && !mobileTool" class="work-area"><slot /></div>
    <section v-for="id in opened" v-show="visibleWindow === id" :id="'window-' + id" :key="id"
      class="settings-window" :aria-labelledby="'title-' + id">
      <header class="window-header">
        <span class="window-symbol icon-frame" aria-hidden="true">
          <component :is="windows[id].icon" :size="24" />
        </span>
        <div class="title-block" :class="{ 'document-title': id === 'mad-editor' || id === 'databases' }">
          <span :title="windows[id].context">{{ windows[id].context }}</span>
          <h1 :id="'title-' + id" tabindex="-1" :title="windows[id].title">{{ windows[id].title }}</h1>
        </div>
        <button class="icon" title="Minimizar" :aria-label="'Minimizar ' + windows[id].title" @click="minimize">
          <Minus :size="18" />
        </button>
        <button class="icon" title="Fechar" :aria-label="'Fechar ' + windows[id].title"
          :disabled="busy[id] || (id === 'mad-editor' && editor.saving.value)" @click="close(id)"><X :size="19" /></button>
      </header>
      <MadEditor v-if="id === 'mad-editor'" :session="editor" :active="visibleWindow === id"
        :project-id="currentProject" @open-document="openDocument" @browse="browseFiles" @select-project="emit('selectProject')" />
      <DatabaseWindow v-else-if="id === 'databases'" />
      <KnowledgeBrowser v-else-if="id === 'knowledge'" ref="knowledge" :active="visibleWindow === id" @open-chat="openReviewChat" />
      <IconographyBrowser v-else-if="id === 'iconography'" ref="iconography" :active="visibleWindow === id" />
      <template v-else-if="id === 'projects'">
        <ProjectsSettings v-if="projects" :projects="projects" :current-project="currentProject"
          @dirty="dirty.projects = $event" @busy="busy.projects = $event"
          @catalog="(entries, moved) => emit('catalog', entries, moved)" />
        <div v-else-if="failed" class="loading" role="alert">
          Não foi possível carregar os projetos.
          <button class="action" @click="$emit('retry')">Tentar novamente</button>
        </div>
        <ContentLoading v-else label="Carregando projetos…" />
      </template>
      <CodexSettings v-else @dirty="dirty.executor = $event" @busy="busy.executor = $event" />
    </section>
    <template v-if="layout === 'phone'">
      <section v-for="item in toolWindows" v-show="mobileTool === item.id" :id="'window-tool-' + item.id"
        :key="item.id" class="settings-window" :aria-labelledby="'title-tool-' + item.id">
        <header class="window-header">
          <span class="window-symbol icon-frame" aria-hidden="true"><component :is="item.icon" :size="24" /></span>
          <div class="title-block">
            <h1 :id="'title-tool-' + item.id" tabindex="-1">{{ item.label }}</h1>
          </div>
          <button class="icon" type="button" :aria-label="'Fechar ' + item.label" @click="dismissTools"><X :size="19" /></button>
        </header>
        <div class="tool-body" :class="{ 'file-surface': item.id !== 'chat' }">
          <component v-if="item.id === 'chat'" :is="item.view" :key="projectKey" :active="mobileTool === item.id"
            :project-id="currentProject" :project-name="projectName" @open-chat="openReviewChat" />
        </div>
      </section>
    </template>
    <WorkspaceWindowSwitcher :phone="layout === 'phone'" :windows="tasks" :active="visibleWindow" @activate="open" />
  </div>
  <PendingEdits ref="confirmation" :session="editor" />
  <DocumentDestination v-if="currentProject" ref="destination" :key="projectKey" :project-id="currentProject" :project-name="projectName" />
  <WorkspaceTools ref="tools" :phone="layout === 'phone'" :mobile-tool="mobileTool" :project-id="currentProject"
    :project-name="projectName" :project-revision="projectRevision" @open="openTool" @dismiss-mobile="dismissTools"
    :dirty-paths="editor.dirtyPaths.value" :open-comparison="openComparison" @compare-documents="showComparison"
    :editor-dirty="editorDirty" :editor-active="visibleWindow === 'mad-editor'" @open-editor="open('mad-editor')"
    @new-document="newFileAt" @document-changes="applyDocumentChanges(editor.documents, $event)"
    @open-chat="openReviewChat" @open-document="openDocument" />
</template>

<style scoped>
.stage { display: flex; flex-direction: column; container: stage / inline-size; isolation: isolate }
.work-area { flex: 1; min-height: 0; display: flex; flex-direction: column }
.tool-body { flex: 1; min-height: 0; overflow: auto; overscroll-behavior: contain; padding: var(--space-3) }
.tool-body.file-surface { padding: 0 }
.settings-window {
  display: flex; flex-direction: column; min-height: 0; flex: 1; overflow: hidden;
  background: var(--paper); border: 1px solid var(--line); border-radius: var(--radius-lg);
  margin: var(--space-3) var(--space-3) 0; box-shadow: var(--shadow-card);
}
.window-header {
  display: flex; gap: var(--space-2); align-items: center; padding: var(--space-3) var(--space-4);
  background: var(--surface); border-bottom: 1px solid var(--line);
}
.window-symbol {
  --frame-size: 44;
  margin-right: var(--space-1);
  background: var(--window-icon-bg); border: var(--window-icon-border);
}
.title-block { min-width: 0; flex: 1 }
.title-block span {
  color: var(--muted); font-size: var(--font-size-2xs); letter-spacing: .09em; font-weight: 650;
  text-transform: uppercase; display: block; text-wrap: balance; overflow-wrap: anywhere;
}
h1 { font-size: var(--font-size-xl); letter-spacing: -.03em; outline: none; line-height: 1.3; overflow-wrap: anywhere }
.document-title :is(h1, span) { white-space: nowrap; overflow: hidden; text-overflow: ellipsis }
.title-block.document-title span { text-transform: none; letter-spacing: normal; font-size: var(--font-size-xs) }
.flush .settings-window { margin: 0; border: none; border-radius: 0; box-shadow: none }
@media (pointer: coarse) {
  .icon { min-height: 40px; min-width: 40px }
}
@container stage (max-width: 48rem) {
  .window-header { gap: var(--space-1); padding: var(--space-2) var(--space-3) }
  .window-symbol { --frame-size: 36 }
  h1 { font-size: var(--font-size-lg) }
  .title-block span { font-size: var(--font-size-2xs); letter-spacing: .05em }
}
</style>
