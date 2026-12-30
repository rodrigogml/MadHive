<script setup lang="ts">
import { onBeforeUnmount, ref, shallowRef, useId } from 'vue'
import { conversationStates, useChat } from '../chat/store'
import { withMarkdownAsText } from '../documents/documentFormats'
import { readProjectShareFile, type FileEntry } from './projectFilesApi'
import { entryKey } from './projectFileSelection'
import ContentLoading from './ContentLoading.vue'
import FileProgress from './FileProgress.vue'
import ProjectFileName from './ProjectFileName.vue'

const props = defineProps<{ projectId: string }>()
const emit = defineEmits<{ openChat: []; download: [entries: FileEntry[]] }>()
const chat = useChat()
const title = useId()
const dialog = ref<HTMLDialogElement>()
const mode = ref<'share' | 'chat'>('share')
const entries = ref<FileEntry[]>([])
const completed = ref(0)
const files = shallowRef<File[]>([])
const alternative = ref<'text' | 'download'>()
const conversations = ref<Awaited<ReturnType<typeof chat.reviewConversations>>>([])
const pending = ref(false)
const selecting = ref(false)
const error = ref('')
let operation: AbortController | undefined

function cancel() {
  operation?.abort()
  files.value = []
  alternative.value = undefined
  dialog.value?.close()
}

function download() {
  cancel()
  emit('download', entries.value)
}

/** Alguns sistemas só verificam a extensão em share(). Uma nova tentativa exige outro toque. */
async function offerAlternative(originals: File[], signal: AbortSignal) {
  const copies = alternative.value === 'text' ? undefined : await withMarkdownAsText(originals, signal)
  if (signal.aborted) return
  if (copies && navigator.canShare({ files: copies })) {
    files.value = copies
    alternative.value = 'text'
  } else {
    files.value = []
    alternative.value = 'download'
    error.value = 'O sistema recusou o compartilhamento. Use Baixar para salvar a seleção e compartilhar pelo dispositivo.'
  }
}

async function load() {
  operation?.abort()
  const current = new AbortController()
  operation = current
  pending.value = true
  alternative.value = undefined
  error.value = ''
  try {
    if (mode.value === 'share') {
      const prepared: File[] = []
      completed.value = 0
      for (const { path, name } of entries.value) {
        prepared.push(await readProjectShareFile(props.projectId, path, name, current.signal))
        current.signal.throwIfAborted()
        completed.value++
      }
      if (navigator.canShare({ files: prepared })) files.value = prepared
      else await offerAlternative(prepared, current.signal)
    } else {
      const result = await chat.reviewConversations(current.signal)
      if (!current.signal.aborted) conversations.value = result
    }
  } catch (reason) {
    if (!current.signal.aborted) error.value = reason instanceof Error ? reason.message : 'Não foi possível preparar os arquivos.'
  } finally {
    if (!current.signal.aborted) pending.value = false
  }
}

function open(action: 'share' | 'chat', selection: FileEntry[]) {
  mode.value = action
  entries.value = selection
  files.value = []
  conversations.value = []
  selecting.value = false
  dialog.value?.showModal()
  void load()
}

async function choose(id?: string) {
  if (!operation || selecting.value) return
  const { signal } = operation
  selecting.value = true
  error.value = ''
  try {
    await chat.attachFiles(entries.value.map(({ path, name }) => ({ project: props.projectId, path, name })), id, signal)
    if (!signal.aborted) {
      dialog.value?.close()
      emit('openChat')
    }
  } catch (reason) {
    if (!signal.aborted) error.value = reason instanceof Error ? reason.message : 'Não foi possível abrir a conversa.'
  } finally {
    if (!signal.aborted) selecting.value = false
  }
}

