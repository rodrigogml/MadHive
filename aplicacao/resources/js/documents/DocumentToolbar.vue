<script setup lang="ts">
import { iconFor } from '../iconography/symbols'
import { documentFormats, type DocumentFormat } from './documentFormats'
import type { DocumentMode } from './analysis/types'

defineProps<{
  format: DocumentFormat; pending: boolean; unavailable: boolean; mode: DocumentMode; formatted: boolean
  preview?: boolean; structure: boolean; analyzed?: boolean; editable?: boolean; canCopy?: boolean
  editing?: { untitled: boolean; dirty: boolean; saving: boolean; canUndo: boolean; canRedo: boolean }
}>()
defineEmits<{
  refresh: []; download: []; mode: [mode: DocumentMode]; edit: []; save: []; saveAs: []; saveClose: []; cancelEdit: []
  undo: []; redo: []; find: []; jump: []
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
  <div class="document-tools" role="group" :aria-label="editing ? 'Edição do documento' : 'Leitura do documento'">
    <div v-if="editing" class="edit-actions">
      <button type="button" class="primary" title="Salvar (Ctrl+S)" aria-label="Salvar" aria-keyshortcuts="Control+s Meta+s"
        :disabled="(!editing.dirty && !editing.untitled) || editing.saving || unavailable" @click="$emit('save')">
        <Save :size="17" aria-hidden="true" />{{ editing.saving ? 'Salvando…' : 'Salvar' }}
      </button>
      <button type="button" class="save-as" title="Salvar como (Ctrl+Shift+S)" aria-label="Salvar como"
        aria-keyshortcuts="Control+Shift+s Meta+Shift+s" :disabled="editing.saving" @click="$emit('saveAs')">
        <SaveAs :size="17" aria-hidden="true" /><span>Salvar como</span>
      </button>
      <button type="button" title="Salvar e voltar à leitura" aria-label="Salvar e fechar"
        :disabled="editing.saving || (editing.dirty && unavailable)" @click="$emit('saveClose')">
        <SaveClose :size="17" aria-hidden="true" />Salvar e fechar
      </button>
      <button type="button" title="Cancelar edição" aria-label="Cancelar edição" :disabled="editing.saving" @click="$emit('cancelEdit')">
        <Cancel :size="17" aria-hidden="true" />
      </button>
    </div>
    <template v-else>
      <button v-if="editable" type="button" class="edit" title="Editar" :disabled="pending || unavailable" @click="$emit('edit')">
        <Edit :size="17" aria-hidden="true" />Editar
      </button>
      <button v-if="canCopy" type="button" class="save-as" title="Salvar como (Ctrl+Shift+S)" aria-label="Salvar como"
        aria-keyshortcuts="Control+Shift+s Meta+Shift+s" :disabled="pending" @click="$emit('saveAs')">
        <SaveAs :size="17" aria-hidden="true" /><span>Salvar como</span>
      </button>
      <div v-if="preview || formatted" class="modes" role="group" aria-label="Modo de leitura">
        <button v-if="preview" type="button" :aria-pressed="mode === 'preview'" @click="$emit('mode', 'preview')">Visualização</button>
        <button v-if="formatted" type="button" :aria-pressed="mode === 'formatted'" @click="$emit('mode', 'formatted')">Formatado</button>
        <button type="button" :aria-pressed="mode === 'raw'" @click="$emit('mode', 'raw')">Raw</button>
      </div>
      <strong v-else>{{ analyzed ? 'Raw' : documentFormats[format].label }}</strong>
    </template>
    <div class="commands">
      <template v-if="editing">
        <button type="button" title="Desfazer (Ctrl+Z)" aria-label="Desfazer" :disabled="!editing.canUndo || editing.saving" @click="$emit('undo')">
          <Undo :size="17" aria-hidden="true" />
        </button>
        <button type="button" title="Refazer (Ctrl+Shift+Z)" aria-label="Refazer" :disabled="!editing.canRedo || editing.saving" @click="$emit('redo')">
          <Redo :size="17" aria-hidden="true" />
        </button>
      </template>
      <button v-if="structure" class="structure" type="button" :aria-expanded="expanded" aria-label="Estrutura"
        title="Estrutura" @click="expanded = !expanded">
        <Structure :size="17" aria-hidden="true" /><span>Estrutura</span>
      </button>
      <template v-if="format !== 'pdf' && mode !== 'preview'">
        <button type="button" title="Números de linha" aria-label="Números de linha" :aria-pressed="numbers" @click="numbers = !numbers">
          <Numbers :size="17" aria-hidden="true" />
        </button>
        <button type="button" title="Quebrar linhas" aria-label="Quebrar linhas" :aria-pressed="wrap" @click="wrap = !wrap">
          <Wrap :size="17" aria-hidden="true" />
        </button>
        <button type="button" title="Mostrar caracteres ocultos" aria-label="Mostrar caracteres ocultos"
          :aria-pressed="marks" @click="marks = !marks">
          <Pilcrow :size="17" aria-hidden="true" />
        </button>
        <button type="button" title="Buscar no texto (Ctrl+F)" aria-label="Buscar no texto" aria-keyshortcuts="Control+f Meta+f"
          :aria-expanded="editing ? undefined : navigation === 'find'" @click="editing ? $emit('find') : navigation = navigation === 'find' ? null : 'find'">
          <Find :size="17" aria-hidden="true" />
        </button>
        <button type="button" title="Ir para linha (Ctrl+G)" aria-label="Ir para linha" aria-keyshortcuts="Control+g Meta+g"
          :aria-expanded="editing ? undefined : navigation === 'line'" @click="editing ? $emit('jump') : navigation = navigation === 'line' ? null : 'line'">
          <GoTo :size="17" aria-hidden="true" />
        </button>
      </template>
      <button v-if="!editing" type="button" title="Atualizar" aria-label="Atualizar" :disabled="pending || unavailable" @click="$emit('refresh')">
        <Refresh :size="17" aria-hidden="true" /><span>Atualizar</span>
      </button>
      <button v-if="!editing" type="button" title="Baixar" aria-label="Baixar" :disabled="unavailable" @click="$emit('download')">
        <Download :size="17" aria-hidden="true" /><span>Baixar</span>
      </button>
    </div>
  </div>
</template>

<style scoped src="./documentTools.css"></style>
