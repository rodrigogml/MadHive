<script setup lang="ts">
import { computed, ref, shallowRef, watch } from 'vue'
import { ArrowLeft, Copy, FolderGit2, FolderPlus, LockKeyhole, LockKeyholeOpen, Trash2 } from '@lucide/vue'
import ContentLoading from '../workspace/ContentLoading.vue'
import type { GitPanelContext } from './gitPanel'
import { useGitRequest } from './useGitRequest'

type Tree = {
  root: string; main: boolean; active: boolean; branch: string | null; hash: string
  locked: boolean; reason: string; token: string
}
type Info = {
  items: Tree[]; version: string; sparse: boolean; cone: boolean; directories: string[]
  shallow: boolean; remotes: string[]; promisors: string[]; kib: number; objects: number
  external: boolean; hooks: boolean; commands: { command: string; ms: number }[]
}
type Removal = { review: string; head: string; files: number }
type Selection = { review: string; shown: number; hidden: number; sample: { path: string; include: boolean }[] }

const props = defineProps<{ repo: GitPanelContext; active: boolean; task?: string; branch?: string }>()
const emit = defineEmits<{ close: [] }>()
const tabs = { folders: 'Pastas', sparse: 'Seleção', info: 'Diagnóstico' }
const page = ref<keyof typeof tabs>('folders')
const catalog = useGitRequest()
const { loading, error, run, cancel } = useGitRequest()
const info = shallowRef<Info>()
const pending = ref(false)
const busy = computed(() => pending.value || props.repo.busy || catalog.loading.value)
const notice = ref('')
const failureBox = ref<HTMLElement>()
const target = ref('')
const branch = ref(props.branch || '')
const kind = ref<'new' | 'existing' | 'detached'>(props.branch ? 'existing' : 'new')
const base = ref(props.repo.status.head || '')
const creating = ref(!!(props.task || props.branch))
const reserve = ref(!!props.task)
const agent = ref(false)
const reason = ref(props.task || '')
const selected = shallowRef<Tree>()
const locking = ref(false)
const typed = ref('')
const removal = shallowRef<Removal>()
const directories = ref('')
const selection = shallowRef<Selection>()
const folders = computed(() => directories.value.split(/\r?\n/).filter(Boolean))
const remote = ref('')
const deepen = ref<'deepen' | 'full' | 'objects'>('deepen')
const depth = ref(50)
const available = computed(() => props.repo.status.refs.filter(item => item.type === 'local'
  && !info.value?.items.some(tree => tree.branch === item.name)))
const hash = computed(() => kind.value === 'existing'
  ? available.value.find(item => item.name === branch.value)?.hash : base.value)
const remotes = computed(() => deepen.value === 'objects' ? info.value?.promisors : info.value?.remotes)

function clearReview() {
  cancel()
  selected.value = removal.value = selection.value = undefined
  typed.value = notice.value = ''
}

watch(error, value => {
  if (value) failureBox.value?.focus()
}, { flush: 'post' })
watch(page, clearReview)
watch(directories, () => {
  if (page.value === 'sparse') clearReview()
})
watch(remotes, names => {
  if (!names?.includes(remote.value)) remote.value = names?.[0] || ''
})
watch([() => props.active, () => props.repo.status], ([active]) => {
  catalog.cancel()
  clearReview()
  if (!active) return
  void catalog.run(signal => props.repo.query<Info>('workspace-info', {}, signal), data => {
    info.value = data
    directories.value = data.directories.join('\n')
    if (!data.shallow) deepen.value = 'objects'
    else if (!data.promisors.length) deepen.value = 'deepen'
    if (kind.value === 'existing' && !hash.value) {
      notice.value = 'A branch ' + branch.value + ' não está livre. Confira as cópias existentes.'
      creating.value = false
      kind.value = 'new'
      branch.value = ''
    }
  })
}, { immediate: true })

function preview(item: Tree, lock: boolean) {
  clearReview()
  selected.value = item
  locking.value = lock
  creating.value = false
  reason.value = ''
  if (!lock) void run(signal => props.repo.query<Removal>('worktree-preview', { target: item.root }, signal),
    result => { removal.value = result })
}

