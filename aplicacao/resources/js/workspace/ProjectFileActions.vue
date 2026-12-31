<script setup lang="ts">
import { protectEditsKey } from '../documents/useDocumentWindows'
import { computed, inject, onBeforeUnmount, ref, useId } from 'vue'
import { iconFor } from '../iconography/symbols'
import { operationChanges, type DocumentChanges } from '../documents/documentChanges'
import { listProjectFiles, operateOnProjectFiles, type ConflictAction, type FileAction, type FileEntry, type FileResult } from './projectFilesApi'
import ContentLoading from './ContentLoading.vue'
import FileProgress from './FileProgress.vue'
import ProjectFileName from './ProjectFileName.vue'
import { entryKey, selectedFolder, topLevelEntries } from './projectFileSelection'

const protect = inject(protectEditsKey)!
const props = defineProps<{ projectId: string; projectName?: string }>()
const emit = defineEmits<{ complete: [results: FileResult[], action: FileAction, changes: DocumentChanges] }>()
const titleId = useId()
const ParentFolder = iconFor('file-parent-folder')
const Folder = iconFor('folder')
const dialog = ref<HTMLDialogElement>()
const heading = ref<HTMLElement>()
const action = ref<FileAction>('copy')
const labels = { copy: 'Copiar', move: 'Mover', delete: 'Excluir' } as const
const entries = ref<FileEntry[]>([])
const covered = ref(0)
const completed = ref(0)
const sameFolder = computed(() => entries.value.some(entry => entry.path === destination.value))
const duplicateNames = computed(() => new Set(entries.value.map(entry => entry.name.toLowerCase())).size < entries.value.length)
const destination = ref('')
const location = ref<HTMLElement>()
const folders = ref<FileEntry[]>([])
const nextOffset = ref<number | null>(null)
const browsing = ref(false)
const saving = ref(false)
const error = ref('')
const conflicts = ref<FileEntry[]>([])
const includesFolders = computed(() => entries.value.some(entry => entry.type === 'directory'))
let request: AbortController | undefined

async function browse(path: string, offset = 0) {
  location.value?.focus({ preventScroll: true })
  request?.abort()
  const controller = new AbortController()
  request = controller
  browsing.value = true
  error.value = ''
  try {
    const page = await listProjectFiles(props.projectId, path, offset, controller.signal)
    if (controller.signal.aborted) return
    const directories = page.entries.filter(entry => entry.type === 'directory')
    folders.value = offset ? [...folders.value, ...directories] : directories
    destination.value = path
    nextOffset.value = folders.value.length < page.totals.directories ? page.nextOffset : null
  } catch {
    if (!controller.signal.aborted) error.value = 'Não foi possível listar esta pasta.'
  } finally {
    if (request === controller) {
      browsing.value = false
      request = undefined
    }
  }
}

function open(operation: FileAction, selected: FileEntry[]) {
  if (saving.value) return
  action.value = operation
  entries.value = topLevelEntries(selected)
  covered.value = selected.length - entries.value.length
  destination.value = ''
  folders.value = []
  nextOffset.value = null
  conflicts.value = []
  error.value = ''
  dialog.value?.showModal()
  if (operation !== 'delete') void browse('')
}

function close() {
  if (saving.value) return
  request?.abort()
  dialog.value?.close()
}
function cancel(event: Event) {
  event.preventDefault()
  close()
}
function subfolder(name: string) {
  void browse(destination.value ? destination.value + '/' + name : name)
}
function parent() {
  void browse(destination.value.slice(0, Math.max(0, destination.value.lastIndexOf('/'))))
}

async function confirm(conflict?: ConflictAction) {
  if (saving.value || browsing.value) return
  heading.value?.focus({ preventScroll: true })
  saving.value = true
  completed.value = 0
  error.value = ''
  const results: FileResult[] = []
  try {
    const affected = new Set<string>()
    for (const entry of entries.value) {
      if (action.value !== 'copy') affected.add(entryKey(entry))
      if (conflict === 'replace') affected.add(entryKey({ path: destination.value, name: entry.name }))
    }
    if (affected.size && !await protect(labels[action.value].toLowerCase() + ' os itens', file =>
      !file.untitled && file.projectId === props.projectId && !!selectedFolder(entryKey(file), affected))) return
    const collisions = await operateOnProjectFiles(props.projectId, entries.value, {
      operation: action.value, destination: destination.value, conflict,
    }, item => {
      results.push(item)
      completed.value++
    })
    if (collisions.length) {
      const names = new Set(collisions)
      conflicts.value = entries.value.filter(entry => names.has(entry.name))
      return
    }
    if (results.length !== entries.value.length) throw new TypeError()
  } catch (reason) {
    if (!results.length && reason instanceof Error && !(reason instanceof TypeError || reason instanceof SyntaxError)) {
      error.value = reason.message
      return
    }
    const confirmed = new Set(results.map(entryKey))
    for (const entry of entries.value) {
      if (!confirmed.has(entryKey(entry))) results.push({ ...entry, status: 'unknown' })
    }
  } finally {
    saving.value = false
  }
  dialog.value?.close()
  emit('complete', results, action.value,
    operationChanges(props.projectId, entries.value, results, action.value, destination.value, conflict))
}

