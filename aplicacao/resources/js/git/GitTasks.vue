<script setup lang="ts">
import { ref } from 'vue'
import { ArrowLeft } from '@lucide/vue'
import type { GitPanelContext } from './gitPanel'
import GitBranchStack from './GitBranchStack.vue'
import GitTaskGroups from './GitTaskGroups.vue'

defineProps<{ repo: GitPanelContext; active: boolean }>()
defineEmits<{ close: [] }>()
const page = ref<'tasks' | 'stack'>('tasks')
</script>

<template>
  <div class="git-tasks">
    <header class="git-line">
      <button type="button" class="git-icon" aria-label="Voltar de tarefas e pilhas" @click="$emit('close')">
        <ArrowLeft :size="16" aria-hidden="true" />
      </button>
      <strong>Tarefas e pilhas</strong>
    </header>
    <nav class="git-line" aria-label="Trabalho paralelo">
      <button type="button" :aria-pressed="page === 'tasks'" @click="page = 'tasks'">Tarefas</button>
      <button type="button" :aria-pressed="page === 'stack'" @click="page = 'stack'">Pilhas</button>
    </nav>
    <GitTaskGroups v-show="page === 'tasks'" :repo="repo" :active="active && page === 'tasks'" />
    <GitBranchStack v-show="page === 'stack'" :repo="repo" :active="active && page === 'stack'" />
  </div>
</template>

<style>
.git-tasks { padding: var(--space-2); font-size: var(--font-size-sm); color: var(--text) }
.git-tasks > header { margin-bottom: var(--space-2) }
.git-tasks > nav { background: var(--surface); border-radius: var(--radius-md); padding: var(--space-half); margin-bottom: var(--space-2) }
.git-tasks > nav button { flex: 1; font-weight: 600 }
.git-tasks button { min-height: var(--git-control); min-width: 0; padding-inline: var(--space-1) }
.git-tasks button:enabled:hover { background: var(--hover) }
.git-tasks button[aria-pressed=true], .git-tasks .primary { color: var(--accent); background: var(--wash) }
.git-tasks .primary { font-weight: 600 }
.git-tasks .danger, .git-tasks [role=alert] { color: var(--red) }
.git-tasks .block { display: grid; gap: var(--space-2); grid-template-columns: minmax(0, 1fr); min-width: 0 }
.git-tasks .box { border-radius: var(--radius-md); padding: var(--space-2); border: 1px solid var(--line) }
.git-tasks .buttons { display: flex; align-items: center; gap: var(--space-1); flex-wrap: wrap }
.git-tasks .buttons button { flex: 1 0 auto; max-width: 100% }
.git-tasks .buttons button.git-icon { flex: none }
.git-tasks svg { flex: none }
.git-tasks label > :is(select, input[type=text]) { display: block; width: 100%; margin-top: var(--space-1) }
.git-tasks small { display: block }
.git-tasks .git-warning { margin: 0 }
.git-tasks summary { min-height: var(--git-control); cursor: pointer; padding-block: var(--space-1) }
.git-tasks button:disabled { opacity: .5 }
@container (max-width: 15rem) {
  .git-tasks { padding-inline: var(--space-1); font-size: var(--font-size-xs) }
}
</style>
