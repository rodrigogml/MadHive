<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, shallowRef, watch } from 'vue'
import { iconFor } from '../iconography/symbols'
import ContentLoading from '../workspace/ContentLoading.vue'
import ProjectFileName from '../workspace/ProjectFileName.vue'
import ProjectFilePath from '../workspace/ProjectFilePath.vue'
import { entryKey, fileSize } from '../workspace/projectFileSelection'
import { defaultFilter, listProjectFiles, type FileEntry } from '../workspace/projectFilesApi'

type Options = {
  mode: 'new' | 'saveAs'
  path: string
  name: string
  submit: (target: { path: string; name: string }, replaceVersion?: string) => Promise<{ conflict?: string }>
}

const props = defineProps<{ projectId: string; projectName?: string }>()
const Root = iconFor('project-files')
const Parent = iconFor('file-parent-folder')
const Child = iconFor('file-child-folder')
const dialog = ref<HTMLDialogElement>()
const input = ref<HTMLInputElement>()
const location = ref<HTMLElement>()
const rename = ref<HTMLButtonElement>()
const choice = shallowRef<Options & { resolve: (accepted: boolean) => void }>()
const path = ref('')
const name = ref('')
const parent = computed(() => path.value.slice(0, Math.max(0, path.value.lastIndexOf('/'))))
const entries = shallowRef<FileEntry[]>([])
const nextOffset = ref<number | null>(null)
const browsing = ref(false)
const listError = ref('')
const saving = ref(false)
const error = ref('')
const conflict = ref<string>()
let request: AbortController | undefined

function focusName() {
  const dot = name.value.lastIndexOf('.')
  input.value?.focus()
  input.value?.setSelectionRange(0, dot > 0 ? dot : name.value.length)
}

async function browse(folder: string, offset = 0) {
  if (saving.value) return
  request?.abort()
  const controller = request = new AbortController()
  if (!offset) {
    location.value?.focus({ preventScroll: true })
    path.value = folder
    entries.value = []
    nextOffset.value = null
    error.value = ''
  }
  listError.value = ''
  browsing.value = true
  try {
    const page = await listProjectFiles(props.projectId, folder, offset, controller.signal, defaultFilter, false, 'keepDraft')
    if (controller.signal.aborted) return
    entries.value = offset ? entries.value.concat(page.entries) : page.entries
    nextOffset.value = page.nextOffset
  } catch (reason) {
    if (!controller.signal.aborted) listError.value = reason instanceof Error && reason.name === 'Error' && reason.message
      ? reason.message : 'Não foi possível listar esta pasta.'
  } finally {
    if (request === controller) {
      request = undefined
      browsing.value = false
    }
  }
}

function pick(entry: FileEntry) {
  if (entry.type === 'directory') return browse(entryKey(entry))
  error.value = ''
  name.value = entry.name
  nextTick(focusName)
}

async function choose(options: Options): Promise<boolean> {
  if (choice.value || !dialog.value) return false
  const result = new Promise<boolean>(resolve => { choice.value = { ...options, resolve } })
  name.value = options.name
  conflict.value = undefined
  void browse(options.path)
  await nextTick()
  if (choice.value) {
    dialog.value.showModal()
    focusName()
  }
  return result
}

function finish(accepted: boolean) {
  request?.abort()
  dialog.value?.close()
  choice.value?.resolve(accepted)
  choice.value = undefined
  entries.value = []
  saving.value = false
}

function cancel() {
  if (!saving.value) finish(false)
}

function changeName() {
  conflict.value = undefined
  nextTick(focusName)
}

async function confirm(replaceVersion?: string) {
  const current = choice.value
  if (!current || saving.value || browsing.value || !name.value.trim() || replaceVersion !== conflict.value) return
  saving.value = true
  error.value = ''
  try {
    const result = await current.submit({ path: path.value, name: name.value }, replaceVersion)
    if (current !== choice.value) return
    if (result.conflict === undefined) return finish(true)
    conflict.value = result.conflict
  } catch (reason) {
    if (current !== choice.value) return
    // Uma nova tentativa deve consultar de novo a versão do destino.
    conflict.value = undefined
    error.value = reason instanceof Error && reason.name === 'Error' && reason.message
      ? reason.message : 'Não foi possível confirmar a gravação. Confira a conexão e o destino antes de tentar novamente.'
  }
  saving.value = false
  await nextTick()
  if (conflict.value !== undefined) rename.value?.focus()
  else input.value?.focus()
}

watch(() => props.projectId, () => finish(false))
onBeforeUnmount(() => finish(false))
defineExpose({ choose })
</script>

