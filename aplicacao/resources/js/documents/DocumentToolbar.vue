<script setup lang="ts">
import EditorCommandBar from './EditorCommandBar.vue'
import type { Split } from './editorSplit'
import { palette } from './editorPreferences'
import { iconFor } from '../iconography/symbols'
import { documentFormats, type DocumentFormat } from './documentFormats'
import type { DocumentMode } from './analysis/types'

defineProps<{
  format: DocumentFormat; pending: boolean; unavailable: boolean; mode: DocumentMode; formatted: boolean
  preview?: boolean; structure: boolean; analyzed?: boolean; editable?: boolean; canCopy?: boolean
  editing?: { untitled: boolean; dirty: boolean; saving: boolean; canUndo: boolean; canRedo: boolean; split?: Split }
}>()
defineEmits<{
  refresh: []; download: []; mode: [mode: DocumentMode]; edit: []; save: []; saveAs: []; saveClose: []; cancelEdit: []
  undo: []; redo: []; find: []; jump: []; commands: []
  split: [direction?: Split]; compare: []; writing: []
}>()
const navigation = defineModel<'find' | 'line' | null>('navigation', { required: true })
const expanded = defineModel<boolean>('expanded', { required: true })
const wrap = defineModel<boolean>('wrap', { required: true })
const numbers = defineModel<boolean>('numbers', { required: true })
const marks = defineModel<boolean>('marks', { required: true })
const Edit = iconFor('edit-document')
const Save = iconFor('save-document')
const SaveAs = iconFor('save-document-as')
const SaveClose = iconFor('save-and-close')
const Cancel = iconFor('cancel-edit')
const Undo = iconFor('undo')
const Redo = iconFor('redo')
const Commands = iconFor('editor-commands')
const Columns2 = iconFor('split-vertical')
const Rows2 = iconFor('split-horizontal')
const FileDiff = iconFor('compare-changes')
const Settings = iconFor('settings')
const Preview = iconFor('document-preview')
const Formatted = iconFor('document-formatted')
const Raw = iconFor('document-raw')
const Structure = iconFor('tree-view')
const Pilcrow = iconFor('whitespace')
const Find = iconFor('search')
const GoTo = iconFor('go-to-line')
const Refresh = iconFor('refresh')
const Download = iconFor('download')
const Numbers = iconFor('line-numbers')
const Wrap = iconFor('wrap-lines')
</script>

