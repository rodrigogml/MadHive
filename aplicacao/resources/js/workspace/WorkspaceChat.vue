<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { ChevronDown, ChevronUp, LoaderCircle, X } from '@lucide/vue'
import portrait from '../../../../specialists/knowledge/mh-hexa-knowledge-curator/profile.png'
import { fileIconFor, iconFor } from '../iconography/symbols'
import CardAttachment from '../chat/CardAttachment.vue'
import ChatHistory from '../chat/ChatHistory.vue'
import { conversationStates, messageLimit, useChat } from '../chat/store'
import ContentLoading from './ContentLoading.vue'
import FloatingNotice from './FloatingNotice.vue'

const props = defineProps<{ projectId?: string; projectName?: string; active: boolean }>()
const NewIcon = iconFor('create')
const SendIcon = iconFor('send')
const ChatIcon = iconFor('conversations')
const RefreshIcon = iconFor('refresh')
const chat = useChat()
const listing = ref(false)
const input = ref<HTMLTextAreaElement>()
const trigger = ref<HTMLButtonElement>()
const size = computed(() => [...chat.draft.text].length)

watch(() => props.active, active => chat.activate(active), { immediate: true })
// O seletor da revisão pode ser fechado antes da montagem do Chat no celular.
watch(() => props.active && chat.focusReview, (focus, _, onCleanup) => {
  if (!focus) return
  listing.value = false
  const frame = requestAnimationFrame(() => {
    chat.focusReview = false
    input.value?.focus({ preventScroll: true })
  })
  onCleanup(() => cancelAnimationFrame(frame))
}, { immediate: true })
onBeforeUnmount(() => chat.activate(false))

function dismissList() {
  if (!listing.value) return
  trigger.value?.focus({ preventScroll: true })
  listing.value = false
}

async function select(id?: string) {
  if (chat.sending || chat.loading) return
  dismissList()
  await chat.open(id)
  if (props.active && matchMedia('(pointer: fine)').matches) input.value?.focus({ preventScroll: true })
}

function send() {
  if (!chat.sending) void chat.send()
}

function removeReference() {
  input.value?.focus({ preventScroll: true })
  chat.removeReference()
}

function key(event: KeyboardEvent) {
  if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
    event.preventDefault()
    send()
  }
}

function dismissNotice() {
  input.value?.focus({ preventScroll: true })
  chat.error = ''
}

function retry() {
  trigger.value?.focus({ preventScroll: true })
  dismissList()
  void chat.reload()
}

function escapeList(event: KeyboardEvent) {
  if (!listing.value) return
  event.stopPropagation()
  dismissList()
}
</script>

<template>
  <div class="corporate-chat" @keydown.esc="escapeList">
    <header class="chat-actions">
      <button ref="trigger" type="button" class="chooser" aria-label="Lista de conversas"
        :aria-expanded="listing" :title="chat.history.title" @click="listing = !listing">
        <ChatIcon :size="17" aria-hidden="true" />
        <span>{{ listing ? 'Conversas' : chat.history.title }}</span>
        <component :is="listing ? ChevronUp : ChevronDown" :size="15" aria-hidden="true" />
      </button>
      <button v-if="chat.retry" type="button" class="new" aria-label="Atualizar conversa" title="Atualizar conversa" @click="retry">
        <RefreshIcon :size="17" aria-hidden="true" />
      </button>
      <button type="button" class="new" title="Nova conversa" aria-label="Nova conversa" @click="select()">
        <NewIcon :size="18" aria-hidden="true" />
      </button>
    </header>
    <ContentLoading v-if="chat.loading" label="Carregando conversa…" />
    <nav v-else-if="listing" class="chat-list" aria-label="Conversas">
      <p v-if="!chat.conversations.length">Nenhuma conversa iniciada.</p>
      <button v-for="thread in chat.conversations" :key="thread.id" type="button" :aria-label="thread.title"
        :aria-current="thread.id === chat.history.id || undefined" @click="select(thread.id)">
        <strong>{{ thread.title }}</strong>
        <small>{{ conversationStates[thread.state] }}</small>
      </button>
    </nav>
    <template v-else>
      <div class="chat-feed">
        <ChatHistory :active="active" />
        <FloatingNotice v-if="chat.error" class="chat-notice" :message="chat.error" error @dismiss="dismissNotice" />
      </div>
      <form aria-label="Conversa corporativa" @submit.prevent="send">
        <CardAttachment v-if="chat.draft.reference" :reference="chat.draft.reference"
          :removable="!chat.sending" @remove="removeReference" />
        <ul v-if="chat.draft.attachments?.length" class="chat-attachments" aria-label="Arquivos anexados">
          <li v-for="file in chat.draft.attachments" :key="JSON.stringify(file)">
            <component :is="fileIconFor(file.name)" :size="16" aria-hidden="true" />
            <span :title="file.path ? file.path + '/' + file.name : file.name">{{ file.name }}</span>
            <button type="button" class="icon" :disabled="chat.sending" :aria-label="'Remover anexo ' + file.name"
              @click="input?.focus({ preventScroll: true }); chat.removeAttachment(file)"><X :size="16" /></button>
          </li>
        </ul>
        <textarea ref="input" v-model="chat.draft.text" rows="2" :readonly="chat.sending"
          aria-label="Mensagem para Hexa" :placeholder="chat.pending ? 'Responda à Hexa…' : 'Escreva para a Hexa…'"
          @keydown="key"></textarea>
        <footer>
          <img :src="portrait" width="24" height="24" alt="">
          <span><strong>Hexa</strong><small>Empresa</small></span>
          <small v-if="size > messageLimit * .9" :class="{ excess: size > messageLimit }">{{ size }}/{{ messageLimit }}</small>
          <button class="chat-send" title="Enviar (Enter)" aria-label="Enviar mensagem" :aria-busy="chat.sending">
            <span v-if="chat.sending" class="loading-line"><LoaderCircle :size="17" aria-hidden="true" /></span>
            <SendIcon v-else :size="17" aria-hidden="true" />
          </button>
        </footer>
      </form>
    </template>
  </div>
