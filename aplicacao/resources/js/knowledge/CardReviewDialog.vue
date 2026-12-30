<script setup lang="ts">
import { onBeforeUnmount, ref, shallowRef } from 'vue'
import { ChevronRight, X } from '@lucide/vue'
import { conversationStates, useChat, type CardReference } from '../chat/store'
import { iconFor } from '../iconography/symbols'
import ContentLoading from '../workspace/ContentLoading.vue'
import FloatingNotice from '../workspace/FloatingNotice.vue'

const emit = defineEmits<{ openChat: [] }>()
const CardIcon = iconFor('definition-cards')
const ChatIcon = iconFor('conversations')
const NewIcon = iconFor('create')
const chat = useChat()
const dialog = ref<HTMLDialogElement>()
const card = shallowRef<CardReference>()
const conversations = shallowRef<Awaited<ReturnType<typeof chat.reviewConversations>>>([])
const loading = ref(false)
const selecting = ref(false)
const error = ref('')
let request: AbortController | undefined

async function open(reference: CardReference) {
  request?.abort()
  request = new AbortController()
  const { signal } = request
  card.value = reference
  conversations.value = []
  loading.value = true
  selecting.value = false
  error.value = ''
  dialog.value?.showModal()
  try {
    const result = await chat.reviewConversations(signal)
    if (!signal.aborted) conversations.value = result
  } catch (e) {
    if (!signal.aborted) error.value = (e as Error).message
  } finally {
    if (!signal.aborted) loading.value = false
  }
}

async function choose(id?: string) {
  if (!request || !card.value || selecting.value) return
  const { signal } = request
  selecting.value = true
  error.value = ''
  try {
    await chat.attachReview(card.value, id, signal)
    if (signal.aborted) return
    dialog.value?.close()
    emit('openChat')
  } catch (e) {
    if (!signal.aborted) error.value = (e as Error).message
  } finally {
    if (!signal.aborted) selecting.value = false
  }
}

function cancel() {
  request?.abort()
  dialog.value?.close()
}
onBeforeUnmount(cancel)
defineExpose({ open })
</script>

<template>
  <dialog ref="dialog" aria-labelledby="review-title" @cancel.prevent="cancel" @click.self="cancel">
    <header>
      <h2 id="review-title">Revisar com a Hexa</h2>
      <button type="button" class="icon" aria-label="Fechar" @click="cancel"><X :size="18" /></button>
    </header>
    <div v-if="card" class="body" :inert="selecting">
      <div class="reference">
        <CardIcon :size="22" aria-hidden="true" />
        <div><strong>{{ card.title }}</strong><code>{{ card.id }}</code></div>
      </div>
      <ContentLoading v-if="loading" label="Carregando conversas…" />
      <template v-else>
        <p>O cartão será anexado ao rascunho. Escreva e envie sua mensagem pelo Chat.</p>
        <div v-if="conversations.length" class="destinations">
          <h3>Conversas existentes</h3>
          <button v-for="thread in conversations" :key="thread.id" type="button" :aria-label="thread.title"
            :title="thread.title" @click="choose(thread.id)">
            <ChatIcon :size="17" aria-hidden="true" />
            <span>{{ thread.title }}<small>{{ conversationStates[thread.state] }}</small></span>
            <ChevronRight :size="16" aria-hidden="true" />
          </button>
        </div>
        <div v-else-if="error" role="alert" class="error">
          {{ error }}
          <button type="button" class="action" @click="open(card)">Tentar novamente</button>
        </div>
      </template>
    </div>
    <footer class="action-row">
      <button type="button" class="action quiet" @click="cancel">Cancelar</button>
      <button v-if="!loading && !selecting" type="button" class="action primary" @click="choose()">
        <NewIcon :size="16" aria-hidden="true" /> Nova conversa
      </button>
    </footer>
    <ContentLoading v-if="selecting" label="Abrindo conversa…" overlay />
    <FloatingNotice v-if="conversations.length" :message="error" error @dismiss="error = ''" />
  </dialog>
</template>

<style scoped>
dialog { width: min(28rem, 94vw); padding: 0; overflow: hidden; max-height: 88dvh }
dialog[open] { display: flex; flex-direction: column }
header, .reference, .destinations button { display: flex; align-items: center; gap: var(--space-3) }
header, footer { position: relative; z-index: 2; padding: var(--space-3) var(--panel-inset); background: var(--surface) }
header { justify-content: space-between; border-bottom: 1px solid var(--line) }
h2 { font-size: var(--font-size-lg) }
footer { border-top: 1px solid var(--line) }
.body { padding: var(--panel-inset); overflow: auto; overscroll-behavior: contain; overflow-wrap: anywhere }
.reference > svg { color: var(--accent) }
code, small { display: block; font-size: var(--font-size-xs); color: var(--muted) }
p { margin: var(--space-3) 0 0; font-size: var(--font-size-sm) }
.destinations { margin-top: var(--space-4) }
h3 { color: var(--sub); font-size: var(--font-size-sm); margin-bottom: var(--space-2) }
.destinations button {
  width: 100%; padding: var(--space-2); text-align: start; color: var(--sub); border-radius: var(--radius-md);
}
.destinations button:hover, .destinations button:focus-visible { background: var(--hover) }
.destinations span { flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--text) }
.error { display: grid; justify-items: end; gap: var(--space-2); margin-top: var(--space-3); color: var(--red) }
.body :deep(.content-loading) { min-height: min(8rem, 25dvh) }
</style>
