<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { ArrowLeft, CheckCircle2, CircleAlert, SkipForward } from '@lucide/vue'
import { gitLocal } from './gitApi'
import type { GitPanelContext } from './gitPanel'
import { planRoots, rootName, type BatchAction, type PendingBatch, type Profile, type Publication, type Repository, type Root } from './gitPortfolio'

type Result = {
  root: string; remote: string; item?: Repository; review?: Publication
  state: 'pending' | 'checked' | 'sending' | 'complete' | 'failed' | 'blocked'; message?: string
}

const props = defineProps<{ repo: GitPanelContext; active: boolean; rows: Root[]; profiles: Profile[]; resume?: PendingBatch }>()
const emit = defineEmits<{ close: [completed: string[]]; pending: [next: PendingBatch] }>()
const heading = ref<HTMLElement>()
const commands = {
  fetch: 'Buscar dos remotos', publish: 'Publicar branches ativas', identity: 'Aplicar perfil de autoria',
}
const mode = ref<BatchAction>(props.resume?.mode ?? 'fetch')
const profileName = ref(props.resume ? '' : props.profiles[0]?.label ?? '')
const profile = computed(() => props.profiles.find(item => item.label === profileName.value))
const running = ref(false)
const seen = ref(false)
const started = ref(false)
const message = ref('')
const rows = ref<Result[]>(props.rows.map(({ root, item }) => ({
  root, item, state: 'pending',
  remote: props.resume?.rows.find(row => row.root === root)?.remote
    ?? item?.remotes.find(x => x.name === 'origin' && !x.warning)?.name ?? item?.remotes.find(x => !x.warning)?.name ?? '',
})))
const locked = computed(() => running.value || props.repo.busy)
const completed = computed(() => rows.value.filter(item => item.state === 'complete'))
const pending = computed(() => rows.value.filter(item => item.state !== 'complete'))
const ready = computed(() => pending.value.length > 0 && pending.value.every(item => item.state === 'checked'))
let request: AbortController | undefined
let mounted = true

function remember() {
  emit('pending', { mode: mode.value, rows: pending.value.map(({ root, remote }) => ({ root, remote })) })
}

function change() {
  seen.value = false
  message.value = ''
  for (const row of started.value ? pending.value : rows.value) {
    row.state = 'pending'
    row.message = ''
    row.review = undefined
  }
}
function failed(row: Result, failure: unknown) {
  row.state = 'failed'
  row.message = failure instanceof Error ? failure.message : 'Não foi possível concluir a operação.'
}
function restoreFocus() {
  void nextTick(() => {
    heading.value?.focus({ preventScroll: true })
    heading.value?.scrollIntoView({ block: 'nearest' })
  })
}

async function review() {
  if (locked.value) return
  change()
  const controller = request = new AbortController()
  running.value = true
  for (const row of pending.value) {
    if (controller.signal.aborted) break
    try {
      row.message = 'Conferindo a raiz…'
      const read = <T,>(op: string, data: Record<string, unknown> = {}) =>
        gitLocal<T>(props.repo.project, op, row.root, '', data, controller.signal)
      const item = await read<Repository>('portfolio-item')
      row.item = item
      if (item.bare) throw Error('Esta raiz permite somente leitura.')
      if (mode.value !== 'identity') {
        if (!item.remotes.some(x => x.name === row.remote && x.url && !x.warning)) {
          throw Error('Escolha um remoto disponível nesta raiz.')
        }
      }
      if (mode.value === 'publish') {
        if (item.warning) throw Error(item.warning)
        if (!item.head || !item.branch || item.operation) throw Error('Escolha uma branch ativa, com commit e sem operação pendente.')
        row.message = 'Conferindo o destino…'
        row.review = await read<Publication>('remote-portfolio-preview', { name: row.remote, head: item.head, branch: item.branch })
        if (row.review.skipped) {
          row.message = 'O destino já contém esta revisão.'
          row.state = 'complete'
          continue
        }
      }
      row.message = 'Prévia conferida'
      row.state = 'checked'
    } catch (error) {
      if (!controller.signal.aborted) failed(row, error)
    }
  }
  if (mounted && !controller.signal.aborted && mode.value === 'publish') {
    try {
      const order = planRoots(rows.value)
      rows.value.sort((a, b) => order.indexOf(a.root) - order.indexOf(b.root))
    } catch (error) {
      change()
      message.value = (error as Error).message
    }
  }
  request = undefined
  running.value = false
  if (controller.signal.aborted || !mounted) return
  seen.value = true
  if (started.value || props.resume && !pending.value.length) remember()
  restoreFocus()
}

