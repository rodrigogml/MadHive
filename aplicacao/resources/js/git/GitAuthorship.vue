<script setup lang="ts">
import type { GitLines } from './gitInvestigation'
import { pair, revision, type GitPanelContext } from './gitPanel'

const props = defineProps<{ data: GitLines; path: string; hash: string; repo: GitPanelContext }>()
const emit = defineEmits<{ jump: [hash: string]; selection: [line: number] }>()
const dates = new Intl.DateTimeFormat('pt-BR', { dateStyle: 'short' })

function compare(path: string, hash: string) {
  props.repo.compare({ path: props.path, oldPath: path, status: path === props.path ? 'M' : 'R' },
    pair(revision(hash), revision(props.hash)))
}
</script>

<template>
  <section aria-label="Autoria por linha">
    <p class="git-note">{{ data.total }} {{ data.total === 1 ? 'linha' : 'linhas' }} na revisão {{ hash.slice(0, 8) }}</p>
    <article v-for="item in data.lines" :key="item.line">
      <button type="button" class="text" :aria-label="'Abrir origem da linha ' + item.line" @click="emit('jump', item.hash)">
        <span><b>{{ item.line }}</b> {{ item.author }} · {{ dates.format(new Date(item.date)) }}</span>
        <code>{{ item.text || ' ' }}</code>
        <small>{{ item.hash.slice(0, 8) }} · {{ item.subject }}</small>
        <small>Origem · {{ item.path }} · linha {{ item.origin }}</small>
      </button>
      <div>
        <button type="button" class="git-action" @click="emit('selection', item.line)">Histórico da linha</button>
        <button v-if="item.hash !== hash" type="button" class="git-action" @click="compare(item.path, item.hash)">Comparar origem</button>
      </div>
    </article>
  </section>
</template>

<style scoped>
article { border-top: 1px solid var(--line); padding: var(--space-1); font-size: var(--font-size-xs) }
article > div { display: flex; flex-wrap: wrap }
.text { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-1); text-align: start; width: 100%; padding: var(--space-2) }
.text:hover { background: var(--hover) }
.text b { font-family: var(--mono); color: var(--blue); margin-inline-end: var(--space-1) }
code { white-space: pre-wrap; font: 500 var(--font-size-sm) var(--mono); tab-size: 2 }
</style>
