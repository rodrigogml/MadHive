<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { CircleCheck, CircleAlert, Download, ExternalLink, LogIn, LogOut, RefreshCw } from '@lucide/vue'
import ContentLoading from '../workspace/ContentLoading.vue'
import FloatingNotice from '../workspace/FloatingNotice.vue'
import { codex, errorMessage, isNewer, type CodexSettings, type CodexStatus } from './api'
import CodexInstallations from './CodexInstallations.vue'
import CodexAccount from './CodexAccount.vue'
import CodexOperation from './CodexOperation.vue'
import CodexUsage from './CodexUsage.vue'
import ExecutablePath from './ExecutablePath.vue'

defineProps<{ pilot: boolean }>()
const emit = defineEmits<{ dirty: [value: boolean]; busy: [value: boolean] }>()
const installations = ref<InstanceType<typeof CodexInstallations>>()
const account = ref<InstanceType<typeof CodexAccount>>()
const operation = ref<InstanceType<typeof CodexOperation>>()
const status = ref<CodexStatus>()
const available = ref('')
const checking = ref(false)
const usageRevision = ref(0)
let consultId = 0
const defaults: CodexSettings = {
  model: null, effort: null, timeout: 120, serviceTier: null, reasoningSummary: 'none', showComments: false, showExecution: false,
}
const draft = reactive<CodexSettings>({ ...defaults })
const warning = ref(false)
type Panel = 'installation' | 'preferences'
const busy = ref<{ label: string; panel: Panel }>()
const error = ref('')
const notice = ref('')
const efforts: Record<string, string> = {
  none: 'Nenhum', minimal: 'Mínimo', low: 'Baixo', medium: 'Médio', high: 'Alto', xhigh: 'Muito alto',
  max: 'Máximo', ultra: 'Ultra', persistent: 'Persistente',
}
const selected = computed(() => status.value?.models.find(model => model.id === (draft.model || status.value?.defaultModel)))
const unavailableEffort = computed(() => draft.effort !== null && !selected.value?.efforts.includes(draft.effort))
const tiers = computed(() => selected.value?.serviceTiers ?? [])
const dirty = computed(() => {
  const saved = status.value?.settings
  return saved && (Object.keys(defaults) as (keyof CodexSettings)[]).some(key => draft[key] !== (saved[key] ?? defaults[key]))
})
const canOpen = computed(() => status.value?.ready && !dirty.value && !busy.value)
const managed = computed(() => !!status.value?.managedVersion)
const diagnosis = computed(() => {
  if (status.value?.source === 'missing') return 'Codex CLI não encontrado'
  if (!status.value?.version) return 'Versão não confirmada'
  if (!status.value?.authenticated) return 'Login necessário'
  return status.value.ready ? 'Pronto para usar' : 'Configuração pendente'
})

async function run(label: string, task: () => Promise<void>, panel: Panel = 'installation') {
  if (busy.value) return
  busy.value = { label, panel }
  error.value = notice.value = ''
  warning.value = false
  try {
    await task()
  } catch (e) {
    error.value = errorMessage(e)
  } finally {
    busy.value = undefined
  }
}

/** A versão publicada é independente dos ajustes de execução em edição. */
function apply(data: CodexStatus, saved = false) {
  if (saved || !dirty.value) Object.assign(draft, defaults, data.settings)
  const changed = data.installationId !== status.value?.installationId
  status.value = data
  if (!saved || changed) {
    usageRevision.value++
    available.value = ''
    void checkRelease(false)
  }
}

function refresh() {
  return run('Recarregando o painel…', async () => {
    const opened = !!status.value
    apply(await codex.diagnose())
    if (opened) notice.value = 'Painel recarregado.'
  })
}

async function checkRelease(manual: boolean) {
  const id = ++consultId
  const current = status.value
  checking.value = false
  if (!current?.version) {
    if (manual) error.value = 'Recarregue o painel para identificar a versão instalada antes de comparar.'
    return
  }
  if (manual) {
    warning.value = false
    error.value = notice.value = ''
  }
  checking.value = true
  try {
    const { version } = await codex.release(current.installationId)
    if (id !== consultId) return
    available.value = version
    if (manual) {
      warning.value = isNewer(version, current.version)
      notice.value = warning.value ? 'Atualização disponível · v' + version : 'A instalação está atualizada · v' + current.version
    }
  } catch (e) {
    if (id !== consultId) return
    available.value = ''
    if (manual) error.value = errorMessage(e)
  } finally {
    if (id === consultId) checking.value = false
  }
}

