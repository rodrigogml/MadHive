<script setup lang="ts">
import EditorCommandBar from './EditorCommandBar.vue'
import { iconFor } from '../iconography/symbols'
import ContentLoading from '../workspace/ContentLoading.vue'
import { documentFormats, type DocumentFormat } from './documentFormats'
import type { BinaryContent, BinaryPage } from './documentsApi'
import MediaViewer from './MediaViewer.vue'
import PackageViewer from './PackageViewer.vue'
import CatalogViewer from './CatalogViewer.vue'
import HexViewer from './HexViewer.vue'

defineProps<{
  name: string; format: DocumentFormat; active: boolean; unavailable: boolean
  hex: boolean; pending: boolean; failure: string; content?: BinaryContent
}>()
defineEmits<{ download: []; request: [page?: BinaryPage]; mode: [hex: boolean] }>()
const Preview = iconFor('document-preview')
const Hex = iconFor('document-hex')
const Refresh = iconFor('refresh')
const Download = iconFor('download')
</script>

<template>
  <EditorCommandBar class="document-tools" role="group" aria-label="Leitura do documento">
    <div class="read-actions">
      <button type="button" aria-label="Atualizar" :disabled="pending || unavailable" @click="$emit('request')">
        <Refresh :size="18" aria-hidden="true" />
      </button>
      <button type="button" aria-label="Baixar" :disabled="unavailable" @click="$emit('download')">
        <Download :size="18" aria-hidden="true" />
      </button>
      <strong v-if="format === 'binary'">Hexadecimal</strong>
      <div v-else class="modes" role="group" aria-label="Modo de leitura">
        <button type="button" :aria-label="documentFormats[format].label" :disabled="pending || unavailable"
          :aria-pressed="!hex" @click="$emit('mode', false)">
          <Preview :size="18" aria-hidden="true" />
        </button>
        <button type="button" aria-label="Hexadecimal" :disabled="pending || unavailable" :aria-pressed="hex" @click="$emit('mode', true)">
          <Hex :size="18" aria-hidden="true" />
        </button>
      </div>
    </div>
  </EditorCommandBar>
  <ContentLoading v-if="pending" :overlay="!!content" :label="content ? 'Atualizando documento…' : 'Abrindo documento…'" />
  <p v-if="content?.kind === 'binary' && content.limited" class="binary-error" role="status">
    O arquivo excede os limites do visualizador. Exibindo os bytes em hexadecimal.
  </p>
  <div v-if="failure && !unavailable" class="binary-error" role="alert">
    <span>{{ failure }} {{ content ? 'A página anterior permanece aberta.' : '' }}</span>
    <button type="button" class="suggest" @click="$emit('request')">Tentar novamente</button>
  </div>
  <HexViewer v-if="content?.kind === 'binary'" :content="content" :unavailable="pending || unavailable" @request="$emit('request', $event)" />
  <CatalogViewer v-else-if="content?.kind === 'sqlite'" :content="content" :unavailable="pending || unavailable" @request="$emit('request', $event)" />
  <PackageViewer v-else-if="content?.kind === 'archive' || content?.kind === 'spreadsheet'"
    :content="content" :active="active" :unavailable="pending || unavailable" @request="$emit('request', $event)" />
  <MediaViewer v-else-if="content" :content="content" :active="active" :name="name" />
</template>

<style scoped src="./documentTools.css"></style>
<style scoped>
.binary-error { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); padding: var(--space-3); background: var(--wash); overflow-wrap: anywhere }
.binary-error button { margin: 0 }
</style>
