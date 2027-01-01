<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { ArrowLeft, Boxes, ChevronDown, ChevronRight, GitBranch, RefreshCw, Star, Users } from '@lucide/vue'
import { gitLocal } from './gitApi'
import type { GitPanelContext } from './gitPanel'
import { matchesRoot, pendingBatch, rootName, type PendingBatch, type Profile, type Repository, type RepositorySettings, type Root } from './gitPortfolio'
import GitPortfolioBatch from './GitPortfolioBatch.vue'
import GitModuleLink from './GitModuleLink.vue'

const props = defineProps<{ repo: GitPanelContext; active: boolean }>()
const emit = defineEmits<{ close: [] }>()
const roots = ref<Root[]>([])
const settings = ref<RepositorySettings>()
const query = ref('')
const starred = ref(false)
const showProfiles = ref(false)
const profile = ref<Profile>({ label: '', name: '', email: '' })
const selectedProfile = ref('')
const selected = ref(new Set<string>())
const expanded = ref(new Set<string>())
const batch = ref<Root[]>()
const pending = ref<PendingBatch>()
const resume = ref<PendingBatch>()
const storageKey = computed(() => settings.value ? 'madhive.git.portfolio.' + settings.value.token : '')
const notice = ref('')
const error = ref('')
const adding = ref('')
const limit = ref(24)
const busy = ref(false)
const locked = computed(() => busy.value || props.repo.busy)
const byPath = computed(() => new Map(roots.value.map(row => [row.root, row])))
const favorites = computed(() => new Set(settings.value?.favorites))
const visible = computed(() => roots.value
  .filter(row => (!starred.value || favorites.value.has(row.root)) && matchesRoot(row, query.value.trim()))
  .sort((a, b) => Number(favorites.value.has(b.root)) - Number(favorites.value.has(a.root))))
const unavailable = computed(() => roots.value.filter(row => !row.item && !row.error).length)
const selection = computed(() => roots.value.filter(row => selected.value.has(row.root) && row.item && !row.item.bare))
const canSave = computed(() => settings.value && !locked.value && roots.value.some(row => row.item && !row.item.bare))
let request: AbortController | undefined