async function apply() {
  if (locked.value || !ready.value || !seen.value) return
  running.value = started.value = true
  seen.value = false
  remember()
  for (const row of pending.value) {
    if (!mounted || !props.active) break
    const item = row.item!
    if (mode.value === 'publish' && row.review!.dependencies.some(dependency =>
      rows.value.some(child => child.root === dependency.folder && child.state !== 'complete'))) {
      row.state = 'blocked'
      row.message = 'Aguardando a publicação do filho.'
      continue
    }
    row.state = 'sending'
    row.message = 'Executando…'
    try {
      const action = mode.value === 'publish' ? 'remote-portfolio-publish' : mode.value === 'fetch' ? 'remote-fetch' : 'identity'
      const data = mode.value === 'publish'
        ? { name: row.remote, head: item.head, branch: item.branch, review: row.review!.review, expected: row.review!.expected, confirmed: true }
        : mode.value === 'fetch' ? { name: row.remote } : { name: profile.value!.name, email: profile.value!.email }
      const result = await props.repo.runAt(row.root, item.version, action, data)
      row.state = 'complete'
      row.message = result.message || 'Concluído'
      remember()
    } catch (error) {
      failed(row, error)
    }
  }
  running.value = false
  if (props.active && mounted) restoreFocus()
}
watch(() => props.active, active => { if (!active) request?.abort() })
onBeforeUnmount(() => { mounted = false; request?.abort() })
</script>

