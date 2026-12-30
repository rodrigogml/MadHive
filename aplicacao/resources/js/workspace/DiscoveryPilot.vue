<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue'
import { ArrowLeft, FileText, MessageSquare, Plus, Search, X } from '@lucide/vue'
import { iconFor } from '../iconography/symbols'
import BriefingReader from '../briefing/BriefingReader.vue'
import type { ReviewTarget } from '../briefing/types'
import ConversationDock from '../conversation/ConversationDock.vue'
import { useConversation } from '../conversation/store'
import { readSetting, writeSetting } from '../preferences/browserSettings'
import ContentLoading from './ContentLoading.vue'

const ReviewReference = iconFor('review-reference')
const store = useConversation()
const stage = ref<HTMLElement>()
const reader = ref<InstanceType<typeof BriefingReader>>()
const dock = ref<InstanceType<typeof ConversationDock>>()
const toggle = ref<HTMLButtonElement>()
const modal = ref<HTMLDialogElement>()
const target = ref<ReviewTarget>()
const narrow = matchMedia('(max-width: 850px)')
const opened = ref(!narrow.matches)
const side = ref<'left' | 'right'>(readSetting('madhive.side') === 'left' ? 'left' : 'right')
const preferredWidth = ref(Number(readSetting('madhive.width')) || 370)
const stageWidth = ref(0)
const maxWidth = computed(() => Math.max(310, Math.floor(stageWidth.value * .54)))
const width = computed(() => Math.min(maxWidth.value, Math.max(310, preferredWidth.value)))
const observer = new ResizeObserver(([entry]) => {
  stageWidth.value = entry.contentRect.width
})

function resetDock() {
  opened.value = !narrow.matches
}
onMounted(() => {
  if (stage.value) observer.observe(stage.value)
  narrow.addEventListener('change', resetDock)
  store.initialize()
})
onUnmounted(() => {
  observer.disconnect()
  narrow.removeEventListener('change', resetDock)
})

function resize(size: number) {
  preferredWidth.value = Math.round(Math.min(maxWidth.value, Math.max(310, size)))
  writeSetting('madhive.width', String(preferredWidth.value))
}
function drag(event: PointerEvent) {
  if (!(event.currentTarget as HTMLElement).hasPointerCapture(event.pointerId)) return
  const bounds = stage.value?.getBoundingClientRect()
  if (bounds) resize(side.value === 'left' ? event.clientX - bounds.left : bounds.right - event.clientX)
}
function flip() {
  side.value = side.value === 'left' ? 'right' : 'left'
  writeSetting('madhive.side', side.value)
}
async function toggleDock() {
  opened.value = !opened.value
  await nextTick()
  if (opened.value) dock.value?.focus()
  else toggle.value?.focus()
}
function review(card: ReviewTarget) {
  target.value = card
  modal.value?.showModal()
}
async function attach(id?: string) {
  modal.value?.close()
  opened.value = true
  if (!id && store.history.state === 'draft') store.draft.reference = target.value
  else await store.open(id, target.value)
  await nextTick()
  dock.value?.focus()
}
function locate(id: string) {
  if (narrow.matches) opened.value = false
  reader.value?.locateCard(id)
}
function goBack() {
  if (!narrow.matches || !opened.value) return reader.value?.goBack() ?? false
  void toggleDock()
  return true
}
defineExpose({ goBack, hasDrafts: computed(() => store.hasDrafts) })
</script>

<template>
  <main ref="stage" :class="side" :style="{ '--dock': width + 'px' }">
    <template v-if="store.project">
      <div class="document">
        <header class="bar">
          <a class="icon" href="/" title="Voltar ao MadHive" aria-label="Voltar ao MadHive"><ArrowLeft :size="17" /></a>
          <FileText :size="16" class="highlight desktop" />
          <span class="pilot-title">Discovery Briefing</span>
          <div class="spacer"></div>
          <button class="icon" title="Buscar no Briefing (Ctrl K)" aria-label="Buscar no Briefing"
            @click="reader?.focusSearch()"><Search :size="17" /></button>
          <button ref="toggle" class="icon" :class="{ active: opened }" :aria-pressed="opened"
            aria-label="Alternar conversas" title="Alternar conversas" @click="toggleDock">
            <MessageSquare :size="17" />
          </button>
        </header>
        <BriefingReader ref="reader" :briefing="store.project.briefing" @review="review" />
      </div>
      <div v-show="opened" role="separator" aria-label="Largura das conversas" aria-orientation="vertical"
        :aria-valuenow="width" :aria-valuemin="310" :aria-valuemax="maxWidth" tabindex="0" class="handle desktop"
        @pointerdown="($event.currentTarget as HTMLElement).setPointerCapture($event.pointerId)" @pointermove="drag"
        @keydown.left.prevent="resize(width + (side === 'left' ? -20 : 20))"
        @keydown.right.prevent="resize(width + (side === 'left' ? 20 : -20))"></div>
      <ConversationDock v-show="opened" ref="dock" :side="side" @flip="flip" @close="toggleDock" @locate="locate" />
    </template>
    <section v-else-if="store.error" class="loading" role="alert">
      {{ store.error }}
      <button class="suggest" @click="store.initialize">Tentar novamente</button>
      <a href="/">Voltar ao MadHive</a>
    </section>
    <ContentLoading v-else label="Abrindo o piloto…" />
  </main>
  <dialog ref="modal" aria-labelledby="review-heading">
    <header class="bar">
      <h2 id="review-heading">Revisar com {{ store.project?.transport === 'codex' ? 'a Flora' : 'o Discovery' }}</h2><div class="spacer"></div>
      <button class="icon" aria-label="Cancelar" @click="modal?.close()"><X :size="17" /></button>
    </header>
    <p class="target"><ReviewReference :size="16" />{{ target?.title }}</p>
    <p>Escolha onde anexar a referência. Você poderá escrever a mensagem antes de enviar.</p>
    <button class="option" :disabled="store.sending" @click="attach()"><Plus :size="16" />Nova conversa</button>
    <button v-for="thread in store.project?.conversations" :key="thread.id" class="option" :disabled="store.sending" @click="attach(thread.id)">
      <MessageSquare :size="16" /><span>{{ thread.title }}</span>
    </button>
  </dialog>
</template>

<style scoped>
.pilot-title { white-space: nowrap; overflow: hidden; text-overflow: ellipsis }
.loading a { color: var(--accent) }
</style>
