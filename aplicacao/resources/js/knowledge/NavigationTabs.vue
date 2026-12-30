<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { ChevronDown } from '@lucide/vue'
import type { Entry } from './catalog'
import { sourceOf, tabsFor, type NavigationTab } from './navigation'
import EvaluationExamples from './EvaluationExamples.vue'

const props = defineProps<{ entry: Entry; active: NavigationTab }>()
const emit = defineEmits<{ select: [tab: NavigationTab] }>()
const tabs = computed(() => tabsFor(props.entry))
const card = computed(() => props.entry.definition?.card)
const examples = computed(() => card.value?.sufficiency.examples ?? [])
const files = computed(() => {
  const { definition, dimension, group } = props.entry
  const original = definition?.sourceCard
  const cardFiles = original ? [{
    id: 'knowledge-source-card', title: 'Arquivo do cartão',
    path: `definitions/cards/${original.id}.json`, version: original.version, content: original,
  }] : []
  const source = sourceOf(props.entry)
  if (!source || !dimension) return cardFiles
  return [...cardFiles, {
    id: 'knowledge-source-tree',
    title: definition ? 'Referência na árvore' : group ? 'Trecho do grupo' : 'Arquivo da dimensão',
    path: `definitions/navigation/${dimension.id}.json`, version: dimension.version,
    content: definition ? { card: source } : source,
  }]
})
const bar = ref<HTMLElement>()
const moreLeft = ref(false)
const moreRight = ref(false)

function updateEdges() {
  const el = bar.value
  if (!el) return
  moreLeft.value = el.scrollLeft > 1
  moreRight.value = el.scrollWidth - el.clientWidth - el.scrollLeft > 1
}

// Role só a barra de abas, preservando a posição vertical restaurada pelo histórico.
function revealActive() {
  const el = bar.value
  const selected = el?.querySelector<HTMLElement>('[aria-selected=true]')
  if (!el?.clientWidth || !selected) return
  const gap = Math.min(24, Math.max(0, (el.clientWidth - selected.offsetWidth) / 2))
  const left = selected.offsetLeft - gap
  const right = selected.offsetLeft + selected.offsetWidth + gap
  if (left < el.scrollLeft) el.scrollLeft = left
  else if (right > el.scrollLeft + el.clientWidth) el.scrollLeft = right - el.clientWidth
  updateEdges()
}

const resize = new ResizeObserver(revealActive)
onMounted(() => {
  if (bar.value) resize.observe(bar.value)
  revealActive()
})
onBeforeUnmount(() => resize.disconnect())
watch(() => props.active, revealActive, { flush: 'post' })

function move(event: KeyboardEvent) {
  const current = tabs.value.findIndex(tab => tab.id === props.active)
  const length = tabs.value.length
  let index: number
  switch (event.key) {
    case 'ArrowLeft': index = (current + length - 1) % length; break
    case 'ArrowRight': index = (current + 1) % length; break
    case 'Home': index = 0; break
    case 'End': index = length - 1; break
    default: return
  }
  event.preventDefault()
  bar.value?.querySelectorAll<HTMLButtonElement>('[role=tab]')[index].focus({ preventScroll: true })
  emit('select', tabs.value[index].id)
}
</script>

