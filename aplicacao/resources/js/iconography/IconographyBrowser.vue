<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { ArrowLeft, Search } from '@lucide/vue'
import icons from '../../../../definitions/iconography/icons.json'
import { groupIcons, scopes, type IconScope } from './catalog'
import { iconFor, sourceOf } from './symbols'

const props = defineProps<{ active: boolean }>()
const scope = ref<IconScope>('general')
const categories = computed(() => [...new Set(icons.filter(icon => icon.scope === scope.value).map(icon => icon.category))])
const query = ref('')
const category = ref('')
const selection = ref('')
const compact = ref(false)
const reading = ref(false)
const container = ref<HTMLElement>()
const input = ref<HTMLInputElement>()
const gallery = ref<HTMLElement>()
const sheet = ref<HTMLElement>()
const groups = computed(() => groupIcons(icons, scope.value, category.value, query.value))
const otherScope = computed(() => scope.value === 'general' ? 'madhive' : 'general')
const otherResults = computed(() => {
  if (!query.value.trim()) return 0
  const results = groupIcons(icons, otherScope.value, '', query.value)
  return Array.from(results.values()).reduce((total, group) => total + group.length, 0)
})
const selected = computed(() => {
  const results = Array.from(groups.value.values()).flat()
  return results.find(icon => icon.id === selection.value) ?? results[0]
})

function filter() {
  reading.value = false
  gallery.value?.scrollTo(0, 0)
  sheet.value?.scrollTo(0, 0)
}

function changeScope(next: IconScope) {
  if (scope.value === next) return
  scope.value = next
  selection.value = category.value = ''
  filter()
}

async function show(id: string) {
  selection.value = id
  reading.value = true
  await nextTick()
  sheet.value?.scrollTo(0, 0)
  if (compact.value) sheet.value?.focus({ preventScroll: true })
}

async function browse(search = false) {
  reading.value = false
  await nextTick()
  if (search) {
    input.value?.select()
    input.value?.focus()
  } else gallery.value?.querySelector<HTMLButtonElement>('[aria-pressed="true"]')?.focus({ preventScroll: true })
}

function goBack() {
  if (compact.value && reading.value) void browse()
  else if (query.value || category.value) {
    if (query.value) query.value = ''
    else category.value = ''
    filter()
  } else return false
  return true
}
defineExpose({ goBack })

function shortcut(event: KeyboardEvent) {
  if (!props.active || document.querySelector('dialog[open]')) return
  if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
    event.preventDefault()
    void browse(true)
  }
}

const resize = new ResizeObserver(([entry]) => {
  if (entry.contentRect.width) compact.value = entry.contentRect.width < 680
})
onMounted(() => {
  if (container.value) resize.observe(container.value)
  window.addEventListener('keydown', shortcut)
})
onBeforeUnmount(() => {
  resize.disconnect()
  window.removeEventListener('keydown', shortcut)
})
</script>