function manage() {
  error.value = notice.value = ''
  void installations.value?.open()
}

function selectedInstallation(data: CodexStatus) {
  warning.value = false
  notice.value = 'Instalação selecionada.'
  apply(data)
}

function upgrade() {
  if (!status.value) return
  consultId++
  checking.value = false
  error.value = notice.value = ''
  void operation.value?.open('upgrade', available.value, status.value)
}

function accountChanged(data: CodexStatus) {
  warning.value = false
  error.value = ''
  notice.value = data.authenticated ? 'Conta do Codex conectada.' : 'Sessão do Codex encerrada.'
  apply(data)
}

function usageResult(message: string, failed: boolean) {
  warning.value = false
  error.value = failed ? message : ''
  notice.value = failed ? '' : message
}

function save() {
  if (!dirty.value) {
    warning.value = false
    error.value = ''
    notice.value = 'As configurações já estão salvas.'
    return
  }
  run('Salvando configurações…', async () => {
    apply(await codex.save({ ...draft }), true)
    notice.value = 'Configurações salvas.'
  }, 'preferences')
}

function cancel() {
  if (status.value) Object.assign(draft, defaults, status.value.settings)
  error.value = notice.value = ''
}

watch(dirty, value => emit('dirty', !!value))
watch(busy, value => emit('busy', !!value))
onMounted(refresh)
</script>

