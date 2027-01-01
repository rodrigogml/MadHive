<script setup lang="ts">
import { computed, nextTick, ref, shallowRef, watch } from 'vue'
import {
  Braces, Brackets, ChevronDown, ChevronRight, ChevronsDownUp, ChevronsUpDown,
  CodeXml, CornerDownRight, FileCode2, FunctionSquare, GitBranch, Hash, ListTree, Type, X,
} from '@lucide/vue'
import type { StructureNode } from './analysis/layout'
import { firstIndex } from './textPositions'
import { iconFor } from '../iconography/symbols'

const Bookmark = iconFor('line-bookmark')

const props = defineProps<{
  tree: StructureNode[]
  selected?: number
  source: string
  position: (offset: number) => number
  canFold: boolean
  bookmarks?: number[]
}>()
const emit = defineEmits<{ select: [node: StructureNode]; close: []; foldAll: [close: boolean]; jump: [line: number] }>()
const panel = ref<HTMLElement>()
const cursor = ref(0)
const hidden = shallowRef(new Set<number>())
const filter = ref('')
const icons = new Map([
  ['class', Braces], ['object', Braces], ['array', Brackets], ['function', FunctionSquare],
  ['method', FunctionSquare], ['type', Type], ['branch', GitBranch], ['condition', GitBranch],
  ['if', GitBranch], ['else', GitBranch], ['elif', GitBranch], ['elseif', GitBranch], ['switch', GitBranch],
  ['tag', CodeXml], ['property', CornerDownRight], ['heading', Hash], ['record', ListTree],
])
const lines = computed(() => {
  const starts = [0]
  for (const m of props.source.matchAll(/\r\n?|\n/g)) starts.push(m.index + m[0].length)
  return starts
})
function line(item: StructureNode) {
  const pos = props.position(item.from)
  return firstIndex(0, lines.value.length, i => lines.value[i] > pos)
}

const visible = computed(() => {
  const term = filter.value.trim().toLowerCase()
  if (term) {
    const matches = new Set<number>()
    for (const item of props.tree) {
      if (!item.label.toLowerCase().includes(term)) continue
      let id: number | undefined = item.id
      while (id !== undefined && !matches.has(id)) {
        matches.add(id)
        id = props.tree[id].parent
      }
    }
    return props.tree.filter(item => matches.has(item.id))
  }
  let limit = Infinity
  return props.tree.filter(item => {
    if (item.depth > limit) return false
    limit = hidden.value.has(item.id) ? item.depth : Infinity
    return true
  })
})

function toggle(item: StructureNode) {
  if (!item.children || filter.value) return
  const next = new Set(hidden.value)
  if (!next.delete(item.id)) next.add(item.id)
  hidden.value = next
  cursor.value = item.id
}
function move(id: number) {
  cursor.value = id
  nextTick(() => panel.value?.querySelector<HTMLElement>('[data-node="' + id + '"]')?.focus())
}
function keyboard(event: KeyboardEvent, item: StructureNode, i: number) {
  switch (event.key) {
    case 'Enter': case ' ': emit('select', item); break
    case 'Home': move(visible.value[0].id); break
    case 'End': move(visible.value.at(-1)!.id); break
    case 'ArrowDown': move(visible.value[i + 1]?.id ?? item.id); break
    case 'ArrowUp': move(visible.value[i - 1]?.id ?? item.id); break
    case 'ArrowRight':
      if (hidden.value.has(item.id) && !filter.value) toggle(item)
      else if (visible.value[i + 1]?.parent === item.id) move(visible.value[i + 1].id)
      break
    case 'ArrowLeft':
      if (item.children && !hidden.value.has(item.id) && !filter.value) toggle(item)
      else if (item.parent !== undefined) move(item.parent)
      break
    default: return
  }
  event.preventDefault()
  event.stopPropagation()
}
watch(visible, list => {
  if (!list.some(item => item.id === cursor.value)) cursor.value = list[0]?.id ?? 0
})
watch(() => props.selected, id => {
  if (id === undefined) return
  const next = new Set(hidden.value)
  for (let p = props.tree[id]?.parent; p !== undefined; p = props.tree[p].parent) next.delete(p)
  hidden.value = next
  cursor.value = id
  nextTick(() => panel.value?.querySelector('[aria-selected="true"]')?.scrollIntoView({ block: 'nearest' }))
}, { immediate: true })
</script>

