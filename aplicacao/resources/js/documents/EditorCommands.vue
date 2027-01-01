<script setup lang="ts">
import { computed, nextTick, onMounted, ref, useId, watch } from 'vue'
import type { EditorState } from '@codemirror/state'
import { iconFor } from '../iconography/symbols'
import { shortcutLabel, type EditorCommand } from './editorCommands'
import { chooseProfile, keyProfile, palette } from './editorPreferences'
import type { Indentation } from './editorIndentation'

const props = defineProps<{ commands: EditorCommand[]; state: EditorState; detected: string; settings: boolean }>()
const indent = defineModel<Indentation>('indent', { required: true })
const emit = defineEmits<{ close: []; execute: [command: EditorCommand] }>()
const profile = computed({ get: () => keyProfile.value, set: chooseProfile })
const automatic = computed(() => props.detected === '\t' ? 'Tab' : props.detected.length + ' esp.')
const mode = computed({
  get: () => indent.value.mode,
  set: (mode: Indentation['mode']) => { indent.value = { ...indent.value, mode } },
})
const width = computed({
  get: () => mode.value === 'auto' && props.detected !== '\t' ? props.detected.length : indent.value.width,
  set: (width: number) => { indent.value = { ...indent.value, width } },
})
const Close = iconFor('close')
const Search = iconFor('search')
const dialog = ref<HTMLDialogElement>()
const search = ref<HTMLInputElement>()
const modes = ref<HTMLSelectElement>()
const query = ref('')
const list = useId()
const current = ref(-1)

function normalized(value: string) {
  return value.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase()
}

const actions = computed(() => props.commands.map(command => ({
  command, shortcut: command.key ? shortcutLabel(command.key) : '',
  enabled: command.available?.(props.state) ?? true,
})))
const results = computed(() => {
  const words = normalized(query.value).trim().split(/\s+/)
  return actions.value.filter(({ command, shortcut }) => {
    const text = normalized(command.label + ' ' + shortcut)
    return words.every(word => text.includes(word))
  })
})

function highlight(index: number) {
  current.value = index
  if (index >= 0) void nextTick(() => document.getElementById(list + '-' + index)?.scrollIntoView({ block: 'nearest' }))
}

function move(direction: number) {
  const count = results.value.length
  for (let i = 1; i <= count; i++) {
    const index = (current.value + i * direction + count) % count
    if (results.value[index].enabled) return highlight(index)
  }
}

function execute(index: number) {
  const item = results.value[index]
  if (!item?.enabled) return
  dialog.value?.close()
  emit('execute', item.command)
}

watch(results, items => highlight(items.findIndex(item => item.enabled)), { immediate: true })
onMounted(() => {
  dialog.value?.showModal()
  if (props.settings) modes.value?.focus()
  else if (!matchMedia('(pointer: coarse)').matches) search.value?.focus()
})
</script>

