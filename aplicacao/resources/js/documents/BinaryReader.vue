<script setup lang="ts">
import { onBeforeUnmount, ref, shallowRef, watch } from 'vue'
import EditorCommandBar from './EditorCommandBar.vue'
import { iconFor } from '../iconography/symbols'
import ContentLoading from '../workspace/ContentLoading.vue'
import { documentFormats } from './documentFormats'
import { preview } from './documentsApi'
import type { OpenDocument } from './useDocumentWindows'
import { parseBinary, type Catalog, type HexContent } from './binaryPreview'
import { parsePackage, type PackageContent } from './packagePreview'
import { parseMedia, type MediaContent } from './mediaPreview'
import MediaViewer from './MediaViewer.vue'
import PackageViewer from './PackageViewer.vue'
import CatalogViewer from './CatalogViewer.vue'
import HexViewer from './HexViewer.vue'

const props = defineProps<{ document: OpenDocument; active: boolean }>()
defineEmits<{ download: [] }>()
const Preview = iconFor('document-preview')
const Hex = iconFor('document-hex')
const Refresh = iconFor('refresh')
const Download = iconFor('download')
const hex = ref(props.document.format === 'binary')
const pending = ref(false)
const failure = ref('')
const content = shallowRef<HexContent | Catalog | PackageContent | MediaContent>()
let request: AbortController | undefined
let version: string | undefined

async function load(page?: { sheet?: number; offset?: number }) {
  if (props.document.issue) return
  request?.abort()
  const controller = new AbortController()
  request = controller
  const { projectId, path, name, format } = props.document
  const kind = hex.value ? 'binary' : format
  const media = kind === 'image' || kind === 'media' || kind === 'font'
  pending.value = true
  failure.value = ''
  try {
    const response = await preview(projectId, path, name, controller.signal, media ? undefined : {
      paged: true, asHex: hex.value || undefined, version: page ? version : undefined, ...page,
    })
    const result = media ? await parseMedia(response, kind)
      : kind === 'spreadsheet' || kind === 'archive' ? parsePackage(await response.json())
        : parseBinary(await response.json())
    if (controller.signal.aborted) return
    if (result.kind !== kind || ('offset' in result && result.offset !== (page?.offset ?? 0))
      || (result.kind === 'spreadsheet' && result.sheet !== (page?.sheet ?? 0))) {
      throw new Error('O conteúdo recebido não corresponde à página solicitada.')
    }
    if ('offset' in result) {
      const current = response.headers.get('X-Preview-Version')
      if (!current || (page && current !== version)) throw new Error('Versão inesperada. Atualize o arquivo.')
      version = current
    }
    content.value = result
  } catch (reason) {
    if (!controller.signal.aborted) {
      failure.value = reason instanceof Error && !(reason instanceof TypeError || reason instanceof SyntaxError)
        ? reason.message : 'Não foi possível ler o arquivo. Verifique a conexão e tente novamente.'
    }
  } finally {
    if (!controller.signal.aborted) pending.value = false
  }
}

function switchMode(value: boolean) {
  if (props.document.issue || hex.value === value) return
  hex.value = value
  content.value = undefined
  void load()
}

watch(() => props.document.issue, issue => {
  if (!issue) return
  request?.abort()
  pending.value = false
})
void load()
onBeforeUnmount(() => request?.abort())
</script>

<template>
  <EditorCommandBar class="document-tools" role="group" aria-label="Leitura do documento">
    <div class="read-actions">
      <button type="button" aria-label="Atualizar" :disabled="pending || !!document.issue" @click="load()">
        <Refresh :size="18" aria-hidden="true" />
      </button>
      <button type="button" aria-label="Baixar" :disabled="!!document.issue" @click="$emit('download')">
        <Download :size="18" aria-hidden="true" />
      </button>
      <strong v-if="document.format === 'binary'">Hexadecimal</strong>
      <div v-else class="modes" role="group" aria-label="Modo de leitura">
        <button type="button" :aria-label="documentFormats[document.format].label" :disabled="!!document.issue"
          :aria-pressed="!hex" @click="switchMode(false)">
          <Preview :size="18" aria-hidden="true" />
        </button>
        <button type="button" aria-label="Hexadecimal" :disabled="!!document.issue" :aria-pressed="hex" @click="switchMode(true)">
          <Hex :size="18" aria-hidden="true" />
        </button>
      </div>
    </div>
  </EditorCommandBar>
  <ContentLoading v-if="pending" :overlay="!!content" :label="content ? 'Atualizando documento…' : 'Abrindo documento…'" />
  <div v-if="failure && !document.issue" class="binary-error" role="alert">
    <span>{{ failure }} {{ content ? 'A página anterior permanece aberta.' : '' }}</span>
    <button type="button" class="suggest" @click="load()">Tentar novamente</button>
  </div>
  <HexViewer v-if="content?.kind === 'binary'" :content="content" :unavailable="!!document.issue" @request="load" />
  <CatalogViewer v-else-if="content?.kind === 'sqlite'" :content="content" :unavailable="!!document.issue" @request="load" />
  <PackageViewer v-else-if="content?.kind === 'archive' || content?.kind === 'spreadsheet'"
    :content="content" :active="active" :unavailable="!!document.issue" @request="load" />
  <MediaViewer v-else-if="content" :content="content" :active="active" :name="document.name" />
</template>

<style scoped src="./documentTools.css"></style>
<style scoped>
.binary-error { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); padding: var(--space-3); background: var(--wash); overflow-wrap: anywhere }
.binary-error button { margin: 0 }
</style>
