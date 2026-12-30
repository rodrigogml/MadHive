<script setup lang="ts">
import { computed } from 'vue'
import {
  ArrowUpRight, ChevronDown, ChevronRight, CodeXml,
  Folder, GitBranch, Layers, MessageCircleQuestion, Network,
} from '@lucide/vue'
import { iconFor } from '../iconography/symbols'
import EvaluationExamples from './EvaluationExamples.vue'
import { branchStats, choicesFor, conditionOf, describeRule, pathLabel, usesFor, type Catalog, type Entry } from './catalog'

const DefinitionIcon = iconFor('definition-entry')
const GuidanceIcon = iconFor('guidance')
const props = withDefaults(defineProps<{ catalog: Catalog; entry: Entry; idPrefix?: string }>(), { idPrefix: 'knowledge' })
defineEmits<{ follow: [entry: Entry] }>()
const card = computed(() => props.entry.definition?.card)
const stats = computed(() => branchStats(props.entry))
const choices = computed(() => choicesFor(props.entry))
const hasDestinations = computed(() => choices.value.some(item => item.destinations.length))
const rules = computed(() => [...props.entry.parents, props.entry].filter(conditionOf)
  .map(item => ({ item, ...describeRule(item, props.catalog) })))
const uses = computed(() => usesFor(props.entry, props.catalog))
const examples = computed(() => props.catalog.data.templates.filter(item => card.value && Object.hasOwn(item.answers, card.value.id)))
const occurrences = computed(() => props.catalog.positions.get(card.value?.id ?? '') ?? [])
const scope = computed(() => {
  if (!props.entry.dimension) return 'Sem posição na árvore'
  if (props.entry.leaf?.scope === 'product') return 'Produto'
  const surface = [props.entry, ...props.entry.parents.slice().reverse()].find(item => item.group?.surface)
  return surface ? surface.title : 'Contexto'
})

function total(count: number, singular: string, plural: string) {
  return count + ' ' + (count === 1 ? singular : plural)
}
</script>

