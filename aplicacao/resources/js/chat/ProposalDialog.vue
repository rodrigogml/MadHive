<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, shallowRef } from 'vue'
import { Check, ChevronDown, CircleAlert, CircleCheck, Info, Network, RefreshCw, X } from '@lucide/vue'
import { iconFor } from '../iconography/symbols'
import ContentLoading from '../workspace/ContentLoading.vue'
import FloatingNotice from '../workspace/FloatingNotice.vue'
import { useChat, type ProposalComparison } from './store'

const actions = {
  approved: {
    title: 'Aprovar a nova pergunta?',
    note: 'A aprovação registra esta redação exata. O cartão continuará como está até a publicação.',
    button: 'Confirmar aprovação',
  },
  declined: {
    title: 'Recusar a proposta?',
    note: 'A recusa encerra esta proposta. A conversa e o cartão serão preservados.',
    button: 'Confirmar recusa',
  },
  publish: {
    title: 'Publicar a nova pergunta?',
    note: 'A publicação substitui a pergunta atual do cartão no catálogo corporativo pela redação aprovada.',
    button: 'Confirmar publicação',
  },
}

const CompareIcon = iconFor('compare-proposal')
const AdjustIcon = iconFor('review')
const chat = useChat()
const dialog = ref<HTMLDialogElement>()
const heading = ref<HTMLHeadingElement>()
const comparison = shallowRef<ProposalComparison>()
const confirm = ref<keyof typeof actions>()
const loading = ref(false)
const saving = ref(false)
const failure = ref('')
const notice = ref('')
let request: AbortController | undefined
let responseId: string

const replacement = computed(() => {
  const changes = comparison.value?.proposal.changes
  if (changes?.length !== 1 || typeof changes[0].proposal === 'string') return
  return changes[0].proposal.question
})
const publication = computed(() => comparison.value?.decision?.publication)
const interrupted = computed(() => comparison.value?.decision?.pending && !publication.value)
const canPublish = computed(() => comparison.value?.decision?.state === 'approved'
  && (comparison.value.current || interrupted.value) && !publication.value && !!replacement.value)
