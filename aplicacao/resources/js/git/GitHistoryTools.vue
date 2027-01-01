<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { ArrowLeft, ChartNoAxesColumn, Crosshair, ListFilter, SlidersHorizontal, Star, TextSearch, X } from '@lucide/vue'
import { actions, columns, type GitHistorySettings, type GitSearch } from './gitInvestigation'
import type { GitPanelContext } from './gitPanel'

const props = defineProps<{ repo: GitPanelContext; search: GitSearch; settings: GitHistorySettings; back: boolean }>()
const emit = defineEmits<{ choose: [value: GitSearch]; restore: []; jump: [hash: string]; head: [] }>()
type Tool = 'filter' | 'lines' | 'saved' | 'options'
const tool = ref<Tool>()
const form = ref<GitSearch>({ ...props.search })
const name = ref('')
const reference = computed({
  get() {
    const item = props.repo.status.refs.find(item => item.hash === form.value.ref?.id && item.name === form.value.ref?.label)
    return item ? item.type + ':' + item.name : form.value.ref ? 'fixed' : ''
  },
  set(value: string) {
    const item = props.repo.status.refs.find(item => item.type + ':' + item.name === value)
    form.value.ref = item ? { id: item.hash, label: item.name } : undefined
  },
})
function toggle(value: Tool) {
  tool.value = tool.value === value ? undefined : value
  form.value = { ...props.search }
  if (value === 'lines') {
    form.value.mode = 'local'
    form.value.path ||= ''
  }
}

function searchActivity() {
  if (tool.value !== 'filter') form.value = { ...props.search }
  submitQuery(tool.value !== 'filter' && props.search.view === 'activity' ? 'history' : 'activity')
}
function submitQuery(view: GitSearch['view']) {
  const { mode, ref: revision, path, line, endLine, hash, q, author, follow, changed, pattern, since, until } = form.value
  if (view === 'blame' || view === 'selection') {
    emit('choose', { mode: 'local', ref: revision, path, line: line || undefined, endLine: endLine || line || undefined, view })
  } else {
    emit('choose', { mode, view, ref: mode === 'local' && !hash ? revision : undefined, hash: hash || undefined,
      q: q || undefined, author: author || undefined, path: path || undefined, changed: changed || undefined,
      pattern: pattern || undefined, follow: !!path && !!follow, since: since || undefined, until: until || undefined })
  }
}
function save() {
  if (!name.value) return
  props.settings.searches = [{ name: name.value, search: { ...props.search } },
    ...props.settings.searches.filter(item => item.name !== name.value)]
  name.value = ''
}
function goBack() {
  if (!tool.value) return false
  tool.value = undefined
  return true
}
watch(() => props.search, () => { tool.value = undefined })
defineExpose({ goBack })
</script>

