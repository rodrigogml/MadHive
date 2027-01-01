<script setup lang="ts">
import { computed, ref } from 'vue'
import { ChevronDown } from '@lucide/vue'

defineProps<{ recent: string[] }>()
const message = defineModel<string>({ required: true })
const type = ref('feat')
const scope = ref('')
const subject = ref('')
const body = ref('')
const footer = ref('')
const emoji = ref('')
const types = ['feat', 'fix', 'refactor', 'docs', 'test', 'perf', 'style', 'chore', 'build', 'ci', 'revert']
const templates = [
  { label: 'Correção', text: 'fix: \n\nCausa\n\nSolução\n\nTestes' },
  { label: 'Funcionalidade', text: 'feat: \n\nComportamento\n\nValidação' },
  { label: 'Documentação', text: 'docs: \n\nMotivo\n\nReferências' },
]
const suggested = computed(() => {
  const prefix = (emoji.value ? emoji.value + ' ' : '') + type.value + (scope.value ? '(' + scope.value + ')' : '')
  return [prefix + ': ' + subject.value, body.value, footer.value].filter(Boolean).join('\n\n')
})
const model = ref('')
const helper = ref<HTMLDetailsElement>()

function use(text: string) {
  if (!text || (message.value.trim() && !window.confirm('Substituir a mensagem em edição?'))) return
  message.value = text
  model.value = ''
  if (helper.value) helper.value.open = false
}
</script>

<template>
  <div>
    <label>Mensagem de commit
      <textarea v-model="message" rows="3" maxlength="65536" placeholder="Descreva a alteração" />
    </label>
    <details ref="helper" class="git-group">
      <summary><ChevronDown :size="15" />Mensagem guiada e modelos</summary>
      <div class="fields">
        <label>Modelo ou mensagem recente
          <select v-model="model">
            <option value="">Escolher…</option>
            <optgroup label="Modelos">
              <option v-for="item in templates" :key="item.label" :value="item.text">{{ item.label }}</option>
            </optgroup>
            <optgroup v-if="recent.length" label="Últimos commits">
              <option v-for="(text, i) in recent" :key="i" :value="text">{{ text.split('\n')[0].slice(0, 80) }}</option>
            </optgroup>
          </select>
        </label>
        <button v-if="model" type="button" class="git-action" @click="use(model)">Usar mensagem</button>
        <div class="git-line">
          <label>Tipo
            <select v-model="type">
              <option v-for="kind in types" :key="kind">{{ kind }}</option>
            </select>
          </label>
          <label>Gitmoji
            <select v-model="emoji">
              <option value="">Nenhum</option>
              <option v-for="symbol in ['✨','🐛','♻️','📝','✅','⚡️','🔧','🚀']" :key="symbol">{{ symbol }}</option>
            </select>
          </label>
        </div>
        <label>Escopo<input v-model.trim="scope" placeholder="Opcional" /></label>
        <label>Descrição<input v-model.trim="subject" /></label>
        <label>Corpo<textarea v-model.trim="body" rows="2" /></label>
        <label>Rodapés<textarea v-model.trim="footer" rows="2" placeholder="Refs: #42" /></label>
        <p v-if="subject" class="sample">{{ suggested }}</p>
        <button type="button" class="git-action" :disabled="!subject || suggested.length > 65536"
          @click="use(suggested)">Usar mensagem guiada</button>
      </div>
    </details>
  </div>
</template>

<style scoped>
.git-line label { flex: 1; min-width: 0 }
.sample { white-space: pre-wrap; padding: var(--space-2); background: var(--surface) }
</style>