function message(reason: unknown) {
  return reason instanceof Error ? reason.message : 'Não foi possível concluir a operação.'
}
function add(path: string) {
  if (!byPath.value.has(path)) roots.value.push({ root: path })
}
async function read(row: Root, signal: AbortSignal) {
  row.loading = true
  row.error = undefined
  try {
    const item = await gitLocal<Repository>(props.repo.project, 'portfolio-item', row.root, '', {}, signal)
    if (signal.aborted) return
    row.item = item
    for (const link of item.modules) add(link.folder)
  } catch (reason) {
    if (!signal.aborted) {
      row.item = undefined
      row.error = message(reason)
    }
  } finally {
    row.loading = false
  }
}
async function populate(signal: AbortSignal) {
  // O limite se aplica também a submódulos encontrados durante a leitura.
  while (!signal.aborted) {
    const row = roots.value.slice(0, limit.value).find(row => !row.item && !row.error && !row.loading)
    if (!row) return
    await read(row, signal)
  }
}
async function reload() {
  request?.abort()
  const controller = request = new AbortController()
  const { signal } = controller
  error.value = notice.value = ''
  settings.value = undefined
  pending.value = undefined
  try {
    const data = await props.repo.query<RepositorySettings>('portfolio-settings', {}, signal)
    if (signal.aborted) return
    settings.value = data
    try {
      pending.value = pendingBatch(JSON.parse(sessionStorage.getItem(storageKey.value) || 'null'))
    } catch { /* Sem retomada persistente nesta aba. */ }
  } catch (reason) {
    if (signal.aborted) return
    error.value = message(reason)
  }
  const { root, roots: paths } = props.repo.status
  roots.value = [...new Set([root, ...favorites.value, ...paths, ...selected.value])].map(root => ({ root }))
  await Promise.all([populate(signal), populate(signal)])
}
async function refresh(paths: string[], text = '') {
  if (!request || request.signal.aborted) return
  if (text) {
    notice.value = text
    error.value = ''
  }
  for (const path of paths) {
    add(path)
    const row = byPath.value.get(path)!
    if (!row.loading) await read(row, request.signal)
  }
}
function more() {
  limit.value += 24
  if (request) void populate(request.signal)
}
function include() {
  const path = adding.value.trim().replaceAll('\\', '/')
  if (!path) return
  adding.value = query.value = ''
  starred.value = false
  void refresh([path])
}
function toggle(set: Set<string>, root: string) {
  if (set.has(root)) set.delete(root)
  else set.add(root)
}
async function save(values: Partial<RepositorySettings>) {
  const parent = roots.value.find(row => row.item && !row.item.bare)
  if (!settings.value || !parent?.item || locked.value) return
  busy.value = true
  error.value = notice.value = ''
  try {
    const previous = storageKey.value
    settings.value = await props.repo.runAt<RepositorySettings>(parent.root, parent.item.version, 'portfolio-save',
      { ...settings.value, ...values })
    if (pending.value) {
      try { sessionStorage.removeItem(previous) } catch { /* Mantém a retomada em memória. */ }
      persist(pending.value)
    }
    return true
  } catch (reason) {
    error.value = message(reason)
  } finally {
    busy.value = false
  }
}
function favorite(root: string) {
  const next = new Set(favorites.value)
  toggle(next, root)
  void save({ favorites: [...next] })
}
function editProfile(label: string) {
  selectedProfile.value = label
  profile.value = { ...(settings.value?.profiles.find(item => item.label === label) ?? { label: '', name: '', email: '' }) }
}
async function saveProfile(remove = false) {
  const profiles = settings.value!.profiles.filter(item => item.label !== selectedProfile.value)
  if (!remove) profiles.push(profile.value)
  if (await save({ profiles })) {
    editProfile('')
    notice.value = remove ? 'Perfil removido.' : 'Perfil salvo. Selecione os repositórios e aplique o perfil pelo lote.'
  }
}
function persist(next?: PendingBatch) {
  pending.value = next?.rows.length ? next : undefined
  if (!storageKey.value) return
  try {
    if (pending.value) sessionStorage.setItem(storageKey.value, JSON.stringify(next))
    else sessionStorage.removeItem(storageKey.value)
  } catch { /* Mantém a retomada em memória. */ }
}
function remember(next: PendingBatch) {
  selected.value = new Set(next.rows.map(row => row.root))
  persist(next)
}
function restore() {
  if (!pending.value) return
  resume.value = pending.value
  batch.value = pending.value.rows.map(({ root }) => byPath.value.get(root) ?? { root })
  selected.value = new Set(batch.value.map(row => row.root))
}
function closeBatch(completed: string[]) {
  resume.value = undefined
  batch.value = undefined
  for (const path of completed) selected.value.delete(path)
  if (!request || request.signal.aborted) void reload()
  else void refresh(completed)
}
watch(() => [props.active, props.repo.project] as const, ([active]) => {
  if (!active) request?.abort()
  else if (!batch.value) void reload()
}, { immediate: true })
onBeforeUnmount(() => request?.abort())
</script>

