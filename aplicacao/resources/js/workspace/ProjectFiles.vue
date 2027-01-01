<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, shallowRef, watch } from 'vue'
import { fileIconFor, iconFor } from '../iconography/symbols'
import { useGitWorkspace } from '../git/gitWorkspace'
import { documentFormat, type DocumentTarget } from '../documents/documentFormats'
import type { DocumentChanges } from '../documents/documentChanges'
import type { DocumentComparison } from '../documents/useDocumentWindows'
import CompareProjectFiles from './CompareProjectFiles.vue'
import ContentLoading from './ContentLoading.vue'
import ProjectFileActions from './ProjectFileActions.vue'
import ProjectFileDelivery from './ProjectFileDelivery.vue'
import ProjectFileManager from './ProjectFileManager.vue'
import ProjectFilePath from './ProjectFilePath.vue'
import { entryKey, fileSize, modifiedDate, selectedFolder, topLevelEntries } from './projectFileSelection'
import { supportsNativeFileShare } from './nativeFileShare'
import { defaultFilter, listProjectFiles, type FileAction, type FileEntry as Entry, type FileFilter, type FilePage, type FileResult } from './projectFilesApi'

type Listing = FilePage & { path: string; filter: FileFilter }
type Query = { path: string; offset: number; filter: FileFilter; all: boolean; created?: string }

const props = defineProps<{ projectId?: string; projectName?: string; active: boolean }>()
const emit = defineEmits<{
  openChat: []
  openDocument: [target: DocumentTarget]
  compareDocuments: [comparison: DocumentComparison]
  newDocument: [path: string]
  documentChanges: [changes: DocumentChanges]
}>()
const FolderIcon = iconFor('folder')
const GitIcon = iconFor('project-git')
const git = useGitWorkspace()
function historyOf(entry: Entry) {
  contextMenu.value?.hidePopover()
  git.investigate({ path: entryKey(entry), folder: entry.type === 'directory' })
}
const OpenFile = iconFor('open-document')
const CopyIcon = iconFor('copy')
const DeleteIcon = iconFor('delete')
const MoveIcon = iconFor('move-project-files')
const ShareIcon = iconFor('share-project-files')
const SendFilesIcon = iconFor('send-files-to-chat')
const SelectionMode = iconFor('file-selection-mode')
const SelectAll = iconFor('select-all-files')
const ClearSelection = iconFor('clear-file-selection')
const ParentFolder = iconFor('file-parent-folder')
const ChildFolder = iconFor('file-child-folder')
const NewFolder = iconFor('create-folder')
const NewFile = iconFor('new-document')
const Rename = iconFor('rename-entry')
const Upload = iconFor('upload-files')
const Download = iconFor('download')
const Details = iconFor('file-details')
const Search = iconFor('search')
const Sort = iconFor('sort-files')
const Clear = iconFor('clear-field')
const Close = iconFor('close')
const orders = [
  { sort: 'name', direction: 'asc', label: 'Nome · A a Z' },
  { sort: 'name', direction: 'desc', label: 'Nome · Z a A' },
  { sort: 'size', direction: 'asc', label: 'Tamanho · Menores primeiro' },
  { sort: 'size', direction: 'desc', label: 'Tamanho · Maiores primeiro' },
  { sort: 'modifiedAt', direction: 'desc', label: 'Data · Mais recentes' },
  { sort: 'modifiedAt', direction: 'asc', label: 'Data · Mais antigos' },
] as const
const countFormat = new Intl.NumberFormat('pt-BR')
const nativeShare = supportsNativeFileShare()
const listing = shallowRef<Listing>()
const filter = computed(() => listing.value?.filter ?? defaultFilter)
const currentOrder = computed(() => orders.findIndex(item =>
  item.sort === filter.value.sort && item.direction === filter.value.direction))
const searchOpen = ref(false)
const search = ref<HTMLInputElement>()
const term = ref('')
const scope = ref<FileFilter['scope']>('folder')
const details = ref(false)
const failed = ref<Query>()
const request = shallowRef<Query & { controller: AbortController }>()
const pending = computed(() => !!request.value)
const loadingFolder = computed(() => !!request.value && request.value.path !== listing.value?.path)
const selected = ref(new Map<string, Entry>())
const multi = ref(false)
const selectedEntries = computed(() => [...selected.value.values()])
const createdKey = ref<string>()
let queuedCreation: Pick<Entry, 'path' | 'name'> | undefined
const selectedFiles = computed(() => selectedEntries.value.filter(entry => entry.type === 'file'))
const canCompare = computed(() => selectedEntries.value.length === 2 && selectedFiles.value.length === 2
  && selectedFiles.value.every(file => !!documentFormat(file.name, true)))