<template>
  <div class="intro">
    <div class="kind">
      <span>{{ card ? 'Cartão' : entry.group ? 'Grupo' : 'Dimensão' }}</span>
      <code v-if="card">{{ card.id }}</code>
      <code v-if="card?.version">v{{ card.version }}</code>
    </div>
    <div class="heading">
      <h2>{{ entry.title }}</h2>
      <slot name="actions" />
    </div>
    <template v-if="card">
      <p class="intent">{{ card.intent }}</p>
      <p v-if="!entry.dimension" class="unplaced"><Network :size="15" /> Sem posição na árvore</p>
    </template>
    <div v-else class="counts">
      <span v-if="stats.groups"><Folder :size="16" />{{ total(stats.groups, 'grupo', 'grupos') }}</span>
      <span><DefinitionIcon :size="16" />{{ total(stats.cards, 'cartão', 'cartões distintos') }}</span>
      <span v-if="stats.positions !== stats.cards"><Network :size="16" />{{ total(stats.positions, 'posição', 'posições') }}</span>
    </div>
  </div>

  <template v-if="card">
    <div v-if="occurrences.length > 1" class="occurrences">
      <h3>Posições na árvore</h3>
      <div class="paths">
        <button v-for="position in occurrences" :key="position.key" type="button"
          :aria-pressed="entry.key === position.key" :title="pathLabel(position)"
          @click="position.key !== entry.key && $emit('follow', position)">
          {{ position.parents.at(-1)?.title }}
        </button>
      </div>
    </div>
    <section v-if="card.question" class="question">
      <h3><MessageCircleQuestion :size="17" /> Pergunta sugerida</h3>
      <p>{{ card.question }}</p>
    </section>
    <section v-if="choices.length" class="alternatives">
      <h3>Alternativas</h3>
      <div class="choice-list">
        <div v-for="choice in choices" :key="JSON.stringify(choice.value)" class="choice">
          <span>{{ choice.label }}</span>
          <div v-if="hasDestinations" class="destinations">
            <button v-for="link in choice.destinations" :key="link.key" type="button" class="link" @click="$emit('follow', link)">
              <GitBranch :size="14" /> {{ link.title }} <ChevronRight :size="13" />
            </button>
          </div>
        </div>
      </div>
    </section>
    <details :id="idPrefix + '-criteria'">
      <summary><GuidanceIcon :size="17" /> Aprofundamento e suficiência <ChevronDown :size="16" /></summary>
      <div class="explanation">
        <template v-if="card.probes?.length">
          <h4>Perguntas de aprofundamento</h4>
          <p v-for="probe in card.probes" :key="probe">{{ probe }}</p>
        </template>
        <h4>Resposta suficiente</h4>
        <p>{{ card.sufficiency.sufficient }}</p>
        <h4>Resposta insuficiente</h4>
        <p>{{ card.sufficiency.insufficient }}</p>
        <template v-if="card.recommendation">
          <h4>Recomendação</h4>
          <p>{{ card.recommendation }}</p>
        </template>
      </div>
    </details>
    <EvaluationExamples :id="idPrefix + '-examples'" :examples="card.sufficiency.examples" :format="card.answer" />
  </template>

  <section v-else class="contents">
    <h3>{{ entry.group ? 'Neste grupo' : 'Nesta dimensão' }}</h3>
    <div class="children">
      <button v-for="child in entry.children" :key="child.key" type="button" class="child" @click="$emit('follow', child)">
        <component :is="child.definition ? DefinitionIcon : Folder" :size="18" />
        <span>
          <strong>{{ child.title }}</strong>
          <span v-if="child.definition">{{ child.definition.card.question ?? child.definition.card.intent }}</span>
          <span v-else-if="child.group?.when">{{ describeRule(child, catalog).text }}</span>
        </span>
        <span v-if="!child.definition" class="amount">{{ total(branchStats(child).cards, 'cartão', 'cartões') }}</span>
        <ChevronRight :size="16" />
      </button>
    </div>
  </section>

  <details v-if="entry.group || card" :id="idPrefix + '-rules'" :open="!!entry.group">
    <summary><GitBranch :size="17" /> Condições e vínculos <ChevronDown :size="16" /></summary>
    <div class="explanation">
      <h4>Escopo</h4>
      <p>{{ scope }}</p>
      <template v-if="rules.length">
        <h4>Condições de entrada</h4>
        <div v-for="rule in rules" :key="rule.item.key" class="condition">
          <strong>{{ rule.item.title }}</strong>
          <p>{{ rule.text }}</p>
          <button v-for="link in rule.links" :key="link.key" type="button" class="link" @click="$emit('follow', link)">
            {{ link.title }} <ArrowUpRight :size="14" />
          </button>
        </div>
      </template>
      <p v-else-if="entry.dimension">Sem condições de entrada neste caminho.</p>
      <section v-for="use in uses" :key="use.work.specialist + '/' + use.work.work" class="usage">
        <h4>Trabalho · {{ use.title }} <span>Repertório v{{ use.work.version }}</span></h4>
        <p><strong>Especialista</strong> · {{ use.specialist }}
          <code v-if="use.specialist !== use.work.specialist">{{ use.work.specialist }}</code>
        </p>
        <p><strong>Módulo</strong> · {{ entry.definition?.module.title }} v{{ use.moduleVersion }}</p>
        <p v-if="use.condition"><strong>Condição do trabalho</strong> · {{ use.condition }}</p>
        <p v-if="use.clarify"><strong>Se houver dúvida</strong> · {{ use.clarify }}</p>
        <p class="policy">
          <span><strong>Prioridade na conversa</strong> · {{ use.priority }}</span>
          <span><strong>Cobertura</strong> · {{ use.coverage }}</span>
        </p>
        <p><strong>Fontes aceitas</strong> · {{ use.sources }}</p>
        <p><strong>Tipo de artefato</strong> · <code>{{ use.work.artifactType }}</code> · Esquema v{{ use.work.schemaVersion }}</p>
        <p><strong>Destino no artefato</strong> · <code>{{ use.target.path }}</code></p>
        <p v-if="use.collection">Uma decisão por item de <code>{{ use.collection }}</code>.</p>
        <p v-if="use.target.reviewIf"><strong>Quando revisar</strong> · {{ use.target.reviewIf }}</p>
        <template v-if="use.related.length">
          <h4>Revisar em caso de mudança</h4>
          <div class="destinations">
            <button v-for="link in use.related" :key="link.key" type="button" class="link" @click="$emit('follow', link)">
              {{ link.title }} <ArrowUpRight :size="14" />
            </button>
          </div>
        </template>
      </section>
      <template v-if="card">
        <div v-for="example in examples" :key="example.id" class="example">
          <h4>Template · {{ example.title }}</h4>
          <p>{{ example.context }}</p>
          <p><strong>Sugestão</strong> · {{ example.answers[card.id] }}</p>
          <p v-if="uses.some(use => use.work.suggestions?.[example.id])">Sugerido pelo repertório deste trabalho.</p>
        </div>
      </template>
    </div>
  </details>

  <details :id="idPrefix + '-source'">
    <summary><CodeXml :size="17" /> Origem <ChevronDown :size="16" /></summary>
    <div class="explanation">
      <template v-if="entry.definition">
        <h4><Layers :size="15" /> Módulo · {{ entry.definition.module.title }} v{{ entry.definition.module.version }}</h4>
        <code>{{ entry.definition.module.sourceFile ?? 'definitions/cards/' + entry.definition.module.id + '.json' }}</code>
        <pre>{{ JSON.stringify(entry.definition.sourceCard, null, 2) }}</pre>
      </template>
      <template v-if="entry.dimension">
        <h4>Dimensão · {{ entry.dimension.title }} v{{ entry.dimension.version }}</h4>
        <code>definitions/dimensions/{{ entry.dimension.id }}.json</code>
        <pre>{{ JSON.stringify(entry.leaf ?? entry.group ?? entry.dimension, null, 2) }}</pre>
      </template>
      <p>Índice corporativo · v{{ catalog.data.version }}</p>
    </div>
  </details>