const statusAt = computed(() => publication.value?.at ?? comparison.value?.decision?.at)
const statusDate = computed(() => statusAt.value &&
  new Date(statusAt.value).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' }))

async function open(id: string) {
  if (saving.value) return
  request?.abort()
  request = new AbortController()
  const { signal } = request
  responseId = id
  comparison.value = undefined
  confirm.value = undefined
  failure.value = notice.value = ''
  loading.value = true
  dialog.value?.showModal()
  try {
    const result = await chat.compareProposal(id, signal)
    if (!signal.aborted) comparison.value = result
  } catch (e) {
    if (!signal.aborted) failure.value = (e as Error).message
  } finally {
    if (!signal.aborted) loading.value = false
  }
}

function close() {
  if (saving.value) return
  request?.abort()
  dialog.value?.close()
}

function switchView(state?: keyof typeof actions) {
  if (saving.value) return
  confirm.value = state
  notice.value = ''
  nextTick(() => heading.value?.focus({ preventScroll: true }))
}

function adjust() {
  if (!comparison.value) return
  try {
    chat.prepareAdjustment(responseId, comparison.value)
    close()
  } catch (e) {
    notice.value = (e as Error).message
  }
}

async function commit() {
  if (!comparison.value || !confirm.value || saving.value) return
  const action = confirm.value
  if (action === 'publish' && !canPublish.value) return
  const { comparisonId } = comparison.value
  saving.value = true
  notice.value = ''
  try {
    comparison.value = action === 'publish'
      ? await chat.publishProposal(responseId, comparisonId)
      : await chat.decideProposal(responseId, comparisonId, action)
    confirm.value = undefined
  } catch (e) {
    // A resposta pode ter se perdido após a gravação. Confira o estado antes de oferecer outra tentativa.
    saving.value = false
    await open(responseId)
    const recorded = action === 'publish' ? publication.value : comparison.value?.decision
    if (dialog.value?.open && comparison.value && !recorded) notice.value = (e as Error).message
  } finally {
    saving.value = false
    nextTick(() => heading.value?.focus({ preventScroll: true }))
  }
  if (action === 'publish' && comparison.value && publication.value && replacement.value) {
    window.dispatchEvent(new CustomEvent('madhive:card-published', {
      detail: { id: comparison.value.card.id, question: replacement.value, revision: publication.value.revision },
    }))
  }
}

onBeforeUnmount(() => request?.abort())
defineExpose({ open })
</script>

<template>
  <dialog ref="dialog" class="workspace-dialog" aria-labelledby="proposal-title"
    @keydown.esc.stop @cancel.prevent="confirm ? switchView() : close()" @click.self="close">
    <header>
      <CompareIcon class="accent" :size="21" aria-hidden="true" />
      <h2 id="proposal-title" ref="heading" tabindex="-1">{{ confirm ? actions[confirm].title : 'Comparar proposta' }}</h2>
      <button type="button" class="icon" aria-label="Fechar comparação" @click="close"><X :size="19" /></button>
    </header>
    <ContentLoading v-if="loading" class="loading-state" label="Carregando comparação…" />
    <div v-else-if="failure" class="failed" role="alert">
      <CircleAlert :size="22" />
      <p>{{ failure }}</p>
      <button class="action" type="button" @click="open(responseId)"><RefreshCw :size="16" /> Tentar novamente</button>
    </div>
    <template v-else-if="comparison">
      <div :key="confirm ?? comparison.decision?.state ?? 'review'" class="body">
        <div class="identity">
          <h3>{{ comparison.card.title }}</h3>
          <code>{{ comparison.card.id }}</code>
        </div>
        <div v-if="comparison.decision" class="decision" :class="comparison.decision.state" role="status">
          <CircleCheck v-if="comparison.decision.state === 'approved'" :size="17" />
          <X v-else :size="17" />
          <strong v-if="publication">Publicada</strong>
          <strong v-else-if="interrupted">Aprovada · confirmação pendente</strong>
          <strong v-else>{{ comparison.decision.state === 'approved' ? 'Aprovada · publicação pendente' : 'Recusada' }}</strong>
          <time :datetime="statusAt">{{ statusDate }}</time>
        </div>
        <p v-if="interrupted" class="note warning">
          <CircleAlert :size="17" /> A confirmação da publicação foi interrompida. Retome para conferir o catálogo e concluir o registro.
        </p>
        <p v-else-if="!comparison.current && !publication" class="note warning">
          <CircleAlert :size="17" /> O cartão ou seus vínculos mudaram. Para revisar a versão atual, abra o cartão novamente.
        </p>
        <div class="columns">
          <section class="original">
            <h4 v-if="comparison.card.intent">Objetivo do cartão</h4>
            <h4 v-else>{{ confirm === 'publish' && !interrupted ? 'Pergunta atual' : 'Pergunta original' }}</h4>
            <p>{{ comparison.card.question ?? comparison.card.intent }}</p>
          </section>
          <section class="suggestion">
            <h4 v-if="confirm === 'publish'">Pergunta após a publicação</h4>
            <h4 v-else-if="publication">Pergunta publicada</h4>
            <h4 v-else>{{ replacement ? 'Pergunta proposta' : 'Recomendação da Hexa' }}</h4>
            <p v-if="replacement">{{ replacement }}</p>
            <template v-else>
              <p v-for="(change, index) in comparison.proposal.changes" :key="index">{{ change.proposal }}</p>
            </template>
          </section>
        </div>
        <p v-if="confirm" class="note">
          <Info :size="17" />
          {{ confirm === 'publish' && interrupted
            ? 'O MadHive vai conferir a pergunta no catálogo corporativo e concluir a publicação da redação aprovada.'
            : actions[confirm].note }}
        </p>
        <template v-else>
          <p v-if="!replacement && !comparison.decision && comparison.current" class="note">
            <Info :size="17" /> Esta recomendação está em texto livre. Solicite ajustes para que a Hexa indique a pergunta exata a aprovar.
          </p>
          <section class="consumers">
            <h4><Network :size="16" aria-hidden="true" /> Onde o cartão é usado</h4>
            <div v-for="use in comparison.consumers" :key="use.work + use.path" class="consumer">
              <span>{{ use.title }}</span><code>{{ use.path }}</code>
            </div>
            <p v-if="!comparison.consumers.length">Nenhum vínculo com repertórios nesta revisão.</p>
          </section>
          <details>
            <summary>Justificativa e impacto <ChevronDown :size="16" aria-hidden="true" /></summary>
            <section v-for="(change, index) in comparison.proposal.changes" :key="index" class="explanation">
              <strong v-if="comparison.proposal.changes.length > 1">Recomendação {{ index + 1 }}</strong>
              <p>{{ change.rationale }}</p>
              <h4>Impacto</h4><p>{{ change.impact }}</p>
              <h4>Evidências</h4>
              <ul><li v-for="id in change.evidence" :key="id"><code>{{ id }}</code></li></ul>
            </section>
          </details>
        </template>
      </div>
      <footer class="action-row" :inert="saving">
        <template v-if="confirm">
          <button type="button" class="action quiet" @click="switchView()">Voltar</button>
          <button type="button" class="action" :class="confirm === 'declined' ? 'danger' : 'primary'" @click="commit">
            {{ actions[confirm].button }}
          </button>
        </template>
        <template v-else-if="comparison.decision">
          <button type="button" class="action" @click="close">Fechar</button>
          <button v-if="canPublish" type="button" class="action primary" @click="switchView('publish')">
            {{ interrupted ? 'Retomar publicação' : 'Publicar' }}
          </button>
        </template>
        <template v-else>
          <button type="button" class="action danger" @click="switchView('declined')">Recusar</button>
          <button v-if="comparison.current" type="button" class="action" @click="adjust">
            <AdjustIcon :size="16" aria-hidden="true" /> Solicitar ajustes
          </button>
          <button v-if="comparison.current && replacement" type="button" class="action primary" @click="switchView('approved')">
            <Check :size="17" aria-hidden="true" /> Aprovar
          </button>
          <button v-if="!comparison.current" type="button" class="action" @click="close">Fechar</button>
        </template>
      </footer>
    </template>
    <ContentLoading v-if="saving" :label="confirm === 'publish' ? 'Publicando pergunta…' : 'Registrando decisão…'" overlay />
    <FloatingNotice :message="notice" error @dismiss="notice = ''" />
  </dialog>
</template>

<style scoped>
dialog {
  --inset: var(--space-5);
  width: min(49rem, 94vw); max-height: 90dvh; overflow: hidden; padding: 0;
  overflow-wrap: anywhere; font-size: var(--font-size-sm); line-height: 1.55; text-align: start;
}
dialog[open] { display: flex; flex-direction: column }
header, footer { padding: var(--space-3) var(--inset); background: var(--surface); flex: none }
header, .identity, .decision, .consumer, summary, h4 { display: flex; align-items: center; gap: var(--space-2) }
header { border-bottom: 1px solid var(--line) }
header button { margin-inline-start: auto }
header h2 { font-size: var(--font-size-md); outline: none; letter-spacing: -.025em }
footer { border-top: 1px solid var(--line) }
.body { min-height: 0; overflow: auto; overscroll-behavior: contain; padding: var(--inset) }
.identity, .decision, .consumer { flex-wrap: wrap; row-gap: var(--space-1) }
.identity { margin-bottom: var(--space-3); gap: var(--space-3) }
h3 { font-size: var(--font-size-xl); line-height: 1.3; letter-spacing: -.03em }
h4 { font-size: var(--font-size-sm); margin: 0; line-height: 1.45; font-weight: 630 }
code, time { font-size: var(--font-size-xs); color: var(--muted) }
code { font-family: var(--mono) }
p { margin: 0; color: var(--sub) }
.columns { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-3) }
.columns section {
  padding: var(--space-4); background: var(--surface); border: 1px solid var(--line);
  border-radius: var(--radius-lg); min-width: 0;
}
.columns p { margin-top: var(--space-2); font-size: var(--font-size-base); color: var(--text); white-space: pre-wrap }
.columns p + p { padding-top: var(--space-2); border-top: 1px solid var(--line) }
.original h4 { color: var(--sub) }
.columns .suggestion { border-color: var(--focus-border); background: var(--wash) }
.accent, .suggestion h4, .warning, .note svg { color: var(--accent) }
.note { display: flex; align-items: flex-start; gap: var(--space-2); margin-top: var(--space-3) }
.note svg { margin-top: calc(2 * var(--space-unit)) }
.decision, .warning { margin: 0 0 var(--space-3) }
.decision { color: var(--sub) }
.decision.approved svg { color: var(--green) }
.consumers { margin-block: var(--space-4) }
.consumer { justify-content: space-between; margin-top: var(--space-2); color: var(--sub) }
details { border-top: 1px solid var(--line) }
summary { list-style: none; justify-content: space-between; cursor: pointer; padding-top: var(--space-3); font-weight: 600 }
summary::-webkit-details-marker { display: none }
details[open] summary svg { transform: rotate(180deg) }
.explanation { margin-top: var(--space-2) }
.explanation h4 { margin-top: var(--space-3) }
ul { margin: 0; padding-inline-start: var(--space-4) }
.loading-state, .failed { min-height: min(16rem, 42dvh) }
.failed { display: grid; gap: var(--space-3); overflow: auto; justify-items: center; align-content: center; padding: var(--inset) }
@media (max-width: 40rem) {
  dialog { --inset: var(--space-3-5); max-height: 93dvh }
  .columns { grid-template-columns: minmax(0, 1fr); gap: var(--space-2) }
  .columns section { padding: var(--space-3) }
  footer.action-row { gap: var(--space-1-5); padding-inline: var(--space-2-5) }
  footer .action { padding-inline: var(--space-2) }
}
@media (max-width: 26rem) {
  footer .action svg { display: none }
}
</style>
