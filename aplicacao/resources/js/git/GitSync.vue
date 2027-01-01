<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { ArrowDownToLine, ArrowUpFromLine, ChevronDown, GitMerge, Plus, RefreshCw, Settings2, X } from '@lucide/vue'
import type { GitPanelContext } from './gitPanel'
import GitIntegrate from './GitIntegrate.vue'
import GitPublish from './GitPublish.vue'

type Destination = { name: string; url: string | null; pushUrl: string | null; lastFetch: string | null; warning: string | null }
type RemoteRef = { name: string; hash: string }
type Mode = 'home' | 'edit' | 'add' | 'remove' | 'probe' | 'prune' | 'track' | 'integrate' | 'push'
const props = defineProps<{ repo: GitPanelContext; active: boolean }>()
const emit = defineEmits<{ clone: []; fetched: [message: string] }>()
const panel = ref<HTMLElement>()
const mode = ref<Mode>('home')
const remotes = ref<Destination[]>([])
const name = ref('')
const selected = computed(() => remotes.value.find(item => item.name === name.value))
const sameTarget = computed(() => !selected.value?.pushUrl || selected.value.url === selected.value.pushUrl)
const pending = ref('')
const error = ref('')
const notice = ref('')
const log = ref<{ text: string; failed: boolean }[]>([])
const busy = computed(() => props.repo.busy || !!pending.value)
const tags = ref(false)
const interval = ref(0)
const edit = ref({ name: '', url: '', pushUrl: '' })
const confirmed = ref('')
const inspection = ref<{ branches: RemoteRef[]; tags: RemoteRef[] }>()
const obsolete = ref<{ review: string; obsolete: string[] }>()
const branch = ref('')
const target = ref('')
const create = ref(false)
const commit = ref('')
const syncTarget = ref('')
const prefix = computed(() => name.value + '/')
const targets = computed(() => props.repo.status.refs.filter(r => r.type === 'remote' && r.name.startsWith(prefix.value))
  .map(r => r.name.slice(prefix.value.length)))
const localBranches = computed(() => props.repo.status.refs.filter(r => r.type === 'local'))
const defaultTarget = computed(() => props.repo.status.upstream?.startsWith(prefix.value)
  ? props.repo.status.upstream.slice(prefix.value.length) : props.repo.status.branch ?? '')
const fetched = computed(() => selected.value?.lastFetch
  ? name.value + ' · Busca em ' + new Date(selected.value.lastFetch).toLocaleString('pt-BR') : '')
watch(fetched, value => emit('fetched', value))

function show(next: Mode) {
  mode.value = next
  confirmed.value = error.value = notice.value = ''
  log.value = []
  syncTarget.value = ''
  if (next === 'add' || next === 'edit') {
    const item = next === 'edit' ? selected.value : undefined
    edit.value = { name: item?.name ?? (remotes.value.length ? '' : 'origin'), url: item?.url ?? '', pushUrl: item?.pushUrl ?? '' }
  }
  if (next === 'track') {
    create.value = false
    branch.value = props.repo.status.branch ?? ''
    target.value = targets.value.includes(defaultTarget.value) ? defaultTarget.value : targets.value[0] ?? ''
  }
  void nextTick(() => panel.value?.scrollTo(0, 0))
}
function home(message = '') {
  show('home')
  notice.value = message
}
function goBack() {
  if (mode.value === 'home') return false
  if (!busy.value) home()
  return true
}
function afterCommit(hash: string) {
  commit.value = hash
  show('push')
}
function sent(message: string) {
  const saved = commit.value
  commit.value = ''
  home((saved ? 'Commit ' + saved.slice(0, 8) + ' salvo. ' : '') + message)
}
function integrated(message: string) {
  if (!syncTarget.value) return home(message)
  if (upToDate(syncTarget.value)) return
  mode.value = 'push'
  notice.value = message + ' Confira o envio para concluir a sincronização.'
}
function upToDate(destination: string) {
  if (!sameTarget.value || !props.repo.status.refs.some(ref => ref.type === 'remote'
    && ref.name === prefix.value + destination && ref.hash === props.repo.status.head)) return false
  commit.value = ''
  home('Sincronização concluída. A branch local e o destino estão na mesma revisão.')
  return true
}
async function list(preferred = name.value) {
  const data = await props.repo.query<{ remotes: Destination[] }>('remote-list')
  remotes.value = data.remotes
  const upstream = props.repo.status.upstream || ''
  name.value = data.remotes.find(r => r.name === preferred)?.name
    ?? data.remotes.find(r => upstream.startsWith(r.name + '/'))?.name ?? data.remotes[0]?.name ?? ''
}
function describe(reason: unknown) {
  return reason instanceof Error ? reason.message : 'Não foi possível concluir a operação.'
}
async function perform(title: string, task: () => Promise<void>) {
  if (busy.value) return
  error.value = ''
  pending.value = title
  try {
    await task()
  } catch (reason) {
    error.value = describe(reason)
  } finally {
    pending.value = ''
  }
}
function refresh() {
  return perform('Consultando remotos…', () => list())
}
watch(() => props.active, active => { if (active && !pending.value && !props.repo.status.bare) void refresh() }, { immediate: true })
watch(name, () => { interval.value = 0 })