<template>
  <dialog id="document-destination" ref="dialog" class="workspace-dialog" aria-labelledby="destination-title"
    @cancel.prevent="cancel">
    <form v-if="choice" @submit.prevent="confirm()">
      <h2 id="destination-title">{{ choice.mode === 'new' ? 'Novo arquivo' : 'Salvar como' }}</h2>
      <template v-if="conflict === undefined">
        <nav ref="location" aria-label="Pasta de destino" tabindex="-1" :inert="saving">
          <button type="button" class="icon" title="Ir para a raiz" aria-label="Ir para a raiz" :disabled="!path" @click="browse('')">
            <Root :size="18" aria-hidden="true" />
          </button>
          <button type="button" class="icon" title="Subir no destino" aria-label="Subir no destino" :disabled="!path" @click="browse(parent)">
            <Parent :size="18" aria-hidden="true" />
          </button>
          <ProjectFilePath :path="path" :project-name="projectName" :active="!saving" @navigate="browse" />
        </nav>
        <div class="browser" :inert="saving">
          <ContentLoading v-if="browsing && !entries.length" label="Carregando arquivos…" />
          <p v-else-if="!entries.length && !listError" role="status">Pasta vazia</p>
          <ul v-if="entries.length" aria-label="Pastas e arquivos de destino">
            <li v-for="entry in entries" :key="entry.name">
              <button type="button" class="entry" :class="{ selected: entry.type === 'file' && entry.name === name }"
                :aria-label="(entry.type === 'directory' ? 'Abrir pasta ' : 'Usar nome ') + entry.name" @click="pick(entry)">
                <ProjectFileName :entry="entry" />
                <Child v-if="entry.type === 'directory'" :size="15" aria-hidden="true" />
                <small v-else-if="entry.size != null">{{ fileSize(entry.size) }}</small>
              </button>
            </li>
          </ul>
          <p v-if="listError" role="alert">{{ listError }}</p>
          <button v-if="listError || nextOffset !== null" type="button" class="action quiet more"
            :disabled="browsing" @click="browse(path, nextOffset ?? 0)">
            {{ listError ? 'Tentar novamente' : browsing ? 'Carregando…' : 'Carregar mais' }}
          </button>
        </div>
        <label>Nome do arquivo
          <input ref="input" v-model="name" required autofocus type="text" autocomplete="off" autocapitalize="off"
            spellcheck="false" :readonly="saving" @input="error = ''" />
        </label>
      </template>
      <p v-else role="alert" class="conflict">
        Já existe um arquivo em <bdi>{{ entryKey({ path, name }) }}</bdi>.
        Substituir apagará o conteúdo atual desse arquivo.
      </p>
      <p v-if="error" role="alert">{{ error }}</p>
      <footer class="action-row">
        <span v-if="saving" role="status">Salvando…</span>
        <button type="button" class="action quiet" :disabled="saving" @click="cancel">Cancelar</button>
        <template v-if="conflict !== undefined">
          <button ref="rename" type="button" class="action" :disabled="saving" @click="changeName">Alterar nome</button>
          <button type="button" class="action danger" :disabled="saving" @click="confirm(conflict)">Substituir</button>
        </template>
        <button v-else type="submit" class="action primary" :disabled="saving || browsing || !name.trim()">
          {{ choice.mode === 'new' ? 'Criar arquivo' : 'Salvar como' }}
        </button>
      </footer>
    </form>
  </dialog>
</template>

<style scoped>
dialog { width: min(37rem, 94vw); max-height: 90dvh; overflow: auto; padding: var(--space-4) }
form, label { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3) }
nav { display: flex; align-items: center; gap: var(--space-1); color: var(--sub) }
nav .file-path { min-width: 0; flex: 1 }
.browser {
  height: clamp(6rem, 35dvh, 18rem); overflow: auto; overscroll-behavior: contain;
  border: 1px solid var(--edge); border-radius: var(--radius-md); padding: var(--space-1);
}
.browser > :only-child:not(ul) { display: grid; place-items: center; height: 100% }
ul { list-style: none; margin: 0; padding: 0 }
.entry {
  display: flex; align-items: center; justify-content: space-between; gap: var(--space-2);
  width: 100%; min-height: var(--control-md); padding: var(--space-1) var(--space-2); text-align: start;
}
.entry :deep(.file-name) { min-width: 0; white-space: pre-wrap }
.entry > svg, .entry small { color: var(--muted); flex: none }
.entry:hover { background: var(--hover) }
.entry.selected { background: var(--wash); color: var(--accent) }
.more { width: 100% }
label { gap: var(--space-1); font-weight: 550 }
input {
  min-width: 0; padding: var(--space-2) var(--space-3); border-radius: var(--radius-md); font-weight: 400;
  background: var(--field); color: var(--text); border: 1px solid var(--edge);
}
input:focus { outline: none; border-color: var(--focus-border); box-shadow: 0 0 0 3px var(--focus-ring) }
p { margin: 0; overflow-wrap: anywhere }
p[role="alert"]:not(.conflict) { color: var(--red) }
.conflict bdi { color: var(--text); font-weight: 600; white-space: pre-wrap }
footer [role="status"] { color: var(--sub); margin-right: auto }
@media (pointer: coarse) {
  .icon, .entry, input { min-height: 44px }
  .icon { min-width: 44px }
  input { font-size: max(16px, var(--font-size-md)) }
}
@media (max-height: 30rem) {
  dialog { padding: var(--space-3) }
  form { gap: var(--space-2) }
  .browser { height: 25dvh }
}
</style>