<template>
  <ContentLoading v-if="!status && !error" label="Carregando configurações do Codex CLI…" />
  <div v-else-if="!status" role="alert" class="loading">
    {{ error }}
    <button class="action" @click="refresh">Recarregar</button>
  </div>
  <div v-else class="settings-content">
    <div class="settings-scroll">
      <div class="settings-page">
        <div class="panels">
          <section class="settings-card installation" aria-label="Diagnóstico">
            <ContentLoading v-if="busy?.panel === 'installation'" overlay :label="busy.label" />
            <header>
              <h2>Instalação</h2>
              <strong class="state" :class="{ ready: status.ready }">
                <component :is="status.ready ? CircleCheck : CircleAlert" :size="16" />
                {{ diagnosis }}
              </strong>
            </header>
            <dl :inert="!!busy">
              <template v-if="status.source !== 'missing'">
                <div><dt>Versão</dt><dd>{{ status.version ? 'v' + status.version : 'Desconhecida' }}</dd></div>
                <div class="available">
                  <dt>Versão disponível</dt>
                  <dd :aria-busy="checking">
                    <span>{{ available ? 'v' + available : checking ? '…' : 'Indisponível' }}</span>
                    <button class="icon check-version" type="button" title="Verificar atualização" aria-label="Verificar atualização"
                      :disabled="checking || !!busy" @click="checkRelease(true)">
                      <RefreshCw :size="16" aria-hidden="true" />
                    </button>
                    <button class="icon download" type="button" title="Atualizar versão" aria-label="Atualizar versão"
                      aria-haspopup="dialog" @click="upgrade">
                      <Download :size="17" aria-hidden="true" />
                    </button>
                  </dd>
                </div>
                <div><dt>Origem</dt><dd>{{ managed ? 'Cópia do MadHive' : status.sharedExecutable ? 'Compartilhada' : 'Sistema' }}</dd></div>
                <div class="authentication">
                  <dt>Autenticação</dt>
                  <dd>
                    <span>{{ status.authenticated ? status.email || 'Conta sem e-mail disponível' : 'Sem sessão' }}</span>
                    <button class="icon" :title="status.authenticated ? 'Sair do Codex CLI' : 'Entrar no Codex CLI'"
                      :aria-label="status.authenticated ? 'Sair do Codex CLI' : 'Entrar no Codex CLI'"
                      aria-haspopup="dialog" @click="account?.open()">
                      <component :is="status.authenticated ? LogOut : LogIn" :size="17" aria-hidden="true" />
                    </button>
                  </dd>
                </div>
                <div v-if="status.executable" class="executable">
                  <dt>Executável</dt>
                  <dd class="location"><ExecutablePath :path="status.executable" /></dd>
                </div>
              </template>
              <div v-if="status.workspace" class="executable">
                <dt>Workspace</dt>
                <dd class="location"><ExecutablePath :path="status.workspace" /></dd>
              </div>
            </dl>
            <p v-if="status.source === 'missing'">Abra Gerenciar instalações para instalar ou selecionar o Codex CLI no servidor.</p>
            <p v-else-if="!status.version">Confira o executável e recarregue o painel.</p>
            <p v-else-if="status.authenticated && !status.ready">Confira o modelo, o esforço e a velocidade ou restaure os padrões.</p>
            <div class="tools action-row">
              <button class="action" :disabled="!!busy" @click="refresh">
                <RefreshCw :size="15" /> Recarregar
              </button>
              <button class="action" aria-haspopup="dialog" :disabled="!!busy" @click="manage">Gerenciar instalações</button>
            </div>
          </section>
          <CodexUsage :status="status" :revision="usageRevision" @result="usageResult" />
          <form id="codex-options" class="settings-card" @submit.prevent="save" @input="notice = ''">
            <ContentLoading v-if="busy?.panel === 'preferences'" overlay :label="busy.label" />
            <h2>Padrões de conversa com especialistas</h2>
            <fieldset :disabled="!!busy">
              <label class="field model">
                <span>Modelo <small v-if="!draft.model && status.defaultModel">· {{ status.defaultModel }}</small></span>
                <select v-model="draft.model" @change="draft.effort = draft.serviceTier = null">
                  <option :value="null">Padrão</option>
                  <option v-if="draft.model && !selected" :value="draft.model" disabled>{{ draft.model }} (indisponível)</option>
                  <option v-for="model in status.models" :key="model.id" :value="model.id">{{ model.label }}</option>
                </select>
              </label>
              <label class="field">Esforço de raciocínio
                <select v-model="draft.effort" :disabled="!selected?.efforts.length && !unavailableEffort">
                  <option :value="null">Padrão{{ selected?.defaultEffort ? ' · ' + (efforts[selected.defaultEffort] ?? selected.defaultEffort) : '' }}</option>
                  <option v-if="unavailableEffort" :value="draft.effort" disabled>{{ draft.effort }} (indisponível)</option>
                  <option v-for="effort in selected?.efforts" :key="effort" :value="effort">{{ efforts[effort] ?? effort }}</option>
                </select>
              </label>
              <label class="field">Velocidade
                <select v-model="draft.serviceTier">
                  <option :value="null">Padrão</option>
                  <option v-if="draft.serviceTier && !tiers.some(t => t.id === draft.serviceTier)" :value="draft.serviceTier" disabled>{{ draft.serviceTier }} (indisponível)</option>
                  <option v-for="tier in tiers" :key="tier.id" :value="tier.id">{{ tier.label }}</option>
                </select>
              </label>
              <label class="field">Comentários
                <select v-model="draft.showComments">
                  <option :value="false">Desativados</option>
                  <option :value="true">Ativados</option>
                </select>
              </label>
              <label class="field">Resumo do raciocínio
                <select v-model="draft.reasoningSummary">
                  <option value="none">Desativado</option>
                  <option value="auto">Automático</option>
                  <option value="concise">Conciso</option>
                  <option value="detailed">Detalhado</option>
                </select>
              </label>
              <label class="field">Execução
                <select v-model="draft.showExecution">
                  <option :value="false">Desativada</option>
                  <option :value="true">Ativada</option>
                </select>
              </label>
              <label class="field">Tempo limite de execução (s)
                <input v-model.number="draft.timeout" type="number" min="15" max="120" step="1" required />
              </label>
            </fieldset>
          </form>
        </div>
      </div>
    </div>
    <FloatingNotice :message="error || notice" :error="!!error" :warning="warning" @dismiss="error = notice = ''">
      <button v-if="error" class="action" @click="refresh">Recarregar</button>
    </FloatingNotice>
  </div>
  <footer v-if="status" class="settings-actions">
    <a v-if="pilot && canOpen" class="action" href="/discovery" target="_blank" rel="noopener">
      Abrir Discovery com Codex <ExternalLink :size="14" />
    </a>
    <button v-else-if="pilot" class="action" @click="error = dirty ? 'Salve as alterações antes de abrir o Discovery.' : 'Verifique a instalação e a conta do Codex antes de abrir o Discovery.'">Abrir Discovery com Codex <ExternalLink :size="14" /></button>
    <div class="action-row">
      <button v-if="dirty" class="action" :disabled="!!busy" @click="cancel">Cancelar</button>
      <button class="action primary" type="submit" form="codex-options" :disabled="!!busy">Salvar alterações</button>
    </div>
  </footer>

  <template v-if="status">
    <CodexInstallations ref="installations" :status="status" @selected="selectedInstallation"
      @install="operation?.open('install', $event, status)" />
    <CodexAccount ref="account" :status="status" @changed="accountChanged" />
    <CodexOperation ref="operation" @available="available = $event" @done="apply" @back="installations?.open(false)" />
  </template>
