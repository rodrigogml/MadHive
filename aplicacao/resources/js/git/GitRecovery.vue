<script setup lang="ts">
import { computed, nextTick, ref, shallowRef, watch } from 'vue'
import { ArrowLeft, GitCommitHorizontal, RotateCcw } from '@lucide/vue'
import type { GitPanelContext } from './gitPanel'
import { sequencePayload, type SequenceStep } from './gitSequence'
import GitSequence from './GitSequence.vue'
import { useGitRequest } from './useGitRequest'

type Info = {
  parent: string
  entries: Array<{ hash: string; date: string; subject: string }>
  undo: { mode: string; title: string; hash: string } | null
  bisect: { external?: boolean; branch: string; count: number; remaining: number; bad: string; skipped: number } | null
}
type Preview = { title: string; effects: string[]; paths: string[]; review: string; confirmation: string; stash: boolean }
const operations = {
  recover: 'Recuperar pelo reflog', reset: 'Reposicionar a branch · reset', revert: 'Reverter commit',
  'cherry-pick': 'Aplicar commit · cherry-pick', fixup: 'Criar correção · fixup',
  rebase: 'Rebase interativo', bisect: 'Buscar regressão · bisect',
  'flow-start': 'Iniciar Gitflow', 'flow-finish': 'Concluir Gitflow', undo: 'Desfazer última operação',
}
type Kind = keyof typeof operations
const props = defineProps<{ repo: GitPanelContext; active: boolean; commit?: string }>()
const emit = defineEmits<{ close: [] }>()
const { loading, error, cancel, run } = useGitRequest()
const reading = useGitRequest()
const info = shallowRef<Info>()
const preview = shallowRef<Preview>()
const target = ref<HTMLElement>()
const panel = ref<HTMLElement>()
const status = computed(() => props.repo.status)
const blocked = computed(() => !!status.value.operation && status.value.operation !== 'Bisect')
const kind = ref<Kind>(status.value.operation === 'Bisect' ? 'bisect' : props.commit ? 'revert' : 'recover')
const logRef = ref('')
const selected = ref<number>()
const name = ref('')
const current = ref(props.commit ?? '')
const manual = ref(false)
const mode = ref<'soft' | 'mixed' | 'hard'>('soft')
const stash = ref(false)
const parent = ref(1)
const sequence = ref<SequenceStep[]>([])
const bisect = ref('start')
const main = ref('main')
const develop = ref('develop')
const flow = ref('feature')
const flowName = ref('')
const typed = ref('')
const pending = ref(false)
const failure = ref('')
const feedback = ref('')
const short = (hash: string) => hash.slice(0, 8)
const labels = new Intl.DateTimeFormat('pt-BR', { dateStyle: 'short', timeStyle: 'short' })
const when = (date: string) => Number.isNaN(Date.parse(date)) ? date : labels.format(new Date(date))
const local = computed(() => status.value.refs.filter(item => item.type === 'local'))
const ready = computed(() => !status.value.bare && !!status.value.head && !blocked.value)
const busy = computed(() => loading.value || pending.value || props.repo.busy || reading.loading.value)
const revisions = computed(() => {
  const refs = new Map<string, string>()
  if (props.commit) refs.set(props.commit, 'Commit selecionado')
  if (status.value.head) refs.set(status.value.head, 'HEAD')
  if (info.value?.parent) refs.set(info.value.parent, 'Pai de HEAD')
  for (const item of status.value.refs) {
    if (!refs.has(item.hash)) refs.set(item.hash, item.name)
  }
  return Array.from(refs, ([hash, label]) => ({ hash, label }))
})
const needsHash = computed(() => ['cherry-pick', 'reset', 'revert', 'rebase', 'fixup'].includes(kind.value)
  || (kind.value === 'bisect' && !info.value?.bisect))
const canStash = computed(() => !!status.value.changes.length && ['cherry-pick', 'revert', 'rebase', 'flow-start'].includes(kind.value))
const available = computed(() => {
  if (kind.value === 'recover') return selected.value !== undefined && !!name.value
  if (kind.value === 'undo') return !!info.value?.undo
  if (kind.value === 'bisect' && info.value?.bisect) return !info.value.bisect.external && bisect.value !== 'start'
  if (kind.value === 'rebase' && !sequence.value.length) return false
  if (kind.value.startsWith('flow-')) return !!main.value && !!develop.value && !!flowName.value
  return !!current.value
})
const request = computed<Record<string, unknown>>(() => {
  const data: Record<string, unknown> = { kind: kind.value }
  if (needsHash.value) data.hash = current.value
  if (canStash.value) data.stash = stash.value
  switch (kind.value) {
    case 'recover':
      return { ...data, name: name.value, logRef: logRef.value, hash: info.value?.entries[selected.value ?? -1]?.hash }
    case 'reset': return { ...data, mode: mode.value }
    case 'revert': case 'cherry-pick': return { ...data, parent: parent.value }
    case 'rebase': return { ...data, steps: sequencePayload(sequence.value) }
    case 'bisect': return { ...data, bisect: bisect.value }
    case 'flow-start': case 'flow-finish':
      return { ...data, name: flowName.value, flow: flow.value, main: main.value, develop: develop.value }
    default: return data
  }
})

