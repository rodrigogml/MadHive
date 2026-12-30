<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { ChevronDown, Compass, MessageSquare, PanelLeft, PanelRight, Plus, UserRound, X } from '@lucide/vue'
import { iconFor } from '../iconography/symbols'
import { messageLimit, useConversation } from './store'
import DiscoveryQuestion from './DiscoveryQuestion.vue'
import ReviewProposal from './ReviewProposal.vue'
import labels from '../briefing/pt-BR'
import ContentLoading from '../workspace/ContentLoading.vue'
import FloatingNotice from '../workspace/FloatingNotice.vue'

const ReviewReference = iconFor('review-reference')
const RemoveReference = iconFor('remove-reference')
const SendIcon = iconFor('send')
defineProps<{ side: 'left' | 'right' }>()
const emit = defineEmits<{ close: []; flip: []; locate: [id: string] }>()
const store = useConversation()
const input = ref<HTMLTextAreaElement>()
const list = ref<HTMLElement>()
const limitDismissed = ref(false)
const simulated = computed(() => store.project?.transport === 'simulated')
const flora = computed(() => !simulated.value && (store.history.state !== 'needs_creator'
  || store.history.messages.at(-1)?.authorName === 'Flora'))
const languages = { id: 'contexts.desktop.humanText', title: 'Desktop · Idiomas e escrita' }

function cardTitle(id: string) {
  const dictionary: Record<string, string> = labels.labels
  const path = id.split('.').slice(1).map(key => dictionary[key] ?? key)
  if (id.startsWith('topics.')) path.unshift(labels.product)
  return path.join(' · ')
}

function clock(value: string) {
  return new Date(value.replace(' ', 'T') + 'Z').toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })
}

function suggest(text: string) {
  store.draft.text = text
  input.value?.focus()
}

function suggestLanguages() {
  store.draft.reference = languages
  suggest('Quero preparar o desktop para traduções, lançar só em português do Brasil e manter o terminal como está. Antes de montar a proposta, me pergunte sobre a escrita da direita para a esquerda (RTL).')
}

function key(event: KeyboardEvent) {
  if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
    event.preventDefault()
    store.send()
  }
}

let pendingScroll: ResizeObserver | undefined

/** No celular a resposta pode chegar com o painel fechado. Mostra o início de propostas longas ao abrir. */
function showLatest() {
  if (!list.value) return
  if (!list.value.clientHeight) {
    if (!pendingScroll) {
      pendingScroll = new ResizeObserver(showLatest)
      pendingScroll.observe(list.value)
    }
    return
  }
  pendingScroll?.disconnect()
  pendingScroll = undefined
  const last = list.value.querySelector<HTMLElement>('.message.discovery:last-of-type')
  if (last) last.scrollIntoView({ block: 'start' })
  else list.value.scrollTop = list.value.scrollHeight
}

onMounted(showLatest)
onBeforeUnmount(() => pendingScroll?.disconnect())
watch([() => store.overLimit, () => store.history.id], () => { limitDismissed.value = false })
watch([() => store.history.id, () => store.history.messages.length, () => store.waiting], showLatest, { flush: 'post' })
defineExpose({ focus: () => input.value?.focus() })
</script>