const totalLabel = computed(() => {
  const { directories = 0, files = 0 } = listing.value?.totals ?? {}
  return countFormat.format(directories) + (directories === 1 ? ' pasta, ' : ' pastas, ')
    + countFormat.format(files) + (files === 1 ? ' arquivo' : ' arquivos')
})
const problems = shallowRef<FileResult[]>([])
const notice = ref('')
const actions = ref<InstanceType<typeof ProjectFileActions>>()
const delivery = ref<InstanceType<typeof ProjectFileDelivery>>()
const manager = ref<InstanceType<typeof ProjectFileManager>>()
const container = ref<HTMLElement>()
const list = ref<HTMLElement>()
const heading = ref<HTMLElement>()
const selectAllButton = ref<HTMLButtonElement>()
const contextMenu = ref<HTMLElement>()
const contextItem = ref<Entry>()
const contextFormat = computed(() => documentFormat(contextItem.value?.name))
let pointerType = ''
let lastTap: { name: string; time: number } | undefined
let anchor: string | undefined
let press: { x: number; y: number; timer: number; context: boolean } | undefined
let longPressed = false

async function load(path = '', offset = 0, options = filter.value, all = false, created?: string) {
  if (!props.projectId) return
  const previousRequest = request.value
  if (previousRequest?.path === path && previousRequest.offset === offset && previousRequest.filter === options && previousRequest.all === all) return
  contextMenu.value?.hidePopover()
  previousRequest?.controller.abort()
  const controller = new AbortController()
  const current = { controller, path, offset, filter: options, all, created }
  request.value = current
  if (!created && container.value?.contains(document.activeElement) && document.activeElement !== search.value) {
    heading.value?.focus({ preventScroll: true })
  }
  failed.value = undefined
  try {
    const page = await listProjectFiles(props.projectId, path, offset, controller.signal, options, all, created ? 'keepDraft' : 'reload')
    if (controller.signal.aborted) return
    const previous = listing.value
    // Uma criação pode deslocar itens para a página seguinte. Recompõe apenas as páginas já exibidas.
    while (created && previous && page.nextOffset !== null && page.nextOffset < previous.entries.length) {
      const next = await listProjectFiles(props.projectId, path, page.nextOffset, controller.signal, options, false, 'keepDraft')
      if (controller.signal.aborted) return
      if (next.nextOffset !== null && next.nextOffset <= page.nextOffset) throw new Error()
      page.entries.push(...next.entries)
      page.nextOffset = next.nextOffset
    }
    if (all) {
      selected.value = new Map(page.entries.map(entry => [entryKey(entry), entry]))
      const visible = previous?.entries.length ?? 0
      if (visible && page.entries.length > visible) {
        page.entries = page.entries.slice(0, visible)
        page.nextOffset = visible
      }
    }
    const entries = offset === 0 ? page.entries : [...new Map(
      [...(previous?.entries ?? []), ...page.entries].map(entry => [entryKey(entry), entry]),
    ).values()]
    if (path !== previous?.path || options.q !== previous.filter.q || options.scope !== previous.filter.scope) {
      clearSelection()
      if (path !== previous?.path) multi.value = false
      problems.value = []
      notice.value = ''
      lastTap = undefined
    } else if (page.nextOffset === null && !all && selected.value.size) {
      selected.value = new Map(entries.filter(entry => selected.value.has(entryKey(entry))).map(entry => [entryKey(entry), entry]))
    }
    listing.value = { ...page, path, entries, filter: options }
    if (offset === 0 && !all) {
      createdKey.value = created
      if (!created) list.value?.scrollTo(0, 0)
    }
  } catch {
    if (!controller.signal.aborted) failed.value = { path, offset, filter: options, all, created }
  } finally {
    if (request.value === current) {
      request.value = undefined
      if (queuedCreation && !controller.signal.aborted) {
        const { path, name } = queuedCreation
        queuedCreation = undefined
        fileCreated(path, name)
      }
    }
  }
}

/** Atualiza o resultado atual sem ativar a ferramenta, mudar de pasta ou substituir a seleção. */
function fileCreated(path: string, name: string) {
  if (pending.value) {
    queuedCreation = { path, name }
    return
  }
  const current = listing.value
  if (!current || (current.path !== path && current.filter.scope !== 'project'
    && !current.entries.some(entry => entry.type === 'directory' && entryKey(entry) === path))) return
  return load(current.path, 0, current.filter, false, entryKey({ path, name }))
}

function navigate(path: string) {
  lastTap = undefined
  searchOpen.value = false
  term.value = ''
  scope.value = 'folder'
  void load(path, 0, { ...filter.value, q: '', scope: 'folder' })
}

async function toggleSearch() {
  if (searchOpen.value) {
    heading.value?.focus({ preventScroll: true })
    if (filter.value.q || request.value?.filter.q) navigate(listing.value?.path ?? '')
    else searchOpen.value = false
    return
  }
  searchOpen.value = true
  await nextTick()
  search.value?.focus()
}

function submitSearch() {
  const q = term.value.trim()
  void load(listing.value?.path, 0, { ...filter.value, q, scope: q ? scope.value : 'folder' })
}

function sortList(event: Event) {
  const { sort, direction } = orders[Number((event.target as HTMLSelectElement).value)]
  void load(listing.value?.path, 0, { ...filter.value, sort, direction })
}

function entryIcon(entry: Entry) {
  return entry.type === 'directory' ? FolderIcon : fileIconFor(entry.name)
}

