<script setup lang="ts">
import { iconFor } from '../iconography/symbols'
import { documentFormats, type DocumentFormat } from './documentFormats'
import type { DocumentMode } from './analysis/types'

defineProps<{
  format: DocumentFormat; pending: boolean; unavailable: boolean; mode: DocumentMode; formatted: boolean
  preview: boolean; structure: boolean; analyzed: boolean
}>()
defineEmits<{ refresh: []; download: []; mode: [mode: DocumentMode] }>()
const navigation = defineModel<'find' | 'line' | null>('navigation', { required: true })
const expanded = defineModel<boolean>('expanded', { required: true })
const wrap = defineModel<boolean>('wrap', { required: true })
const numbers = defineModel<boolean>('numbers', { required: true })
const marks = defineModel<boolean>('marks', { required: true })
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
  <div class="document-tools" role="group" aria-label="Leitura do documento">
    <div v-if="preview || formatted" class="modes" role="group" aria-label="Modo de leitura">
      <button v-if="preview" type="button" :aria-pressed="mode === 'preview'" @click="$emit('mode', 'preview')">Visualização</button>
      <button v-if="formatted" type="button" :aria-pressed="mode === 'formatted'" @click="$emit('mode', 'formatted')">Formatado</button>
      <button type="button" :aria-pressed="mode === 'raw'" @click="$emit('mode', 'raw')">Raw</button>
    </div>
    <strong v-else>{{ analyzed ? 'Raw' : documentFormats[format].label }}</strong>
    <button v-if="structure" class="structure" type="button" :aria-expanded="expanded" aria-label="Estrutura"
      title="Estrutura" @click="expanded = !expanded">
      <Structure :size="17" aria-hidden="true" /><span>Estrutura</span>
    </button>
    <div class="commands">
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
          :aria-expanded="navigation === 'find'" @click="navigation = navigation === 'find' ? null : 'find'">
          <Find :size="17" aria-hidden="true" />
        </button>
        <button type="button" title="Ir para linha (Ctrl+G)" aria-label="Ir para linha" aria-keyshortcuts="Control+g Meta+g"
          :aria-expanded="navigation === 'line'" @click="navigation = navigation === 'line' ? null : 'line'">
          <GoTo :size="17" aria-hidden="true" />
        </button>
      </template>
      <button type="button" title="Atualizar" aria-label="Atualizar" :disabled="pending || unavailable" @click="$emit('refresh')">
        <Refresh :size="17" aria-hidden="true" /><span>Atualizar</span>
      </button>
      <button type="button" title="Baixar" aria-label="Baixar" :disabled="unavailable" @click="$emit('download')">
        <Download :size="17" aria-hidden="true" /><span>Baixar</span>
      </button>
    </div>
  </div>
</template>

<style scoped src="./documentTools.css"></style>
