<script setup lang="ts">
import { nextTick, onMounted, ref, watch } from 'vue'
import { Check, CircleAlert } from '@lucide/vue'
import portrait from '../../../../specialists/knowledge/mh-hexa-knowledge-curator/profile.png'
import { fileIconFor, iconFor } from '../iconography/symbols'
import ContentLoading from '../workspace/ContentLoading.vue'
import CardAttachment from './CardAttachment.vue'
import ProposalDialog from './ProposalDialog.vue'
import { useChat, type Message } from './store'

const props = defineProps<{ active: boolean }>()
const CreatorIcon = iconFor('creator')
const ProposalIcon = iconFor('review-proposal')
const CompareIcon = iconFor('compare-proposal')
const chat = useChat()
const log = ref<HTMLElement>()
const dialog = ref<InstanceType<typeof ProposalDialog>>()
const authors = { creator: 'Você', 'mh-hexa-knowledge-curator': 'Hexa', system: 'MadHive' }
const activityNames = { comment: 'Comentário', execution: 'Execução', summary: 'Resumo' }

function dateOf(message: Message) {
  const value = message.createdAt
  return new Date(value.includes('T') ? value : value.replace(' ', 'T') + 'Z')
}

function showLatest() {
  const element = log.value
  if (!element || !props.active) return
  const latest = element.querySelector<HTMLElement>('article:last-of-type')
  element.scrollTop = latest && !chat.waiting ? latest.offsetTop : element.scrollHeight
}

onMounted(() => nextTick(showLatest))
watch([() => props.active, () => chat.history.id, () => chat.history.messages.at(-1)?.id], showLatest, { flush: 'post' })
</script>