function clear() {
  cancel()
  preview.value = undefined
  typed.value = ''
  failure.value = ''
}

function defaults() {
  const previous = info.value?.parent || status.value.head || ''
  current.value = props.commit ?? (['reset', 'rebase', 'bisect'].includes(kind.value) ? previous : status.value.head ?? '')
  manual.value = false
  stash.value = false
  parent.value = 1
  if (kind.value === 'flow-finish') {
    const match = /^(feature|release|hotfix)\/(.+)$/.exec(status.value.branch ?? '')
    flow.value = match?.[1] ?? 'feature'
    flowName.value = match?.[2] ?? ''
  } else if (kind.value === 'flow-start') {
    flowName.value = ''
  }
  bisect.value = info.value?.bisect ? (info.value.bisect.remaining > 0 ? 'good' : 'reset') : 'start'
}

function load() {
  clear()
  reading.cancel()
  info.value = undefined
  selected.value = undefined
  if (!props.active || !ready.value) return
  void reading.run(signal => props.repo.query<Info>('recovery-info', { logRef: logRef.value }, signal), value => {
    info.value = value
    if (value.bisect) kind.value = 'bisect'
    else if (kind.value === 'undo' && !value.undo) kind.value = 'recover'
    defaults()
  })
}

function select(index: number) {
  selected.value = index
  name.value = 'recuperada-' + short(info.value!.entries[index].hash)
  clear()
}

function review() {
  if (busy.value || !available.value) return
  clear()
  feedback.value = ''
  void run(signal => props.repo.query<Preview>('recovery-preview', request.value, signal), value => {
    preview.value = value
    void nextTick(() => target.value?.focus())
  })
}

async function confirm() {
  const value = preview.value
  if (!value || busy.value || typed.value !== value.confirmation) return
  const data = { ...request.value, typed: typed.value, review: value.review, confirmed: true }
  pending.value = true
  try {
    const result = await props.repo.run('recovery-apply', data)
    feedback.value = result.message ?? 'Operação concluída.'
    clear()
    void nextTick(() => panel.value?.focus())
  } catch (reason) {
    clear()
    failure.value = reason instanceof Error ? reason.message : 'Não foi possível aplicar a operação.'
  } finally {
    pending.value = false
  }
}

watch(kind, () => {
  clear()
  feedback.value = ''
  sequence.value = []
  defaults()
})
watch(request, clear)
watch([logRef, () => props.active, () => props.repo.status.version], load, { immediate: true })
</script>