function copyAgentFolder(item: Tree) {
  const folder = JSON.stringify(item.root)
  props.repo.copy('Use como diretório de trabalho a pasta ' + folder +
    ' relativa à raiz do projeto. Verifique a branch antes de editar e mantenha as alterações nesta cópia.',
  'Instrução com o caminho da cópia pronta para colar.')
}

function prepareSelection() {
  clearReview()
  void run(signal => props.repo.query<Selection>('sparse-preview', { directories: folders.value }, signal),
    result => { selection.value = result })
}

async function change(action: string, data: Record<string, unknown>) {
  if (busy.value || loading.value) return
  pending.value = true
  error.value = notice.value = ''
  try {
    const result = await props.repo.run(action, { ...data, confirmed: true })
    clearReview()
    if (action === 'remote-expand') notice.value = result.message || 'Busca concluída.'
    if (action === 'worktree-create') {
      creating.value = reserve.value = agent.value = false
      target.value = reason.value = branch.value = ''
      kind.value = 'new'
    }
  } catch (failure) {
    error.value = failure instanceof Error ? failure.message : 'A operação não foi concluída.'
  } finally {
    pending.value = false
  }
}

function create() {
  if (!hash.value) return
  void change('worktree-create', {
    target: target.value.replaceAll('\\', '/'), kind: kind.value, hash: hash.value,
    branch: kind.value === 'detached' ? undefined : branch.value,
    reserve: reserve.value, agent: agent.value, reason: reserve.value || agent.value ? reason.value : undefined,
  })
}
</script>