<template>
  <GitPortfolioBatch v-if="batch" :repo="repo" :active="active" :rows="batch" :profiles="settings?.profiles ?? []"
    :resume="resume" @pending="remember" @close="closeBatch" />
  <section v-else class="portfolio stack" aria-label="Repositórios do projeto">
    <div class="git-line">
      <button class="git-icon" type="button" aria-label="Voltar ao repositório" @click="emit('close')"><ArrowLeft :size="17" /></button>
      <strong>Repositórios</strong>
      <button class="git-icon" type="button" aria-label="Perfis de autoria" :aria-expanded="showProfiles"
        :disabled="!settings" @click="showProfiles = !showProfiles"><Users :size="17" /></button>
      <button class="git-icon" type="button" aria-label="Atualizar repositórios" :disabled="locked" @click="reload"><RefreshCw :size="16" /></button>
    </div>
    <p v-if="error" role="alert">{{ error }}</p>
    <p v-else-if="notice" role="status">{{ notice }}</p>
    <div v-if="pending" class="git-line controls">
      <button type="button" class="git-action" :disabled="locked" @click="restore">Retomar lote ({{ pending.rows.length }})</button>
      <button type="button" class="git-action" @click="persist()">Esquecer lote</button>
    </div>
    <form v-if="showProfiles && settings" class="stack" @submit.prevent="saveProfile()">
      <b>Perfis de autoria</b>
      <small>Privados nesta conta e projeto. Salvar o perfil não altera a configuração do Git.</small>
      <select :value="selectedProfile" aria-label="Escolher perfil" @change="editProfile(($event.target as HTMLSelectElement).value)">
        <option value="">Novo perfil</option>
        <option v-for="item in settings.profiles" :key="item.label" :value="item.label">{{ item.label }}</option>
      </select>
      <input v-model.trim="profile.label" required maxlength="60" aria-label="Nome do perfil" placeholder="Nome do perfil" />
      <input v-model.trim="profile.name" required maxlength="200" aria-label="Nome de autoria" placeholder="Nome de autoria" />
      <input v-model.trim="profile.email" required maxlength="254" aria-label="E-mail de autoria" placeholder="E-mail de autoria" />
      <div class="git-line">
        <button type="submit" class="git-action" :disabled="!canSave">Salvar perfil</button>
        <button v-if="selectedProfile" type="button" class="git-action" :disabled="!canSave" @click="saveProfile(true)">Remover perfil</button>
      </div>
    </form>
    <div class="git-line">
      <input v-model="query" type="search" aria-label="Filtrar repositórios" placeholder="Raiz, branch, revisão, autor ou arquivo" />
      <button type="button" class="git-icon" aria-label="Somente favoritos" :aria-pressed="starred" @click="starred = !starred"><Star :size="16" /></button>
    </div>
    <div class="git-line controls">
      <small>{{ visible.length }} de {{ roots.length }} {{ roots.length === 1 ? 'raiz' : 'raízes' }}</small>
      <button type="button" class="git-action" :disabled="locked || !selection.length || selection.length !== selected.size"
        @click="batch = selection"><Boxes :size="15" /> Lote ({{ selected.size }})</button>
      <button v-if="selected.size" type="button" class="git-action" @click="selected.clear()">Limpar</button>
    </div>
    <small v-if="!roots.length" role="status">Lendo repositórios…</small>
    <small v-else-if="!visible.length">Nenhum repositório corresponde ao filtro.</small>
    <button v-if="unavailable && roots.length > limit" class="git-action" type="button" @click="more">Ler mais raízes ({{ unavailable }})</button>
    <article v-for="row in visible" :key="row.root" :data-current="row.root === repo.status.root">
      <div class="git-line">
        <input type="checkbox" :aria-label="'Selecionar ' + rootName(row.root)" :checked="selected.has(row.root)"
          :disabled="(!row.item || row.item.bare) && !selected.has(row.root)" @change="toggle(selected, row.root)" />
        <button type="button" class="open" :aria-label="'Abrir ' + rootName(row.root)" :disabled="!row.item || locked"
          @click="repo.switchRoot(row.root)"><bdi>{{ rootName(row.root) }}</bdi></button>
        <button type="button" class="git-icon" :aria-label="'Favorito ' + rootName(row.root)" :aria-pressed="favorites.has(row.root)"
          :disabled="!canSave" @click="favorite(row.root)"><Star :fill="favorites.has(row.root) ? 'currentColor' : 'none'" :size="15" /></button>
        <button v-if="row.item" type="button" class="git-icon" :aria-label="'Detalhes de ' + rootName(row.root)"
          :aria-expanded="expanded.has(row.root)" @click="toggle(expanded, row.root)">
          <component :is="expanded.has(row.root) ? ChevronDown : ChevronRight" :size="16" />
        </button>
      </div>
      <small v-if="row.loading">Lendo repositório…</small>
      <template v-else-if="row.item">
        <div class="stats">
          <small><GitBranch :size="13" /> <bdi>{{ row.item.branch || row.item.head?.slice(0, 8) || 'Sem commits' }}</bdi></small>
          <small v-if="row.item.ahead !== null" aria-label="Commits a enviar">↑ {{ row.item.ahead }}</small>
          <small v-if="row.item.behind !== null" aria-label="Commits a integrar">↓ {{ row.item.behind }}</small>
          <small v-if="row.item.bare">Somente leitura</small>
          <small v-else-if="row.item.changed">{{ row.item.changed }}{{ row.item.truncated ? '+' : '' }} {{ row.item.changed === 1 ? 'alteração' : 'alterações' }} · {{ row.item.staged }} {{ row.item.staged === 1 ? 'preparada' : 'preparadas' }}</small>
          <small v-else class="clean">Em dia no disco</small>
          <small v-if="row.item.operation" class="warning">{{ row.item.operation }}</small>
          <small v-if="row.item.conflicts" class="warning">{{ row.item.conflicts }} {{ row.item.conflicts === 1 ? 'conflito' : 'conflitos' }}</small>
          <button v-if="row.item.modules.length" type="button" @click="toggle(expanded, row.root)">
            {{ row.item.modules.length }} {{ row.item.modules.length === 1 ? 'submódulo' : 'submódulos' }}
          </button>
        </div>
        <small v-if="row.item.warning" class="warning">{{ row.item.warning }}</small>
        <div v-if="expanded.has(row.root)" class="stack details">
          <small>{{ row.item.head?.slice(0, 8) }} · {{ row.item.identity.name || 'Sem identidade local' }} {{ row.item.identity.email }}</small>
          <GitModuleLink v-for="link in row.item.modules" :key="link.path" :link="link" :parent="row"
            :child="byPath.get(link.folder)" :repo="repo" @refresh="refresh" />
          <small v-for="file in row.item.files" :key="file"><bdi>{{ file }}</bdi></small>
          <small v-if="row.item.changed > row.item.files.length || row.item.truncated">Exibindo os primeiros caminhos. Abra a raiz para ver as alterações.</small>
        </div>
      </template>
      <template v-else>
        <small v-if="row.error" class="warning">{{ row.error }}</small>
        <button class="git-action" type="button" @click="refresh([row.root])">{{ row.error ? 'Tentar novamente' : 'Ler raiz' }}</button>
      </template>
    </article>
    <form class="git-line" @submit.prevent="include">
      <input v-model="adding" aria-label="Caminho de outra raiz" maxlength="4096" placeholder="pasta/repositório" />
      <button type="submit" class="git-action" :disabled="!adding.trim()">Incluir raiz</button>
    </form>
  </section>
</template>

<style scoped>
.stack { display: grid; gap: var(--space-2); grid-template-columns: minmax(0, 1fr) }
.portfolio { padding: var(--space-2) }
strong, .open, .git-line input:not([type=checkbox]) { flex: 1; min-width: 0 }
.open { min-height: var(--git-control); text-align: start; font-weight: 600 }
.open:hover, .stats button, [data-current=true] .open { color: var(--accent) }
article, form.stack { padding: var(--space-2); border-radius: var(--radius-md); background: var(--surface); border: 1px solid var(--line) }
article[data-current=true] { border-inline-start: 3px solid var(--accent) }
input[type=checkbox] { accent-color: var(--accent); width: 1rem; height: 1rem }
.controls, .stats { flex-wrap: wrap }
.controls small { margin-inline-end: auto }
.controls .git-action { margin: 0 }
.stats { display: flex; gap: var(--space-1) var(--space-2); align-items: center; font-size: var(--font-size-xs) }
.stats small, .stats button { font-size: inherit }
.stats svg { vertical-align: middle }
.details { margin-block-start: var(--space-2) }
p { margin: 0; font-size: var(--font-size-xs) }
.clean { color: var(--green) }
.warning, [role=alert] { color: var(--red) }
</style>