<template>
  <aside ref="panel" class="outline" aria-label="Estrutura do arquivo" @keydown.esc.stop.prevent="emit('close')">
    <div class="outline-tools">
      <strong>Estrutura</strong>
      <template v-if="tree.some(item => item.children)">
        <button class="icon" type="button" title="Recolher árvore" aria-label="Recolher árvore" :disabled="!!filter"
          @click="hidden = new Set(tree.filter(item => item.children).map(item => item.id))">
          <ChevronsDownUp :size="16" />
        </button>
        <button class="icon" type="button" title="Expandir árvore" aria-label="Expandir árvore" :disabled="!!filter"
          @click="hidden = new Set()"><ChevronsUpDown :size="16" /></button>
      </template>
      <button class="icon" type="button" title="Fechar estrutura" aria-label="Fechar estrutura" @click="emit('close')">
        <X :size="16" />
      </button>
    </div>
    <details v-if="bookmarks?.length" open class="bookmarks">
      <summary>Marcadores ({{ bookmarks.length }})</summary>
      <button v-for="number in bookmarks" :key="number" type="button" :aria-label="'Ir ao marcador da linha ' + number"
        @click="emit('jump', number)">
        <Bookmark :size="14" /><span>{{ number }}</span>
        <span class="label">{{ source.slice(lines[number - 1], lines[number]).trim() }}</span>
      </button>
    </details>
    <input v-if="tree.length > 12" v-model.trim="filter" aria-label="Filtrar estrutura" placeholder="Filtrar estrutura"
      type="search" @keydown.down.prevent="visible.length && move(visible[0].id)" />
    <div v-if="tree.length" role="tree" aria-label="Estrutura" class="nodes">
      <div v-for="(item, index) in visible" :key="item.id" role="treeitem" :aria-label="item.label"
        :data-node="item.id" :aria-level="item.depth + 1" :aria-selected="selected === item.id"
        :aria-expanded="item.children ? !!filter || !hidden.has(item.id) : undefined"
        :title="item.label + ' · Linha ' + line(item)" :tabindex="cursor === item.id ? 0 : -1"
        :style="{ paddingInlineStart: Math.min(item.depth, 12) * .85 + 'rem' }"
        @focus="cursor = item.id" @click="emit('select', item)" @keydown="keyboard($event, item, index)">
        <span class="disclosure" @click.stop="item.children ? toggle(item) : emit('select', item)">
          <component :is="hidden.has(item.id) && !filter ? ChevronRight : ChevronDown" v-if="item.children" :size="15" />
        </span>
        <component :is="icons.get(item.kind) ?? FileCode2" class="symbol" :size="15" aria-hidden="true" />
        <span class="label">{{ item.label }}</span>
        <small>{{ line(item) }}</small>
      </div>
      <p v-if="!visible.length" role="status">Nenhum resultado</p>
    </div>
    <div v-if="canFold" class="fold-tools">
      <button type="button" @click="emit('foldAll', true)">Recolher blocos</button>
      <button type="button" @click="emit('foldAll', false)">Expandir blocos</button>
    </div>
  </aside>
</template>

<style scoped>
.outline {
  display: flex; flex-direction: column; flex: 0 0 clamp(16rem, 25%, 21rem); min-height: 0; min-width: 0;
  background: var(--surface); border-right: 1px solid var(--line); color: var(--text);
}
.outline-tools, .fold-tools { display: flex; align-items: center; padding: var(--space-1) var(--space-2) }
.outline-tools { border-bottom: 1px solid var(--line) }
.bookmarks { font-size: var(--font-size-sm); padding: var(--space-2); overflow: auto; border-bottom: 1px solid var(--line) }
.bookmarks:has(~ .nodes) { max-height: 36% }
.bookmarks summary { cursor: pointer; padding-inline: var(--space-1); color: var(--sub) }
.bookmarks button { display: flex; width: 100%; align-items: center; min-height: var(--control-md); gap: var(--space-2); color: var(--accent) }
.bookmarks button:hover { background: var(--hover) }
.bookmarks svg { flex: none }
.bookmarks .label { color: var(--text) }
strong { margin: 0 auto 0 var(--space-2); font-size: var(--font-size-sm) }
input { margin: var(--space-2); width: auto; min-width: 0; font-size: var(--font-size-sm) }
.nodes { overflow: auto; overscroll-behavior: contain; flex: 1; padding: var(--space-1) }
[role=treeitem] {
  display: flex; align-items: center; gap: var(--space-1); min-height: var(--control-sm);
  padding-inline-end: var(--space-2); cursor: pointer; color: var(--sub);
  border-radius: var(--radius-sm); outline-offset: -2px; font-size: var(--font-size-sm);
}
[role=treeitem]:hover, .fold-tools button:hover { background: var(--hover); color: var(--text) }
[aria-selected=true] { background: var(--wash); color: var(--accent) }
.disclosure { width: 1.35rem; display: grid; place-items: center; flex: none; align-self: stretch }
.symbol { flex: none; color: var(--blue) }
.label { overflow: hidden; text-overflow: ellipsis; white-space: nowrap }
small { margin-left: auto; padding-left: var(--space-1); color: var(--muted); font-variant-numeric: tabular-nums }
p { color: var(--muted); text-align: center }
.fold-tools { border-top: 1px solid var(--line); gap: var(--space-1) }
.fold-tools button { flex: 1; padding: var(--space-2) 0; font-size: var(--font-size-xs); color: var(--sub) }
@media (pointer: coarse) {
  [role=treeitem], .fold-tools button { min-height: 42px }
  .disclosure { width: 1.85rem }
}
</style>