<template>
  <section class="worktrees">
    <header class="git-line">
      <button class="git-icon" aria-label="Voltar ao painel Git" :disabled="pending" @click="emit('close')"><ArrowLeft :size="17" /></button>
      <strong>Cópias de trabalho</strong>
    </header>
    <nav aria-label="Gerenciar cópias">
      <button v-for="(label, key) of tabs" :key="key" :aria-pressed="page === key" :disabled="pending"
        @click="page = key">{{ label }}</button>
    </nav>
    <p v-if="error" ref="failureBox" role="alert" tabindex="-1" class="git-warning">{{ error }}</p>
    <p v-if="catalog.error.value" role="alert" class="git-warning">{{ catalog.error.value }}</p>
    <ContentLoading v-else-if="catalog.loading.value || pending" :label="pending ? 'Aplicando…' : 'Lendo cópias…'" />
    <template v-else-if="info">
      <p v-if="notice" role="status">{{ notice }}</p>
      <template v-if="page === 'folders'">
        <button v-if="!repo.status.bare && repo.status.head" class="git-action" :aria-expanded="creating"
          @click="clearReview(); creating = !creating"><FolderPlus :size="16" />Nova cópia</button>
        <form v-if="creating" @submit.prevent="create">
          <label>Nova pasta no projeto<input v-model.trim="target" placeholder="tarefas/busca" required maxlength="4096" /></label>
          <label>Modo
            <select v-model="kind" @change="branch = kind === 'existing' ? available[0]?.name || '' : ''">
              <option value="new">Nova branch</option>
              <option value="existing" :disabled="!available.length">Branch livre</option>
              <option value="detached">Revisão sem branch</option>
            </select>
          </label>
          <label v-if="kind === 'existing'">Branch
            <select v-model="branch" required>
              <option v-for="item in available" :key="item.name" :value="item.name">{{ item.name }}</option>
            </select>
          </label>
          <template v-else>
            <label v-if="kind === 'new'">Nome da branch<input v-model.trim="branch" required maxlength="240" /></label>
            <label>Partir de
              <select v-model="base" required>
                <option :value="repo.status.head">HEAD · {{ repo.status.head?.slice(0, 8) }}</option>
                <option v-for="item in repo.status.refs" :key="item.type + '/' + item.name" :value="item.hash">
                  {{ item.name }} · {{ item.hash.slice(0, 8) }}
                </option>
              </select>
            </label>
          </template>
          <label class="check"><input v-model="reserve" type="checkbox" @change="agent = false" />Reservar para tarefa</label>
          <label class="check"><input v-model="agent" type="checkbox" @change="reserve = false" />Reservar para agente</label>
          <label v-if="reserve || agent">Motivo da reserva<input v-model.trim="reason" maxlength="140" /></label>
          <small v-if="agent">A reserva bloqueia a remoção. Informe a pasta ao agente ao iniciar o trabalho.</small>
          <small>Use uma pasta nova em um diretório existente. A cópia terá arquivos e índice próprios a partir do commit {{ hash?.slice(0, 8) }}.</small>
          <button class="git-action" :disabled="busy || !hash">Criar cópia</button>
        </form>
        <article v-for="item in info.items" :key="item.root" :class="{ current: item.active }">
          <div class="git-line">
            <FolderGit2 :size="16" /><strong>{{ item.root || 'Raiz do projeto' }}</strong>
            <span v-if="item.active" class="git-count">Atual</span>
          </div>
          <small>{{ item.main ? 'Principal · ' : '' }}{{ item.branch || 'Sem branch' }} · {{ item.hash.slice(0, 8) }}</small>
          <small v-if="item.locked" class="reservation">{{ item.reason || 'Reservada' }}</small>
          <button v-if="item.locked && item.reason?.startsWith('Agente · ')" class="git-action"
            @click="copyAgentFolder(item)">Copiar instrução para o agente</button>
          <div class="git-line tools">
            <button v-if="!item.active" class="git-action" :disabled="busy" @click="repo.switchRoot(item.root)">Abrir</button>
            <button class="git-icon" :aria-label="'Copiar caminho de ' + (item.root || 'raiz')"
              @click="repo.copy(item.root || '.', 'Caminho relativo ao projeto copiado.')"><Copy :size="15" /></button>
            <template v-if="!repo.status.bare && !item.main">
              <button class="git-icon" :aria-label="(item.locked ? 'Desbloquear ' : 'Reservar ') + item.root"
                :disabled="busy" @click="preview(item, true)">
                <LockKeyholeOpen v-if="item.locked" :size="16" /><LockKeyhole v-else :size="16" />
              </button>
              <button v-if="!item.active && !item.locked" class="git-icon" :aria-label="'Remover cópia ' + item.root"
                :disabled="busy" @click="preview(item, false)"><Trash2 :size="16" /></button>
            </template>
          </div>
          <template v-if="selected === item">
            <form v-if="locking" @submit.prevent="change(item.locked ? 'worktree-unlock' : 'worktree-lock',
              { target: item.root, token: item.token, reason })">
              <small v-if="item.locked">O desbloqueio permite remover esta cópia.</small>
              <label v-else>Motivo da reserva<input v-model.trim="reason" maxlength="140" /></label>
              <button class="git-action" :disabled="busy">{{ item.locked ? 'Confirmar desbloqueio' : 'Confirmar reserva' }}</button>
            </form>
            <ContentLoading v-else-if="loading" label="Conferindo pasta…" />
            <form v-else-if="removal" @submit.prevent="change('worktree-remove', { target: item.root, typed, review: removal.review })">
              <p class="git-warning">A pasta e seus {{ removal.files }} arquivos serão removidos. A branch será preservada.</p>
              <label>Digite {{ item.root }} para confirmar<input v-model="typed" autocomplete="off" required /></label>
              <button class="git-action" :disabled="busy || typed !== item.root">Remover pasta</button>
            </form>
            <button class="git-action" @click="clearReview">Cancelar</button>
          </template>
        </article>
        <small v-if="!info.items.length">Nenhuma cópia acessível no projeto.</small>
      </template>
      <template v-else-if="page === 'sparse'">
        <strong>Checkout esparso</strong>
        <p v-if="repo.status.bare || !repo.status.head">Abra uma cópia com ao menos um commit.</p>
        <p v-else-if="info.sparse && !info.cone" class="git-warning">Esta cópia usa padrões livres. Gerencie as regras pelo Git de origem.</p>
        <form v-else @submit.prevent="prepareSelection">
          <small>Apenas nesta cópia. Arquivos da raiz e dos diretórios superiores continuam visíveis.</small>
          <label>Uma pasta por linha<textarea v-model="directories" rows="4" placeholder="src" spellcheck="false" /></label>
          <small v-if="info.sparse">Para restaurar todas as pastas, esvazie a lista.</small>
          <button class="git-action" :disabled="busy || loading || (!folders.length && !info.sparse)">Conferir seleção</button>
          <ContentLoading v-if="loading" label="Conferindo seleção…" />
          <template v-if="selection">
            <strong>{{ selection.hidden }} a ocultar · {{ selection.shown }} a restaurar</strong>
            <small v-for="file in selection.sample" :key="file.path">{{ file.include ? 'Restaurar' : 'Ocultar' }} · {{ file.path }}</small>
            <button class="git-action" type="button" :disabled="busy"
              @click="change('sparse-apply', { directories: folders, review: selection.review })">
              {{ folders.length ? 'Aplicar seleção' : 'Restaurar todas as pastas' }}
            </button>
          </template>
        </form>
      </template>
      <template v-else>
        <strong>{{ info.version }}</strong>
        <small>{{ info.objects.toLocaleString('pt-BR') }} objetos · {{ info.kib.toLocaleString('pt-BR') }} KiB</small>
        <small>{{ info.shallow ? 'Histórico raso' : 'Histórico sem limite de profundidade' }} · {{ info.sparse ? 'Seleção ativa' : 'Todas as pastas' }}</small>
        <small v-if="info.promisors.length">Clone parcial · {{ info.promisors.join(', ') }}</small>
        <small>Diff externo {{ info.external ? 'configurado' : 'desativado' }} · Hooks {{ info.hooks ? 'configurados' : 'desativados' }}</small>
        <form v-if="!repo.status.bare && (info.shallow || info.promisors.length)" @submit.prevent="change('remote-expand',
          { name: remote, kind: deepen, depth: deepen === 'deepen' ? depth : undefined })">
          <label>Ampliar clone
            <select v-model="deepen">
              <option v-if="info.shallow" value="deepen">Aprofundar histórico</option>
              <option v-if="info.shallow" value="full">Completar histórico</option>
              <option v-if="info.promisors.length" value="objects">Baixar objetos ausentes</option>
            </select>
          </label>
          <label v-if="deepen === 'deepen'">Níveis adicionais<input v-model.number="depth" type="number" required min="1" max="100000" /></label>
          <label>Remoto
            <select v-model="remote" required><option v-for="name in remotes" :key="name" :value="name">{{ name }}</option></select>
          </label>
          <small>A busca pode transferir muitos dados e atualiza as referências remotas de todas as cópias.</small>
          <button class="git-action" :disabled="busy || !remote">Buscar em {{ remote }}</button>
        </form>
        <details>
          <summary>Comandos do diagnóstico</summary>
          <div v-for="(cmd, i) in info.commands" :key="i" class="git-line">
            <code>{{ cmd.command }}</code><small>{{ cmd.ms }} ms</small>
          </div>
        </details>
      </template>
    </template>
  </section>