<template>
  <div class="tab-strip">
    <div ref="bar" class="tabs" :class="{ moreLeft, moreRight }" role="tablist"
      :aria-label="card ? 'Conteúdo do cartão' : entry.group ? 'Conteúdo do grupo' : 'Conteúdo da dimensão'"
      @keydown="move" @scroll.passive="updateEdges">
      <button v-for="tab in tabs" :id="'knowledge-tab-' + tab.id" :key="tab.id" type="button" role="tab"
        :aria-controls="'knowledge-' + tab.id" :aria-selected="active === tab.id" :tabindex="active === tab.id ? 0 : -1"
        @click="emit('select', tab.id)">
        {{ tab.label }}
        <span v-if="tab.id === 'examples' && examples.length" class="count" aria-hidden="true">{{ examples.length }}</span>
      </button>
    </div>
  </div>
  <div v-for="tab in tabs" :id="'knowledge-' + tab.id" :key="tab.id" role="tabpanel"
    :aria-labelledby="'knowledge-tab-' + tab.id" :hidden="active !== tab.id" tabindex="0">
    <slot v-if="tab.id === 'card' || tab.id === 'cards'" />
    <template v-else-if="tab.id === 'examples'">
      <p v-if="!examples.length">Este cartão ainda não tem exemplos de avaliação.</p>
      <KeepAlive v-else>
        <EvaluationExamples v-if="active === 'examples'" in-tab :examples="examples" :format="card?.answer" />
      </KeepAlive>
    </template>
    <template v-else>
      <details v-for="file in files" :id="file.id" :key="file.id">
        <summary>
          <span>{{ file.title }}<code>{{ file.path }} · v{{ file.version }}</code></span>
          <ChevronDown :size="17" aria-hidden="true" />
        </summary>
        <pre v-if="active === 'source'">{{ JSON.stringify(file.content, null, 2) }}</pre>
      </details>
    </template>
  </div>
</template>

<style scoped>
.tab-strip {
  position: sticky; top: calc(-1 * var(--panel-inset)); z-index: 2;
  background: var(--paper); border-bottom: 1px solid var(--line);
}
.tabs {
  position: relative; display: flex; flex-wrap: nowrap; gap: var(--space-1);
  overflow-x: auto; overscroll-behavior-x: contain;
  mask-image: linear-gradient(to right, var(--left-edge, black), black 24px, black calc(100% - 24px), var(--right-edge, black));
}
.moreLeft { --left-edge: transparent }
.moreRight { --right-edge: transparent }
button {
  position: relative; display: flex; align-items: center; flex: none; gap: var(--space-1-5);
  white-space: nowrap; min-height: var(--control-lg); padding: var(--space-2) var(--space-3);
  font-size: var(--font-size-sm); font-weight: 560; line-height: 1.3; color: var(--sub);
  border-radius: var(--radius-sm) var(--radius-sm) 0 0; outline-offset: -3px;
}
button:hover { background: var(--hover) }
button[aria-selected=true] { color: var(--accent); font-weight: 650 }
button[aria-selected=true]::after {
  content: ''; position: absolute; inset: auto 0 0; height: 3px; border-radius: 3px; background: var(--primary);
}
.count { padding: var(--space-half) var(--space-1-5); border-radius: 2rem; background: var(--hover); font-size: var(--font-size-xs) }
[aria-selected=true] .count { background: var(--wash) }
[role=tabpanel] { padding-block-start: var(--space-4); outline-offset: -2px }
#knowledge-examples { padding-block-start: 0 }
p, code { color: var(--sub) }
details { border: 1px solid var(--line); border-radius: var(--radius-md) }
details + details { margin-top: var(--space-3) }
summary {
  display: flex; align-items: center; justify-content: space-between; gap: var(--space-3);
  padding: var(--space-3) var(--space-4); border-radius: inherit; cursor: pointer; list-style: none;
  font-size: var(--font-size-base); font-weight: 620;
}
summary::-webkit-details-marker { display: none }
summary:hover { background: var(--hover); color: var(--accent) }
summary svg { flex: none }
details[open] summary svg { transform: rotate(180deg) }
code { display: block; margin-top: var(--space-1) }
code, pre { font: var(--font-size-xs)/1.6 var(--mono); overflow-wrap: anywhere }
pre {
  white-space: pre-wrap; padding: var(--space-4); margin: 0; background: var(--surface);
  border-top: 1px solid var(--line); border-radius: 0 0 var(--radius-md) var(--radius-md);
}
@media (pointer: coarse) { .tabs { scrollbar-width: none } }
@media (max-height: 30rem) {
  .tab-strip { position: static }
}
</style>
