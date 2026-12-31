<script setup lang="ts">
import { computed } from 'vue'
import { ChevronRight, Folder, FileText } from '@lucide/vue'
import { iconFor } from '../iconography/symbols'
import { branchStats, pathLabel, type Catalog, type Entry } from './catalog'
import { conditionBadge, directDependencies, instructionPath, sourceOf, stageTitle, type NavigationTab } from './navigation'
import NavigationConditions from './NavigationConditions.vue'
import FormattedText from './FormattedText.vue'
import NavigationTabs from './NavigationTabs.vue'

const props = defineProps<{ entry: Entry; catalog: Catalog; tab: NavigationTab }>()
defineEmits<{ follow: [entry: Entry]; selectTab: [tab: NavigationTab] }>()
const DefinitionIcon = iconFor('definition-entry')
const card = computed(() => props.entry.definition?.card)
const stage = computed(() => stageTitle(props.entry))
const badge = computed(() => conditionBadge(props.entry))
const dependencies = computed(() => directDependencies(props.entry, props.catalog))
const guidance = computed(() => instructionPath(props.entry))
const children = computed(() => props.entry.children.map(child => ({ child, badge: conditionBadge(child) })))
const paths = computed(() => props.catalog.positions.get(card.value?.id ?? '') ?? [])
const formats: Record<string, string> = {
  string: 'Texto', boolean: 'Booleano', number: 'Número', integer: 'Inteiro', array: 'Lista', object: 'Objeto', matrix: 'Matriz',
}
const format = computed(() => {
  const answer = card.value?.answer
  if (answer?.oneOf) return 'Alternativas'
  if (answer?.openEnum) return 'Enumeração extensível'
  if (answer?.enum) return 'Enumeração'
  if (answer?.type === 'array' && answer.items?.type === 'object') return 'Tabela'
  return formats[String(answer?.type)] ?? 'JSON'
})
</script>

<template>
  <div class="meta">
    {{ card ? 'Cartão' : entry.group ? 'Grupo' : 'Dimensão' }}
    <code>{{ sourceOf(entry)?.id }}</code>
    <span v-if="card">v{{ card.version }}</span>
    <span v-else-if="!entry.parents.length">v{{ entry.dimension?.version }}</span>
    <span v-if="stage" class="stage-title">{{ card ? 'Fase' : 'Fase padrão' }} · {{ stage }}</span>
  </div>
  <div class="heading"><h2>{{ entry.title }}</h2><slot name="actions" /></div>
  <NavigationTabs :entry="entry" :active="tab" @select="$emit('selectTab', $event)">
    <p v-if="card" class="intent"><FormattedText :text="card.intent" /></p>
    <div v-if="card || badge" class="tags">
      <strong v-if="badge">{{ badge }}</strong>
      <span v-if="card"><FileText :size="15" /> Resposta · {{ format }}</span>
    </div>
    <NavigationConditions :entry="entry" :catalog="catalog" @follow="$emit('follow', $event)" />
    <section v-if="dependencies.length" id="knowledge-dependencies" aria-labelledby="knowledge-dependencies-title">
      <h3 id="knowledge-dependencies-title">Dependências diretas</h3>
      <ul class="dependencies">
        <li v-for="{ id, target } in dependencies" :key="id">
          <button v-if="target" type="button" :title="id" @click="$emit('follow', target)">{{ target.title }}</button>
          <code v-else>{{ id }}</code>
        </li>
      </ul>
    </section>
    <section v-if="guidance.length" id="knowledge-instructions">
      <h3>Instruções de preenchimento</h3>
      <div v-for="{ item, instructions } in guidance" :key="item.key">
        <small v-if="guidance.length > 1 || item !== entry">{{ item === entry ? 'Neste item' : 'Em ' + item.title }}</small>
        <ol>
          <li v-for="(text, index) in instructions" :key="index">
            <FormattedText :text="text" mode="instruction" :catalog="catalog" @follow="$emit('follow', $event)" />
          </li>
        </ol>
      </div>
    </section>
    <template v-if="card">
      <section v-if="paths.length > 1">
        <h3>Posições na árvore</h3>
        <button v-for="path in paths" :key="path.key" type="button" :aria-current="entry.key === path.key"
          @click="path.key !== entry.key && $emit('follow', path)">{{ pathLabel(path) }}</button>
      </section>
      <section><h3>Resposta suficiente</h3><FormattedText class="criteria" :text="card.sufficiency.sufficient" mode="blocks" /></section>
      <section><h3>Resposta insuficiente</h3><FormattedText class="criteria" :text="card.sufficiency.insufficient" mode="blocks" /></section>
    </template>
    <div v-else class="contents">
      <button v-for="{ child, badge: childBadge } in children" :key="child.key" class="child" type="button" @click="$emit('follow', child)">
        <component :is="child.definition ? DefinitionIcon : Folder" :size="18" />
        <span class="label">{{ child.title }}<small v-if="child.definition">{{ child.definition.plainIntent }}</small></span>
        <strong v-if="childBadge">{{ childBadge }}</strong>
        <small v-if="!child.definition">{{ branchStats(child).cards }}</small>
        <ChevronRight :size="16" />
      </button>
    </div>
  </NavigationTabs>