<template>
  <div ref="panel" tabindex="-1" class="git-recovery">
    <header class="git-line">
      <button type="button" class="git-icon" aria-label="Voltar ao painel Git" :disabled="pending" @click="emit('close')">
        <ArrowLeft :size="17" aria-hidden="true" />
      </button>
      <strong>Operações e recuperação</strong>
    </header>
    <p v-if="feedback" class="result" role="status">{{ feedback }}</p>
    <p v-if="!ready" class="git-note">
      {{ blocked ? 'Conclua a operação em andamento em Alterações.' : 'Selecione uma cópia de trabalho com commits.' }}
    </p>
    <p v-else-if="reading.loading.value" role="status">Consultando o histórico local…</p>
    <div v-else-if="reading.error.value">
      <p class="git-warning" role="alert">{{ reading.error.value }}</p>
      <button type="button" class="git-action" @click="logRef ? logRef = '' : load()">Tentar novamente</button>
    </div>
    <template v-else-if="info">
      <p class="git-line branch-name">
        <GitCommitHorizontal :size="16" aria-hidden="true" />
        <bdi>{{ status.branch ?? 'HEAD destacado' }}</bdi> · <code>{{ status.head?.slice(0, 8) }}</code>
      </p>
      <label>Operação
        <select v-model="kind" :disabled="pending || !!info.bisect" aria-label="Operação de histórico">
          <template v-for="(label, id) in operations" :key="id">
            <option v-if="id !== 'undo' || info.undo" :value="id">{{ label }}</option>
          </template>
        </select>
      </label>
      <button v-if="info.undo && kind !== 'undo'" type="button" class="git-action undo" :disabled="busy" @click="kind = 'undo'">
        <RotateCcw :size="15" aria-hidden="true" />Desfazer · {{ info.undo.title }}
      </button>
      <div v-show="!preview" class="stack">
        <template v-if="kind === 'recover'">
          <label>Reflog local
            <select v-model="logRef" aria-label="Referência do reflog">
              <option value="">HEAD</option>
              <option v-for="item in local" :key="item.name" :value="item.name">{{ item.name }}</option>
            </select>
          </label>
          <small>Escolha uma das últimas 100 posições para recuperá-la em uma nova branch.</small>
          <div v-if="info.entries.length" class="log" role="group" aria-label="Posições no reflog">
            <button v-for="(entry, i) in info.entries" :key="i" type="button" :aria-pressed="selected === i" @click="select(i)">
              <span><code>{{ short(entry.hash) }}</code> · {{ when(entry.date) }}</span>
              <bdi>{{ entry.subject }}</bdi>
            </button>
          </div>
          <p v-else>Nenhuma posição registrada.</p>
          <label v-if="selected !== undefined">Nova branch de recuperação
            <input v-model.trim="name" type="text" maxlength="220" />
          </label>
        </template>
        <template v-if="needsHash">
          <label>{{ kind === 'rebase' ? 'Base da sequência' : kind === 'bisect' ? 'Última revisão boa' : 'Revisão' }}
            <input v-if="manual" v-model.trim="current" type="text" placeholder="Hash completo" aria-label="Hash completo" maxlength="64" />
            <select v-else v-model="current" aria-label="Revisão da operação">
              <option v-for="item in revisions" :key="item.hash" :value="item.hash">{{ short(item.hash) }} · {{ item.label }}</option>
            </select>
          </label>
          <label class="check"><input v-model="manual" type="checkbox" />Informar hash completo</label>
          <label v-if="kind === 'revert' || kind === 'cherry-pick'">Pai de referência em caso de merge
            <input v-model.number="parent" type="number" min="1" />
          </label>
          <small v-if="kind === 'revert'">Inverte as mudanças do commit em uma nova revisão local.</small>
          <small v-if="kind === 'cherry-pick'">Reaplica as mudanças do commit selecionado na branch atual.</small>
          <small v-if="kind === 'fixup'">Usa o preparo atual para criar uma correção associada ao commit selecionado.</small>
          <small v-if="kind === 'bisect'">A revisão atual deve apresentar o problema. O Git escolherá outras revisões para você testar.</small>
        </template>
        <template v-if="kind === 'reset'">
          <label>Modo de reset
            <select v-model="mode" aria-label="Modo de reset">
              <option value="soft">Suave · soft</option>
              <option value="mixed">Misto · mixed</option>
              <option value="hard">Rígido · hard</option>
            </select>
          </label>
          <dl class="layers">
            <dt>Branch</dt><dd>Move para {{ short(current) }}</dd>
            <dt>Índice</dt><dd>{{ mode === 'soft' ? 'Preserva' : 'Substitui' }}</dd>
            <dt>Disco</dt><dd :class="{ danger: mode === 'hard' }">{{ mode === 'hard' ? 'Substitui' : 'Preserva' }}</dd>
          </dl>
          <p v-if="mode === 'hard'" class="git-warning">Alterações rastreadas sem commit serão perdidas. Guarde-as antes de confirmar.</p>
        </template>
        <GitSequence v-if="kind === 'rebase'" v-model="sequence" :repo="repo" :base="current" :active="active" />
        <template v-if="kind === 'undo' && info.undo">
          <strong>{{ info.undo.title }}</strong>
          <small>Retorna a {{ short(info.undo.hash) }} por reset {{ info.undo.mode }}. A ação depende do estado atual desta cópia de trabalho.</small>
        </template>
        <template v-if="kind === 'bisect' && info.bisect">
          <p v-if="info.bisect.external" class="git-warning">Busca iniciada ou alterada externamente. Encerre-a na origem.</p>
          <template v-else>
            <p v-if="info.bisect.count === 1" class="result">Primeiro commit ruim · <code>{{ short(info.bisect.bad) }}</code></p>
            <p v-else-if="!info.bisect.remaining" class="git-warning">Busca inconclusiva. As revisões puladas deixam {{ info.bisect.count }} candidatos.</p>
            <p v-else>Teste <code>{{ status.head?.slice(0, 8) }}</code> e classifique o resultado. Restam {{ info.bisect.remaining }} revisões possíveis.</p>
            <label>Próximo passo do bisect
              <select v-model="bisect" aria-label="Próximo passo do bisect">
                <template v-if="info.bisect.remaining">
                  <option value="good">Revisão boa</option>
                  <option value="bad">Revisão ruim</option>
                  <option value="skip">Pular revisão</option>
                </template>
                <option value="reset">Encerrar e voltar a {{ info.bisect.branch }}</option>
              </select>
            </label>
          </template>
        </template>
        <template v-if="kind === 'flow-start' || kind === 'flow-finish'">
          <label>Tipo de trabalho
            <select v-model="flow" aria-label="Tipo de trabalho">
              <option value="feature">Funcionalidade · feature</option>
              <option value="release">Versão · release</option>
              <option value="hotfix">Correção · hotfix</option>
            </select>
          </label>
          <label>Nome após {{ flow }}/
            <input v-model.trim="flowName" type="text" maxlength="220" :placeholder="flow === 'feature' ? 'busca' : 'v1.0.1'" />
          </label>
          <label>Branch principal<input v-model.trim="main" type="text" maxlength="220" /></label>
          <label>Desenvolvimento<input v-model.trim="develop" type="text" maxlength="220" /></label>
          <small v-if="kind === 'flow-start'">A nova branch parte de {{ flow === 'hotfix' ? main : develop }}.</small>
          <small v-else>Conclua a partir da branch de trabalho. Ela permanecerá ativa após a integração local.</small>
        </template>
        <label v-if="canStash" class="check"><input v-model="stash" type="checkbox" />Usar stash temporário para alterações e arquivos novos</label>
        <button type="button" class="git-action primary" :disabled="busy || !available" @click="review">
          {{ loading ? 'Conferindo…' : 'Revisar operação' }}
        </button>
      </div>
      <section v-if="preview" ref="target" tabindex="-1" class="stack preview" aria-label="Prévia da operação">
        <strong>{{ preview.title }}</strong>
        <p v-for="(effect, i) in preview.effects" :key="i">{{ effect }}</p>
        <details v-if="preview.paths.length" class="git-group" open>
          <summary>Caminhos envolvidos · {{ preview.paths.length }}</summary>
          <div class="paths"><bdi v-for="path in preview.paths" :key="path">{{ path }}</bdi></div>
        </details>
        <label v-if="preview.confirmation">Digite {{ preview.confirmation }} para confirmar
          <input v-model="typed" type="text" autocomplete="off" spellcheck="false" />
        </label>
        <div class="actions">
          <button type="button" class="git-action" :disabled="pending" @click="clear">Voltar à seleção</button>
          <button type="button" class="git-action primary" :disabled="busy || typed !== preview.confirmation" @click="confirm">
            {{ pending ? 'Aplicando…' : 'Confirmar operação' }}
          </button>
        </div>
      </section>
      <p v-if="error || failure" class="git-warning" role="alert">{{ error || failure }}</p>
    </template>
  </div>
