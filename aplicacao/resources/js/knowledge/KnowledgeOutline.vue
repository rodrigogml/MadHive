<script setup lang="ts">
import { computed, nextTick, ref } from 'vue'
import { ChevronDown, ChevronRight, List, ListTree, Search } from '@lucide/vue'
import { iconFor } from '../iconography/symbols'
import { search, visibleEntries, type Catalog, type Entry } from './catalog'

const DimensionIcon = iconFor('dimension')
const DefinitionIcon = iconFor('definition-entry')
const OpenGroup = iconFor('open-folder')
const ClosedGroup = iconFor('closed-group')
const props = defineProps<{ catalog: Catalog; selected: Entry; compact: boolean }>()
const emit = defineEmits<{ select: [entry: Entry] }>()
const query = ref('')
const input = ref<HTMLInputElement>()
const items = ref<HTMLElement>()
const all = ref(!props.catalog.roots.length)
const expanded = ref(new Set([props.selected.key]))
const focused = ref(props.selected.key)
const tree = computed(() => !all.value && !query.value.trim())
const entries = computed(() => tree.value ? visibleEntries(props.catalog.roots, expanded.value) : search(props.catalog, query.value))
const tabStop = computed(() => entries.value.find(entry => entry.key === focused.value)?.key ?? entries.value[0]?.key)

function row(key: string) {
  return items.value?.querySelector<HTMLButtonElement>('[data-key="' + CSS.escape(key) + '"]')
}

function focus(find = false) {
  if (find) {
    input.value?.focus()
    input.value?.select()
    return
  }
  const target = row(focused.value) ?? items.value?.querySelector('button')
  if (target) target.focus()
  else input.value?.focus()
}

function view() {
  return { query: query.value, all: all.value }
}

async function reveal(entry: Entry, previous?: ReturnType<typeof view>) {
  query.value = previous?.query ?? ''
  all.value = previous?.all ?? !entry.dimension
  for (const ancestor of entry.parents) expanded.value.add(ancestor.key)
  if (!entry.definition) expanded.value.add(entry.key)
  focused.value = entry.key
  await nextTick()
  row(entry.key)?.scrollIntoView({ block: 'nearest' })
}
function goBack() {
  if (query.value) query.value = ''
  else if (all.value && props.catalog.roots.length) switchView(false)
  else return false
  return true
}
defineExpose({ focus, reveal, goBack, view })

function switchView(list: boolean) {
  query.value = ''
  all.value = list
  const selected = props.selected
  if (list) focused.value = props.catalog.positions.get(selected.definition?.card.id ?? '')?.[0]?.key ?? selected.key
  else if (selected.dimension) void reveal(selected)
  nextTick(() => row(focused.value)?.scrollIntoView({ block: 'nearest' }))
}

function toggle(entry: Entry) {
  if (expanded.value.has(entry.key)) expanded.value.delete(entry.key)
  else expanded.value.add(entry.key)
}

function choose(entry: Entry) {
  focused.value = entry.key
  if (!entry.definition) expanded.value.add(entry.key)
  if (!props.compact && query.value.trim() && !all.value && entry.dimension) void reveal(entry)
  emit('select', entry)
}

function keydown(event: KeyboardEvent, entry: Entry, index: number) {
  let target: Entry | undefined
  switch (event.key) {
    case 'ArrowDown': target = entries.value[index + 1]; break
    case 'ArrowUp': target = entries.value[index - 1]; break
    case 'Home': target = entries.value[0]; break
    case 'End': target = entries.value.at(-1); break
    case 'ArrowRight':
      if (!tree.value || !entry.children.length) return
      if (expanded.value.has(entry.key)) target = entry.children[0]
      else toggle(entry)
      break
    case 'ArrowLeft':
      if (!tree.value) return
      if (expanded.value.has(entry.key)) toggle(entry)
      else target = entry.parents.at(-1)
      break
    default: return
  }
  event.preventDefault()
  if (target) row(target.key)?.focus()
}

function current(entry: Entry) {
  return entry.key === props.selected.key || (!tree.value && !!entry.definition && entry.definition === props.selected.definition)
}
</script>