<template>
  <div ref="container" class="iconography" :class="{ compact }">
    <div v-show="!compact || !reading" class="catalog">
      <div class="controls">
        <div class="scopes" role="group" aria-label="Escopo da iconografia">
          <button v-for="(label, key) in scopes" :key="key" type="button"
            :aria-pressed="scope === key" :aria-label="label" @click="changeScope(key)">
            {{ label }}
            <small v-if="otherResults && key === otherScope">{{ otherResults }}</small>
          </button>
        </div>
        <label class="lookup">
          <Search :size="16" aria-hidden="true" />
          <input ref="input" v-model="query" type="search" aria-label="Buscar ícones" placeholder="Buscar ícones"
            autocomplete="off" spellcheck="false" aria-keyshortcuts="Control+K Meta+K" @input="filter" />
          <kbd v-if="!query">Ctrl K</kbd>
        </label>
        <select v-model="category" :aria-label="scope === 'general' ? 'Função do ícone' : 'Módulo do MadHive'" @change="filter">
          <option value="">{{ scope === 'general' ? 'Todas as funções' : 'Todos os módulos' }}</option>
          <option v-for="name in categories" :key="name">{{ name }}</option>
        </select>
      </div>
      <div ref="gallery" class="gallery" aria-label="Catálogo de ícones" role="region">
        <section v-for="[name, entries] in groups" :key="name">
          <h2>{{ name }} <small>{{ entries.length }}</small></h2>
          <div class="tiles">
            <button v-for="icon in entries" :key="icon.id" type="button"
              :aria-pressed="(compact ? selection : selected?.id) === icon.id"
              :title="icon.title" @click="show(icon.id)">
              <component :is="iconFor(icon.id)" class="drawing" aria-hidden="true" />
              <span>{{ icon.title }}</span>
            </button>
          </div>
        </section>
        <div v-if="!groups.size" class="empty" role="status">
          <Search :size="26" aria-hidden="true" />
          <p>Nenhum ícone encontrado.</p>
          <button v-if="otherResults" type="button" class="action" @click="changeScope(otherScope)">
            Ver em {{ scopes[otherScope] }} ({{ otherResults }})
          </button>
          <button type="button" class="action" @click="query = category = ''; filter(); input?.focus()">Limpar filtros</button>
        </div>
      </div>
    </div>

    <article v-if="selected" v-show="!compact || reading" ref="sheet" tabindex="-1" :aria-label="selected.title">
      <button v-if="compact" type="button" class="back" @click="browse()">
        <ArrowLeft :size="16" /> Voltar aos ícones
      </button>
      <div class="preview" :class="{ danger: selected.tone === 'danger' }">
        <component :is="iconFor(selected.id)" class="drawing" aria-hidden="true" />
      </div>
      <div class="identity">
        <span>{{ scope === 'general' ? 'Uso geral' : 'MadHive' }} · {{ selected.category }}</span>
        <code>{{ selected.id }}</code>
      </div>
      <h2>{{ selected.title }}</h2>
      <p>{{ selected.use }}</p>
      <template v-if="selected.patterns?.length">
        <h3>Nomes e extensões</h3>
        <div class="patterns"><code v-for="pattern in selected.patterns" :key="pattern">{{ pattern }}</code></div>
      </template>
      <h3>Exemplos de uso</h3>
      <ul>
        <li v-for="example in selected.examples" :key="example">{{ example }}</li>
      </ul>
      <h3>Quando evitar</h3>
      <p>{{ selected.avoid }}</p>
      <div class="source">
        <div v-if="selected.tone === 'danger'"><strong>Estilo</strong><span class="danger">Perigo · danger</span></div>
        <div><strong>Representação</strong><span>SVG · {{ sourceOf(selected.symbol) }}</span></div>
        <div><strong>Componente</strong><code>{{ selected.symbol }}</code></div>
      </div>
    </article>
  </div>
</template>

