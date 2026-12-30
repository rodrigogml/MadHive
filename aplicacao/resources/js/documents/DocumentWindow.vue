<script setup lang="ts">
import { nextTick, onBeforeUnmount, ref, shallowRef, watch } from 'vue'
import ContentLoading from '../workspace/ContentLoading.vue'
import ProjectFileManager from '../workspace/ProjectFileManager.vue'
import type { DocumentTarget } from './documentFormats'
import type { OpenDocument } from './useDocumentWindows'
import { readDocument, type DocumentContent } from './documentsApi'
import DocumentToolbar from './DocumentToolbar.vue'
import TextViewer from './TextViewer.vue'
import MarkdownViewer from './MarkdownViewer.vue'
import PdfViewer from './PdfViewer.vue'

const props = defineProps<{ document: OpenDocument; active: boolean }>()
defineEmits<{ openDocument: [target: DocumentTarget] }>()
const manager = ref<InstanceType<typeof ProjectFileManager>>()
const markdown = ref<InstanceType<typeof MarkdownViewer>>()
const content = shallowRef<DocumentContent>()
const raw = ref(false)
const wrap = ref(true)
const numbers = ref(false)
const pending = ref(false)
const failure = ref('')
const missingHeading = ref(false)
const revision = ref(0)
let request: AbortController | undefined

async function refresh() {
  if (pending.value) return
  const controller = new AbortController()
  request = controller
  pending.value = true
  failure.value = ''
  missingHeading.value = false
  try {
    const result = await readDocument(props.document, controller.signal)
    if (controller.signal.aborted) return
    content.value = result
    revision.value++
  } catch (reason) {
    if (controller.signal.aborted) return
    failure.value = reason instanceof Error && !(reason instanceof TypeError || reason instanceof SyntaxError)
      ? reason.message : 'Não foi possível ler o arquivo. Verifique a conexão e tente novamente.'
  } finally {
    pending.value = false
  }
}

function download() {
  const { path, name } = props.document
  void manager.value?.open('download', path, [{ path, name, type: 'file', size: null, modifiedAt: null }])
}

let visited: OpenDocument['heading']
watch([() => props.document.heading, markdown, () => props.active], async ([heading, viewer, active]) => {
  if (!active || !viewer || !heading || visited === heading) return
  visited = heading
  raw.value = false
  await nextTick()
  if (props.active && visited === heading) missingHeading.value = !viewer.goToHeading(heading.fragment)
}, { flush: 'post' })

void refresh()
onBeforeUnmount(() => request?.abort())
</script>

<template>
  <div class="document-window">
    <DocumentToolbar :format="document.format" :pending="pending" v-model:raw="raw" v-model:wrap="wrap"
      v-model:numbers="numbers" @refresh="refresh" @download="download" />
    <ContentLoading v-if="pending" :overlay="!!content" :label="content ? 'Atualizando documento…' : 'Abrindo documento…'" />
    <div v-if="failure" :class="content ? 'warning' : 'loading'" role="alert">
      <p>{{ failure }} {{ content ? 'A versão anterior permanece aberta.' : '' }}</p>
      <button type="button" class="suggest" @click="refresh">Tentar novamente</button>
    </div>
    <div v-if="missingHeading" class="warning" role="status">
      A seção indicada pelo vínculo não foi encontrada.
      <button type="button" class="suggest" @click="missingHeading = false">Fechar aviso</button>
    </div>
    <PdfViewer v-if="content?.kind === 'pdf'" :data="content.data" :active="active" />
    <template v-else-if="content">
      <p v-if="!content.text" class="loading muted" role="status">Este arquivo está vazio.</p>
      <template v-else>
        <MarkdownViewer v-if="content.kind === 'markdown'" v-show="!raw" ref="markdown" :html="content.html"
          :active="active && !raw" :project-id="document.projectId" :path="document.path" :name="document.name"
          :revision="revision" @open-document="$emit('openDocument', $event)" />
        <TextViewer v-show="content.kind === 'text' || raw" :text="content.text" :numbers="numbers" :wrap="wrap" />
      </template>
    </template>
    <ProjectFileManager ref="manager" :project-id="document.projectId" />
  </div>
</template>

<style scoped>
.document-window { position: relative; display: flex; flex-direction: column; flex: 1; min-height: 0; container-type: inline-size }
.loading { padding: var(--space-4); overflow-wrap: anywhere }
.warning {
  display: flex; align-items: center; flex-wrap: wrap; gap: var(--space-2); justify-content: space-between;
  background: var(--wash); padding: var(--space-2) var(--space-4); color: var(--text);
}
.warning .suggest { margin: 0 }
</style>