<template>
  <aside class="knowledge-nav" aria-label="Navegar pelo conhecimento">
    <div class="tools">
      <label class="lookup">
        <Search :size="16" aria-hidden="true" />
        <input ref="input" v-model="query" type="search" autocomplete="off" aria-label="Buscar cartões"
          placeholder="Buscar cartões" aria-keyshortcuts="Control+k Meta+k" @keydown.down.prevent="focus()"
          @input="items?.scrollTo(0, 0)" />
        <kbd v-if="!query">Ctrl K</kbd>
      </label>
      <div class="modes" role="group" aria-label="Exibição">
        <button type="button" :aria-pressed="!all" @click="switchView(false)"><ListTree :size="16" /> Árvore</button>
        <button type="button" :aria-pressed="all" @click="switchView(true)"><List :size="16" /> Todos os cartões</button>
      </div>
    </div>
    <div ref="items" class="entries" :role="tree ? 'tree' : 'group'" :aria-label="tree ? 'Árvore de conhecimento' : 'Resultados'">
      <p v-if="!entries.length" role="status">{{ query.trim() ? 'Nenhum resultado para esta busca.' : 'Nenhuma definição disponível.' }}</p>
      <div v-else-if="!tree" class="results" role="status">
        {{ query.trim() ? (entries.length === 1 ? '1 resultado' : entries.length + ' resultados')
                       : (entries.length === 1 ? '1 cartão' : entries.length + ' cartões') }}
      </div>
      <button v-for="(entry, index) in entries" :key="entry.key" :data-key="entry.key"
        type="button" :class="{ branch: !entry.definition, current: current(entry) }" :role="tree ? 'treeitem' : undefined"
        :aria-level="tree ? entry.parents.length + 1 : undefined" :aria-label="entry.title"
        :aria-expanded="tree && entry.children.length ? expanded.has(entry.key) : undefined"
        :aria-selected="tree ? current(entry) : undefined" :aria-current="!tree && current(entry) || undefined"
        :style="{ '--depth': tree ? entry.parents.length : 0 }" :tabindex="entry.key === tabStop ? 0 : -1"
        @focus="focused = entry.key" @keydown="keydown($event, entry, index)" @click="choose(entry)">
        <span v-if="tree && entry.children.length" class="twisty" aria-hidden="true" @click.stop="toggle(entry)">
          <component :is="expanded.has(entry.key) ? ChevronDown : ChevronRight" :size="15" />
        </span>
        <component :is="entry.definition ? DefinitionIcon : !entry.parents.length ? DimensionIcon : expanded.has(entry.key) ? OpenGroup : ClosedGroup"
          :size="16" class="symbol" aria-hidden="true" />
        <span class="name">
          <span>{{ entry.title }}</span>
          <small v-if="!tree">{{ entry.definition?.card.id ?? (entry.group ? 'Grupo' : 'Dimensão') }}</small>
        </span>
        <span v-if="!tree && entry.definition && (catalog.positions.get(entry.definition.card.id)?.length ?? 0) > 1"
          class="repeats">{{ catalog.positions.get(entry.definition.card.id)?.length }} locais</span>
      </button>
    </div>
    <slot />
  </aside>
</template>

<style scoped>
.knowledge-nav {
  display: flex; flex-direction: column; min-height: 0; min-width: 0;
  width: clamp(17rem, 26%, 28rem); border-inline-end: 1px solid var(--line); background: var(--surface);
}
.compact .knowledge-nav { width: 100%; border: 0 }
.tools { display: grid; gap: var(--space-3); padding: var(--space-4); border-bottom: 1px solid var(--line) }
.lookup { display: flex; align-items: center; position: relative; color: var(--muted); min-width: 0 }
.lookup svg { position: absolute; left: var(--space-3); pointer-events: none }
.lookup input { padding-inline-start: calc(var(--space-5) + var(--icon-size)) }
.lookup kbd {
  position: absolute; right: var(--space-2); font: 500 var(--font-size-2xs) var(--sans); background: var(--surface);
  border: 1px solid var(--line); border-radius: var(--radius-sm); padding: var(--space-half) var(--space-1-5); pointer-events: none;
}
.modes {
  display: flex; gap: var(--space-1); padding: 3px; border-radius: var(--radius-md);
  background: var(--hover); font-size: var(--font-size-xs); color: var(--sub); font-weight: 580;
}
.modes button { display: flex; align-items: center; justify-content: center; gap: var(--space-1-5); flex: 1 1 auto; min-height: var(--control-sm); padding: var(--space-1) }
.modes button[aria-pressed="true"] { background: var(--raised); color: var(--text); box-shadow: 0 1px 3px color-mix(in srgb, var(--text) 12%, transparent) }
.modes button:hover, .modes button[aria-pressed="true"] svg { color: var(--accent) }
.entries { padding: var(--space-2); flex: 1; min-height: 0; overflow-y: auto; overscroll-behavior: contain }
.entries p { margin: var(--space-3); color: var(--muted) }
.results { margin: var(--space-1) var(--space-2) var(--space-2); color: var(--muted); font-size: var(--font-size-xs); font-weight: 560 }
.entries button {
  --step: var(--space-3-5);
  display: flex; align-items: center; width: 100%; min-height: var(--control-md);
  gap: var(--space-2); padding: var(--space-1-5) var(--space-2);
  padding-inline-start: calc(var(--space-2) + var(--step) * var(--depth));
  text-align: start; color: var(--sub); font-weight: 480; line-height: 1.38;
}
.entries[role="tree"] button:not([aria-expanded]) { padding-inline-start: calc(var(--space-2) + var(--step) * var(--depth) + var(--space-5)) }
.entries button.branch { font-weight: 600; color: var(--text) }
.entries button:hover { background: var(--hover); color: var(--text) }
.entries button.current { background: var(--wash); color: var(--accent); box-shadow: inset 3px 0 var(--primary); font-weight: 620 }
.twisty {
  display: grid; place-items: center; align-self: stretch; flex: none; width: var(--space-6);
  margin: calc(-1 * var(--space-1-5)) calc(-1 * var(--space-1)) calc(-1 * var(--space-1-5)) calc(-1 * var(--space-2));
}
.twisty:hover { color: var(--accent) }
.symbol { color: var(--muted) }
.branch .symbol, .current .symbol { color: var(--accent) }
.name { overflow-wrap: anywhere; flex: 1; min-width: 0 }
.name small { display: block; color: var(--muted); font-size: var(--font-size-xs); margin-top: var(--space-half); font-weight: 430 }
.repeats { color: var(--muted); font-size: var(--font-size-2xs) }
@container stage (max-width: 53rem) {
  .knowledge-nav { width: 16rem }
  .tools { padding: var(--space-3); gap: var(--space-2) }
  .entries button { --step: var(--space-2-5) }
  .lookup kbd { display: none }
}
@media (pointer: coarse) {
  .entries button, .modes button { min-height: 44px }
  .twisty { width: var(--space-8); margin-inline-end: calc(-1 * var(--space-2)) }
  .lookup kbd { display: none }
}
</style>
