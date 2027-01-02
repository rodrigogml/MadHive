<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import {
  ChevronDown, ChevronUp, Columns3, EyeOff, Focus, LayoutGrid, List, Map, Minus,
  Plus, Scan, Search, Table2, Waypoints, X,
} from '@lucide/vue'
import EditorCommandBar from '../../documents/EditorCommandBar.vue'
import { arrange, cardsFor } from './layout'
import { diagramKey, qualified, relations, type DiagramLayout, type DiagramTable } from './model'
import DiagramCanvas from './DiagramCanvas.vue'
import RelationDetails from './RelationDetails.vue'

const props = defineProps<{ tables: DiagramTable[] }>()
const layout = defineModel<DiagramLayout>('layout', { default: () => ({}) })
defineEmits<{ open: [table: DiagramTable]; expand: [table: DiagramTable]; hide: [table: DiagramTable] }>()

const canvas = ref<InstanceType<typeof DiagramCanvas>>()
const list = ref(false)
const map = ref(true)
const searching = ref(false)
const input = ref<HTMLInputElement>()
const linksTitle = ref<HTMLHeadingElement>()
const query = ref('')
const match = ref(0)
const fields = computed(() => layout.value.fields ?? 'all')
const zoom = computed(() => layout.value.zoom ?? 1)
const cards = computed(() => cardsFor(props.tables, fields.value))
const edges = computed(() => relations(props.tables))
const selected = ref<string>()
const selection = computed(() => edges.value.find(edge => edge.id === selected.value))
const term = computed(() => query.value.trim().toLowerCase())
const matches = computed(() => cards.value.filter(({ table }) => !term.value
  || qualified(table).toLowerCase().includes(term.value)
  || table.columns.some(column => column.name.toLowerCase().includes(term.value))
  || table.foreignKeys.some(fk => fk.name.toLowerCase().includes(term.value))))
const current = computed(() => term.value ? matches.value[match.value]?.key : undefined)
const visibleEdges = computed(() => {
  if (!term.value) return edges.value
  const visible = new Set(matches.value.map(card => card.key))
  return edges.value.filter(edge => visible.has(diagramKey(edge.from)) || visible.has(diagramKey(edge.to)))
})

// Uma ampliação preserva as posições anteriores. Somente "Reorganizar" desloca os nós já dispostos.
const positions = computed(() => {
  const saved = layout.value.positions ?? []
  return saved.length === cards.value.length && saved.every((place, i) => diagramKey(place) === cards.value[i].key)
    ? saved : arrange(cards.value, saved)
})
watch(positions, places => {
  if (places !== layout.value.positions && cards.value.length) layout.value = { ...layout.value, positions: places }
}, { immediate: true })

function find(delta: number) {
  const length = matches.value.length
  match.value = length ? (match.value + length + delta) % length : 0
  if (current.value) canvas.value?.locate(current.value)
}
watch(term, () => {
  match.value = 0
  find(0)
})
function toggleSearch() {
  searching.value = !searching.value
  if (searching.value) nextTick(() => input.value?.focus())
  else query.value = ''
}
function show(id: string) {
  selected.value = id
  list.value = false
  nextTick(() => {
    if (selection.value) canvas.value?.locate(diagramKey(selection.value.from))
  })
}
function toggleFields() {
  const next = { all: 'keys', keys: 'none', none: 'all' } as const
  layout.value = { ...layout.value, fields: next[fields.value] }
}
function organize() {
  layout.value = { ...layout.value, positions: arrange(cards.value, positions.value, true) }
  nextTick(() => canvas.value?.fit())
}
</script>

