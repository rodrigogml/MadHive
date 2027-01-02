<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue'
import { AlertTriangle, ArrowLeft, ChevronRight, RefreshCw } from '@lucide/vue'
import { checkSession } from '../access/session'
import ContentLoading from '../workspace/ContentLoading.vue'
import { iconFor } from '../iconography/symbols'
import CardReviewDialog from './CardReviewDialog.vue'
import KnowledgeOutline from './KnowledgeOutline.vue'
import NavigationDetails from './NavigationDetails.vue'
import { tabsFor, type NavigationTab } from './navigation'
import { buildCatalog, type Catalog, type Entry } from './catalog'

const props = defineProps<{ active: boolean }>()
const emit = defineEmits<{ openChat: [] }>()
const ReviewIcon = iconFor('review')
const review = ref<InstanceType<typeof CardReviewDialog>>()
const browser = ref<HTMLElement>()
const outline = ref<InstanceType<typeof KnowledgeOutline>>()
const sheet = ref<HTMLElement>()
const catalog = shallowRef<Catalog>()
const selected = shallowRef<Entry>()
const tab = ref<NavigationTab>('cards')
const previous = shallowRef<{
  entry: Entry; tab: NavigationTab; top: number; sections: string[]; view?: { query: string; all: boolean }
}[]>([])
const compact = ref(false)
const reading = ref(false)
const failure = ref('')
let request: AbortController | undefined

async function load() {
  request?.abort()
  request = new AbortController()
  const { signal } = request
  failure.value = ''
  try {
    const response = await fetch('/api/knowledge/navigation', { headers: { Accept: 'application/json' }, signal })
    checkSession(response)
    if (!response.ok) {
      const issue = await response.json().catch(() => null)
      if (signal.aborted) return
      failure.value = response.status === 422 && issue?.message
        ? issue.message : 'Não foi possível carregar o conhecimento corporativo.'
      return
    }
    const data = await response.json()
    if (signal.aborted) return
    const result = buildCatalog(data)
    selected.value = result.roots[0]
    catalog.value = result
  } catch {
    if (!signal.aborted) failure.value = 'Não foi possível carregar o conhecimento corporativo.'
  }
}

function selectTab(next: NavigationTab) {
  if (tab.value === next) return
  tab.value = next
  if (sheet.value) sheet.value.scrollTop = 0
}

async function show(entry: Entry, follow = false) {
  if ((follow || (!compact.value && reading.value)) && selected.value && selected.value !== entry) {
    const opened = sheet.value?.querySelectorAll<HTMLDetailsElement>('details[open]') ?? []
    previous.value = [...previous.value.slice(-49), {
      entry: selected.value, tab: tab.value, top: sheet.value?.scrollTop ?? 0, sections: Array.from(opened, block => block.id),
      view: outline.value?.view(),
    }]
  } else if (!follow && !reading.value) previous.value = []
  if (selected.value !== entry) tab.value = tabsFor(entry)[0].id
  selected.value = entry
  reading.value = true
  if (follow) outline.value?.reveal(entry)
  await nextTick()
  if (sheet.value) {
    sheet.value.scrollTop = 0
    if (compact.value || follow) sheet.value.focus({ preventScroll: true })
  }
}

async function back() {
  const visit = previous.value.at(-1)
  if (!visit) return
  previous.value = previous.value.slice(0, -1)
  selected.value = visit.entry
  tab.value = visit.tab
  outline.value?.reveal(visit.entry, visit.view)
  await nextTick()
  if (!sheet.value) return
  for (const section of sheet.value.querySelectorAll('details')) section.open = visit.sections.includes(section.id)
  sheet.value.scrollTop = visit.top
  sheet.value.focus({ preventScroll: true })
}

async function navigate(search = false) {
  reading.value = false
  await nextTick()
  outline.value?.focus(search)
}

function goBack() {
  if (previous.value.length && (!compact.value || reading.value)) void back()
  else if (compact.value && reading.value) void navigate()
  else return outline.value?.goBack() ?? false
  return true
}
defineExpose({ goBack })

function shortcut(event: KeyboardEvent) {
  if (!props.active || !catalog.value || document.querySelector('dialog[open]')) return
  if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
    event.preventDefault()
    void navigate(true)
  }
}
const resize = new ResizeObserver(([entry]) => {
  if (entry.contentRect.width) compact.value = entry.contentRect.width < 680
})
onMounted(() => {
  if (browser.value) resize.observe(browser.value)
  window.addEventListener('keydown', shortcut)
  void load()
})
onBeforeUnmount(() => {
  request?.abort()
  resize.disconnect()
  window.removeEventListener('keydown', shortcut)
})
</script>

