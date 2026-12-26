<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import ContentLoading from '../workspace/ContentLoading.vue'
import { codex, errorMessage, type CodexStatus, type CodexUsageReport, type RenewalCredit, type UsageBucket, type UsageWindow } from './api'

const props = defineProps<{ status: CodexStatus; revision: number }>()
const emit = defineEmits<{ result: [message: string, failed: boolean] }>()
const loading = ref(false)
const report = ref<CodexUsageReport>()
const data = computed(() => report.value?.status === 'available' ? report.value : undefined)
const dialog = ref<HTMLDialogElement>()
const selected = ref<RenewalCredit>()
const redeeming = ref(false)
const percent = new Intl.NumberFormat('pt-BR', { style: 'percent', maximumFractionDigits: 1 })
const localTime = new Intl.DateTimeFormat('pt-BR', { dateStyle: 'short', timeStyle: 'short' })
const reasons: Record<string, string> = {
  spend_control: 'O limite de gastos do Codex foi atingido.',
  weekly_limit: 'A janela semanal do Codex está esgotada.',
  window_limit: 'Uma janela de uso do Codex está esgotada.',
  workspace_owner_credits_depleted: 'Os créditos do workspace se esgotaram.',
  workspace_member_credits_depleted: 'Os créditos do membro do workspace se esgotaram.',
  workspace_owner_usage_limit_reached: 'O limite de uso do workspace foi atingido.',
  workspace_member_usage_limit_reached: 'O limite de uso do membro do workspace foi atingido.',
  unknown: 'O Codex informou um bloqueio sem especificar o motivo.',
}
const groups = computed(() => (data.value?.buckets ?? []).filter(group =>
  group.windows.length || group.block_reason || credits(group)))
const message = computed(() => {
  switch (report.value?.status) {
    case 'signed_out': return 'Conecte a conta ChatGPT no Codex para consultar a franquia.'
    case 'unsupported': return 'A conta ou a versão do Codex não oferece esta consulta.'
    case 'unavailable': return 'Limites do Codex indisponíveis.'
    case 'available':
      if (report.value.ordinary_usage_allowed === false) return reasons[report.value.ordinary_usage_block_reason || 'unknown']
      return groups.value.length ? '' : 'O Codex não informou janelas de uso.'
    default: return ''
  }
})
const resetReason = computed(() => {
  if (data.value?.reset_credits?.[0]?.selection) return ''
  return data.value?.reset_block_reason || (data.value?.reset_window_exhausted
    ? 'O Codex não confirmou que o primeiro cupom pode ser usado.'
    : 'Os cupons podem ser usados quando uma janela da franquia se esgota.')
})

function duration(item: UsageWindow) {
  const minutes = item.duration_minutes
  if (!minutes) return item.kind === 'secondary' ? 'Limite secundário' : 'Limite principal'
  if (minutes % 1440 === 0) return 'Janela de ' + minutes / 1440 + (minutes === 1440 ? ' dia' : ' dias')
  return 'Janela de ' + (minutes % 60 === 0 ? minutes / 60 + ' h' : minutes + ' min')
}

function credits(group: UsageBucket) {
  if (group.unlimited_credits) return 'Créditos adicionais ilimitados.'
  if (group.credit_balance != null) return 'Saldo de créditos adicionais de ' + group.credit_balance.replace('.', ',') + '.'
  if (group.has_credits) return 'Créditos adicionais disponíveis. Saldo não informado.'
  return group.has_credits === false ? 'Sem créditos adicionais disponíveis.' : ''
}

let request = 0
async function read() {
  const id = ++request
  if (!props.status.authenticated || !props.status.version) {
    loading.value = false
    report.value = { status: props.status.version ? 'signed_out' : 'unsupported' }
    return
  }
  loading.value = true
  try {
    const next = await codex.usage(props.status.installationId)
    if (id === request) report.value = next
  } catch {
    if (id === request) report.value = { status: 'unavailable' }
  } finally {
    if (id === request) loading.value = false
  }
}

function open(coupon: RenewalCredit) {
  selected.value = coupon
  dialog.value?.showModal()
}

async function redeem() {
  const selection = selected.value?.selection
  if (redeeming.value || !selection) return
  redeeming.value = true
  try {
    const result = await codex.redeem(props.status.installationId, selection)
    emit('result', result.message, false)
  } catch (e) {
    emit('result', errorMessage(e), true)
  } finally {
    redeeming.value = false
    dialog.value?.close()
    selected.value = undefined
    void read()
  }
}

watch(() => props.revision, () => {
  dialog.value?.close()
  selected.value = undefined
  void read()
}, { immediate: true })
onBeforeUnmount(() => { request++ })
</script>

