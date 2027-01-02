<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue'
import { EyeOff, GripVertical, Pin, PinOff, Plus } from '@lucide/vue'
import EditorCommandBar from '../../documents/EditorCommandBar.vue'
import { connectors, header, line, width, type Card, type Node } from './layout'
import { qualified, type DiagramTable, type Position, type Relation } from './model'

const props = defineProps<{
  cards: Card[]; positions: Position[]; edges: Relation[]; zoom: number; map: boolean
  selected?: Relation; match?: string; term: string
}>()
const emit = defineEmits<{
  open: [table: DiagramTable]; expand: [table: DiagramTable]; hide: [table: DiagramTable]
  select: [id?: string]; move: [positions: Position[]]; zoom: [level: number]
}>()

const viewport = ref<HTMLDivElement>()
const frame = shallowRef({ x: 0, y: 0, w: 0, h: 0 })
const moving = shallowRef<{ index: number; x: number; y: number }>()
const nodes = computed<Node[]>(() => props.cards.map((card, index) => {
  const preview = moving.value
  const position = props.positions[index]
  return preview?.index === index ? { ...card, ...position, x: preview.x, y: preview.y } : { ...card, ...position }
}))
const paths = computed(() => connectors(props.edges, nodes.value))
const extent = computed(() => {
  let left = 0, right = 0, top = 0, bottom = 0
  for (const node of nodes.value) {
    left = Math.min(left, node.x)
    top = Math.min(top, node.y)
    right = Math.max(right, node.x + width)
    bottom = Math.max(bottom, node.y + node.height)
  }
  for (const path of paths.value) {
    right = Math.max(right, path.ends[0].x + 48, path.ends[1].x + 48)
    top = Math.min(top, path.top)
  }
  return { x: left - 24, y: top - 24, w: right - left + 48, h: bottom - top + 48 }
})

function measure() {
  const el = viewport.value
  if (el?.clientWidth && el.clientHeight) {
    frame.value = { x: el.scrollLeft, y: el.scrollTop, w: el.clientWidth, h: el.clientHeight }
  }
}
let observer: ResizeObserver
onMounted(() => {
  observer = new ResizeObserver(measure)
  observer.observe(viewport.value!)
  measure()
})
onBeforeUnmount(() => observer.disconnect())

const visible = computed(() => ({
  x: extent.value.x + frame.value.x / props.zoom, y: extent.value.y + frame.value.y / props.zoom,
  w: frame.value.w / props.zoom, h: frame.value.h / props.zoom,
}))
// Não montar centenas de cartões fora da tela. O minimapa usa só um retângulo por objeto.
function intersects(x: number, y: number, right: number, bottom: number) {
  const area = visible.value
  return x < area.x + area.w + 128 && right > area.x - 128 && y < area.y + area.h + 128 && bottom > area.y - 128
}
const rendered = computed(() => nodes.value.filter((node, index) => index === moving.value?.index
  || intersects(node.x, node.y, node.x + width, node.y + node.height)))
const wires = computed(() => paths.value.filter(path => intersects(path.left, path.top, path.right, path.bottom)))
function center(x: number, y: number) {
  const box = viewport.value!
  box.scrollTo((x - extent.value.x) * props.zoom - box.clientWidth / 2, (y - extent.value.y) * props.zoom - box.clientHeight / 2)
  measure()
}
function locate(key: string) {
  const node = nodes.value.find(item => item.key === key)
  if (!node) return
  const row = node.rows.findIndex(field => field.name.toLowerCase().includes(props.term))
  center(node.x + width / 2, node.y + (props.term && row >= 0 ? header + row * line : Math.min(node.height, visible.value.h) / 2))
}
function scale(value: number) {
  const { x, y, w, h } = visible.value
  emit('zoom', Math.max(.15, Math.min(2, Math.round(value * 100) / 100)))
  nextTick(() => center(x + Math.min(w, extent.value.w) / 2, y + Math.min(h, extent.value.h) / 2))
}
function fit() {
  scale(Math.floor(Math.min(frame.value.w / extent.value.w, frame.value.h / extent.value.h, 1) * 100) / 100)
  nextTick(() => center(extent.value.x + extent.value.w / 2, extent.value.y + extent.value.h / 2))
}
defineExpose({ locate, scale, fit })

function navigate(event: MouseEvent) {
  const map = event.currentTarget as SVGSVGElement
  const point = new DOMPoint(event.clientX, event.clientY).matrixTransform(map.getScreenCTM()!.inverse())
  center(point.x, point.y)
}