onBeforeUnmount(() => request?.abort())
defineExpose({ open })
</script>

<template>
  <dialog ref="dialog" class="file-action-dialog" :aria-labelledby="titleId" @cancel="cancel">
    <h2 :id="titleId" ref="heading" tabindex="-1">{{ labels[action] }} · {{ entries.length }} {{ entries.length === 1 ? 'item' : 'itens' }}</h2>
    <p v-if="covered">A operação nas pastas já inclui os itens selecionados dentro delas.</p>
    <template v-if="action === 'delete'">
      <p>Os itens abaixo serão excluídos permanentemente.</p>
      <p v-if="includesFolders">A exclusão inclui o conteúdo das pastas selecionadas.</p>
      <ul class="names">
        <li v-for="entry in entries" :key="entryKey(entry)"><ProjectFileName :entry="entry" with-path /></li>
      </ul>
    </template>
    <template v-else-if="conflicts.length">
      <p>Já existem itens com estes nomes no destino. Escolha como resolver os conflitos.</p>
      <ul class="names">
        <li v-for="entry in conflicts" :key="entryKey(entry)"><ProjectFileName :entry="entry" with-path /></li>
      </ul>
      <p v-if="duplicateNames">Há itens com o mesmo nome na seleção. Escolha usar nomes novos ou pular os conflitos.</p>
      <p v-else-if="!sameFolder">Substituir apaga o item no destino, inclusive o conteúdo de pastas.</p>
    </template>
    <template v-else>
      <div class="destination">
        <button v-if="destination" type="button" class="icon" aria-label="Subir no destino" :disabled="saving" @click="parent">
          <ParentFolder :size="18" aria-hidden="true" />
        </button>
        <strong ref="location" tabindex="-1">{{ projectName ?? 'Raiz do projeto' }}{{ destination ? ' / ' + destination : '' }}</strong>
      </div>
      <ContentLoading v-if="browsing" label="Carregando pastas…" />
      <ul v-else class="folders" aria-label="Pastas de destino">
        <li v-for="folder in folders" :key="folder.name">
          <button class="folder" type="button" :disabled="saving" @click="subfolder(folder.name)">
            <Folder :size="17" aria-hidden="true" /> {{ folder.name }}
          </button>
        </li>
        <li v-if="nextOffset !== null">
          <button class="suggest" type="button" :disabled="saving" @click="browse(destination, nextOffset)">Carregar mais</button>
        </li>
      </ul>
    </template>
    <p v-if="error" role="alert">{{ error }}</p>
    <FileProgress v-if="saving" :label="labels[action] + ' · ' + completed + ' de ' + entries.length"
      :value="completed" :total="entries.length" />
    <footer>
      <button class="suggest" type="button" autofocus :disabled="saving" @click="close">Cancelar</button>
      <template v-if="conflicts.length">
        <button class="suggest" type="button" :disabled="saving" @click="confirm('skip')">Pular conflitos</button>
        <button class="suggest" type="button" :disabled="saving" @click="confirm('rename')">Usar nomes novos</button>
        <button class="suggest danger" type="button" :disabled="saving || sameFolder || duplicateNames"
          @click="confirm('replace')">Substituir no destino</button>
      </template>
      <button v-else class="suggest" :class="{ danger: action === 'delete' }" type="button"
        :disabled="saving || browsing || (action === 'move' && sameFolder)"
        @click="confirm()">{{ action === 'delete' ? 'Excluir permanentemente' : labels[action] + ' para esta pasta' }}</button>
    </footer>
  </dialog>
</template>

<style scoped>
.file-action-dialog { width: min(32rem, 94vw); padding: var(--space-4); max-height: 80dvh; overflow: auto }
.destination { display: flex; align-items: center; gap: var(--space-2); margin-block: var(--space-3); overflow-wrap: anywhere }
.names, .folders { max-height: 30dvh; overflow: auto; overflow-wrap: anywhere; list-style: none; padding: 0 }
.folders { margin: 0 }
.folder { display: flex; align-items: center; gap: var(--space-2); min-height: var(--control-lg); width: 100%; text-align: start }
.folder:hover { background: var(--hover) }
footer { display: flex; flex-wrap: wrap; justify-content: end; gap: var(--space-2); margin-top: var(--space-4) }
.danger { color: var(--red) }
</style>
