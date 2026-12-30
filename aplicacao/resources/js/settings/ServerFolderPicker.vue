<script setup lang="ts">
import { nextTick, onBeforeUnmount, ref, useId } from 'vue'
import { Folder } from '@lucide/vue'
import { iconFor } from '../iconography/symbols'
import ContentLoading from '../workspace/ContentLoading.vue'
import FloatingNotice from '../workspace/FloatingNotice.vue'
import { projectsApi, projectError, type DirectoryPage } from './projectApi'

const FolderEnterIcon = iconFor('enter-folder')
const emit = defineEmits<{ choose: [path: string] }>()
const title = useId()
const dialog = ref<HTMLDialogElement>()
const list = ref<HTMLUListElement>()
const confirm = ref<HTMLButtonElement>()
const page = ref<DirectoryPage>()
const loading = ref(false)
const error = ref('')
let pending: AbortController | undefined

function stop() {
  pending?.abort()
  pending = undefined
  loading.value = false
}

async function browse(path: string | null, offset = 0) {
  stop()
  const controller = new AbortController()
  pending = controller
  loading.value = true
  error.value = ''
  const previous = page.value
  const first = offset ? previous?.entries.length ?? 0 : 0
  try {
    const result = await projectsApi.browse(path, offset, controller.signal)
    if (controller.signal.aborted) return
    if (offset && previous?.path === result.path) result.entries = previous.entries.concat(result.entries)
    page.value = result
    loading.value = false
    await nextTick()
    if (controller.signal.aborted) return
    if (list.value && !offset) list.value.scrollTop = 0
    const entry = list.value?.querySelectorAll('button')[first]
    if (entry) entry.focus()
    else if (result.path) confirm.value?.focus()
  } catch (reason) {
    if (!controller.signal.aborted) error.value = projectError(reason)
  } finally {
    if (!controller.signal.aborted) stop()
  }
}

function open(path: string) {
  page.value = undefined
  dialog.value?.showModal()
  void browse(path.trim() || null)
}

function choose() {
  if (loading.value) return
  if (!page.value?.path) {
    error.value = 'Abra uma unidade e navegue até a pasta que deseja selecionar.'
    return
  }
  emit('choose', page.value.path)
  dialog.value?.close()
}

onBeforeUnmount(stop)
defineExpose({ open })
</script>

<template>
  <dialog ref="dialog" class="confirm folder-picker" :aria-labelledby="title" @close="stop">
    <header>
      <Folder :size="19" aria-hidden="true" />
      <h2 :id="title">Escolher pasta do servidor</h2>
    </header>
    <div class="location">
      <div v-if="page" class="path">
        <strong>{{ page.path ? page.name : 'Raízes do servidor' }}</strong>
        <span v-if="page.path && page.path !== page.name" :title="page.path">{{ page.path }}</span>
      </div>
      <div class="action-row">
        <button class="action" type="button" autofocus @click="browse(null)">Raízes</button>
        <button v-if="page?.path" class="action" type="button" @click="browse(page.parent)">Subir um nível</button>
      </div>
    </div>
    <div class="folders" :aria-busy="loading">
      <ContentLoading v-if="loading" overlay label="Consultando pastas…" />
      <ul v-if="page?.entries.length" ref="list" aria-label="Pastas do servidor" :inert="loading">
        <li v-for="entry in page.entries" :key="entry.path">
          <button type="button" @click="browse(entry.path)">
            <FolderEnterIcon :size="19" />
            <span>{{ entry.name }}</span>
          </button>
        </li>
        <li v-if="page.nextOffset != null" class="action-row">
          <button class="action" type="button" @click="browse(page.path, page.nextOffset)">Carregar mais</button>
        </li>
      </ul>
      <p v-else-if="!loading && !page" role="alert">{{ error }} Use Raízes para escolher outra pasta.</p>
      <p v-else-if="!loading" role="status">
        {{ page?.path ? 'Esta pasta não tem subpastas acessíveis.' : 'Nenhuma unidade acessível.' }}
      </p>
      <FloatingNotice v-if="page" :message="error" error @dismiss="error = ''" />
    </div>
    <footer>
      <button class="action" type="button" @click="dialog?.close()">Cancelar</button>
      <button ref="confirm" class="action primary" type="button" :disabled="loading" @click="choose">Escolher esta pasta</button>
    </footer>
  </dialog>
</template>

<style scoped>
.folder-picker[open] {
  display: flex; flex-direction: column; width: min(42rem, 94vw);
  height: min(37rem, 86dvh); max-height: 90dvh; padding: 0; overflow: hidden;
}
header, .location, footer { padding: var(--space-4) var(--panel-inset) }
header, .location { display: flex; gap: var(--space-3); align-items: center; border-bottom: 1px solid var(--line) }
header { background: var(--surface) }
.location { flex-wrap: wrap; gap: var(--space-2) }
.path { flex: 1 1 13rem; display: grid; min-width: 0; overflow-wrap: anywhere }
.path strong, .path span { white-space: nowrap; overflow: hidden; text-overflow: ellipsis }
.path span { color: var(--muted); font-size: var(--font-size-xs) }
.action-row { margin-inline-start: auto }
.folders { position: relative; flex: 1; min-height: 0; display: grid; grid-template: minmax(0, 1fr) / minmax(0, 1fr) }
.folders p { margin: auto; padding: var(--space-4); text-align: center }
.folders [role="alert"] { color: var(--red) }
ul { margin: 0; list-style: none; padding: var(--space-2); overflow: auto; overscroll-behavior: contain }
li:not(.action-row) button {
  width: 100%; display: flex; align-items: center; gap: var(--space-3); padding: var(--space-2-5) var(--space-3);
  min-height: var(--control-md); text-align: left; border-radius: var(--radius-md);
}
li button:hover, li button:focus-visible { background: var(--hover) }
li button span { flex: 1; overflow-wrap: anywhere }
li svg { color: var(--sub) }
footer { border-top: 1px solid var(--line); background: var(--surface) }
@media (pointer: coarse) {
  li:not(.action-row) button { min-height: 44px }
}
@media (max-width: 34rem), (max-height: 32rem) {
  header, .location, footer { padding-block: var(--space-2) }
  .folder-picker[open] { max-height: 96dvh; height: 92dvh }
}
</style>
