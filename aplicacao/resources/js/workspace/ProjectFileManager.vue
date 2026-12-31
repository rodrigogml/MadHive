<script setup lang="ts">
import { protectEditsKey } from '../documents/useDocumentWindows'
import { computed, inject, nextTick, onBeforeUnmount, ref, useId } from 'vue'
import { downloadProjectFiles, saveProjectName, uploadProjectFile, type FileEntry, type FileResult } from './projectFilesApi'
import { entryKey, fileSize, modifiedDate } from './projectFileSelection'
import FileProgress from './FileProgress.vue'
import ProjectFileName from './ProjectFileName.vue'

const protect = inject(protectEditsKey)!
const props = defineProps<{ projectId: string; projectName?: string }>()
const emit = defineEmits<{
  changed: [path: string, name: string, previous?: FileEntry]
  uncertain: [previous: FileEntry]
  uploaded: [results: FileResult[]]
}>()
const labels = { folder: 'Criar pasta', rename: 'Renomear', upload: 'Enviar arquivos', download: 'Baixar', details: 'Detalhes' }
type Mode = keyof typeof labels
const mode = ref<Mode>('folder')
const title = useId()
const dialog = ref<HTMLDialogElement>()
const input = ref<HTMLInputElement>()
const picker = ref<HTMLInputElement>()
const path = ref('')
const location = computed(() => (props.projectName ?? 'Raiz do projeto') + (path.value ? ' / ' + path.value : ''))
const name = ref('')
const entries = ref<FileEntry[]>([])
const item = computed(() => entries.value[0])
const busy = ref(false)
const error = ref('')
const uploads = ref<File[]>([])
const completed = ref(0)
const total = ref(0)
const progress = computed(() => mode.value === 'download'
  ? (completed.value ? fileSize(completed.value) + (total.value ? ' de ' + fileSize(total.value) : '') : 'Preparando download…')
  : completed.value + ' de ' + total.value + ' · ' + (uploads.value[completed.value]?.name ?? 'Envio concluído'))
let operation: AbortController | undefined

async function open(action: Mode, folder: string, selection: FileEntry[] = []) {
  mode.value = action
  path.value = folder
  entries.value = selection
  name.value = item.value?.name ?? ''
  uploads.value = []
  error.value = ''
  completed.value = total.value = 0
  await nextTick()
  dialog.value?.showModal()
  if (input.value) {
    input.value.focus()
    const dot = item.value?.type === 'file' ? name.value.lastIndexOf('.') : -1
    input.value.setSelectionRange(0, dot > 0 ? dot : name.value.length)
  }
  if (action === 'download') void submit()
}

function close() {
  if (busy.value && mode.value !== 'download') return
  operation?.abort()
  busy.value = false
  uploads.value = []
  if (picker.value) picker.value.value = ''
  dialog.value?.close()
}

async function upload(signal: AbortSignal) {
  const results: FileResult[] = []
  total.value = uploads.value.length
  for (const file of uploads.value) {
    signal.throwIfAborted()
    const source = { path: path.value, name: file.name }
    try {
      await uploadProjectFile(props.projectId, path.value, file, signal)
      results.push({ ...source, status: 'done' })
    } catch (reason) {
      signal.throwIfAborted()
      if (reason instanceof TypeError) {
        results.push({ ...source, status: 'unknown', message: 'Conexão interrompida. Confira o arquivo na pasta.' })
      } else {
        results.push({ ...source, status: 'failed', message: reason instanceof Error ? reason.message : 'Falha no envio.' })
      }
    }
    completed.value++
  }
  emit('uploaded', results)
}