async function share() {
  if (!operation || selecting.value || !files.value.length) return
  const { signal } = operation
  selecting.value = true
  error.value = ''
  try {
    await navigator.share({ files: files.value })
    if (!signal.aborted) cancel()
  } catch (reason) {
    if (signal.aborted || (reason instanceof DOMException && reason.name === 'AbortError')) return
    if (reason instanceof DOMException && reason.name === 'InvalidStateError') {
      error.value = 'Volte ao MadHive e feche qualquer compartilhamento em andamento antes de tentar novamente.'
    } else if (reason instanceof DOMException && reason.name === 'DataError') {
      error.value = 'O sistema não conseguiu enviar os arquivos. Tente novamente ou escolha outro aplicativo.'
    } else await offerAlternative(files.value, signal)
  } finally {
    if (!signal.aborted) selecting.value = false
  }
}

onBeforeUnmount(cancel)
defineExpose({ open })
</script>

<template>
  <dialog ref="dialog" class="file-delivery" :aria-labelledby="title" @cancel.prevent="cancel" @click.self="cancel">
    <h2 :id="title">{{ mode === 'share' ? 'Compartilhar' : 'Enviar para o Chat' }}</h2>
    <ul class="file-names" aria-label="Arquivos escolhidos">
      <li v-for="entry in entries" :key="entryKey(entry)"><ProjectFileName :entry="entry" with-path /></li>
    </ul>
    <FileProgress v-if="pending && mode === 'share'" :label="'Preparando arquivos · ' + completed + ' de ' + entries.length"
      :value="completed" :total="entries.length" />
    <ContentLoading v-else-if="pending || selecting" :label="mode === 'share' ? 'Compartilhando…' : 'Carregando conversas…'" />
    <p v-else-if="alternative === 'text'" role="status">
      O sistema recusou a seleção original.
      <template v-if="files.length === 1">Você pode enviar uma cópia como <strong>{{ files[0].name }}</strong>.</template>
      <template v-else>Você pode enviar cópias dos arquivos Markdown com o sufixo .txt e os demais no formato original.</template>
      Os arquivos do projeto permanecem intactos.
    </p>
    <template v-else-if="mode === 'chat' && (!error || conversations.length)">
      <p>Escolha uma conversa para anexar os arquivos ao rascunho. Até 10 arquivos de texto UTF-8, com 64 KiB no conjunto.</p>
      <ul v-if="conversations.length" class="destinations" aria-label="Conversas existentes">
        <li v-for="thread in conversations" :key="thread.id">
          <button type="button" :aria-label="thread.title" @click="choose(thread.id)">
            {{ thread.title }} <small>{{ conversationStates[thread.state] }}</small>
          </button>
        </li>
      </ul>
    </template>
    <p v-if="error" role="alert">{{ error }}</p>
    <footer>
      <button type="button" class="suggest" autofocus @click="cancel">Cancelar</button>
      <button v-if="alternative" type="button" class="suggest" :disabled="selecting" @click="download">Baixar</button>
      <button v-if="mode === 'share' && files.length" type="button" class="suggest" :disabled="selecting" @click="share">
        {{ alternative === 'text' ? 'Compartilhar como TXT' : 'Compartilhar arquivos' }}
      </button>
      <button v-else-if="mode === 'chat' && !pending && !selecting" type="button" class="suggest" @click="choose()">Nova conversa</button>
      <button v-if="error && !alternative && !files.length && !conversations.length" type="button" class="suggest" @click="load">Tentar novamente</button>
    </footer>
  </dialog>
</template>

<style scoped>
.file-delivery { width: min(32rem, 94vw); padding: var(--space-4); overflow: auto }
.file-delivery strong { overflow-wrap: anywhere }
.file-names, .destinations { max-height: 30dvh; overflow: auto; overflow-wrap: anywhere; list-style: none; padding: 0 }
.destinations { margin: 0 }
.destinations button { width: 100%; padding: var(--space-2); min-height: var(--control-lg); text-align: start }
.destinations button:hover { background: var(--hover) }
.destinations small { display: block; color: var(--muted) }
footer { display: flex; justify-content: end; flex-wrap: wrap; gap: var(--space-2); margin-top: var(--space-4) }
</style>
