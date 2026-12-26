<script setup lang="ts">
import { Check } from '@lucide/vue'
import { useConversation, type QuestionBlock } from './store'

defineProps<{ block: QuestionBlock }>()
const store = useConversation()

function selected(id: string) {
  return store.answer?.options.some(option => option.id === id) ?? false
}
</script>

<template>
  <div class="question">
    <p>{{ block.question }}</p>
    <template v-if="block.options.length">
      <fieldset v-if="block === store.question" :disabled="store.loading || store.sending">
        <legend>{{ block.multiple ? 'Escolha uma ou mais opções' : 'Escolha uma opção' }} ou escreva sua resposta.</legend>
        <button v-for="option in block.options" :key="option.id" type="button" class="suggest"
          :aria-pressed="selected(option.id)" @click="store.choose(option)">
          <span class="mark" :class="{ single: !block.multiple }" aria-hidden="true">
            <Check v-if="selected(option.id)" :size="12" :stroke-width="3" />
          </span>
          {{ option.label }}
        </button>
      </fieldset>
      <ul v-else>
        <li v-for="option in block.options" :key="option.id">{{ option.label }}</li>
      </ul>
    </template>
  </div>
</template>

<style scoped>
fieldset {min-width:0; margin:var(--space-1-5) 0 0; padding:0; border:0}
legend,ul {font-size:var(--font-size-xs); color:var(--muted)}
legend {padding:0 0 var(--space-1)}
ul {margin:var(--space-1) 0 0; padding-inline-start:var(--space-4-5)}
.suggest {
  width:100%; min-height:calc(36 * var(--size-unit)); gap:var(--space-2);
  text-align:start; justify-content:flex-start; padding:calc(9 * var(--space-unit)) var(--space-2-5);
}
.suggest[aria-pressed=true] {background:var(--wash); border-color:var(--accent); color:var(--text)}
.mark {
  flex:none; width:calc(15 * var(--size-unit)); aspect-ratio:1; display:grid; place-content:center;
  border:1px solid var(--muted); border-radius:4px;
}
.single {border-radius:50%}
[aria-pressed=true] .mark {background:var(--primary); border-color:var(--accent); color:var(--on-primary)}
</style>