</template>

<style scoped>
.installation header, .state, h2 {
  display: flex; gap: var(--space-2); align-items: center;
}
.installation header { justify-content: space-between }
.state {
  margin-left: auto; color: var(--accent); background: var(--wash);
  font-weight: 600; font-size: var(--font-size-sm); padding: var(--space-1-5) var(--space-3); border-radius: 2rem;
}
.ready { color: var(--green); background: color-mix(in srgb, var(--green) 10%, var(--paper)) }
.panels { display: grid; grid-template-columns: minmax(0, 1.1fr) minmax(0, 1fr); gap: var(--panel-gap) }
.installation { display: flex; flex-direction: column; gap: var(--space-4); overflow-wrap: anywhere }
dl, dd { margin: 0 }
dl > div {
  display: flex; gap: var(--space-2); justify-content: space-between; flex-wrap: wrap;
  padding: var(--space-2-5) 0; border-bottom: 1px solid var(--line);
}
dt { color: var(--muted) }
dd { font-weight: 550 }
.executable { flex-wrap: nowrap }
.location { flex: 1; min-width: 0 }

.tools { margin-top: auto }
.authentication, .available { align-items: center; padding-block: 0; min-height: calc(var(--control-sm) + var(--space-2)); flex-wrap: nowrap }
.authentication dd, .available dd { display: flex; align-items: center; justify-content: flex-end; min-width: 0; gap: var(--space-1) }
.available dd span { font-variant-numeric: tabular-nums; margin-right: var(--space-1) }
.authentication .icon, .available .icon { color: var(--sub) }
.check-version:disabled { cursor: default }
@media (pointer: coarse) {
  .authentication .icon, .available .icon { width: 36px; height: 40px }
}
@media (prefers-reduced-motion: no-preference) {
  .available [aria-busy="true"] .check-version svg { animation: refresh-spin .9s linear infinite }
}
fieldset {
  min-width: 0; border: 0; margin: var(--space-5) 0 0; padding: 0;
  display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-4);
}
.authentication dd span { min-width: 0; overflow-wrap: anywhere }
fieldset .field { align-content: end; grid-template-columns: minmax(0, 1fr) }
.model small { overflow-wrap: anywhere }
fieldset select { text-overflow: ellipsis }
#codex-options { grid-column: 1 / -1; container-type: inline-size }
@container stage (min-width: 47rem) {
  .settings-content .settings-page { padding-block: var(--space-4) }
  .panels { row-gap: var(--space-4) }
  .panels .settings-card { padding-block: var(--space-4) }
  .installation { gap: var(--space-3) }
}
@container (min-width: 37rem) {
  fieldset { grid-template-columns: repeat(3, minmax(0, 1fr)) }
}
@container (min-width: 54rem) {
  fieldset { grid-template-columns: repeat(4, minmax(0, 1fr)) }
}
@container (max-width: 31rem) {
  fieldset .field:last-child { grid-column: 1 / -1 }
}
@container (max-width: 19rem) {
  fieldset { grid-template-columns: minmax(0, 1fr) }
}
select:disabled, input:disabled { color: var(--muted); background: var(--surface) }
@container stage (max-width: 58rem) {
  .installation .action { padding-inline: var(--space-1-5) }
}
@container stage (max-width: 47rem) {
  .panels { grid-template-columns: minmax(0, 1fr) }
}
@container stage (max-width: 31rem) {
  .state { font-size: var(--font-size-xs); padding: var(--space-1) var(--space-2); gap: var(--space-1) }
  .panels { gap: var(--space-2) }
  .panels .settings-card { padding-block: var(--space-2-5) }
  .installation { gap: var(--space-2) }
  .installation .action { padding-inline: var(--space-2) }
  dl > .authentication, dl > .available { padding-block: 0 }
  dl > div { padding-block: var(--space-1) }
  fieldset { gap: var(--space-2) var(--space-3); margin-top: var(--space-2); align-items: end }
}
@container stage (max-width: 23rem) {
  fieldset { grid-template-columns: minmax(0, 1fr) }
}
</style>