function openEntry(entry: Entry, asText?: boolean, asHex?: boolean) {
  if (pending.value || !props.active) return
  lastTap = undefined
  contextMenu.value?.hidePopover()
  if (entry.type === 'directory') navigate(entryKey(entry))
  else if (documentFormat(entry.name, asText, asHex)) emit('openDocument', { path: entry.path, name: entry.name, asText, asHex })
}

function newDocument(folder?: Entry) {
  if (!listing.value || pending.value || !props.active) return
  if (folder) heading.value?.focus({ preventScroll: true })
  contextMenu.value?.hidePopover()
  const destination = folder ?? (selected.value.size === 1 ? selectedEntries.value[0] : undefined)
  emit('newDocument', destination?.type === 'directory' ? entryKey(destination) : listing.value.path)
}

function doubleClick(entry: Entry, event: MouseEvent) {
  if (longPressed || pointerType === 'touch') return
  if (entry.type === 'file' && (multi.value || event.ctrlKey || event.metaKey || event.shiftKey)) return
  openEntry(entry)
}

function select(entry: Entry, event: MouseEvent) {
  if (longPressed && event.detail !== 0) return
  if (pending.value) return
  createdKey.value = undefined
  const key = entryKey(entry)
  if (event.shiftKey && anchor && listing.value) {
    const entries = listing.value.entries
    const first = entries.findIndex(item => entryKey(item) === anchor)
    const last = entries.indexOf(entry)
    if (first >= 0 && last >= 0) {
      selected.value = new Map(entries.slice(Math.min(first, last), Math.max(first, last) + 1).map(item => [entryKey(item), item]))
      lastTap = undefined
      return
    }
  }
  anchor = key
  if (multi.value || event.ctrlKey || event.metaKey) {
    if (!selected.value.delete(key)) selected.value.set(key, entry)
    lastTap = undefined
    return
  }
  selected.value = new Map([[key, entry]])
  if (pointerType !== 'touch' || event.detail === 0 || (entry.type === 'file' && !documentFormat(entry.name))) {
    lastTap = undefined
    return
  }
  // O navegador nem sempre emite dblclick para toques consecutivos.
  if (lastTap?.name === key && event.timeStamp - lastTap.time <= 400) {
    openEntry(entry)
  } else {
    lastTap = { name: key, time: event.timeStamp }
  }
}

function clearSelection() {
  selected.value.clear()
  anchor = undefined
}

function clearToolbarSelection() {
  selectAllButton.value?.focus({ preventScroll: true })
  clearSelection()
}

function selectAll() {
  if (!listing.value || pending.value) return
  if (listing.value.nextOffset !== null) {
    void load(listing.value.path, 0, filter.value, true)
    return
  }
  selected.value = new Map(listing.value.entries.map(entry => [entryKey(entry), entry]))
}

function stopPress() {
  window.clearTimeout(press?.timer)
  press = undefined
}

function startPress(entry: Entry, event: PointerEvent) {
  pointerType = event.pointerType
  longPressed = false
  stopPress()
  if (pending.value || !event.isPrimary || event.button !== 0) return
  const context = multi.value
  const timer = window.setTimeout(() => {
    longPressed = true
    lastTap = undefined
    if (context) return
    multi.value = true
    anchor = entryKey(entry)
    selected.value.set(anchor, entry)
  }, 500)
  press = { x: event.clientX, y: event.clientY, timer, context }
}

function trackPress(event: PointerEvent) {
  if (press && Math.hypot(event.clientX - press.x, event.clientY - press.y) > 10) stopPress()
}

function releasePress(entry: Entry, event: PointerEvent) {
  const open = longPressed && press?.context
  stopPress()
  if (open) {
    const origin = event.currentTarget as HTMLElement
    // Abra após o pointerup para que o próprio fim do gesto não dispense o popover.
    requestAnimationFrame(() => void showContext(entry, origin, event.clientX, event.clientY))
  }
}

async function showContext(entry: Entry, origin: HTMLElement, x: number, y: number) {
  const menu = contextMenu.value
  if (!menu || pending.value) return
  origin.focus({ preventScroll: true })
  contextItem.value = entry
  await nextTick()
  if (!props.active || !origin.isConnected || !menu.isConnected) return
  menu.showPopover()
  const bounds = menu.getBoundingClientRect()
  menu.style.left = Math.max(8, Math.min(x, window.innerWidth - bounds.width - 8)) + 'px'
  menu.style.top = Math.max(8, Math.min(y, window.innerHeight - bounds.height - 8)) + 'px'
  menu.focus({ preventScroll: true })
}

function handleContext(entry: Entry, event: MouseEvent) {
  if (pointerType === 'touch') return
  stopPress()
  const origin = event.currentTarget as HTMLElement
  const bounds = origin.getBoundingClientRect()
  showContext(entry, origin, event.clientX || bounds.left, event.clientY || bounds.bottom)
}

function contextKey(entry: Entry, event: KeyboardEvent) {
  if (event.key === 'Enter' && !multi.value && !event.ctrlKey && !event.metaKey && !event.shiftKey
    && entry.type === 'file' && documentFormat(entry.name)) {
    event.preventDefault()
    openEntry(entry)
    return
  }
  if (event.key !== 'ContextMenu' && !(event.shiftKey && event.key === 'F10')) return
  event.preventDefault()
  const origin = event.currentTarget as HTMLElement
  const bounds = origin.getBoundingClientRect()
  void showContext(entry, origin, bounds.left, bounds.bottom)
}