</template>

<style scoped>
.git-recovery, .stack, label { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2) }
.git-recovery { padding: var(--space-2) var(--space-3); font-size: var(--font-size-sm) }
.git-recovery:focus, .preview:focus { outline: none }
header { margin-left: calc(-1 * var(--space-1)) }
.branch-name { flex-wrap: wrap; color: var(--sub) }
label { gap: var(--space-1) }
label.check, .actions { display: flex; align-items: center; min-height: var(--git-control); gap: var(--space-2) }
.actions { flex-wrap: wrap }
.actions button { margin: 0; flex: 1 1 auto }
.check input { flex: none; accent-color: var(--primary) }
svg { flex: none; color: var(--accent) }
code { font-family: var(--mono); color: var(--blue) }
.log, .paths { max-height: min(30dvh, 17rem); overflow: auto; border: 1px solid var(--line); border-radius: var(--radius-sm) }
.log button, .paths bdi { display: block; width: 100%; padding: var(--space-2); text-align: start }
.log button { min-height: var(--git-control); border-bottom: 1px solid var(--line); font-size: var(--font-size-xs) }
.log button span { display: block; color: var(--sub); margin-bottom: var(--space-half) }
.log button:hover { background: var(--hover) }
.log button[aria-pressed=true], .primary { background: var(--wash); color: var(--accent) }
.layers { padding: var(--space-2); background: var(--surface); display: grid; grid-template-columns: auto 1fr; gap: var(--space-1) var(--space-3) }
dt, .preview p { color: var(--sub) }
dd { margin: 0 }
.danger { color: var(--red); font-weight: 600 }
.result { color: var(--text); background: var(--surface); padding: var(--space-2); border-left: 3px solid var(--green) }
.primary { width: 100% }
.undo { margin-inline: 0; justify-content: flex-start; text-align: start }
@container (max-width: 18rem) { .git-recovery { padding-inline: var(--space-2); font-size: var(--font-size-xs) } }
</style>