function manage() {
  const action = mode.value
  void perform('Atualizando configuração…', async () => {
    const data = action === 'remove' ? { name: name.value, confirmation: confirmed.value }
      : { ...edit.value, previous: action === 'edit' ? name.value : undefined, confirmed: true }
    const result = await props.repo.run(action === 'remove' ? 'remote-remove' : 'remote-save', data)
    home(result.message)
    await list(action === 'remove' ? '' : data.name)
    if (commit.value && selected.value && action !== 'remove') show('push')
  })
}
function track() {
  void perform('Configurando acompanhamento…', async () => {
    const result = await props.repo.run('remote-track', { name: name.value, branch: branch.value, target: target.value, create: create.value })
    home(result.message)
  })
}
function inspect(prune: boolean) {
  const remote = name.value
  void perform('Conferindo ' + remote + '…', async () => {
    if (prune) {
      obsolete.value = await props.repo.query('remote-prune-preview', { name: remote })
      show('prune')
    } else {
      inspection.value = await props.repo.query('remote-probe', { name: remote })
      show('probe')
    }
  })
}
function clean() {
  void perform('Removendo referências obsoletas…', async () => {
    const result = await props.repo.run('remote-prune', { name: name.value, review: obsolete.value?.review, confirmed: true })
    home(result.message)
  })
}
function fetchRemote(all = false, sync = false) {
  const names = all ? remotes.value.map(item => item.name) : [name.value]
  void perform('Iniciando busca…', async () => {
    notice.value = ''
    log.value = []
    for (const [i, remote] of names.entries()) {
      pending.value = 'Buscando ' + remote + ' · ' + (i + 1) + ' de ' + names.length
      try {
        await props.repo.run('remote-fetch', { name: remote, tags: tags.value })
        log.value.push({ text: (sync ? '1 · ' : '') + remote + ' · Busca concluída', failed: false })
        await nextTick()
      } catch (reason) {
        log.value.push({ text: remote + ' · ' + describe(reason), failed: true })
      }
      if (!props.active) return
    }
    await list()
    if (!sync || log.value.some(r => r.failed)) return
    const destination = defaultTarget.value
    // Uma busca sem limpeza conserva cópias locais de branches excluídas no remoto.
    pending.value = 'Conferindo a branch de destino…'
    const live = await props.repo.query<{ branches: RemoteRef[] }>('remote-probe', { name: name.value })
    const entry = live.branches.find(item => item.name === destination)
    if (entry && !props.repo.status.refs.some(ref => ref.type === 'remote' && ref.name === prefix.value + destination && ref.hash === entry.hash)) {
      throw new Error('A branch remota mudou desde a busca. Sincronize novamente antes de integrar.')
    }
    if (entry && upToDate(destination)) return
    syncTarget.value = destination
    if (entry) {
      mode.value = 'integrate'
    } else {
      mode.value = 'push'
      notice.value = 'A branch ainda não existe neste remoto. Confira a primeira publicação.'
    }
  })
}
let timer: ReturnType<typeof setInterval> | undefined
watch(interval, minutes => {
  clearInterval(timer)
  if (minutes) timer = setInterval(() => {
    if (props.active && !document.hidden && mode.value === 'home' && selected.value && !busy.value && !props.repo.status.operation) fetchRemote()
  }, minutes * 60000)
})
onBeforeUnmount(() => clearInterval(timer))
defineExpose({ afterCommit, goBack })
</script>

