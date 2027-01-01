<script setup lang="ts">
import { computed, ref } from 'vue'
import type { GitActivity } from './gitInvestigation'

const props = defineProps<{ data: GitActivity }>()
const emit = defineEmits<{ author: [value: string]; day: [value: string]; file: [value: string] }>()
const days = computed(() => Object.entries(props.data.days))
const peak = computed(() => Math.max(...Object.values(props.data.days), 1))
const limit = ref(30)
const commits = (count: number) => count + (count === 1 ? ' commit' : ' commits')
</script>

<template>
  <section aria-label="Atividade do repositório">
    <p><strong>{{ commits(data.count) }}</strong> · {{ data.pathCount }} {{ data.pathCount === 1 ? 'arquivo' : 'arquivos' }}</p>
    <p class="numbers"><b>+{{ data.added }}</b> <em>−{{ data.removed }}</em>
      <template v-if="data.binary"> · {{ data.binary }} {{ data.binary === 1 ? 'alteração binária' : 'alterações binárias' }}</template>
    </p>
    <small>Sem merges. As datas usam o horário UTC.</small>
    <p v-if="data.truncated" class="git-warning">Amostra dos 500 commits mais recentes. Refine o período para ver o restante.</p>
    <template v-if="data.count">
      <strong>Commits por dia</strong>
      <div class="calendar">
        <button v-for="[day, count] in days" :key="day" type="button"
          :aria-label="'Histórico de ' + day + ' · ' + commits(count)" @click="emit('day', day)">
          <span>{{ day.split('-').reverse().join('/') }}</span>
          <i :style="{ '--share': count / peak }" aria-hidden="true"></i>
          <b>{{ count }}</b>
        </button>
      </div>
      <strong>Autores</strong>
      <button v-for="entry in data.authors.slice(0, limit)" :key="entry.name" type="button" class="summary"
        @click="emit('author', entry.name)">
        <span>{{ entry.name || 'Sem nome' }} · {{ commits(entry.commits) }}</span>
        <span class="numbers"><b>+{{ entry.added }}</b> <em>−{{ entry.removed }}</em></span>
      </button>
      <button v-if="data.authors.length > limit" type="button" class="git-action" @click="limit += 30">Mais autores</button>
      <strong>Mapa de mudanças</strong>
      <small>Arquivos por frequência de alteração{{ data.pathCount > data.paths.length ? ' · 50 mais alterados' : '' }}</small>
      <button v-for="entry in data.paths" :key="entry.path" type="button" class="summary"
        :style="{ '--share': entry.touches / data.paths[0].touches }" @click="emit('file', entry.path)">
        <span>{{ entry.path }}</span>
        <small>{{ commits(entry.touches) }} · <b>+{{ entry.added }}</b> <em>−{{ entry.removed }}</em>
          <template v-if="entry.binary"> · {{ entry.binary }} {{ entry.binary === 1 ? 'binária' : 'binárias' }}</template>
        </small>
        <i aria-hidden="true"></i>
      </button>
    </template>
  </section>
</template>

<style scoped>
section { display: grid; grid-template-columns: minmax(0,1fr); padding: var(--space-3); font-size: var(--font-size-sm); gap: var(--space-1) }
section > strong { margin-top: var(--space-2) }
.numbers { font: 500 var(--font-size-xs) var(--mono) }
.summary { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-1); text-align: start; padding: var(--space-2) }
.summary small { display: block }
.summary b, .numbers b { color: var(--green); font-weight: 550 }
em { color: var(--red); font-style: normal }
button:hover { background: var(--hover) }
.calendar { overflow: auto; max-height: 11rem; font-size: var(--font-size-xs); font-variant-numeric: tabular-nums }
.calendar button { display: grid; align-items: center; width: 100%; grid-template-columns: auto minmax(0, 1fr) auto; gap: var(--space-2); padding: var(--space-1); min-height: var(--git-control) }
i { display: block; width: 100%; height: var(--space-1); border-radius: var(--radius-sm); background: linear-gradient(to right, var(--blue) calc(100% * var(--share)), var(--line) 0) }
.summary i { background: linear-gradient(to right, var(--accent) calc(100% * var(--share)), var(--line) 0) }
</style>
