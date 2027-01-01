<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { iconFor } from '../iconography/symbols'
import { chooseWritingPreferences, writingDefaults, writingPreferences } from './editorWritingPreferences'

defineEmits<{ close: [] }>()
const Close = iconFor('close')
const dialog = ref<HTMLDialogElement>()
const draft = ref({ ...writingPreferences.value })
const pairs = {
  parentheses: 'Fechar parênteses automaticamente', brackets: 'Fechar colchetes automaticamente',
  braces: 'Fechar chaves automaticamente', quotes: 'Fechar aspas automaticamente',
  surround: 'Envolver a seleção ao digitar um delimitador', indent: 'Indentar novos blocos',
}
const sources = {
  words: 'Palavras do documento', language: 'Palavras da linguagem', snippets: 'Modelos de código',
  otherTabs: 'Palavras de outras abas em edição',
}

function apply() {
  chooseWritingPreferences(draft.value)
  dialog.value?.close()
}

onMounted(() => dialog.value?.showModal())
</script>

<template>
  <dialog ref="dialog" aria-label="Assistência à escrita" @click.self="dialog?.close()" @close="$emit('close')"
    @keydown.esc.prevent.stop="dialog?.close()">
    <form @submit.prevent="apply">
      <header>
        <h2>Assistência à escrita</h2>
        <button type="button" class="icon" aria-label="Fechar preferências" @click="dialog?.close()">
          <Close :size="18" aria-hidden="true" />
        </button>
      </header>
      <div class="groups">
        <fieldset>
          <legend>Digitação</legend>
          <label v-for="(label, name) in pairs" :key="name">
            <input type="checkbox" v-model="draft[name]" />{{ label }}
          </label>
        </fieldset>
        <fieldset>
          <legend>Sugestões</legend>
          <label><input type="checkbox" v-model="draft.automatic" />Sugerir ao digitar</label>
          <label>Iniciar após
            <select aria-label="Iniciar após" v-model="draft.threshold" :disabled="!draft.automatic">
              <option v-for="n in 8" :value="n" :key="n">{{ n }} {{ n === 1 ? 'caractere' : 'caracteres' }}</option>
            </select>
          </label>
          <label v-for="(label, name) in sources" :key="name">
            <input type="checkbox" v-model="draft[name]" />{{ label }}
          </label>
          <p>Ctrl+Espaço consulta as fontes selecionadas, mesmo com as sugestões automáticas desligadas.</p>
        </fieldset>
      </div>
      <footer>
        <button type="button" class="action" @click="draft = { ...writingDefaults }">Restaurar padrão</button>
        <button type="button" class="action" @click="dialog?.close()">Cancelar</button>
        <button type="submit" class="action primary">Aplicar</button>
      </footer>
    </form>
  </dialog>
</template>

<style scoped>
dialog { width: min(32rem, 95vw); max-width: none; max-height: 94dvh; padding: 0 }
form { display: flex; flex-direction: column; max-height: 92dvh }
header, label, footer { display: flex; align-items: center; gap: var(--space-2) }
header, footer { padding: var(--space-2) var(--space-3); flex: none }
header { justify-content: space-between; border-bottom: 1px solid var(--line) }
.groups { overflow-y: auto; overscroll-behavior: contain; padding: var(--space-3) var(--space-4) }
fieldset { padding: 0; min-width: 0; border: 0; margin: 0 }
fieldset + fieldset { margin-top: var(--space-3) }
legend { color: var(--accent); font-size: var(--font-size-sm); font-weight: 600; padding: 0 0 var(--space-1) }
label { min-height: var(--control-md); font-size: var(--font-size-sm); cursor: pointer }
input[type="checkbox"] { appearance: auto; margin: 0; padding: 0; width: 1rem; height: 1rem; accent-color: var(--accent) }
select {
  border-radius: var(--radius-sm); border: 1px solid var(--field-edge); padding: var(--space-1);
  color: var(--text); background: var(--field); font-size: inherit; flex: 1; min-width: 0;
}
select:disabled { opacity: .55 }
p { margin: var(--space-2) 0 0; line-height: 1.45; color: var(--sub); font-size: var(--font-size-xs) }
footer { border-top: 1px solid var(--line); justify-content: flex-end; flex-wrap: wrap }
footer button:first-child { margin-right: auto }
@media (pointer: coarse) {
  label { min-height: 44px }
  select { font-size: 1rem }
}
</style>