<template>
  <div class="git-line tools" role="group" aria-label="Investigação">
    <button v-if="back" type="button" class="git-icon" aria-label="Voltar à investigação anterior" @click="emit('restore')">
      <ArrowLeft :size="16" aria-hidden="true" />
    </button>
    <button type="button" class="git-icon" aria-label="Ir para HEAD" :disabled="!repo.status.head"
      @click="emit('head')"><Crosshair :size="16" aria-hidden="true" /></button>
    <button type="button" class="git-icon" aria-label="Filtrar histórico" :aria-expanded="tool === 'filter'" @click="toggle('filter')">
      <ListFilter :size="16" aria-hidden="true" />
    </button>
    <button type="button" class="git-icon" aria-label="Autoria e histórico de linhas" :aria-expanded="tool === 'lines'"
      @click="toggle('lines')"><TextSearch :size="16" aria-hidden="true" /></button>
    <button type="button" class="git-icon" aria-label="Atividade por autor e período" :aria-pressed="search.view === 'activity'"
      @click="searchActivity">
      <ChartNoAxesColumn :size="16" aria-hidden="true" />
    </button>
    <button type="button" class="git-icon" aria-label="Favoritos e buscas salvas" :aria-expanded="tool === 'saved'"
      @click="toggle('saved')"><Star :size="16" aria-hidden="true" /></button>
    <button type="button" class="git-icon" aria-label="Exibição do histórico" :aria-expanded="tool === 'options'"
      @click="toggle('options')"><SlidersHorizontal :size="16" aria-hidden="true" /></button>
  </div>
  <form v-if="tool === 'filter'" @submit.prevent="submitQuery('history')">
    <template v-if="form.mode === 'local'">
      <select v-model="reference" :disabled="!!form.hash" aria-label="Referência do histórico">
        <option value="">HEAD</option>
        <option v-if="reference === 'fixed'" value="fixed">{{ form.ref?.label }}</option>
        <option v-for="item in repo.status.refs" :key="item.type + item.name" :value="item.type + ':' + item.name">
          {{ item.type === 'tag' ? 'Tag' : item.type === 'remote' ? 'Remota' : 'Branch' }} · {{ item.name }}
        </option>
      </select>
      <input v-model.trim="form.hash" type="search" pattern="[a-fA-F0-9]{4,64}" maxlength="64" aria-label="Hash do commit" placeholder="Hash ou prefixo" />
    </template>
    <input v-model.trim="form.q" type="search" maxlength="256" aria-label="Mensagem do commit" placeholder="Mensagem do commit" />
    <input v-model.trim="form.author" type="search" maxlength="256" aria-label="Autor" placeholder="Autor" />
    <input v-model="form.changed" type="search" maxlength="256" aria-label="Texto alterado" placeholder="Texto alterado" />
    <input v-model="form.path" type="search" :disabled="!!form.pattern" maxlength="4096" aria-label="Caminho do arquivo ou pasta" placeholder="Arquivo ou pasta" />
    <label v-if="form.path" class="check"><input v-model="form.follow" type="checkbox" />Seguir renomeações de arquivo</label>
    <input v-model.trim="form.pattern" type="search" :disabled="!!form.path" maxlength="128" aria-label="Padrão de nomes" placeholder="Padrão · *.php" />
    <div class="dates">
      <label>De <input v-model="form.since" type="date" aria-label="Data inicial" /></label>
      <label>Até <input v-model="form.until" type="date" aria-label="Data final" :min="form.since" /></label>
    </div>
    <div class="git-line">
      <button type="submit" class="git-action">Buscar</button>
      <button type="button" class="git-action" @click="submitQuery('activity')">Atividade</button>
      <button type="button" class="git-action" @click="emit('choose', { mode: search.mode, view: 'history' })">Limpar</button>
    </div>
  </form>
  <form v-if="tool === 'lines'" @submit.prevent="submitQuery('blame')">
    <strong>Autoria e seleção · {{ form.ref?.label || 'HEAD' }}</strong>
    <input v-model="form.path" type="search" required aria-label="Arquivo versionado" maxlength="4096" placeholder="Caminho do arquivo" />
    <div class="dates">
      <label>Início <input v-model.number="form.line" type="number" min="1" step="1" aria-label="Linha inicial" /></label>
      <label>Fim <input v-model.number="form.endLine" type="number" :min="form.line || 1" step="1" aria-label="Linha final" /></label>
    </div>
    <small>Deixe as linhas em branco para consultar a autoria do arquivo inteiro.</small>
    <button type="submit" class="git-action">Ver autoria</button>
    <button type="button" class="git-action" :disabled="!form.path || !form.line" @click="submitQuery('selection')">Histórico da seleção</button>
  </form>
  <form v-if="tool === 'saved'" @submit.prevent="save">
    <strong>Buscas salvas neste navegador</strong>
    <div class="git-line">
      <input v-model.trim="name" type="text" required maxlength="80" aria-label="Nome da busca" placeholder="Nome da busca" />
      <button type="submit" class="git-action" :disabled="!name">Salvar busca atual</button>
    </div>
    <div v-for="(item, index) in settings.searches" :key="item.name" class="git-line">
      <button class="saved" type="button" @click="emit('choose', item.search)">{{ item.name }}</button>
      <button type="button" class="git-icon" :aria-label="'Excluir busca · ' + item.name" @click="settings.searches.splice(index, 1)">
        <X :size="16" aria-hidden="true" />
      </button>
    </div>
    <strong>Commits favoritos</strong>
    <small v-if="!settings.favorites.length">Abra um commit e marque a estrela para encontrá-lo aqui.</small>
    <div v-for="(item, index) in settings.favorites" :key="item.hash" class="git-line">
      <button type="button" class="saved" @click="goBack(); emit('jump', item.hash)">{{ item.hash.slice(0, 8) }} · {{ item.subject }}</button>
      <button type="button" class="git-icon" :aria-label="'Remover favorito · ' + item.hash.slice(0, 8)" @click="settings.favorites.splice(index, 1)">
        <X :size="16" aria-hidden="true" />
      </button>
    </div>
  </form>
  <div v-if="tool === 'options'" class="options">
    <strong>Colunas do histórico</strong>
    <label v-for="(label, key) in columns" :key="key" class="check"><input v-model="settings.layout[key]" type="checkbox" />{{ label }}</label>
    <label v-if="!repo.status.bare" class="check"><input v-model="settings.layout.stashes" type="checkbox" />Stashes no histórico local sem filtros</label>
    <strong>Ações do commit</strong>
    <label v-for="(label, key) in actions" :key="key" class="check"><input v-model="settings.layout[key]" type="checkbox" />{{ label }}</label>
  </div>
</template>

<style scoped>
.tools { margin-inline: var(--space-1); justify-content: space-around; border-bottom: 1px solid var(--line); padding-bottom: var(--space-1) }
.git-line, .options, .dates { flex-wrap: wrap; display: flex; gap: var(--space-1) }
form { display: grid; grid-template-columns: minmax(0,1fr); gap: var(--space-1) }
form, .options { background: var(--surface); padding: var(--space-2); border-bottom: 1px solid var(--line); font-size: var(--font-size-sm) }
form input, form select { width: 100% }
.dates label, form .git-line input { flex: 1 1 8rem; min-width: 0 }
.dates label { font-size: var(--font-size-xs); color: var(--sub) }
.options strong { width: 100% }
.check { display: flex; align-items: center; gap: var(--space-1); cursor: pointer; min-height: var(--git-control); padding-inline-end: var(--space-2) }
input[type=checkbox] { flex: none; width: 1rem; height: 1rem; margin: 0; accent-color: var(--primary) }
.saved { flex: 1; min-width: 0; text-align: left; min-height: var(--git-control) }
.saved:hover { color: var(--accent) }
</style>