<template>
  <div ref="panel" class="git-sync">
    <div v-if="repo.status.bare" class="stack">
      <p>Este repositório permite apenas consultas. Clone-o em outra pasta do projeto para trabalhar com os arquivos.</p>
      <button class="primary" @click="emit('clone')">Clonar repositório</button>
    </div>
    <div v-else class="stack">
      <div class="buttons">
        <select v-if="remotes.length" v-model="name" aria-label="Remoto" :disabled="busy || mode !== 'home'" @change="home()">
          <option v-for="item in remotes" :key="item.name" :value="item.name">{{ item.name }}</option>
        </select>
        <strong v-else>Remotos</strong>
        <template v-if="mode === 'home'">
          <button v-if="selected" class="git-icon" title="Editar remoto" aria-label="Editar remoto" :disabled="busy" @click="show('edit')"><Settings2 :size="16" /></button>
          <button class="git-icon" title="Adicionar remoto" aria-label="Adicionar remoto" :disabled="busy" @click="show('add')"><Plus :size="17" /></button>
        </template>
        <button v-else class="git-icon" title="Voltar aos remotos" aria-label="Voltar aos remotos" :disabled="busy" @click="home()"><X :size="16" /></button>
      </div>
      <div v-if="selected && mode !== 'edit' && mode !== 'add'" class="note">
        <bdi>{{ selected.url }}</bdi>
        <p v-if="selected.pushUrl">Envio · <bdi>{{ selected.pushUrl }}</bdi></p>
        <p v-if="selected.warning" class="git-warning">{{ selected.warning }}</p>
      </div>
      <p v-if="pending" role="status">{{ pending }}</p>
      <p v-if="notice" role="status" class="note">{{ notice }}</p>
      <p v-for="entry in log" :key="entry.text" :class="{ 'git-warning': entry.failed }" :role="entry.failed ? 'alert' : 'status'">{{ entry.text }}</p>
      <p v-if="error" role="alert" class="git-warning">{{ error }}</p>
      <button v-if="error && mode === 'home'" class="subtle" :disabled="busy" @click="refresh">Atualizar lista</button>
      <p v-if="commit && (mode !== 'push' || !selected)" class="note">Commit {{ commit.slice(0, 8) }} salvo localmente. O envio continua pendente.</p>
      <form v-if="mode === 'add' || mode === 'edit'" class="stack" @submit.prevent="manage">
        <strong>{{ mode === 'edit' ? 'Editar remoto' : 'Novo remoto' }}</strong>
        <label>Nome do remoto<input v-model.trim="edit.name" maxlength="120" required /></label>
        <label>URL de leitura<input v-model.trim="edit.url" placeholder="HTTPS, SSH ou pasta do projeto" maxlength="4096" required /></label>
        <label>URL de envio opcional<input v-model.trim="edit.pushUrl" placeholder="Usar a mesma URL" maxlength="4096" /></label>
        <small>Use endereços sem tokens ou senhas. As credenciais pertencem ao perfil no servidor.</small>
        <button class="primary" :disabled="busy">Salvar remoto</button>
        <button v-if="mode === 'edit'" type="button" class="subtle danger" :disabled="busy" @click="show('remove')">Remover remoto…</button>
      </form>
      <form v-else-if="mode === 'remove'" class="stack" @submit.prevent="manage">
        <p class="git-warning">O vínculo e as referências de acompanhamento locais serão removidos. O servidor será preservado.</p>
        <label>Digite {{ name }} para remover<input v-model="confirmed" autocomplete="off" /></label>
        <button class="primary danger" :disabled="busy || confirmed !== name">Remover remoto</button>
      </form>
      <template v-else-if="!selected && !pending && mode !== 'integrate'">
        <p>Adicione um destino para buscar branches e publicar alterações.</p>
        <button class="primary" @click="show('add')">Configurar remoto</button>
        <button v-if="repo.status.head" class="subtle" @click="show('integrate')">Integrar branch local</button>
      </template>
      <template v-else-if="mode === 'probe' && inspection">
        <strong>Acesso de leitura confirmado</strong>
        <details v-for="kind in (['branches','tags'] as const)" :key="kind" class="git-group" open>
          <summary><ChevronDown :size="14" />{{ kind === 'tags' ? 'Tags' : 'Branches' }} · {{ inspection[kind].length }}</summary>
          <p v-for="item in inspection[kind].slice(0, 300)" :key="item.name" class="subject"><code>{{ item.hash.slice(0, 8) }}</code> {{ item.name }}</p>
          <small v-if="inspection[kind].length > 300">Exibindo as primeiras 300 referências.</small>
        </details>
      </template>
      <template v-else-if="mode === 'prune' && obsolete">
        <strong>Referências obsoletas · {{ obsolete.obsolete.length }}</strong>
        <p v-for="item in obsolete.obsolete" :key="item">{{ item }}</p>
        <p>Somente as referências locais listadas serão removidas.</p>
        <button v-if="obsolete.obsolete.length" class="primary danger" :disabled="busy" @click="clean">Confirmar limpeza</button>
      </template>
      <form v-else-if="mode === 'track'" class="stack" @submit.prevent="track">
        <label>Branch remota<select v-model="target" required>
          <option v-for="item in targets" :key="item">{{ item }}</option>
        </select></label>
        <label class="check"><input v-model="create" type="checkbox" @change="branch = create ? target : repo.status.branch ?? ''" />Criar branch local</label>
        <label>Branch local
          <input v-if="create" v-model.trim="branch" required />
          <select v-else v-model="branch" required><option v-for="item in localBranches" :key="item.name">{{ item.name }}</option></select>
        </label>
        <small>Esta configuração mantém a branch ativa. Use Referências para trocar.</small>
        <button class="primary" :disabled="busy">Definir acompanhamento</button>
      </form>
      <template v-else-if="mode === 'integrate'">
        <strong>{{ syncTarget ? '2 · Integrar' : 'Integrar revisões' }}</strong>
        <GitIntegrate :repo="repo" :name="name" :sync-target="syncTarget" @integrated="integrated" @conflicts="home()" />
      </template>
      <template v-else-if="mode === 'push' && selected">
        <strong>{{ syncTarget ? '3 · Enviar' : 'Enviar ao remoto' }}</strong>
        <GitPublish :repo="repo" :name="name" :same="sameTarget"
          :commit="commit" :sync-target="syncTarget" @sent="sent" />
      </template>
      <template v-else-if="selected">
        <div class="quick">
          <button :disabled="busy" @click="fetchRemote()"><ArrowDownToLine :size="17" />Buscar</button>
          <button :disabled="busy || !repo.status.head" @click="show('integrate')"><GitMerge :size="17" />Integrar</button>
          <button :disabled="busy || !!repo.status.operation" @click="show('push')"><ArrowUpFromLine :size="17" />Enviar</button>
        </div>
        <button class="primary" :disabled="busy || !repo.status.branch || !repo.status.head || !!repo.status.operation"
          @click="fetchRemote(false, true)"><RefreshCw :size="15" />Sincronizar</button>
        <small>Busca agora. A integração e o envio têm confirmações separadas.</small>
        <label class="check"><input v-model="tags" type="checkbox" :disabled="busy" />Incluir tags na busca</label>
        <button v-if="remotes.length > 1" class="subtle" :disabled="busy" @click="fetchRemote(true)">Buscar de todos ({{ remotes.length }})</button>
        <details class="git-group" open>
          <summary><ChevronDown :size="15" />Gerenciar</summary>
          <button class="subtle" :disabled="busy" @click="inspect(false)">Testar acesso e listar referências</button>
          <button class="subtle" :disabled="busy || !targets.length" @click="show('track')">Acompanhar branch remota</button>
          <button class="subtle" :disabled="busy" @click="inspect(true)">Revisar referências obsoletas</button>
        </details>
        <label>Busca automática
          <select v-model="interval" :disabled="busy">
            <option :value="0">Desativada</option>
            <option v-for="n in [5, 15, 30, 60]" :key="n" :value="n">A cada {{ n }} minutos</option>
          </select>
        </label>
        <small v-if="interval">Somente nesta sessão enquanto esta lista estiver visível.</small>
      </template>
      <button v-if="mode === 'home'" class="subtle" :disabled="busy" @click="emit('clone')">Clonar repositório</button>
    </div>
  </div>