function change(index: number, patch: Partial<Position>) {
  const positions = [...props.positions]
  positions[index] = { ...positions[index], ...patch }
  emit('move', positions)
}
function pin(node: Node) {
  change(nodes.value.indexOf(node), { pinned: !node.pinned })
}
function nudge(node: Node, event: KeyboardEvent) {
  const arrows: Record<string, number[]> = { ArrowUp: [0, -1], ArrowDown: [0, 1], ArrowLeft: [-1, 0], ArrowRight: [1, 0] }
  if (!Object.hasOwn(arrows, event.key)) return
  event.preventDefault()
  event.stopPropagation()
  const [x, y] = arrows[event.key]
  const amount = event.shiftKey ? 40 : 8
  change(nodes.value.indexOf(node), { x: limit(node.x + x * amount), y: limit(node.y + y * amount) })
  nextTick(() => locate(node.key))
}
const limit = (value: number) => Math.max(-1e7, Math.min(1e7, Math.round(value)))
let drag: { id: number; x: number; y: number; startX: number; startY: number; index?: number } | undefined
function start(event: PointerEvent, node?: Node) {
  if (event.button !== 0 || !event.isPrimary || drag || (!node && event.pointerType !== 'mouse')) return
  if (!node && (event.target as Element).closest('article, g, button')) return
  const el = event.currentTarget as HTMLElement
  el.setPointerCapture(event.pointerId)
  drag = {
    id: event.pointerId, x: event.clientX, y: event.clientY, startX: node?.x ?? frame.value.x,
    startY: node?.y ?? frame.value.y, index: node ? nodes.value.indexOf(node) : undefined,
  }
}
function move(event: PointerEvent) {
  if (event.pointerId !== drag?.id) return
  const dx = event.clientX - drag.x, dy = event.clientY - drag.y
  if (drag.index === undefined) viewport.value?.scrollTo(drag.startX - dx, drag.startY - dy)
  else moving.value = { index: drag.index, x: limit(drag.startX + dx / props.zoom), y: limit(drag.startY + dy / props.zoom) }
}
function end(event: PointerEvent) {
  if (event.pointerId !== drag?.id) return
  if (event.type === 'pointerup' && moving.value) {
    const { index, x, y } = moving.value
    change(index, { x, y })
  }
  drag = undefined
  moving.value = undefined
}
function selectedField(table: DiagramTable, name: string) {
  const edge = props.selected
  return (edge?.from === table && edge.fk.columns.includes(name)) || (edge?.to === table && edge.fk.references.includes(name))
}
</script>

<template>
  <div class="canvas">
    <div ref="viewport" class="scroll" tabindex="0" role="region" aria-label="Mapa de tabelas"
      @scroll="measure" @pointerdown="start($event)" @pointermove="move" @pointerup="end" @pointercancel="end"
      @lostpointercapture="end" @keydown.esc="emit('select')" @keydown.+.prevent="scale(zoom + .1)"
      @keydown.-.prevent="scale(zoom - .1)" @keydown.0.prevent="fit">
      <div class="plane" :style="{ width: extent.w * zoom + 'px', height: extent.h * zoom + 'px' }">
        <div class="layer" :style="{ transform: 'scale(' + zoom + ') translate(' + -extent.x + 'px,' + -extent.y + 'px)' }">
          <svg class="lines" role="group" aria-label="Ligações do diagrama">
            <g v-for="{ edge, path, ends } in wires" :key="edge.id" class="link"
              :class="{ chosen: selected?.id === edge.id }" @click="emit('select', edge.id)"
              @keydown.enter.prevent="emit('select', edge.id)" @keydown.space.prevent="emit('select', edge.id)">
              <title>{{ edge.fk.name }} · {{ qualified(edge.from) }} → {{ qualified(edge.to) }}</title>
              <path class="hit" :d="path" />
              <path class="wire" :d="path" />
              <g v-for="(end, i) in ends" :key="i" :transform="'translate(' + end.x + ',' + end.y + ')'"
                :tabindex="i === 0 ? 0 : undefined" :role="i === 0 ? 'button' : undefined"
                :aria-pressed="i === 0 ? selected?.id === edge.id : undefined"
                :aria-label="i === 0 ? 'Ver relacionamento ' + edge.fk.name + ' de ' + qualified(edge.from) + ' para ' + qualified(edge.to) : undefined">
                <rect x="-18" y="-9" width="36" height="18" rx="5" />
                <text text-anchor="middle" y="4">{{ end.count }}</text>
              </g>
            </g>
          </svg>
          <article v-for="node in rendered" :key="node.key" :aria-label="qualified(node.table)"
            :class="{ related: selected?.from === node.table || selected?.to === node.table,
              match: match === node.key, moving: moving && nodes[moving.index] === node }"
            :style="{ left: node.x + 'px', top: node.y + 'px', width: width + 'px', height: node.height + 'px' }">
            <header :style="{ height: header + 'px' }">
              <button v-if="!node.pinned" class="grip" :aria-label="'Mover ' + qualified(node.table)"
                title="Arraste ou use as setas para mover" @pointerdown.stop="start($event, node)" @keydown="nudge(node, $event)">
                <GripVertical :size="16" />
              </button>
              <EditorCommandBar class="actions">
                <button class="title" :aria-label="'Abrir ' + qualified(node.table)" @click="emit('open', node.table)">
                  <small>{{ node.schema }}</small><bdi>{{ node.name }}</bdi>
                </button>
                <button v-if="node.outside" class="expand" :aria-label="'Expandir entorno de ' + qualified(node.table)"
                  @click="emit('expand', node.table)"><Plus :size="13" />{{ node.outside }}</button>
                <button :class="{ pinned: node.pinned }" :aria-label="(node.pinned ? 'Desafixar ' : 'Fixar ') + qualified(node.table)"
                  @click="pin(node)"><component :is="node.pinned ? PinOff : Pin" :size="14" /></button>
                <button v-if="cards.length > 1" :aria-label="'Ocultar ' + qualified(node.table)"
                  @click="emit('hide', node.table)"><EyeOff :size="14" /></button>
              </EditorCommandBar>
            </header>
            <div v-for="row in node.rows" :key="row.name" class="field"
              :title="row.name + ' · ' + row.type + (row.nullable ? ' NULL' : ' NOT NULL')"
              :class="{ lit: selectedField(node.table, row.name) || term && row.name.toLowerCase().includes(term) }"
              :style="{ height: line + 'px' }">
              <bdi>{{ row.name }}</bdi><span>{{ row.type }}</span>
              <strong v-for="key in row.keys" :key="key" :class="key">{{ key }}</strong>
            </div>
          </article>
        </div>
      </div>
    </div>
    <svg v-if="map && !term && (visible.w < extent.w || visible.h < extent.h)" class="map"
      :viewBox="[extent.x, extent.y, extent.w, extent.h].join(' ')" aria-hidden="true" @click="navigate">
      <rect v-for="node in nodes" :key="node.key" :x="node.x" :y="node.y" :width="width" :height="node.height" />
      <rect :x="visible.x" :y="visible.y" :width="visible.w" :height="visible.h" class="frame" />
    </svg>
  </div>