<template>
  <aside class="dock" aria-label="Conversas">
    <header class="bar">
      <MessageSquare :size="16" />
      <strong>Conversas</strong>
      <div class="spacer" />
      <button class="icon" aria-label="Nova conversa" title="Nova conversa" :disabled="store.sending" @click="store.open()"><Plus :size="18" /></button>
      <button class="icon desktop" aria-label="Mudar lado do chat" title="Mudar lado do chat" @click="emit('flip')">
        <component :is="side === 'right' ? PanelLeft : PanelRight" :size="16" />
      </button>
      <button class="icon" aria-label="Fechar conversas" title="Fechar conversas" @click="emit('close')"><X :size="17" /></button>
    </header>
    <div class="thread">
      <span>{{ store.history.title }}</span><ChevronDown :size="15" />
      <select aria-label="Escolher conversa" :disabled="store.sending" :value="store.history.state === 'draft' ? '' : store.history.id"
        @change="store.open(($event.target as HTMLSelectElement).value || undefined)">
        <option value="">Nova conversa</option>
        <option v-for="thread in store.project?.conversations" :key="thread.id" :value="thread.id">{{ thread.title }}</option>
      </select>
    </div>
    <div class="history">
      <section ref="list" class="messages" :inert="store.loading" role="log" aria-label="Mensagens">
        <div v-if="!store.history.messages.length && !store.loading && !store.waiting" class="welcome">
          <div class="compass"><Compass :size="27" /></div>
          <h2>Discovery Briefing</h2>
          <p v-if="simulated">Neste ensaio, o Discovery pergunta sobre o espaçamento da calculadora. A conversa fica salva e o documento permanece intacto.</p>
          <p v-else>O Codex recebe a mensagem e o contexto do cartão em modo de leitura. Cada envio pode consumir tokens.</p>
          <button v-if="simulated && !store.draft.text" class="suggest" @click="suggest('Vamos revisar o espaçamento inicial da calculadora.')">Revisar espaçamento</button>
          <button v-else-if="!simulated && !store.draft.text && (!store.draft.reference || store.draft.reference.id === languages.id)"
            class="suggest" @click="suggestLanguages">Revisar idiomas do desktop</button>
        </div>
        <article v-for="msg in store.history.messages" :key="msg.id" class="message" :class="msg.author">
          <div class="author">
            <span class="avatar"><UserRound v-if="msg.author === 'creator'" :size="14" /><Compass v-else :size="16" /></span>
            <strong>{{ msg.authorName ?? { creator: 'Você', discovery: 'Discovery', system: 'MadHive' }[msg.author] }}</strong>
            <time>{{ clock(msg.createdAt) }}</time>
          </div>
          <button v-if="msg.reference" class="attached" @click="emit('locate', msg.reference)"><ReviewReference :size="14" />{{ cardTitle(msg.reference) }}</button>
          <details v-if="msg.author === 'discovery' && msg.activity?.length" class="activity">
            <summary>Atividade do especialista</summary>
            <p v-for="(item, index) in msg.activity" :key="index">
              <strong>{{ { comment: 'Comentário', execution: 'Execução', summary: 'Resumo' }[item.kind] }}</strong>
              {{ item.text }}
            </p>
          </details>
          <div v-if="msg.author === 'discovery' && msg.blocks?.length" class="blocks">
            <template v-for="(block, index) in msg.blocks" :key="index">
              <p v-if="block.type === 'text'">{{ block.text }}</p>
              <DiscoveryQuestion v-else-if="block.type === 'question'" :block="block" />
            </template>
          </div>
          <p v-else>{{ msg.text }}</p>
          <ReviewProposal v-if="msg.author === 'discovery' && msg.proposal"
            :proposal="msg.proposal" :current-revision="store.project?.revision" />
        </article>
        <div v-if="simulated && store.history.state === 'needs_creator' && !store.question && !store.draft.text" class="choices">
          <button v-for="choice in ['Compacto', 'Confortável']" :key="choice" class="suggest" @click="suggest(choice)">{{ choice }}</button>
        </div>
        <p v-if="store.waiting && !store.error" class="waiting">Aguardando {{ flora ? 'a Flora' : 'o Discovery' }}…</p>
        <p v-if="!simulated && store.history.state === 'continue'" class="waiting">Execução pausada. O Briefing permanece intacto. Outra mensagem inicia uma nova entrevista.</p>
        <p v-if="!simulated && store.history.state === 'completed'" class="waiting">Outra mensagem inicia uma nova entrevista.</p>
      </section>
      <ContentLoading v-if="store.loading" overlay label="Carregando a conversa…" />
      <FloatingNotice v-if="store.error" :message="store.error" error @dismiss="store.error = ''">
        <button v-if="store.history.state !== 'draft'" class="suggest" @click="store.open(store.history.id)">Atualizar</button>
      </FloatingNotice>
      <FloatingNotice v-else-if="store.overLimit && !limitDismissed" error @dismiss="limitDismissed = true"
        :message="`Reduza a resposta para até ${messageLimit} caracteres.`" />
    </div>
    <form class="composer" @submit.prevent="store.send">
      <div v-if="store.draft.reference" class="attachment">
        <button type="button" class="attached" @click="emit('locate', store.draft.reference.id)"><ReviewReference :size="14" />{{ store.draft.reference.title }}</button>
        <button type="button" class="icon" aria-label="Remover referência" :disabled="store.sending" @click="store.draft.reference = undefined"><RemoveReference :size="14" /></button>
      </div>
      <textarea ref="input" v-model="store.draft.text" rows="3" :maxlength="messageLimit" :disabled="store.sending"
        :aria-label="flora ? 'Mensagem para Flora' : 'Mensagem para Discovery'"
        :placeholder="store.history.state === 'needs_creator'
          ? (flora ? 'Responda à Flora…' : 'Responda ao Discovery…')
          : (flora ? 'Escreva para a Flora…' : 'Escreva para o Discovery…')" @keydown="key"></textarea>
      <footer>
        <Compass :size="15" class="highlight" />{{ flora ? 'Flora' : 'Discovery' }}
        <span class="transport">{{ simulated ? 'Simulação' : 'Codex · leitura' }}</span>
        <button class="send" :disabled="!store.canSend" aria-label="Enviar mensagem" title="Enviar (Enter)"><SendIcon :size="18" /></button>
      </footer>
    </form>
  </aside>
</template>

<style scoped>
.history { display: flex; flex-direction: column; flex: 1; min-height: 0; position: relative }
.blocks {display:flex; flex-direction:column; gap:var(--space-2-5)}
.activity {font-size:var(--font-size-sm); color:var(--sub); margin-bottom:var(--space-2); overflow-wrap:anywhere}
.activity summary {cursor:pointer}
.activity strong {display:block; margin-top:var(--space-2)}
.message {scroll-margin-top:var(--space-4-5)}
</style>
