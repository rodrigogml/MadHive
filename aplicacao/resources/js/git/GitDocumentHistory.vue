<script setup lang="ts">
import { ref, useId } from 'vue'
import { iconFor } from '../iconography/symbols'
import { useGitWorkspace } from './gitWorkspace'
import type { OpenDocument } from '../documents/useDocumentWindows'

const props = defineProps<{
  document: OpenDocument
  lines?: () => { line: number; endLine: number } | undefined
}>()
const Branch = iconFor('project-git')
const git = useGitWorkspace()
const id = useId()
const trigger = ref<HTMLButtonElement>()
const menu = ref<HTMLDivElement>()
const range = ref<ReturnType<NonNullable<typeof props.lines>>>()

function position() {
  const popup = menu.value
  const rect = trigger.value?.getBoundingClientRect()
  if (!popup?.matches(':popover-open') || !rect) return
  popup.style.left = Math.max(8, Math.min(rect.right - popup.offsetWidth, innerWidth - popup.offsetWidth - 8)) + 'px'
  popup.style.top = Math.max(8, Math.min(rect.bottom + 4, innerHeight - popup.offsetHeight - 8)) + 'px'
  popup.querySelector('button')?.focus({ preventScroll: true })
}

function inspect(mode: 'history' | 'line' | 'blame' | 'file') {
  const { path, name } = props.document
  menu.value?.hidePopover()
  git.investigate({
    path: path ? path + '/' + name : name,
    blame: mode === 'blame' || mode === 'file',
    ...((mode === 'blame' || mode === 'line') && range.value),
  })
}
</script>

<template>
  <button ref="trigger" type="button" aria-label="Histórico e autoria no Git" :popovertarget="id"
    @click="range = lines?.()"><Branch :size="18" aria-hidden="true" /></button>
  <div :id="id" ref="menu" popover="auto" role="group" aria-label="Consultar histórico do Git" @toggle="position">
    <button type="button" @click="inspect('history')">Histórico do arquivo</button>
    <button type="button" @click="inspect('file')">Autoria do arquivo</button>
    <template v-if="range">
      <small>HEAD · {{ range.line === range.endLine ? 'linha ' + range.line : 'linhas ' + range.line + ' a ' + range.endLine }}</small>
      <button type="button" @click="inspect('blame')">Autoria neste trecho</button>
      <button type="button" @click="inspect('line')">Histórico da seleção</button>
    </template>
  </div>
</template>

<style scoped>
button { display: flex; align-items: center; justify-content: center; min-height: var(--control-md); min-width: var(--control-md); padding-inline: var(--space-1) }
button:hover { background: var(--hover) }
[popover] { margin: 0; max-width: calc(100vw - 16px); max-height: calc(100dvh - 16px); padding: var(--space-1); color: var(--text); background: var(--raised); border: 1px solid var(--line); box-shadow: var(--shadow-float); border-radius: var(--radius-md) }
[popover] button, small { width: 100%; justify-content: start; padding-inline: var(--space-3) }
small { display: block; border-top: 1px solid var(--line); padding-block: var(--space-1); color: var(--sub) }
@media (pointer: coarse) { button { min-height: 40px; min-width: 40px } }
</style>