</template>

<style scoped>
.canvas { flex: 1; min-height: 0; position: relative; isolation: isolate }
.scroll {
  position: absolute; inset: 0; overflow: auto; display: flex; overscroll-behavior: contain; user-select: none;
  background: radial-gradient(circle, var(--edge) .8px, transparent 1px) 0 0 / 18px 18px var(--bg); cursor: grab;
}
.scroll:focus-visible { outline-offset: -2px }
.plane { position: relative; overflow: hidden; flex: none; margin: auto }
.layer, .lines { position: absolute; top: 0; left: 0; transform-origin: 0 0 }
.lines { width: 1px; height: 1px; overflow: visible; color: var(--blue) }
.link { cursor: pointer }
.link:is(:hover, :focus-within, .chosen) { color: var(--accent) }
path { stroke: currentColor; fill: none; stroke-linejoin: round; stroke-width: 1.6px }
.link:is(:hover, :focus-within, .chosen) .wire { stroke-width: 3px }
.hit { stroke: transparent; stroke-width: 18px; pointer-events: stroke }
.lines rect { fill: var(--bg) }
text { fill: currentColor; font: 650 12px var(--sans) }
article {
  position: absolute; border: 1px solid var(--edge); border-radius: 9px; background: var(--paper);
  box-shadow: 0 3px 9px color-mix(in srgb, var(--text) 6%, transparent); overflow: hidden; cursor: default;
}
article.related { border-color: var(--blue) }
article.match { outline: 2px solid var(--accent) }
article.moving { z-index: 1; box-shadow: var(--shadow-float) }
header, .actions, .field, button { display: flex; align-items: center }
header { padding: 0 4px; background: var(--surface); border-bottom: 1px solid var(--line) }
.actions { flex: 1; min-width: 0; gap: 1px }
button { color: var(--muted); justify-content: center; min-width: 27px; min-height: 34px; outline-offset: -2px; font-size: 12px }
button:hover { background: var(--hover); color: var(--text) }
.grip { min-width: 22px; cursor: grab; touch-action: none }
.grip:active { cursor: grabbing }
.pinned { color: var(--accent); background: var(--wash) }
.title { flex: 1; min-width: 0; color: var(--text); display: block; text-align: left; padding: 0 5px; font-size: 13px; font-weight: 650 }
.title:hover { color: var(--accent) }
.title bdi, .title small, .field bdi, .field span { overflow: hidden; white-space: nowrap; text-overflow: ellipsis; display: block }
.title small { color: var(--sub); font-size: 10px; font-weight: 450 }
.expand, .FK { color: var(--blue) }
.field { padding: 0 10px; gap: 6px; font: 12px var(--mono) }
header + .field { margin-top: 4px }
.field bdi { flex: 1 }
.field span { color: var(--muted); font-size: 11px; max-width: 38% }
.field.lit { background: var(--wash); color: var(--accent) }
.field strong { font: 650 10px var(--sans) }
.PK { color: var(--accent) }
.UK { color: var(--purple) }
.map { position: absolute; right: var(--space-3); bottom: var(--space-3); width: min(22%, 160px); height: min(23%, 110px);
  background: var(--paper); border: 1px solid var(--edge); border-radius: var(--radius-sm); cursor: crosshair; fill: var(--muted) }
.frame { fill: var(--wash); stroke: var(--accent); vector-effect: non-scaling-stroke; stroke-width: 1.5px }
@media (pointer: coarse) { button { min-width: 36px; min-height: 44px } .grip { min-width: 30px } .title { min-width: 0 } }
</style>