<template>
  <div class="batch stack">
    <div ref="heading" tabindex="-1" class="git-line">
      <button type="button" class="git-icon" aria-label="Voltar aos repositórios" :disabled="locked"
        @click="emit('close', completed.map(item => item.root))"><ArrowLeft :size="17" /></button>
      <strong>Lote · {{ completed.length }}/{{ rows.length }} concluídos</strong>
    </div>
    <label>Operação
      <select v-model="mode" aria-label="Operação em lote" :disabled="locked || started" @change="change">
        <option v-for="(text, key) in commands" :key="key" :value="key">{{ text }}</option>
      </select>
    </label>
    <template v-if="mode === 'identity'">
      <label v-if="profiles.length">Perfil de autoria
        <select v-model="profileName" :disabled="locked || started" @change="change">
          <option disabled value="">Selecione um perfil</option>
          <option v-for="item in profiles" :key="item.label" :value="item.label">{{ item.label }}</option>
        </select>
      </label>
      <p v-if="profile"><bdi>{{ profile.name }} · {{ profile.email }}</bdi> substituirá a identidade local de cada repositório, inclusive nas pastas de trabalho vinculadas.</p>
      <p v-else-if="!profiles.length">Volte à lista e crie um perfil de autoria.</p>
    </template>
    <p v-else-if="mode === 'fetch'">Atualiza as referências das branches remotas sem integrar alterações.</p>
    <p v-else>Envia a branch atual com o mesmo nome, sem reescrever o destino. A prévia consulta os remotos. Os filhos selecionados são enviados antes dos pais.</p>
    <p v-if="message" role="alert">{{ message }}</p>
    <article v-for="row in rows" :key="row.root" :data-state="row.state" class="stack">
      <strong><bdi>{{ rootName(row.root) }}</bdi></strong>
      <small v-if="mode === 'identity'">{{ row.item?.identity.name || 'Sem identidade local' }} {{ row.item?.identity.email }}</small>
      <template v-else-if="row.item">
        <label class="git-line">Remoto
          <select v-model="row.remote" :aria-label="'Remoto de ' + rootName(row.root)" :disabled="locked || row.state === 'complete'" @change="change">
            <option value="" disabled>Selecionar</option>
            <option v-for="remote in row.item.remotes" :key="remote.name" :value="remote.name" :disabled="!!remote.warning">{{ remote.name }}</option>
          </select>
        </label>
        <template v-for="remote in row.item.remotes.filter(x => x.name === row.remote)" :key="remote.name">
          <small>{{ mode === 'publish' ? remote.pushUrl || remote.url : remote.url }}</small>
        </template>
        <small v-if="mode === 'publish'">{{ row.item.branch }} · {{ row.item.head?.slice(0, 8) }}</small>
        <template v-if="row.review && !row.review.skipped">
          <small>{{ row.review.expected.slice(0, 8) || 'Nova branch' }} → {{ row.review.oid.slice(0, 8) }}</small>
          <details>
            <summary>
              {{ row.review.count }} {{ row.review.count === 1 ? 'commit' : 'commits' }} ·
              {{ row.review.files.length }} {{ row.review.files.length === 1 ? 'caminho' : 'caminhos' }}{{ row.review.truncated ? ' ou mais' : '' }}
            </summary>
            <div v-for="commit in row.review.commits" :key="commit.hash">{{ commit.hash.slice(0, 8) }} · {{ commit.subject }}</div>
            <small v-if="row.review.count > row.review.commits.length">Exibindo só os 100 commits mais recentes.</small>
            <div v-for="file in row.review.files" :key="file.path">{{ file.status }} · {{ file.path }}</div>
          </details>
          <small v-for="dep in row.review.dependencies" :key="dep.folder">
            Exige {{ dep.folder }} · {{ dep.recorded?.slice(0, 8) }} em {{ dep.url || 'endereço indisponível' }}.
          </small>
        </template>
      </template>
      <p v-if="row.message" role="status">
        <CheckCircle2 v-if="row.state === 'complete'" :size="15" />
        <CircleAlert v-if="row.state === 'failed'" :size="15" />
        <SkipForward v-if="row.state === 'blocked'" :size="15" />
        {{ row.message }}
      </p>
    </article>
    <p v-if="pending.length && started">Ao retomar, só os pendentes serão revistos. As operações já concluídas são mantidas.</p>
    <button v-if="seen && ready" type="button" class="git-action" :disabled="locked" @click="apply">Confirmar lote</button>
    <button v-else-if="pending.length" type="button" class="git-action" :disabled="locked || (mode === 'identity' && !profile)"
      @click="review">{{ started ? 'Retomar pendentes' : 'Revisar lote' }}</button>
    <button v-else type="button" class="git-action" :disabled="locked" @click="emit('close', completed.map(item => item.root))">
      Concluir e voltar
    </button>
  </div>
</template>

<style scoped>
.stack { display: grid; gap: var(--space-2); grid-template-columns: minmax(0, 1fr) }
.batch { padding: var(--space-2) }
p, details { margin: 0; font-size: var(--font-size-xs); color: var(--sub) }
summary { cursor: pointer; color: var(--accent); padding-block: var(--space-1) }
article { border-radius: var(--radius-md); background: var(--surface); padding: var(--space-2) }
label:not(.git-line) { display: grid; gap: var(--space-1) }
label select { flex: 1; width: 100% }
[data-state=complete] p { color: var(--green) }
[data-state=failed] p, [role=alert] { color: var(--red) }
[data-state=blocked] p { color: var(--accent) }
svg { vertical-align: middle }
</style>