function openAction(action: FileAction, items = selectedEntries.value) {
  if (!listing.value || pending.value || !items.length) return
  contextMenu.value?.hidePopover()
  actions.value?.open(action, items)
}

function contextAction(action: FileAction) {
  if (contextItem.value) openAction(action, [contextItem.value])
}

function deliver(mode: 'share' | 'chat', files = selectedFiles.value) {
  if (mode === 'share' && !nativeShare) return
  if (!listing.value || pending.value || !files.length) return
  contextMenu.value?.hidePopover()
  delivery.value?.open(mode, files)
}

function download(items: Entry[]) {
  if (listing.value) void manager.value?.open('download', listing.value.path, topLevelEntries(items))
}

function manage(mode: 'folder' | 'rename' | 'upload' | 'download' | 'details', entry?: Entry) {
  if (!listing.value || pending.value) return
  contextMenu.value?.hidePopover()
  heading.value?.focus({ preventScroll: true })
  const items = entry ? [entry] : selectedEntries.value
  if (mode === 'download') download(items)
  else if (mode === 'rename' || mode === 'details') void manager.value?.open(mode, items[0].path, items)
  else void manager.value?.open(mode, listing.value.path)
}

function renameResult(previous: Entry, to?: string) {
  if (!props.projectId) return
  const from = entryKey(previous)
  const directory = previous.type === 'directory'
  emit('documentChanges', { projectId: props.projectId, items: [
    to ? { kind: 'move', from, directory, to } : { kind: 'uncertain', from, directory },
  ] })
}

function changed(path: string, name: string, previous?: Entry) {
  problems.value = []
  notice.value = previous ? 'Item renomeado para “' + name + '”.' : 'Pasta “' + name + '” criada.'
  if (previous) renameResult(previous, entryKey({ path, name }))
  if (previous?.type === 'directory' && listing.value && filter.value.scope === 'project') {
    const oldPath = entryKey(previous)
    const newPath = entryKey({ path, name })
    const renamed = (value: string) => value === oldPath || value.startsWith(oldPath + '/')
      ? newPath + value.slice(oldPath.length) : value
    listing.value = { ...listing.value, path: renamed(listing.value.path) }
    for (const [key, entry] of selected.value) {
      const parent = renamed(entry.path)
      if (entry.path === parent) continue
      selected.value.delete(key)
      const moved = { ...entry, path: parent }
      selected.value.set(entryKey(moved), moved)
    }
  }
  if (previous && selected.value.delete(entryKey(previous))) {
    selected.value.set(entryKey({ path, name }), { ...previous, name })
  }
  void load(listing.value?.path)
}

function complete(results: FileResult[], action: FileAction | 'upload', changes?: DocumentChanges) {
  if (changes?.items.length) emit('documentChanges', changes)
  heading.value?.focus({ preventScroll: true })
  problems.value = results.filter(item => item.status !== 'done')
  const done = results.filter(item => item.status === 'done')
  notice.value = done.length + ' de ' + results.length + (results.length === 1 ? ' item concluído.' : ' itens concluídos.')
  if (action !== 'upload') {
    const finished = new Set(done.map(entryKey))
    for (const [key, entry] of selected.value) {
      if (finished.has(key) || selectedFolder(entry.path, finished)) selected.value.delete(key)
    }
    if (listing.value && action !== 'copy') {
      const removed = selectedFolder(listing.value.path, finished)
      if (removed) listing.value = { ...listing.value, path: removed.slice(0, Math.max(0, removed.lastIndexOf('/'))) }
    }
  }
  void load(listing.value?.path)
}

function dismissResult() {
  heading.value?.focus({ preventScroll: true })
  notice.value = ''
  problems.value = []
}

function goBack() {
  const path = request.value?.path ?? listing.value?.path
  if (path) navigate(path.slice(0, Math.max(0, path.lastIndexOf('/'))))
}

function retry() {
  if (!failed.value) return
  heading.value?.focus({ preventScroll: true })
  const { path, offset, filter, all, created } = failed.value
  void load(path, offset, filter, all, created)
}

let diskChanged = false
function refreshAfterGit() {
  diskChanged = true
  if (props.active && props.projectId) {
    diskChanged = false
    void load(listing.value?.path, 0)
  }
}
watch(() => props.active, active => {
  if (!active) {
    lastTap = undefined
    stopPress()
    contextMenu.value?.hidePopover()
  }
  if (active && diskChanged) refreshAfterGit()
  else if (active && props.projectId && !listing.value && !failed.value && !pending.value) void load()
}, { immediate: true })
onBeforeUnmount(() => {
  request.value?.controller.abort()
  stopPress()
})
defineExpose({ goBack, fileCreated, refreshAfterGit })
</script>