<template>
  <EditorCommandBar class="document-tools" role="group" :aria-label="editing ? 'Edição do documento' : 'Leitura do documento'">
    <div v-if="editing" class="edit-actions">
      <button type="button" class="primary" data-hint="Salvar (Ctrl+S)" aria-label="Salvar" aria-keyshortcuts="Control+s Meta+s"
        :disabled="(!editing.dirty && !editing.untitled) || editing.saving || unavailable" @click="$emit('save')">
        <Save :size="18" aria-hidden="true" />
      </button>
      <button type="button" data-hint="Salvar como (Ctrl+Shift+S)" aria-label="Salvar como"
        aria-keyshortcuts="Control+Shift+s Meta+Shift+s" :disabled="editing.saving" @click="$emit('saveAs')">
        <SaveAs :size="18" aria-hidden="true" />
      </button>
      <button type="button" data-hint="Salvar e fechar a edição" aria-label="Salvar e fechar"
        :disabled="editing.saving || (editing.dirty && unavailable)" @click="$emit('saveClose')">
        <SaveClose :size="20" aria-hidden="true" />
      </button>
      <button type="button" aria-label="Cancelar edição" :disabled="editing.saving" @click="$emit('cancelEdit')">
        <Cancel :size="18" aria-hidden="true" />
      </button>
      <button type="button" data-hint="Desfazer (Ctrl+Z)" aria-label="Desfazer" aria-keyshortcuts="Control+z Meta+z"
        :disabled="!editing.canUndo || editing.saving" @click="$emit('undo')">
        <Undo :size="18" aria-hidden="true" />
      </button>
      <button type="button" data-hint="Refazer (Ctrl+Shift+Z)" aria-label="Refazer" aria-keyshortcuts="Control+Shift+z Meta+Shift+z"
        :disabled="!editing.canRedo || editing.saving" @click="$emit('redo')">
        <Redo :size="18" aria-hidden="true" />
      </button>
      <button type="button" :data-hint="palette.label + ' (' + palette.key + ')'" :aria-label="palette.label"
        :aria-keyshortcuts="palette.key" aria-haspopup="dialog" :disabled="editing.saving" @click="$emit('commands')">
        <Commands :size="19" aria-hidden="true" />
      </button>
      <button type="button" aria-label="Comparar alterações" :disabled="editing.saving" @click="$emit('compare')">
        <FileDiff :size="18" aria-hidden="true" />
      </button>
    </div>
    <div v-else class="read-actions">
      <button v-if="editable" type="button" class="edit" aria-label="Editar" :disabled="pending || unavailable" @click="$emit('edit')">
        <Edit :size="18" aria-hidden="true" />
      </button>
      <button v-if="canCopy" type="button" data-hint="Salvar como (Ctrl+Shift+S)" aria-label="Salvar como"
        aria-keyshortcuts="Control+Shift+s Meta+Shift+s" :disabled="pending" @click="$emit('saveAs')">
        <SaveAs :size="18" aria-hidden="true" />
      </button>
      <button type="button" aria-label="Atualizar" :disabled="pending || unavailable" @click="$emit('refresh')">
        <Refresh :size="18" aria-hidden="true" />
      </button>
      <button type="button" aria-label="Baixar" :disabled="unavailable" @click="$emit('download')">
        <Download :size="18" aria-hidden="true" />
      </button>
      <div v-if="preview || formatted" class="modes" role="group" aria-label="Modo de leitura">
        <button v-if="preview" type="button" aria-label="Visualização" :aria-pressed="mode === 'preview'" @click="$emit('mode', 'preview')">
          <Preview :size="18" aria-hidden="true" />
        </button>
        <button v-if="formatted" type="button" aria-label="Formatado" :aria-pressed="mode === 'formatted'" @click="$emit('mode', 'formatted')">
          <Formatted :size="18" aria-hidden="true" />
        </button>
        <button type="button" aria-label="Raw" data-hint="Raw (texto original)" :aria-pressed="mode === 'raw'" @click="$emit('mode', 'raw')">
          <Raw :size="18" aria-hidden="true" />
        </button>
      </div>
      <strong v-else>{{ analyzed ? 'Raw' : documentFormats[format].label }}</strong>
    </div>
    <div class="commands">
      <template v-if="editing">
        <button type="button" aria-label="Dividir verticalmente" :aria-pressed="editing.split === 'vertical'"
          :data-hint="editing.split === 'vertical' ? 'Fechar divisão vertical' : 'Dividir verticalmente'"
          @click="$emit('split', editing.split === 'vertical' ? undefined : 'vertical')">
          <Columns2 :size="18" aria-hidden="true" />
        </button>
        <button type="button" aria-label="Dividir horizontalmente" :aria-pressed="editing.split === 'horizontal'"
          :data-hint="editing.split === 'horizontal' ? 'Fechar divisão horizontal' : 'Dividir horizontalmente'"
          @click="$emit('split', editing.split === 'horizontal' ? undefined : 'horizontal')">
          <Rows2 :size="18" aria-hidden="true" />
        </button>
        <button type="button" aria-label="Assistência à escrita" aria-haspopup="dialog" :disabled="editing.saving"
          @click="$emit('writing')">
          <Settings :size="18" aria-hidden="true" />
        </button>
      </template>
      <slot name="git" />
      <button v-if="structure" class="structure" type="button" :aria-expanded="expanded" aria-label="Estrutura"
        @click="expanded = !expanded">
        <Structure :size="18" aria-hidden="true" />
      </button>
      <template v-if="format !== 'pdf' && format !== 'auto' && mode !== 'preview'">
        <button type="button" aria-label="Números de linha" :aria-pressed="numbers" @click="numbers = !numbers">
          <Numbers :size="18" aria-hidden="true" />
        </button>
        <button type="button" aria-label="Quebrar linhas" :aria-pressed="wrap" @click="wrap = !wrap">
          <Wrap :size="18" aria-hidden="true" />
        </button>
        <button type="button" aria-label="Mostrar caracteres ocultos"
          :aria-pressed="marks" @click="marks = !marks">
          <Pilcrow :size="18" aria-hidden="true" />
        </button>
        <button type="button" data-hint="Buscar no texto (Ctrl+F)" aria-label="Buscar no texto" aria-keyshortcuts="Control+f Meta+f"
          :aria-expanded="editing ? undefined : navigation === 'find'" @click="editing ? $emit('find') : navigation = navigation === 'find' ? null : 'find'">
          <Find :size="18" aria-hidden="true" />
        </button>
        <button type="button" data-hint="Ir para linha (Ctrl+G)" aria-label="Ir para linha" aria-keyshortcuts="Control+g Meta+g"
          :aria-expanded="editing ? undefined : navigation === 'line'" @click="editing ? $emit('jump') : navigation = navigation === 'line' ? null : 'line'">
          <GoTo :size="18" aria-hidden="true" />
        </button>
      </template>
    </div>
  </EditorCommandBar>
</template>

<style scoped src="./documentTools.css"></style>