<template>
  <div ref="browser" class="knowledge-browser">
    <div v-if="failure" class="load-error" role="alert">
      <AlertTriangle :size="23" />
      <p>{{ failure }}</p>
      <button type="button" class="action" @click="load"><RefreshCw :size="16" /> Tentar novamente</button>
    </div>
    <ContentLoading v-else-if="!catalog" label="Carregando conhecimento…" />
    <template v-else>
      <details v-if="catalog.warnings.length" class="warnings">
        <summary>Há problemas nas definições ({{ catalog.warnings.length }})</summary>
        <p v-for="message in catalog.warnings" :key="message">{{ message }}</p>
      </details>
      <div v-if="selected" class="panes" :class="{ compact }">
        <KnowledgeOutline v-show="!compact || !reading" ref="outline" :selected="selected" :catalog="catalog" :compact="compact"
          @select="show" />
        <div v-show="!compact || reading" class="viewer">
          <nav v-if="compact || previous.length || selected.parents.length" class="path" aria-label="Caminho na árvore">
            <button v-if="compact" type="button" class="return" @click="navigate()">
              <ArrowLeft :size="16" /> Voltar à árvore
            </button>
            <button v-if="previous.length" type="button" aria-label="Voltar à ficha anterior" title="Voltar à ficha anterior" @click="back">
              <ArrowLeft :size="16" /> {{ compact ? 'Anterior' : 'Voltar' }}
            </button>
            <div v-if="selected.parents.length" class="trail">
              <template v-for="(parent, i) in selected.parents" :key="parent.key">
                <ChevronRight v-if="i" :size="13" aria-hidden="true" />
                <button type="button" @click="show(parent, true)">{{ parent.title }}</button>
              </template>
            </div>
          </nav>
          <article ref="sheet" tabindex="-1" :aria-label="selected.title">
            <NavigationDetails :key="selected.key" :entry="selected" :catalog="catalog" :tab="tab"
              @select-tab="selectTab" @follow="show($event, true)">
              <template #actions>
                <button v-if="selected.definition?.reviewRevision" class="action review" type="button" aria-haspopup="dialog"
                  @click="review?.open({ id: selected.definition.card.id, title: selected.definition.card.title, revision: selected.definition.reviewRevision })">
                  <ReviewIcon :size="16" aria-hidden="true" /> Revisar
                </button>
              </template>
            </NavigationDetails>
          </article>
        </div>
      </div>
      <p v-else class="load-error">Nenhuma definição disponível.</p>
      <CardReviewDialog ref="review" @open-chat="emit('openChat')" />
    </template>
  </div>
</template>

<style scoped>
.knowledge-browser, .viewer { display: flex; flex-direction: column; flex: 1; min-height: 0; min-width: 0 }
.panes { flex: 1; min-height: 0; display: flex }
.review { margin-inline-start: auto }
.load-error { margin: auto; display: grid; justify-items: center; gap: var(--space-3); padding: var(--panel-inset); text-align: center }
.load-error > svg { color: var(--red) }
.warnings { padding: var(--space-2) var(--panel-inset); color: var(--accent); background: var(--wash); max-height: 30%; overflow: auto; overflow-wrap: anywhere }
.warnings summary { cursor: pointer; font-weight: 600 }
.warnings p { color: var(--sub); margin-block-start: var(--space-1) }
.viewer { container: knowledge / inline-size }
.path, .trail { display: flex; align-items: center; flex-wrap: wrap; gap: var(--space-1); color: var(--muted) }
.path { padding: var(--space-2) var(--panel-inset); border-bottom: 1px solid var(--line); gap: var(--space-3); font-size: var(--font-size-xs); max-height: 35%; overflow: auto }
.trail { flex: 1 1 16rem; min-width: 0 }
.path button { display: inline-flex; align-items: center; gap: var(--space-1); min-height: var(--control-sm); text-align: start; font-weight: 540; overflow-wrap: anywhere }
.path button:hover { color: var(--accent); text-decoration: underline }
.path > button { color: var(--sub); font-weight: 620 }
.compact .path { gap: var(--space-1) var(--space-4) }
.compact .trail { flex-basis: 100% }
article { flex: 1; min-height: 0; padding: var(--panel-inset); overflow-y: auto; overscroll-behavior: contain; outline: none; overflow-wrap: anywhere }
@media (pointer: coarse) {
  .path button { min-height: var(--control-md) }
}
</style>