</template>

<style scoped>
.intro, .question, .alternatives, .contents, .occurrences { margin-bottom: var(--space-6) }
.kind, .counts, .counts span, .paths, .unplaced, h3, h4, .link, .destinations, summary {
  display: flex; align-items: center; gap: var(--space-2);
}
.kind { color: var(--accent); gap: var(--space-3); margin-bottom: var(--space-1) }
.kind span { font-size: var(--font-size-2xs); letter-spacing: .1em; font-weight: 700; text-transform: uppercase }
.kind code { color: var(--muted); font-size: var(--font-size-xs) }
code, pre { font-family: var(--mono); font-size: var(--font-size-xs) }
.heading { display: flex; align-items: center; gap: var(--space-2); flex-wrap: wrap }
.intro h2 { flex: 1 1 auto; min-width: 0; font-size: var(--font-size-2xl); letter-spacing: -.035em; font-weight: 650 }
.intent { color: var(--sub); margin-top: var(--space-2); font-size: var(--font-size-base); line-height: 1.6 }
.unplaced, .counts { color: var(--muted); margin-top: var(--space-3) }
.counts { flex-wrap: wrap; gap: var(--space-2) var(--space-5) }
h3 { font-weight: 630; font-size: var(--font-size-base); letter-spacing: -.01em }
h4 { margin: 0; font-size: var(--font-size-sm); font-weight: 630; color: var(--text) }
.question {
  background: var(--surface); border-inline-start: 3px solid var(--primary); border-radius: var(--radius-md);
  padding: var(--space-4) var(--space-5);
}
.question h3 { color: var(--accent); font-size: var(--font-size-sm) }
.question p { font-size: var(--font-size-md); font-weight: 520; line-height: 1.55; margin-top: var(--space-2) }
.children, .choice-list {
  border: 1px solid var(--line); border-radius: var(--radius-lg); margin-top: var(--space-3); overflow: hidden;
}
.child {
  padding: var(--space-3-5) var(--space-4); display: flex; align-items: center; gap: var(--space-3);
  width: 100%; text-align: start; border-radius: 0;
}
.child + .child, .choice + .choice { border-top: 1px solid var(--line) }
.child:hover { background: var(--surface) }
.child:focus-visible { outline-offset: -3px }
.child > svg, .child span span, .amount { color: var(--muted) }
.child .lucide-folder, .child:hover svg { color: var(--accent) }
.child > span:first-of-type { flex: 1; min-width: 0 }
.child strong { font-weight: 590; font-size: var(--font-size-base) }
.child span span { display: block; margin-top: var(--space-half) }
.amount { font-size: var(--font-size-xs) }
.choice { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); padding: var(--space-3) var(--space-4) }
.choice > span { flex: 1 1 13rem; font-weight: 510 }
.choice .destinations { flex: 2 1 18rem; justify-content: end }
.destinations, .paths { flex-wrap: wrap; gap: var(--space-1-5) var(--space-3) }
.link { font-size: var(--font-size-sm); font-weight: 560; color: var(--accent); text-align: start; gap: var(--space-1) }
.link:hover { text-decoration: underline }
.paths { margin-top: var(--space-2) }
.paths button { padding: var(--space-1-5) var(--space-3); color: var(--sub); border: 1px solid var(--edge); font-size: var(--font-size-xs) }
.paths button:hover { background: var(--hover) }
.paths button[aria-pressed=true] { background: var(--wash); color: var(--accent); border-color: var(--primary); font-weight: 600 }
details { border-top: 1px solid var(--line) }
details:last-child { border-bottom: 1px solid var(--line) }
summary { padding: var(--space-3-5) var(--space-1); font-weight: 590; list-style: none; cursor: pointer }
summary::-webkit-details-marker { display: none }
summary:hover, details[open] summary { color: var(--accent) }
summary svg { color: var(--muted) }
summary svg:last-child { margin-inline-start: auto }
details[open] summary svg:last-child { transform: rotate(180deg) }
.explanation { color: var(--sub); padding: var(--space-1) var(--space-4) var(--space-5); line-height: 1.6 }
.explanation h4:not(:first-child), .example { margin-top: var(--space-4) }
.explanation p, .explanation .destinations { margin-top: var(--space-1) }
.explanation p { white-space: pre-line }
.usage { margin-top: var(--space-4); overflow-wrap: anywhere }
.usage code { display: inline-block; max-width: 100%; vertical-align: top }
.usage h4, .policy { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4) }
.usage h4 span { color: var(--muted); font-weight: 500 }
.explanation pre {
  white-space: pre-wrap; overflow-wrap: anywhere; padding: var(--space-3); border-radius: var(--radius-md);
  background: var(--surface); line-height: 1.6;
}
.condition { padding: 0 var(--space-3); border-inline-start: 2px solid var(--edge); margin-top: var(--space-3) }
.condition .link { margin-top: var(--space-1) }
@container knowledge (max-width: 36rem) {
  .intro h2 { font-size: var(--font-size-xl) }
  .intro, .question, .alternatives, .contents, .occurrences { margin-bottom: var(--space-4) }
  .question, .child, .choice { padding: var(--space-3) }
  .child { gap: var(--space-2) }
  .amount { display: none }
  .choice .destinations { justify-content: start }
  .explanation { padding-inline: var(--space-1) }
}
@media (pointer: coarse) {
  .link, .paths button { min-height: var(--control-md) }
  summary { min-height: var(--control-lg) }
}
</style>