</template>

<style scoped>
.corporate-chat {
  position: relative; container: chat / inline-size; height: 100%; min-height: calc(150 * var(--size-unit));
  display: flex; flex-direction: column; gap: var(--space-2); min-width: 0;
}
.chat-actions, .chooser, footer { display: flex; align-items: center; gap: var(--space-2) }
.chat-actions { border-bottom: 1px solid var(--line); padding-bottom: var(--space-2) }
.chat-actions button { min-height: var(--control-md); color: var(--sub) }
button:hover { color: var(--text); background: var(--hover) }
.chooser { flex: 1; min-width: 0; padding-inline: var(--space-1); font-weight: 550 }
.chooser span { text-align: start; flex: 1; text-overflow: ellipsis; overflow: hidden; white-space: nowrap }
.new, .chat-send { flex: none; display: grid; place-items: center; width: var(--control-md); aspect-ratio: 1 }
.chat-list { overflow: auto; overscroll-behavior: contain }
.chat-list p { color: var(--sub); text-align: center; padding: var(--space-4) }
.chat-list button { width: 100%; padding: var(--space-2-5); text-align: start; overflow-wrap: anywhere }
.chat-list button:focus-visible { outline-offset: -2px }
.chat-list button[aria-current=true] { background: var(--wash); color: var(--accent) }
.chat-feed { display: flex; flex: 1; min-height: 0; position: relative }
small { display: block; color: var(--sub); font-size: var(--font-size-xs) }
form {
  border: 1px solid var(--field-edge); border-radius: var(--radius-lg); padding: var(--space-2);
  background: var(--field); display: flex; flex-direction: column; gap: var(--space-2);
}
form:focus-within { border-color: var(--focus-border); box-shadow: 0 0 0 var(--space-half) var(--focus-ring) }
.chat-attachments { list-style: none; margin: 0; padding: 0; max-height: 8rem; overflow: auto }
.chat-attachments li { display: flex; align-items: center; gap: var(--space-2); padding-inline: var(--space-1) }
.chat-attachments span { flex: 1; min-width: 0; overflow-wrap: anywhere }
textarea {
  border: none; outline: none; resize: none; background: none; padding: var(--space-1);
  font-size: var(--font-size-base); field-sizing: content; min-height: 3lh; max-height: 8lh;
}
footer { font-size: var(--font-size-xs); line-height: 1.35 }
footer img { width: calc(26 * var(--size-unit)); height: auto; border-radius: 50% }
footer > span { margin-inline-end: auto }
footer small { font-size: var(--font-size-2xs) }
.excess { color: var(--red) }
.chat-send { background: var(--primary); color: var(--on-primary); border-radius: var(--radius-md) }
.chat-send:hover { background: var(--primary-hover); color: var(--on-primary) }
.chat-send :deep(svg) { color: var(--on-primary) }
.chat-notice { inset-inline: 0; margin: auto; max-width: 100%; bottom: 0; gap: var(--space-1) }
@container chat (width < 220px) {
  footer img, .chooser :first-child, .chat-notice :deep(.mark) { display: none }
  .chooser { gap: var(--space-1) }
  footer { flex-wrap: wrap }
  .chat-send { margin-inline-start: auto }
}
@media (pointer: coarse) {
  .chat-actions button { min-height: var(--control-lg) }
  .new, .chat-send { width: var(--control-lg) }
  textarea { font-size: max(1rem, var(--font-size-base)) }
}
</style>