async function submit() {
  if (busy.value) return
  const current = new AbortController()
  operation = current
  busy.value = true
  error.value = ''
  try {
    if (mode.value === 'upload') {
      await upload(current.signal)
    } else if (mode.value === 'download') {
      completed.value = total.value = 0
      await downloadProjectFiles(props.projectId, entries.value, current.signal, (received, size) => {
        completed.value = received
        total.value = size
      })
    } else {
      if (mode.value === 'rename' && item.value) {
        const source = entryKey(item.value)
        if (!await protect('renomear o item', file => !file.untitled && file.projectId === props.projectId
          && (entryKey(file) === source || entryKey(file).startsWith(source + '/')))) {
          busy.value = false
          return
        }
      }
      await saveProjectName(props.projectId, path.value, name.value, item.value?.name)
      if (current.signal.aborted) return
      emit('changed', path.value, name.value, item.value)
    }
    busy.value = false
    close()
  } catch (reason) {
    if (current.signal.aborted) return
    if (mode.value === 'rename' && reason instanceof TypeError) emit('uncertain', item.value)
    busy.value = false
    error.value = reason instanceof Error && !(reason instanceof TypeError)
      ? reason.message : 'Conexão interrompida. Confira a pasta antes de tentar de novo.'
    await nextTick()
    input.value?.focus()
  }
}

onBeforeUnmount(() => operation?.abort())
defineExpose({ open })
</script>

<template>
  <dialog ref="dialog" :aria-labelledby="title" @cancel.prevent="close">
    <h2 :id="title">{{ labels[mode] }}</h2>
    <template v-if="mode === 'details' && item">
      <dl>
        <dt>Nome</dt><dd><ProjectFileName :entry="item" /></dd>
        <dt>Tipo</dt><dd>{{ item.type === 'file' ? 'Arquivo' : 'Pasta' }}</dd>
        <dt>Localização</dt><dd>{{ location }}</dd>
        <template v-if="item.size != null">
          <dt>Tamanho</dt><dd>{{ fileSize(item.size) }} <span v-if="item.size >= 1024">({{ item.size.toLocaleString('pt-BR') }} bytes)</span></dd>
        </template>
        <dt>Modificado em</dt><dd>{{ modifiedDate(item.modifiedAt) }}</dd>
      </dl>
      <footer><button type="button" class="suggest" autofocus @click="close">Fechar</button></footer>
    </template>
    <form v-else @submit.prevent="submit">
      <p v-if="mode === 'download'">
        <ProjectFileName v-if="entries.length === 1" :entry="item" with-path />
        <template v-else>{{ entries.length }} itens em arquivos.zip</template>
      </p>
      <p v-else>{{ location }}</p>
      <template v-if="mode === 'upload'">
        <label>Arquivos do dispositivo
          <input ref="picker" type="file" multiple required :disabled="busy"
            @change="uploads = Array.from(picker?.files ?? [])">
        </label>
        <p>Se o nome já existir, o arquivo da pasta será mantido. Renomeie o novo arquivo para enviá-lo.</p>
      </template>
      <label v-else-if="mode !== 'download'">{{ mode === 'folder' ? 'Nome da pasta' : 'Novo nome' }}
        <input ref="input" v-model="name" type="text" required maxlength="255" autocomplete="off"
          spellcheck="false" :readonly="busy">
      </label>
      <FileProgress v-if="busy && (mode === 'upload' || mode === 'download')" :label="progress"
        :value="completed" :total="total" />
      <p v-if="error" role="alert">{{ error }}</p>
      <footer>
        <button type="button" class="suggest" :disabled="busy && mode !== 'download'" @click="close">Cancelar</button>
        <button v-if="mode !== 'download' || error" type="submit" class="suggest primary"
          :disabled="busy || (mode === 'upload' ? !uploads.length : mode !== 'download' && (!name.trim() || name === item?.name))">
          {{ mode === 'download' ? 'Tentar novamente' : labels[mode] }}
        </button>
      </footer>
    </form>
  </dialog>
</template>

<style scoped>
dialog { padding: var(--space-4); overflow-wrap: anywhere }
label { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-1); font-weight: 550 }
input { min-width: 0; padding: var(--space-2); border-radius: var(--radius-sm); border: 1px solid var(--edge); background: var(--raised); font-weight: 400 }
[role="alert"] { color: var(--red) }
dt { font-size: var(--font-size-xs); color: var(--muted) }
dd { margin: 0 0 var(--space-2); white-space: pre-wrap }
footer { display: flex; justify-content: end; flex-wrap: wrap; gap: var(--space-2); margin-top: var(--space-3) }
.primary { background: var(--primary); color: var(--on-primary); border-color: transparent }
.primary:hover { background: var(--primary-hover) }
</style>