<template>
  <section ref="log" role="log" aria-label="Mensagens" class="chat-log" tabindex="0">
    <div v-if="!chat.history.messages.length && !chat.waiting" class="intro">
      <img :src="portrait" width="88" height="88" alt="">
      <h3>Hexa</h3>
      <strong>Curadora de Conhecimento</strong>
      <p>Converse sobre os cartões de definição, as condições de uso e os repertórios da empresa.</p>
    </div>
    <article v-for="message in chat.history.messages" :key="message.id" :class="message.author">
      <header>
        <img v-if="message.author === 'mh-hexa-knowledge-curator'" :src="portrait" width="24" height="24" alt="">
        <component v-else :is="message.author === 'creator' ? CreatorIcon : CircleAlert" :size="16" aria-hidden="true" />
        <strong>{{ authors[message.author] }}</strong>
        <time :datetime="message.createdAt" :title="dateOf(message).toLocaleString('pt-BR')">
          {{ dateOf(message).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' }) }}
        </time>
      </header>
      <CardAttachment v-if="message.reference" class="reference" :reference="message.reference" />
      <ul v-if="message.attachments?.length" class="attachments" aria-label="Arquivos enviados">
        <li v-for="(file, index) in message.attachments" :key="index">
          <component :is="fileIconFor(file.name)" :size="16" aria-hidden="true" />
          {{ file.name }}
        </li>
      </ul>
      <details v-if="message.activity?.length">
        <summary>Atividade da Hexa</summary>
        <p v-for="(item, index) in message.activity" :key="index"><strong>{{ activityNames[item.kind] }}</strong> {{ item.text }}</p>
      </details>
      <template v-if="message.blocks?.length">
        <template v-for="(block, index) in message.blocks" :key="index">
          <p v-if="block.type === 'text'">{{ block.text }}</p>
          <template v-else-if="block.type === 'question'">
            <p>{{ block.question }}</p>
            <fieldset v-if="block.options.length && message.id === chat.pending?.id">
              <legend>{{ block.multiple ? 'Escolha uma ou mais opções' : 'Escolha uma opção' }} ou escreva sua resposta.</legend>
              <button v-for="option in block.options" :key="option.id" type="button"
                :aria-pressed="!!chat.answer?.options.some(item => item.id === option.id)" @click="chat.choose(option)">
                <span aria-hidden="true" :class="{ single: !block.multiple }"><Check :size="12" :stroke-width="3" /></span>
                {{ option.label }}
              </button>
            </fieldset>
            <ul v-else-if="block.options.length"><li v-for="option in block.options" :key="option.id">{{ option.label }}</li></ul>
          </template>
        </template>
      </template>
      <p v-else>{{ message.text }}</p>
      <section v-if="message.proposal" class="review-proposal" aria-label="Proposta de revisão">
        <h4><ProposalIcon :size="17" aria-hidden="true" />Proposta de revisão</h4>
        <small v-if="message.decision?.publication">Publicada.</small>
        <small v-else-if="message.decision?.pending">Aprovada. Confirmação da publicação pendente.</small>
        <small v-else-if="message.decision?.state === 'approved'">Aprovada. Publicação pendente.</small>
        <small v-else-if="message.decision?.state === 'declined'">Recusada.</small>
        <small v-else>Nenhuma alteração aplicada.</small>
        <div v-for="(change, index) in message.proposal.changes" :key="index" class="change">
          <code>{{ change.target }}</code>
          <p>{{ typeof change.proposal === 'string' ? change.proposal : change.proposal.question }}</p>
          <details>
            <summary>Justificativa e impacto</summary>
            <p>{{ change.rationale }}</p>
            <p><strong>Impacto</strong> · {{ change.impact }}</p>
            <p><strong>Evidências</strong></p>
            <ul>
              <li v-for="evidence in change.evidence" :key="evidence"><code>{{ evidence }}</code></li>
            </ul>
          </details>
        </div>
        <button type="button" class="compare" aria-haspopup="dialog" @click="dialog?.open(message.id)">
          <CompareIcon :size="16" aria-hidden="true" />
          Comparar
        </button>
      </section>
    </article>
    <ContentLoading v-if="chat.waiting" class="working"
      :label="chat.history.state === 'queued' ? 'Aguardando na fila…' : 'A Hexa está analisando…'" />
  </section>
  <ProposalDialog ref="dialog" />
</template>

<style scoped>
.chat-log {
  position: relative; display: flex; flex-direction: column; flex: 1; overflow: auto; overscroll-behavior: contain;
  min-height: 0; overflow-wrap: anywhere; gap: var(--space-4); padding-block: var(--space-2);
}
.chat-log:focus-visible { outline-offset: -2px }
.intro { text-align: center; margin: auto; padding: var(--space-3) var(--space-1); text-wrap: balance }
img { display: block; border-radius: 50%; aspect-ratio: 1; object-fit: cover; height: auto; flex: none }
.intro img { width: calc(88 * var(--size-unit)); margin: 0 auto var(--space-3) }
h3 { font-size: var(--font-size-xl); margin: 0 }
.intro strong { color: var(--accent); font-weight: 550 }
.intro p { margin: var(--space-3) auto 0; color: var(--sub); max-width: 36ch; line-height: 1.65 }
article { flex: none; padding: var(--space-2); font-size: var(--font-size-base); line-height: 1.6 }
.creator, .system { border-radius: var(--radius-lg); padding: var(--space-3); background: var(--user-bg) }
.system { background: var(--error-bg) }
header { display: flex; align-items: center; gap: var(--space-1-5); font-size: var(--font-size-sm) }
header img { width: calc(24 * var(--size-unit)) }
time { margin-inline-start: auto; color: var(--sub); font-size: var(--font-size-2xs) }
article p { white-space: pre-wrap; margin-top: var(--space-2) }
.reference { margin-top: var(--space-2) }
.review-proposal {
  margin-top: var(--space-3); padding: var(--space-2); border-inline-start: 3px solid var(--primary);
  border-radius: var(--radius-md); background: var(--surface);
}
.review-proposal h4 {
  display: flex; align-items: center; gap: var(--space-1-5); margin: 0;
  font-size: var(--font-size-sm); font-weight: 600;
}
.review-proposal small { color: var(--sub); font-size: var(--font-size-xs) }
.compare {
  margin-inline-start: auto; width: fit-content; max-width: 100%; padding: var(--space-1) var(--space-2-5);
  font-size: var(--font-size-sm); font-weight: 550; gap: var(--space-1-5);
}
.change { margin-top: var(--space-2); padding-top: var(--space-2); border-top: 1px solid var(--line) }
.change code { font-size: var(--font-size-xs); color: var(--sub) }
legend, ul, details { color: var(--sub); font-size: var(--font-size-xs) }
details { margin-top: var(--space-2) }
summary { cursor: pointer }
.working { min-height: min-content }
fieldset { min-width: 0; margin: var(--space-2) 0 0; padding: 0; border: none }
legend { padding: 0 }
ul { margin: var(--space-1) 0 0; padding-inline-start: var(--space-4-5) }
.attachments { padding: 0 }
.attachments li { display: flex; align-items: center; gap: var(--space-2) }
button {
  display: flex; width: 100%; min-height: var(--control-md); align-items: center; gap: var(--space-2);
  border: 1px solid var(--edge); text-align: start; margin-top: var(--space-2); padding: var(--space-2);
}
button:focus-visible { outline-offset: -2px }
button:hover { background: var(--hover) }
button[aria-pressed=true] { background: var(--wash); border-color: var(--accent) }
button span {
  flex: none; display: grid; place-items: center; border-radius: var(--space-1); color: transparent;
  border: 1px solid var(--muted); width: var(--icon-size); aspect-ratio: 1;
}
.single { border-radius: 50% }
[aria-pressed=true] span { background: var(--primary); border-color: var(--accent); color: var(--on-primary) }
@media (pointer: coarse) { button { min-height: var(--control-lg) } }
</style>
