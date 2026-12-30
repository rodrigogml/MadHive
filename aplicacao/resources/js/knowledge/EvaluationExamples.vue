<script setup lang="ts">
import { computed } from 'vue'
import { ChevronDown, CircleAlert, CircleCheck } from '@lucide/vue'
import type { AnswerFormat, EvaluationExample } from './catalog'
import AnswerViewer from './AnswerViewer.vue'
import FormattedText from './FormattedText.vue'

const props = defineProps<{ examples?: EvaluationExample[]; format?: AnswerFormat; inTab?: boolean }>()

// A legenda é a mesma para todas as respostas do cartão.
const columns = computed(() => {
  const items = props.format?.items
  if (props.format?.type !== 'array' || items?.type !== 'object') return []
  return Object.entries(items.properties ?? {}).flatMap(([key, field]) =>
    field.description ? [{ key, title: field.title ?? key, description: field.description }] : [])
})
</script>

<template>
  <component v-if="examples?.length" :is="inTab ? 'div' : 'details'" :open="inTab ? undefined : true">
    <summary v-if="!inTab">
      Exemplos de avaliação <span class="count">{{ examples.length }}</span>
      <ChevronDown :size="16" aria-hidden="true" />
    </summary>
    <div v-if="format?.title || format?.description || columns.length" class="format">
      <details v-if="columns.length">
        <summary>{{ format?.title ?? 'Descrição das colunas' }}<ChevronDown :size="16" aria-hidden="true" /></summary>
        <dl>
          <div v-for="column in columns" :key="column.key">
            <dt>{{ column.title }}</dt>
            <dd><FormattedText :text="column.description" /></dd>
          </div>
        </dl>
      </details>
      <strong v-else-if="format?.title">{{ format.title }}</strong>
      <FormattedText v-if="format?.description" :text="format.description" />
    </div>
    <ul class="examples">
      <li v-for="(example, index) in examples" :key="index">
        <span v-if="example.evaluation === 'sufficient'" class="result sufficient">
          <CircleCheck :size="16" aria-hidden="true" /> Suficiente
        </span>
        <span v-else class="result insufficient">
          <CircleAlert :size="16" aria-hidden="true" /> Insuficiente
        </span>
        <div>
          <AnswerViewer :value="example.answer" :format="format" quote />
          <FormattedText :text="example.reason" mode="paragraphs" class="reason" />
        </div>
      </li>
    </ul>
  </component>
</template>

<style scoped>
summary, .result { display: flex; align-items: center; gap: var(--space-2); font-weight: 620 }
summary { list-style: none; cursor: pointer; min-height: var(--control-md); font-size: var(--font-size-base) }
summary::-webkit-details-marker { display: none }
summary:hover { color: var(--accent) }
summary svg { margin-inline-start: auto }
details[open] > summary svg { transform: rotate(180deg) }
.count { color: var(--sub); background: var(--surface); padding: var(--space-half) var(--space-2); border-radius: 2rem; font-size: var(--font-size-xs) }
.examples { list-style: none; margin: 0; padding: 0; container-type: inline-size }
.examples > li { display: grid; grid-template-columns: 9em minmax(0, 1fr); align-items: start; gap: var(--space-4); padding-block: var(--space-4); overflow-wrap: anywhere }
.examples > li + li { border-top: 1px solid var(--line) }
.examples > li > div { min-width: 0 }
.sufficient { color: var(--green) }
.insufficient { color: var(--red) }
.format { display: grid; gap: var(--space-1); padding-block-start: var(--space-4); color: var(--sub); overflow-wrap: anywhere }
.format strong, .format summary, dt { color: var(--text); font-weight: 620 }
.format summary { font-size: inherit }
.format summary:hover { color: var(--accent) }
dl, dd { margin: 0 }
dl { display: grid; gap: var(--space-2); padding-block: var(--space-2) }
.reason { margin-top: var(--space-1); color: var(--sub) }
@container (max-width: 32rem) {
  .examples > li { grid-template-columns: minmax(0, 1fr); gap: var(--space-2) }
}
</style>