<template>
  <div ref="container" class="project-files">
    <p v-if="!projectId">Selecione um projeto para navegar pelos arquivos.</p>
    <template v-else>
      <div class="file-tools file-bar" :class="{ 'with-share': nativeShare }" role="group" aria-label="Ações de arquivos">
        <button type="button" aria-label="Selecionar itens" title="Selecionar itens" :aria-pressed="multi" @click="multi = !multi">
          <SelectionMode :size="16" aria-hidden="true" /> <span>Selecionar</span>
        </button>
        <button type="button" aria-label="Copiar" title="Copiar" :disabled="pending || !selectedEntries.length" @click="openAction('copy')">
          <CopyIcon :size="16" aria-hidden="true" /> <span>Copiar</span>
        </button>
        <button type="button" aria-label="Mover" title="Mover" :disabled="pending || !selectedEntries.length" @click="openAction('move')">
          <MoveIcon :size="16" aria-hidden="true" /> <span>Mover</span>
        </button>
        <button type="button" class="danger" aria-label="Excluir" title="Excluir"
          :disabled="pending || !selectedEntries.length" @click="openAction('delete')">
          <DeleteIcon :size="16" aria-hidden="true" /> <span>Excluir</span>
        </button>
        <button v-if="nativeShare" type="button" class="delivery-tool" aria-label="Compartilhar" title="Compartilhar"
          :disabled="pending || !selectedFiles.length" @click="deliver('share')">
          <ShareIcon :size="16" aria-hidden="true" /> <span>Compartilhar</span>
        </button>
        <button type="button" class="delivery-tool send-files" aria-label="Enviar para o Chat" title="Enviar para o Chat"
          :disabled="pending || !selectedFiles.length" @click="deliver('chat')">
          <SendFilesIcon :size="16" aria-hidden="true" /> <span>Enviar para o Chat</span>
        </button>
      </div>
      <div v-if="multi" class="selection-tools file-bar" role="group" aria-label="Controles de seleção múltipla">
        <button ref="selectAllButton" type="button" aria-label="Selecionar todos" title="Selecionar todos"
          :disabled="pending || !listing?.entries.length" @click="selectAll">
          <SelectAll :size="16" aria-hidden="true" /> <span>Selecionar todos</span>
        </button>
        <button type="button" aria-label="Limpar seleção" title="Limpar seleção" :disabled="pending || !selectedEntries.length"
          @click="clearToolbarSelection">
          <ClearSelection :size="16" aria-hidden="true" /> <span>Limpar seleção</span>
        </button>
      </div>
      <div class="file-bar file-tools organize" role="group" aria-label="Organização de arquivos">
        <button type="button" aria-label="Novo arquivo" title="Novo arquivo" aria-haspopup="dialog"
          :disabled="pending || !listing" @click="newDocument()">
          <NewFile :size="16" aria-hidden="true" /> <span>Novo arquivo</span>
        </button>
        <button type="button" aria-label="Criar pasta" title="Criar pasta" :disabled="pending || !listing" @click="manage('folder')">
          <NewFolder :size="16" aria-hidden="true" /> <span>Criar pasta</span>
        </button>
        <button type="button" aria-label="Renomear" title="Renomear" :disabled="pending || selected.size !== 1" @click="manage('rename')">
          <Rename :size="16" aria-hidden="true" /> <span>Renomear</span>
        </button>
        <button type="button" aria-label="Enviar arquivos" title="Enviar arquivos do dispositivo" :disabled="pending || !listing" @click="manage('upload')">
          <Upload :size="16" aria-hidden="true" /> <span>Enviar</span>
        </button>
        <button type="button" aria-label="Baixar" title="Baixar" :disabled="pending || !selected.size" @click="manage('download')">
          <Download :size="16" aria-hidden="true" /> <span>Baixar</span>
        </button>
        <button type="button" aria-label="Exibir detalhes" title="Exibir detalhes" :aria-pressed="details" @click="details = !details">
          <Details :size="16" aria-hidden="true" /> <span>Detalhes</span>
        </button>
      </div>
      <div class="path-bar">
        <button v-if="listing?.path" type="button" class="icon" aria-label="Subir um nível" title="Subir um nível"
          @click="goBack"><ParentFolder :size="18" aria-hidden="true" /></button>
        <nav ref="heading" tabindex="-1" aria-label="Localização na estrutura do projeto">
          <ProjectFilePath :path="listing?.path ?? ''" :project-name="projectName" :active="active" @navigate="navigate" />
        </nav>
        <button type="button" class="icon" :aria-label="searchOpen ? 'Limpar busca' : 'Buscar arquivos'"
          :title="searchOpen ? 'Limpar busca' : 'Buscar arquivos'"
          :aria-expanded="searchOpen" :class="{ active: searchOpen }" @click="toggleSearch">
          <component :is="searchOpen ? Clear : Search" :size="17" aria-hidden="true" />
        </button>
        <label class="icon sort" :title="'Ordenar por ' + orders[currentOrder].label">
          <Sort :size="17" aria-hidden="true" />
          <select aria-label="Ordenar por" :value="currentOrder" @change="sortList">
            <option v-for="(order, index) in orders" :key="index" :value="index">{{ order.label }}</option>
          </select>
        </label>
      </div>
      <form v-if="searchOpen" class="search-files" role="search" @submit.prevent="submitSearch"
        @keydown.esc.prevent.stop="toggleSearch">
        <input ref="search" v-model="term" aria-label="Buscar por nome" type="search" maxlength="255" placeholder="Buscar por nome"
          @input="!term && submitSearch()">
        <button type="submit" class="icon" aria-label="Buscar" title="Buscar"><Search :size="17" aria-hidden="true" /></button>
        <select v-model="scope" aria-label="Local da busca" @change="term.trim() && submitSearch()">
          <option value="folder">Nesta pasta</option>
          <option value="project">No projeto inteiro</option>
        </select>
      </form>
      <div v-if="loadingFolder" class="file-list folder-loading">
        <ContentLoading label="Carregando arquivos…" />
      </div>
      <div v-else ref="list" class="file-list">
        <div v-if="notice" class="file-result" role="status">
          <button type="button" class="icon" aria-label="Fechar resultado" @click="dismissResult">
            <Close :size="15" aria-hidden="true" />
          </button>
          <p>{{ notice }}</p>
          <p v-for="(item, index) in problems" :key="index">
            {{ entryKey(item) }} · {{ item.message ?? (item.status === 'skipped' ? 'Ignorado' : item.status === 'unknown'
              ? 'Resultado não confirmado. Confira a pasta.' : 'Falha na operação') }}
          </p>
        </div>
        <p v-if="filter.q" class="matches">“{{ filter.q }}” · {{ filter.scope === 'project' ? 'Projeto inteiro' : 'Nesta pasta' }}</p>
        <ContentLoading v-if="pending && !request?.created" :label="request?.all ? 'Selecionando todos…' : 'Carregando arquivos…'" />
        <div v-if="failed" class="file-error" role="alert">
          <p>{{ failed.all ? 'Não foi possível selecionar todos os itens.' : 'Não foi possível listar esta pasta.' }}</p>
          <button type="button" class="suggest" @click="retry">Tentar novamente</button>
        </div>
        <ul v-if="listing?.entries.length" class="entries" aria-label="Pastas e arquivos">
          <li v-for="entry in listing.entries" :key="entryKey(entry)"
            :class="{ selected: selected.has(entryKey(entry)), created: createdKey === entryKey(entry) }">
            <button type="button" class="entry" :class="entry.type" :aria-pressed="selected.has(entryKey(entry))"
              :aria-description="createdKey === entryKey(entry) ? 'Arquivo salvo' : undefined"
              :aria-label="filter.scope === 'project' ? entryKey(entry) : entry.name"
              @pointerdown="startPress(entry, $event)" @pointermove="trackPress" @pointerup="releasePress(entry, $event)"
              @pointerleave="stopPress" @pointercancel="stopPress" @contextmenu.prevent="handleContext(entry, $event)"
              @click="select(entry, $event)" @keydown="contextKey(entry, $event)"
              @dblclick="doubleClick(entry, $event)">
              <span v-if="multi" class="selection-mark" aria-hidden="true">{{ selected.has(entryKey(entry)) ? '✓' : '' }}</span>
              <component :is="entryIcon(entry)" :size="18" aria-hidden="true" />
              <span class="entry-label">{{ entry.name }}
                <small v-if="filter.scope === 'project'">{{ entry.path || projectName || 'Raiz do projeto' }}</small>
                <small v-if="details || filter.sort === 'modifiedAt' || (filter.sort === 'size' && entry.size != null)" class="metadata">
                  <template v-if="entry.size != null && (details || filter.sort === 'size')">{{ fileSize(entry.size) }}</template>
                  <template v-if="details && entry.size != null"> · </template>
                  <template v-if="details || filter.sort === 'modifiedAt'">{{ modifiedDate(entry.modifiedAt) }}</template>
                </small>
              </span>
            </button>
            <button v-if="entry.type === 'directory'" type="button" class="open-entry"
              :aria-label="'Abrir pasta ' + (filter.scope === 'project' ? entryKey(entry) : entry.name)" @click="navigate(entryKey(entry))">
              <ChildFolder :size="18" aria-hidden="true" />
            </button>
            <button v-else-if="documentFormat(entry.name)" type="button" class="open-entry" title="Abrir"
              :aria-label="'Abrir arquivo ' + (filter.scope === 'project' ? entryKey(entry) : entry.name)" @click="openEntry(entry)">
              <OpenFile :size="17" aria-hidden="true" />
            </button>
          </li>
        </ul>
        <p v-else-if="listing && !pending && !failed">{{ filter.q ? 'Nenhum item encontrado.' : 'Esta pasta está vazia.' }}</p>
        <button v-if="!failed && listing && listing.nextOffset !== null" type="button" class="suggest more" :aria-disabled="pending"
          @click="!pending && load(listing.path, listing.nextOffset)">Carregar mais</button>
      </div>
      <CompareProjectFiles v-if="canCompare && !pending" :project-id="projectId" :files="selectedFiles"
        :active="active" @compare="emit('compareDocuments', $event)" />
      <footer class="file-status" role="status">
        <span v-if="listing && !loadingFolder">{{ totalLabel }}</span>
        <template v-if="!loadingFolder && selectedEntries.length">
          <span aria-hidden="true"> | </span>
          <span>{{ countFormat.format(selectedEntries.length) }} {{ selectedEntries.length === 1 ? 'selecionado' : 'selecionados' }}</span>
        </template>
      </footer>
      <div ref="contextMenu" popover="auto" class="file-context" tabindex="-1" role="group"
        :aria-label="contextItem ? 'Ações de ' + contextItem.name : 'Ações do item'">
        <strong>{{ contextItem?.name }}</strong>
        <template v-if="contextItem?.type === 'directory'">
          <button type="button" @click="navigate(entryKey(contextItem))">
            <FolderIcon :size="16" aria-hidden="true" /> Abrir pasta
          </button>
          <button type="button" aria-haspopup="dialog" @click="newDocument(contextItem)">
            <NewFile :size="16" aria-hidden="true" /> Novo arquivo
          </button>
        </template>
        <button v-else-if="contextItem && contextFormat" type="button" @click="openEntry(contextItem)">
          <OpenFile :size="16" aria-hidden="true" /> Abrir
        </button>
        <button v-if="contextItem?.type === 'file' && (contextFormat === 'auto' || (!contextFormat && documentFormat(contextItem.name, true)))"
          type="button" @click="openEntry(contextItem, true)">
          <OpenFile :size="16" aria-hidden="true" /> Abrir como texto
        </button>
        <button v-if="contextItem?.type === 'file' && documentFormat(contextItem.name, false, true)
          && contextFormat !== 'binary'" type="button" @click="openEntry(contextItem, false, true)">
          <OpenFile :size="16" aria-hidden="true" /> Abrir em hexadecimal
        </button>
        <button v-if="contextItem" type="button" @click="historyOf(contextItem)"><GitIcon :size="16" aria-hidden="true" /> Histórico no Git</button>
        <button type="button" @click="manage('rename', contextItem)"><Rename :size="16" aria-hidden="true" /> Renomear</button>
        <button type="button" @click="manage('download', contextItem)"><Download :size="16" aria-hidden="true" /> Baixar</button>
        <button type="button" @click="manage('details', contextItem)"><Details :size="16" aria-hidden="true" /> Detalhes</button>
        <button type="button" @click="contextAction('copy')"><CopyIcon :size="16" aria-hidden="true" /> Copiar</button>
        <button type="button" @click="contextAction('move')"><MoveIcon :size="16" aria-hidden="true" /> Mover</button>
        <button type="button" class="danger" @click="contextAction('delete')">
          <DeleteIcon :size="16" aria-hidden="true" /> Excluir
        </button>
        <template v-if="contextItem?.type === 'file'">
          <button v-if="nativeShare" type="button" @click="deliver('share', [contextItem])">
            <ShareIcon :size="16" aria-hidden="true" /> Compartilhar
          </button>
          <button type="button" @click="deliver('chat', [contextItem])">
            <SendFilesIcon :size="16" aria-hidden="true" /> Enviar para o Chat
          </button>
        </template>
      </div>
      <ProjectFileActions ref="actions" :project-id="projectId" :project-name="projectName" @complete="complete" />
      <ProjectFileManager ref="manager" :project-id="projectId" :project-name="projectName" @changed="changed" @uncertain="renameResult"
        @uploaded="complete($event, 'upload')" />
      <ProjectFileDelivery ref="delivery" :project-id="projectId" @open-chat="emit('openChat')" @download="download" />
    </template>
  </div>