</template>

<style scoped>
.worktrees, form, article, label { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2) }
.worktrees { padding: var(--space-2) }
nav, .check { display: flex; flex-wrap: wrap; align-items: center }
nav { border-bottom: 1px solid var(--line) }
nav button { flex: 1 1 auto; min-height: var(--git-control); color: var(--sub); padding-inline: var(--space-1); font-size: var(--font-size-xs) }
nav button[aria-pressed=true] { color: var(--accent); background: var(--wash); font-weight: 600 }
article, form, details { padding: var(--space-2); border: 1px solid var(--line); border-radius: var(--radius-sm) }
article { gap: var(--space-1) }
article.current { border-inline-start: 3px solid var(--accent) }
.current svg, .reservation { color: var(--accent) }
.tools { justify-content: flex-end; flex-wrap: wrap }
.tools .git-action { margin-inline: 0 auto }
svg { flex: none }
summary { cursor: pointer; min-height: var(--git-control); font-weight: 550 }
details .git-line { justify-content: space-between }
label { gap: var(--space-1) }
input[type=checkbox] { accent-color: var(--accent) }
textarea { min-width: 0; resize: vertical; padding: var(--space-2); color: var(--text); background: var(--field); border: 1px solid var(--edge); border-radius: var(--radius-sm) }
</style>