</template>

<style>
.git-sync { padding: var(--space-3); font-size: var(--font-size-sm); color: var(--text) }
.git-sync :is(.stack,label) { display: flex; flex-direction: column; gap: var(--space-2); min-width: 0 }
.git-sync label { gap: var(--space-1); color: var(--sub) }
.git-sync .buttons, .git-sync .check, .git-sync .primary, .git-sync .quick button {
  display: flex; align-items: center; flex-direction: row; gap: var(--space-2); min-height: var(--git-control);
}
.git-sync .buttons { gap: var(--space-1) }
.git-sync .buttons :is(select,strong) { flex: 1; min-width: 0 }
.git-sync input[type=checkbox] { min-height: auto; flex: none; width: 1rem; height: 1rem; accent-color: var(--primary) }
.git-sync :is(input:not([type=checkbox]),select) { width: 100%; max-width: 100% }
.git-sync .quick { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: var(--space-1) }
.git-sync .quick button { flex-direction: column; gap: var(--space-1); color: var(--accent); background: var(--wash); padding: var(--space-2) 0 }
.git-sync :is(.primary,.subtle,.quick button) { border-radius: var(--radius-sm); font-weight: 550; min-height: var(--git-control) }
.git-sync .primary { padding: var(--space-2); color: var(--on-primary); background: var(--primary); justify-content: center }
.git-sync .primary:hover:enabled { background: var(--primary-hover) }
.git-sync .subtle { color: var(--accent); width: 100%; text-align: start; padding-inline: var(--space-2) }
.git-sync .subtle:hover:enabled, .git-sync .quick button:hover:enabled { background: var(--hover) }
.git-sync .danger { background: var(--surface); color: var(--red); border: 1px solid currentColor }
.git-sync .danger:hover:enabled { background: var(--hover) }
.git-sync .note, .git-sync .subject { background: var(--surface); padding: var(--space-2); color: var(--sub); border-radius: var(--radius-sm) }
.git-sync .subject { background: transparent; font-size: var(--font-size-xs) }
.git-sync code { color: var(--accent) }
.git-sync .git-group > summary { padding-inline: var(--space-1) }
@container (max-width: 16rem) {
  .git-sync { padding: var(--space-1); font-size: var(--font-size-xs) }
  .git-sync .quick { grid-template-columns: 1fr }
  .git-sync .quick button { flex-direction: row; justify-content: center }
}
</style>