</template>

<style scoped>
.project-files {
  display: flex; flex-direction: column; height: 100%; min-width: 0; min-height: 0;
  color: var(--sub); container-type: inline-size; overflow-y: auto; overscroll-behavior: contain;
}
.file-bar { display: grid; flex: none; background: var(--surface) }
.file-tools { grid-template-columns: repeat(5, minmax(0, 1fr)) }
.file-tools.with-share, .organize { grid-template-columns: repeat(6, minmax(0, 1fr)) }
.organize { border-top: 1px solid var(--line) }
.selection-tools { grid-template-columns: repeat(2, minmax(0, 1fr)); background: var(--wash) }
.file-bar button {
  display: flex; align-items: center; justify-content: center; gap: var(--space-1);
  min-width: 0; min-height: var(--control-lg); padding: var(--space-1); border-radius: 0;
  font-size: var(--font-size-xs); container-type: inline-size; flex-direction: column;
}
.file-bar button span { max-width: 100%; overflow: hidden; white-space: nowrap; text-overflow: ellipsis }
.file-bar button + button { border-inline-start: 1px solid var(--line) }
.file-bar button:hover:not(:disabled), .file-context button:hover { background: var(--hover) }
.file-tools button[aria-pressed="true"] { background: var(--wash); color: var(--accent) }
.file-bar button:focus-visible, .file-context button:focus-visible { outline-offset: -2px }
.danger { color: var(--red) }
@container (max-width: 6em) {
  .file-tools button span { display: none }
}
@container (max-width: 7em) {
  .organize button span { display: none }
}
@container (max-width: 263px) {
  .organize { grid-template-columns: repeat(3, minmax(0, 1fr)) }
  .organize button:nth-child(4) { border-inline-start: 0 }
  .organize button:nth-child(n + 4) { border-top: 1px solid var(--line) }
}
@container (max-width: 8em) {
  .file-tools .delivery-tool span { display: none }
}
@container (max-width: 11em) {
  .file-tools .send-files span { display: none }
}
@container (max-width: 9em) {
  .selection-tools button span { display: none }
}
.file-list { flex: 1; min-height: min(6rem, 24dvh); overflow: auto; overscroll-behavior: contain; padding: 0 var(--space-3) var(--space-2) }
.folder-loading { display: grid }
.file-status {
  flex: none; background: var(--surface); min-height: var(--control-sm);
  padding: var(--space-1) var(--space-3); color: var(--muted); font-size: var(--font-size-xs);
}
.file-context {
  position: fixed; inset: auto; margin: 0; min-width: min(12rem, calc(100vw - 16px));
  max-width: min(20rem, calc(100vw - 16px)); max-height: calc(100dvh - 16px);
  overflow: auto; padding: var(--space-1); border: 1px solid var(--edge);
  border-radius: var(--radius-md); color: var(--text); background: var(--paper); box-shadow: var(--shadow-float);
}
.file-context strong { display: block; color: var(--sub); padding: var(--space-2); overflow-wrap: anywhere }
.file-context button {
  display: flex; align-items: center; gap: var(--space-2); width: 100%;
  min-height: var(--control-lg); padding: var(--space-1) var(--space-2); text-align: start;
}
.file-result {
  padding: var(--space-2); margin-block: var(--space-2); overflow-wrap: anywhere;
  background: var(--wash); max-height: 30dvh; overflow: auto; border-radius: var(--radius-sm);
}
.file-result button { float: right }
.file-result p + p { margin-top: var(--space-1) }
.path-bar {
  display: flex; flex: none; align-items: start; gap: var(--space-1);
  border-bottom: 1px solid var(--line); padding: var(--space-2) var(--space-3); margin-bottom: var(--space-2);
}
.path-bar nav { min-width: 0; flex: 1 }
.sort { position: relative }
.sort:focus-within { outline: 2px solid var(--accent) }
.sort select { position: absolute; inset: 0; width: 100%; opacity: 0; cursor: pointer }
.search-files {
  flex: none; display: grid; grid-template-columns: minmax(0, 1fr) auto;
  padding: 0 var(--space-3) var(--space-2); gap: var(--space-1);
}
.search-files button { align-self: center }
.search-files input, .search-files select {
  min-width: 0; flex: 1; min-height: var(--control-md); padding: var(--space-1) var(--space-2);
  background: var(--raised); border: 1px solid var(--edge); border-radius: var(--radius-sm); color: var(--text);
}
.search-files input::-webkit-search-cancel-button { display: none }
.search-files select { grid-column: 1 / -1 }
.matches { color: var(--muted); overflow-wrap: anywhere; margin-bottom: var(--space-2) }
@container (min-width: 30rem) {
  .search-files { grid-template-columns: minmax(0, 1fr) auto auto }
  .search-files select { grid-column: auto }
}
.entries { list-style: none; padding: 0; margin: 0 }
.entries li { display: flex; border-radius: var(--radius-sm) }
.entries button { min-height: var(--control-lg); touch-action: manipulation; user-select: none; -webkit-touch-callout: none }
.entries button:focus-visible { outline-offset: -2px }
.entry {
  display: flex; align-items: center; gap: var(--space-2); flex: 1; min-width: 0;
  padding: var(--space-1) var(--space-2); text-align: start; overflow-wrap: anywhere;
}
.entry.directory { color: var(--text) }
.entry.directory svg { color: var(--accent) }
.entry-label { min-width: 0 }
.entry-label small { display: block; color: var(--muted); font-size: var(--font-size-xs) }
.open-entry { display: grid; place-items: center; flex: none; min-width: max(44px, var(--control-lg)) }
.entries button:hover, .path-bar button:hover { background: var(--hover) }
.entries .selected { background: var(--wash); box-shadow: inset 3px 0 var(--accent) }
.entries .created:not(.selected) { background: var(--wash); box-shadow: inset 3px 0 var(--green) }
.selection-mark { display: grid; place-items: center; width: 1rem; height: 1rem; flex: none; border: 1px solid var(--edge); color: var(--accent) }
.file-error, .more { margin-top: var(--space-2) }
@container (max-width: 16rem) {
  .file-list, .path-bar, .file-status, .search-files { padding-inline: var(--space-2) }
  .search-files input { font-size: var(--font-size-xs) }
  .entry { padding-inline: var(--space-1); gap: var(--space-1) }
  .entry:has(.selection-mark) {
    display: grid; grid-template-columns: auto minmax(0, 1fr); justify-items: center;
    align-content: center; row-gap: var(--space-half);
  }
  .entry:has(.selection-mark) .entry-label { grid-column: 2; grid-row: 1 / span 2; justify-self: stretch }
  .open-entry { min-width: 36px }
  .entry-label .metadata { overflow-wrap: normal; font-size: var(--font-size-2xs) }
}
</style>