</template>

<style scoped>
.meta, .heading, .tags, .tags span, button { display: flex; align-items: center; gap: var(--space-2) }
.meta, .heading, .tags { flex-wrap: wrap; gap: var(--space-3) }
.meta, small, p, .tags span, code { color: var(--sub) }
.meta { color: var(--accent); font-size: var(--font-size-xs); font-weight: 650 }
.stage-title { color: var(--sub); font-weight: 500 }
code { font: var(--font-size-xs) var(--mono); overflow-wrap: anywhere }
.heading { margin-block: var(--space-2) }
h2 { font-size: var(--font-size-2xl); letter-spacing: -.035em; line-height: 1.2 }
h3, .label { font-size: var(--font-size-base); font-weight: 620 }
.intent { font-size: var(--font-size-base); margin-top: 0 }
p, small, .criteria { line-height: 1.6; margin-top: var(--space-2) }
.criteria { color: var(--sub) }
ol { margin-block: var(--space-2); padding-inline-start: 1.4em; color: var(--sub); line-height: 1.6 }
ol li { padding-inline-start: var(--space-1); white-space: pre-line; overflow-wrap: anywhere }
ol li + li { margin-top: var(--space-2) }
ol li::marker { color: var(--accent); font-weight: 620 }
.dependencies {
  display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); list-style: none;
  margin: var(--space-1) 0 0; padding: 0;
}
.dependencies li { display: flex; align-items: center; min-width: 0; overflow-wrap: anywhere }
.dependencies button {
  min-height: var(--control-sm); color: var(--accent); text-decoration: underline; text-underline-offset: .15em;
}
.tags, section { margin-block: var(--space-4) var(--space-6) }
.tags strong, .child strong { color: var(--accent); background: var(--wash); padding: var(--space-1) var(--space-3); font-size: var(--font-size-xs); border-radius: 2rem }
.contents { display: flex; flex-direction: column; gap: var(--space-2) }
button { text-align: start; min-height: var(--control-md); color: var(--sub) }
button:hover, button[aria-current=true] { color: var(--accent) }
.child {
  width: 100%; gap: var(--space-3); padding: var(--space-4); color: var(--text); background: var(--surface);
  border: 1px solid var(--line); border-radius: var(--radius-md);
}
.child:hover { border-color: var(--accent) }
.label { flex: 1; min-width: 0 }
small { display: block; font-size: var(--font-size-sm); font-weight: 400 }
.child small { margin-top: var(--space-half) }
@container knowledge (max-width: 36rem) {
  h2 { font-size: var(--font-size-xl) }
  .child { padding: var(--space-3) }
}
@container knowledge (max-width: 28rem) {
  .child { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; row-gap: var(--space-2) }
  .child:has(> small) { grid-template-columns: auto minmax(0, 1fr) auto auto }
  .child strong { grid-area: 2 / 2; justify-self: start }
}
</style>