<style scoped>
.iconography, .catalog { display: flex; min-width: 0; min-height: 0; flex: 1 }
.catalog { flex-direction: column; container: gallery / inline-size }
.controls {
  display: grid; grid-template-columns: auto minmax(0, 1fr) minmax(11rem, 13rem); align-items: center;
  gap: var(--space-3); padding: var(--space-4) var(--panel-inset); border-bottom: 1px solid var(--line);
}
.scopes {
  display: flex; gap: var(--space-1); padding: 3px; border-radius: var(--radius-md); background: var(--hover);
  min-height: calc(40 * var(--size-unit));
}
.scopes button {
  flex: 1 0 auto; padding: var(--space-1) var(--space-3); color: var(--sub); font-weight: 560;
}
.scopes button:hover { color: var(--accent) }
.scopes button[aria-pressed="true"] { background: var(--paper); color: var(--text); box-shadow: var(--shadow-card) }
.scopes small { color: var(--accent); font-weight: 650; margin-inline-start: var(--space-1) }
.lookup { display: flex; align-items: center; position: relative; min-width: 0; color: var(--muted) }
.lookup svg { position: absolute; left: var(--space-3) }
.lookup input { padding-inline-start: calc(var(--space-5) + var(--icon-size)) }
.lookup kbd {
  position: absolute; right: var(--space-3); font: 500 var(--font-size-xs) var(--sans);
  background: var(--surface); border-radius: var(--radius-sm); padding: var(--space-half) var(--space-1-5);
  border: 1px solid var(--line); pointer-events: none;
}
.gallery, article { overflow-y: auto; overscroll-behavior: contain; padding: var(--panel-inset); overflow-wrap: anywhere }
.gallery { flex: 1; min-height: 0 }
.gallery section + section { margin-block-start: var(--space-6) }
.gallery h2 { display: flex; align-items: baseline; gap: var(--space-2); margin: 0 0 var(--space-3); font-size: var(--font-size-md) }
.gallery small { font-size: var(--font-size-xs); font-weight: 500; color: var(--muted) }
.tiles {
  display: grid; gap: var(--space-2);
  grid-template-columns: repeat(auto-fill, minmax(min(100%, max(calc(98 * var(--size-unit)), calc(7 * var(--font-size-base)))), 1fr));
}
.tiles button {
  display: flex; flex-direction: column; align-items: center; justify-content: center;
  gap: var(--space-2-5); padding: var(--space-3) var(--space-1-5); min-height: calc(92 * var(--size-unit));
  border-radius: var(--radius-md); border: 1px solid var(--line); color: var(--sub);
  font-size: var(--font-size-xs); line-height: 1.3; font-weight: 500;
}
.drawing { width: calc(24 * var(--icon-unit)); height: calc(24 * var(--icon-unit)); zoom: 1 }
.tiles button:hover { background: var(--surface); color: var(--text); border-color: var(--edge) }
.tiles button[aria-pressed="true"] {
  border-color: var(--primary); background: var(--wash); color: var(--accent); font-weight: 620;
}
.empty { min-height: 100%; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: var(--space-3); color: var(--muted) }
article {
  width: clamp(20rem, 31%, 30rem); border-inline-start: 1px solid var(--line); outline: none;
  background: var(--surface); color: var(--sub); line-height: 1.6;
}
.preview {
  display: grid; place-items: center; height: calc(132 * var(--icon-unit)); color: var(--text);
  background: radial-gradient(var(--line) 1px, transparent 1px) center / 12px 12px var(--paper);
  border: 1px solid var(--line); border-radius: var(--radius-lg);
}
.preview .drawing { width: calc(56 * var(--icon-unit)); height: calc(56 * var(--icon-unit)) }
.danger { color: var(--red) }
.identity { display: flex; gap: var(--space-3); flex-wrap: wrap; align-items: center; margin: var(--space-5) 0 var(--space-1) }
.identity span { font-size: var(--font-size-2xs); font-weight: 700; color: var(--accent); letter-spacing: .08em; text-transform: uppercase }
code { font: 450 var(--font-size-xs)/1.5 var(--mono); color: var(--muted) }
.patterns { display: flex; flex-wrap: wrap; gap: var(--space-1) }
.patterns code { background: var(--hover); color: var(--sub); padding: var(--space-half) var(--space-1-5); border-radius: var(--radius-sm) }
article h2 { font-size: var(--font-size-2xl); margin: 0 0 var(--space-2); color: var(--text) }
article h3 { margin: var(--space-5) 0 var(--space-1); font-size: var(--font-size-sm); font-weight: 630; color: var(--text) }
ul { margin: 0; padding-inline-start: var(--space-4) }
li::marker { color: var(--muted) }
.source { border-top: 1px solid var(--line); padding-top: var(--space-4); margin-top: var(--space-5) }
.source div { display: flex; justify-content: space-between; flex-wrap: wrap; gap: var(--space-2) }
.source div + div { margin-top: var(--space-2) }
.source strong { color: var(--text) }
.back { display: inline-flex; align-items: center; gap: var(--space-2); min-height: var(--control-lg); margin-bottom: var(--space-2); font-weight: 600 }
.compact article { width: 100%; border: 0; padding-block-start: var(--space-1) }
@container gallery (max-width: 51rem) {
  .controls { grid-template-columns: minmax(0, 1fr) 46%; gap: var(--space-2) }
  .scopes { grid-column: 1 / -1 }
}
@container gallery (max-width: 31rem) {
  .controls { grid-template-columns: minmax(0, 1fr); padding-block: var(--space-3) }
  .lookup kbd { display: none }
  .scopes button { flex-shrink: 1; padding-inline: var(--space-2) }
}
@media (pointer: coarse) {
  .lookup kbd { display: none }
  .scopes { min-height: 48px }
}
</style>