<template>
  <dialog ref="dialog" :aria-label="palette.label" @click.self="dialog?.close()" @close="emit('close')"
    @keydown.esc.prevent.stop="dialog?.close()">
    <div class="palette">
      <header>
        <h2>{{ palette.label }}</h2>
        <button type="button" class="icon" aria-label="Fechar comandos" autofocus @click="dialog?.close()">
          <Close :size="18" aria-hidden="true" />
        </button>
      </header>
      <div class="lookup">
        <Search :size="17" aria-hidden="true" />
        <input ref="search" v-model="query" type="text" role="combobox" aria-label="Buscar comando"
          placeholder="Buscar comando ou atalho" autocomplete="off" spellcheck="false" aria-expanded="true"
          :aria-controls="list" :aria-activedescendant="current >= 0 ? list + '-' + current : undefined"
          @keydown.up.prevent="move(-1)" @keydown.down.prevent="move(1)"
          @keydown.enter.prevent="!$event.isComposing && execute(current)" />
      </div>
      <div :id="list" role="listbox" aria-label="Comandos disponíveis">
        <button v-for="({ command, shortcut, enabled }, index) in results" :id="list + '-' + index" :key="command.label"
          role="option" type="button" :aria-label="command.label" :aria-selected="current === index"
          :disabled="!enabled" tabindex="-1" @mousedown.prevent @click="execute(index)">
          <span>{{ command.label }}</span>
          <kbd v-if="shortcut">{{ shortcut }}</kbd>
        </button>
        <p v-if="!results.length" role="status">Nenhum comando encontrado.</p>
      </div>
      <div class="preferences">
        <label>Perfil de atalhos
          <select v-model="profile">
            <option value="classic">Clássico</option>
            <option value="blocks">Blocos</option>
          </select>
        </label>
        <label>Recuo deste arquivo
          <select ref="modes" v-model="mode">
            <option value="auto">Automático ({{ automatic }})</option>
            <option value="spaces">Espaços</option>
            <option value="tabs">Tabulações</option>
          </select>
        </label>
        <label>Largura
          <select v-model="width" :disabled="mode === 'auto' && detected !== '\t'">
            <option v-for="n in 8" :key="n" :value="n">{{ n }}</option>
          </select>
        </label>
      </div>
    </div>
  </dialog>
</template>

<style scoped>
dialog { width: min(32rem, 95vw); max-width: none; max-height: 94dvh; padding: 0 }
.palette { display: flex; flex-direction: column; max-height: min(39rem, 92dvh); overflow: auto }
header, .lookup, [role="option"] { display: flex; align-items: center; gap: var(--space-2) }
header { justify-content: space-between; padding: var(--space-2) var(--space-3) }
.lookup {
  flex: none; margin: 0 var(--space-3) var(--space-2); padding-inline: var(--space-2); color: var(--muted);
  border: 1px solid var(--field-edge); background: var(--field); border-radius: var(--radius-md);
}
.lookup:focus-within { outline: 2px solid var(--accent); outline-offset: -1px }
.lookup input { flex: 1; min-width: 0; min-height: var(--control-lg); padding: 0; color: var(--text); background: none; border: 0; outline: none }
.lookup input:focus { box-shadow: none }
[role="listbox"] {
  overflow-y: auto; overscroll-behavior: contain; min-height: 3rem; height: 23rem; padding: 0 var(--space-2) var(--space-2);
}
[role="option"] {
  justify-content: space-between; width: 100%; min-height: var(--control-md); padding: var(--space-1) var(--space-2);
  text-align: start; font-weight: 500;
}
[role="option"]:enabled:hover { background: var(--hover) }
[role="option"][aria-selected="true"] { color: var(--accent); background: var(--wash) }
kbd {
  white-space: nowrap; color: var(--sub); font: 500 var(--font-size-xs)/1.5 var(--mono); padding: 0 var(--space-1);
  border: 1px solid var(--line); border-radius: var(--radius-sm); background: var(--surface);
}
.preferences {
  display: grid; grid-template-columns: 1fr 1.45fr auto; gap: var(--space-2); border-top: 1px solid var(--line);
  background: var(--surface); padding: var(--space-3);
}
label { display: flex; flex-direction: column; justify-content: space-between; gap: var(--space-1); font-size: var(--font-size-xs); color: var(--sub) }
select {
  min-width: 0; width: 100%; font-size: var(--font-size-sm); color: var(--text); background: var(--field);
  border: 1px solid var(--field-edge); border-radius: var(--radius-md); padding-inline: var(--space-1); min-height: var(--control-md);
}
select:disabled { color: var(--muted) }
@media (pointer: coarse) {
  input, select, [role="option"] { min-height: 44px }
  input, select { font-size: max(1rem, var(--font-size-sm)) }
}
@media (max-width: 29rem) {
  .preferences { grid-template-columns: minmax(0, 1fr) minmax(0, 1.5fr) auto; padding: var(--space-2); gap: var(--space-1) }
  select { font-size: var(--font-size-sm) }
}
</style>
