<script setup lang="ts">
import { computed } from 'vue'
import { conditionTitles, type Catalog, type Entry } from './catalog'
import { conditionPath } from './navigation'
import FormattedText from './FormattedText.vue'

const props = defineProps<{ entry: Entry; catalog: Catalog }>()
defineEmits<{ follow: [entry: Entry] }>()

const path = computed(() => conditionPath(props.entry))
const hasText = computed(() => path.value.some(({ conditions }) => Object.values(conditions).some(Array.isArray)))
</script>

<template>
  <section v-if="hasText" id="knowledge-conditions">
    <h3>Condições de navegação</h3>
    <div v-for="{ item, conditions } in path" :key="item.key" class="origin">
      <small v-if="path.length > 1 || item !== entry">{{ item === entry ? 'Neste item' : 'Em ' + item.title }}</small>
      <template v-for="(title, key) in conditionTitles" :key="key">
        <div v-if="conditions[key] !== undefined" class="rule">
          <template v-if="Array.isArray(conditions[key])">
            <h4>{{ title }} quando</h4>
            <p v-for="(alternative, index) in conditions[key]" :key="index">
              <span v-if="index" class="or">ou </span>
              <FormattedText :text="alternative" :catalog="catalog" @follow="$emit('follow', $event)" />
            </p>
          </template>
          <p v-else-if="key === 'requiredWhen' && conditions[key]"><b>Obrigatório quando aplicável</b></p>
          <p v-else><b>{{ title }}</b> · {{ conditions[key] ? 'Sim' : 'Não' }}</p>
        </div>
      </template>
    </div>
  </section>
</template>

<style scoped>
h3 { font-size: var(--font-size-base); font-weight: 620 }
.origin { margin-top: var(--space-3); padding-inline-start: var(--space-3); border-inline-start: 2px solid var(--line) }
small, p { color: var(--sub) }
.rule { margin-top: var(--space-2) }
h4, b, .or { color: var(--text); font-size: inherit; font-weight: 600 }
h4 { margin: 0 0 var(--space-1) }
p { line-height: 1.6; white-space: pre-line; overflow-wrap: anywhere }
</style>