<template>
  <section class="settings-card usage" aria-labelledby="usage-title" :aria-busy="loading">
    <h2 id="usage-title">Consumo e franquia do Codex</h2>
    <ContentLoading v-if="loading" overlay label="Consultando limites do Codex…" />
    <div class="details" :inert="loading">
      <p v-if="message" role="status">{{ message }}</p>
      <div v-if="report?.status === 'unavailable'" class="action-row">
        <button class="action" type="button" @click="read">Tentar novamente</button>
      </div>
      <div v-for="(group, index) in groups" :key="index" class="bucket">
        <h3 v-if="group.plan || groups.length > 1 || group.name !== 'Codex'">{{ [group.name, group.plan].filter(Boolean).join(' · ') }}</h3>
        <div v-if="group.windows.length" class="windows">
          <div v-for="item in group.windows" :key="item.kind" class="period">
            <div class="caption">
              <span>{{ duration(item) }}</span>
              <strong>{{ item.used_percent == null ? 'Uso não informado' : percent.format(item.used_percent / 100) + ' usado' }}</strong>
            </div>
            <meter v-if="item.used_percent != null" :aria-label="duration(item)" min="0" max="100"
              :value="Math.min(100, item.used_percent)" :class="{ exhausted: item.used_percent >= 100 }"></meter>
            <small v-if="item.resets_at != null">Renova em <time :datetime="new Date(item.resets_at * 1000).toISOString()">{{ localTime.format(item.resets_at * 1000) }}</time></small>
          </div>
        </div>
        <p v-if="group.block_reason && group.block_reason !== data?.ordinary_usage_block_reason">{{ reasons[group.block_reason] }}</p>
        <p v-if="credits(group)">{{ credits(group) }}</p>
      </div>
      <template v-if="data?.reset_credits?.length">
        <p v-if="resetReason" class="reason">{{ resetReason }}</p>
        <ul aria-label="Cupons de renovação">
          <li v-for="(credit, index) in data.reset_credits" :key="index">
            <div>
              <strong>{{ credit.title }}</strong>
              <small v-if="!credit.expiry_known">Vencimento não informado</small>
              <small v-else-if="credit.expires_at == null">Sem vencimento</small>
              <small v-else>Vence em {{ localTime.format(credit.expires_at * 1000) }}</small>
            </div>
            <button v-if="index === 0" type="button" class="action" aria-haspopup="dialog" @click="open(credit)">Usar</button>
          </li>
        </ul>
      </template>
      <p v-else-if="data?.available_reset_credits && !data.reset_credits">
        O Codex informou {{ data.available_reset_credits }} {{ data.available_reset_credits === 1 ? 'cupom' : 'cupons' }} sem detalhes individuais.
      </p>
    </div>
    <dialog ref="dialog" class="confirm" aria-labelledby="renew-title" @cancel="redeeming && $event.preventDefault()">
      <h2 id="renew-title">{{ selected?.selection ? 'Usar cupom de renovação?' : 'Cupom indisponível' }}</h2>
      <div v-if="redeeming" class="progress"><ContentLoading label="Resgatando cupom de renovação…" /></div>
      <template v-else>
        <p v-if="selected?.selection">Ao confirmar, você consome o cupom <strong>{{ selected.title }}</strong> para renovar a franquia do Codex. O resgate é irreversível.</p>
        <p v-else>{{ resetReason }}</p>
        <footer>
          <button class="action" autofocus @click="dialog?.close()">{{ selected?.selection ? 'Cancelar' : 'Fechar' }}</button>
          <button v-if="selected?.selection" class="action primary" @click="redeem">Confirmar resgate</button>
        </footer>
      </template>
    </dialog>
  </section>
</template>

<style scoped>
.usage { min-height: 10rem; overflow-wrap: anywhere }
.details, .bucket, .windows, .period { display: grid; min-width: 0 }
.details { gap: var(--space-4); margin-top: var(--space-4) }
.bucket { gap: var(--space-2) }
h3 { font-size: var(--font-size-base); font-weight: 600 }
.windows { gap: var(--space-2-5); grid-template-columns: repeat(auto-fit, minmax(min(100%, 12rem), 1fr)) }
.period {
  gap: var(--space-2); padding: var(--space-3); color: var(--sub); font-size: var(--font-size-sm);
  background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-md);
}
.caption, li { display: flex; align-items: center; justify-content: space-between; gap: var(--space-2) }
.caption { flex-wrap: wrap; row-gap: var(--space-1) }
strong { font-weight: 600; font-variant-numeric: tabular-nums; color: var(--text) }
meter { --fill: var(--primary); width: 100%; height: var(--space-1-5); appearance: none; background: var(--edge); border: 0; border-radius: 1rem; overflow: hidden }
meter.exhausted { --fill: var(--red) }
meter::-webkit-meter-bar { height: 100%; background: var(--edge); border: 0 }
meter::-webkit-meter-optimum-value { background: var(--fill) }
meter::-moz-meter-bar { background: var(--fill) }
p, small, ul { margin: 0 }
small, .details p { color: var(--muted); font-size: var(--font-size-sm); line-height: 1.5 }
.period small { font-size: var(--font-size-xs) }
.details .reason { padding: var(--space-2-5) var(--space-3); border-radius: var(--radius-md); color: var(--accent); background: var(--wash) }
ul { padding: 0; list-style: none }
li { padding-block: var(--space-2); border-top: 1px solid var(--line) }
li small { display: block; margin-top: var(--space-1) }
.progress { display: flex; min-height: 8rem }
</style>