<template>
  <section class="viewer" aria-label="Diagrama de relacionamentos">
    <EditorCommandBar class="view-tools" role="group" aria-label="Exibição do diagrama">
      <button aria-label="Diagrama gráfico" :aria-pressed="!list" @click="list = false">
        <Waypoints :size="16" /><span>Diagrama</span>
      </button>
      <button aria-label="Lista de relacionamentos" :aria-pressed="list" @click="list = true">
        <List :size="17" /><span>Lista</span>
      </button>
      <button aria-label="Pesquisar no diagrama" :aria-pressed="searching" @click="toggleSearch">
        <Search :size="16" />
      </button>
      <span class="counts">{{ cards.length }} {{ cards.length === 1 ? 'objeto' : 'objetos' }} ·
        {{ edges.length }} {{ edges.length === 1 ? 'relação' : 'relações' }}</span>
      <template v-if="!list">
        <button :aria-label="({ all: 'Mostrar apenas chaves', keys: 'Ocultar campos', none: 'Mostrar todos os campos' })[fields]"
          :class="{ active: fields !== 'all' }" @click="toggleFields">
          <Columns3 :size="16" />
        </button>
        <button aria-label="Reorganizar tabelas não fixadas" @click="organize"><LayoutGrid :size="16" /></button>
        <button v-if="cards.length > 6" aria-label="Minimapa" :aria-pressed="map" @click="map = !map"><Map :size="16" /></button>
        <button aria-label="Reduzir diagrama" @click="canvas?.scale(zoom - .1)"><Minus :size="16" /></button>
        <button aria-label="Restaurar zoom do diagrama" @click="canvas?.scale(1)">{{ Math.round(zoom * 100) }}%</button>
        <button aria-label="Ampliar diagrama" @click="canvas?.scale(zoom + .1)"><Plus :size="16" /></button>
        <button aria-label="Ajustar diagrama à janela" @click="canvas?.fit()"><Scan :size="16" /></button>
      </template>
    </EditorCommandBar>
    <form v-if="searching" @submit.prevent="find(1)" @keydown.esc.stop.prevent="toggleSearch">
      <input ref="input" v-model="query" type="search" autocomplete="off" aria-label="Tabela, coluna ou relação"
        placeholder="Tabela, coluna ou relação" />
      <span role="status">{{ !list && current ? (match + 1) + ' / ' : '' }}{{ matches.length }}</span>
      <template v-if="!list && term">
        <button aria-label="Resultado anterior" @click="find(-1)" type="button"><ChevronUp :size="16" /></button>
        <button aria-label="Próximo resultado" type="submit"><ChevronDown :size="16" /></button>
      </template>
      <button aria-label="Fechar pesquisa do diagrama" type="button" @click="toggleSearch"><X :size="16" /></button>
    </form>
    <div v-if="list" class="relations">
      <h3>Objetos ({{ matches.length }})
        <button v-if="visibleEdges.length" @click="linksTitle?.focus()">Ir aos relacionamentos <ChevronDown :size="14" /></button>
      </h3>
      <div v-for="card in matches" :key="card.key" class="object">
        <button :aria-label="'Abrir ' + qualified(card.table)" @click="$emit('open', card.table)">
          <Table2 :size="15" /> <bdi>{{ qualified(card.table) }}</bdi>
        </button>
        <button :aria-label="'Localizar ' + qualified(card.table) + ' no diagrama'"
          @click="list = false; nextTick(() => canvas?.locate(card.key))"><Focus :size="15" /></button>
        <button v-if="card.outside" :aria-label="'Expandir entorno de ' + qualified(card.table)"
          @click="$emit('expand', card.table)"><Plus :size="15" />{{ card.outside }}</button>
        <button v-if="cards.length > 1" :aria-label="'Ocultar ' + qualified(card.table)"
          @click="$emit('hide', card.table)"><EyeOff :size="15" /></button>
        <details>
          <summary>{{ card.table.columns.length }} campos</summary>
          <p v-for="field in card.table.columns" :key="field.name">
            <code>{{ field.name }}</code> {{ field.type }}
            <strong>{{ card.labels(field.name).join(' · ') }}</strong>
            {{ field.nullable ? 'NULL' : 'NOT NULL' }}
          </p>
        </details>
      </div>
      <h3 ref="linksTitle" tabindex="-1">Relacionamentos ({{ visibleEdges.length }})</h3>
      <div v-for="edge in visibleEdges" :key="edge.id" class="relation">
        <RelationDetails :edge="edge" @open="$emit('open', $event)" />
        <button @click="show(edge.id)"><Waypoints :size="15" /> Ver ligação no diagrama</button>
      </div>
      <p v-if="!visibleEdges.length">Nenhuma ligação entre os objetos exibidos.</p>
    </div>
    <DiagramCanvas v-show="!list" ref="canvas" :cards="cards" :positions="positions" :zoom="zoom"
      :edges="edges" :selected="selection" :match="current" :term="term" :map="map && cards.length > 6"
      @open="$emit('open', $event)" @expand="$emit('expand', $event)" @hide="$emit('hide', $event)"
      @select="selected = $event" @move="layout = { ...layout, positions: $event }" @zoom="layout = { ...layout, zoom: $event }" />
    <RelationDetails v-if="!list && selection" class="detail" :edge="selection" closable
      @open="$emit('open', $event)" @close="selected = undefined" />
  </section>
</template>

<style scoped>
.viewer { display: flex; flex-direction: column; min-height: 0; min-width: 0; flex: 1; container-type: inline-size; font-size: var(--font-size-xs) }
.view-tools, form { display: flex; align-items: center; gap: var(--space-half); border-bottom: 1px solid var(--line); padding: var(--space-1); color: var(--sub) }
.view-tools { overflow-x: auto; flex: none }
button { display: inline-flex; align-items: center; gap: var(--space-1); min-width: var(--control-sm); min-height: var(--control-sm); justify-content: center; padding-inline: var(--space-1-5); flex: none; font-weight: 550 }
button:hover { background: var(--hover); color: var(--text) }
button[aria-pressed=true], .active { background: var(--wash); color: var(--accent) }
.counts { flex: 1; text-align: center }
form input { min-width: 0; flex: 1; color: var(--text); background: var(--field); border: 1px solid var(--edge); border-radius: var(--radius-sm); min-height: var(--control-sm); padding-inline: var(--space-2) }
form span { padding-inline: var(--space-1); font-variant-numeric: tabular-nums }
.relations { overflow: auto; overflow-wrap: anywhere; user-select: text; overscroll-behavior: contain }
h3 { color: var(--sub); padding: var(--space-2) var(--space-3); font-size: var(--font-size-sm); background: var(--surface) }
h3 button { font-size: var(--font-size-xs); color: var(--blue) }
h3, .object, .relation { border-bottom: 1px solid var(--line) }
.object { display: flex; align-items: center; padding: var(--space-1) var(--space-2); flex-wrap: wrap }
.object button:first-child { color: var(--blue); max-width: 100%; text-align: left }
details { margin-left: auto }
details[open] { width: 100% }
summary { cursor: pointer; padding: var(--space-1); color: var(--sub) }
strong { color: var(--accent) }
p { padding: var(--space-1) var(--space-3); color: var(--sub) }
code { font: inherit; font-family: var(--mono); color: var(--text) }
.relation button { color: var(--blue); margin-left: var(--space-1-5) }
.detail { max-height: 42%; overflow: auto; border-top: 1px solid var(--edge); flex: none }
@container (max-width: 36rem) { .counts { font-size: 0 } .view-tools button span { display: none } }
@media (pointer: coarse) { button { min-width: 44px; min-height: 44px } }
</style>
