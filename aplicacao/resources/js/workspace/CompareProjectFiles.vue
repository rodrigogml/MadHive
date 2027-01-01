<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue'
import { iconFor } from '../iconography/symbols'
import { readDocument } from '../documents/documentsApi'
import type { ComparisonSide, DocumentComparison } from '../documents/useDocumentWindows'
import { documentFormat } from '../documents/documentFormats'
import { entryKey } from './projectFileSelection'
import type { FileEntry } from './projectFilesApi'

const props = defineProps<{ projectId: string; files: FileEntry[]; active: boolean }>()
const emit = defineEmits<{ compare: [comparison: DocumentComparison] }>()
const Compare = iconFor('compare-changes')
const loading = ref(false)
const error = ref('')
let request: AbortController | undefined

function cancel() {
  request?.abort()
  loading.value = false
  error.value = ''
}

watch(() => [props.active, props.files], cancel)
onBeforeUnmount(cancel)

async function readSide(file: FileEntry, label: string, signal: AbortSignal): Promise<ComparisonSide> {
  const { path, name } = file
  const format = documentFormat(name, true)
  if (format !== 'text' && format !== 'markdown') throw new Error('Escolha dois arquivos de texto para comparar.')
  const content = await readDocument({ projectId: props.projectId, path, name, format, asText: true }, signal, {}, true)
  if (content.kind !== 'text' && content.kind !== 'markdown') throw new Error('Escolha dois arquivos de texto para comparar.')
  if (content.kind === 'text' && content.page) throw new Error('A comparação requer dois textos que possam ser lidos por inteiro.')
  return { name: entryKey(file), label, text: content.text }
}

async function compare() {
  if (!props.active || loading.value) return
  const controller = new AbortController()
  request = controller
  const { signal } = controller
  error.value = ''
  loading.value = true
  try {
    const [before, after] = await Promise.all([
      readSide(props.files[0], 'Base', signal),
      readSide(props.files[1], 'Comparação', signal),
    ])
    if (!signal.aborted) emit('compare', {
      projectId: props.projectId, key: JSON.stringify(['files', before.name, after.name]), before, after,
    })
  } catch (failure) {
    if (!signal.aborted) {
      error.value = failure instanceof Error ? failure.message : 'Não foi possível comparar os arquivos.'
      controller.abort()
    }
  } finally {
    if (request === controller) {
      loading.value = false
      request = undefined
    }
  }
}
</script>

<template>
  <div class="compare-files">
    <button type="button" aria-label="Comparar arquivos" :aria-busy="loading" :aria-disabled="loading"
      :title="'Comparar no MadEditor as versões salvas de ' + entryKey(files[0]) + ' → ' + entryKey(files[1])" @click="compare">
      <Compare :size="16" aria-hidden="true" /> {{ loading ? 'Lendo arquivos…' : 'Comparar' }}
      <span>{{ files[0].name }}</span> → <span>{{ files[1].name }}</span>
    </button>
    <p v-if="error" role="alert">{{ error }}</p>
  </div>
</template>

<style scoped>
.compare-files { border-block-start: 1px solid var(--line); font-size: var(--font-size-xs) }
button {
  display: flex; gap: var(--space-1); align-items: center; width: 100%; min-height: var(--control-md);
  padding: var(--space-2); color: var(--accent); font-weight: 600; white-space: nowrap;
}
button:hover { background: var(--wash) }
button:focus-visible { outline-offset: -2px }
button span { overflow: hidden; text-overflow: ellipsis; color: var(--sub); font-weight: 450 }
button svg { flex: none }
p { padding: var(--space-2); color: var(--red); overflow-wrap: anywhere }
</style>
