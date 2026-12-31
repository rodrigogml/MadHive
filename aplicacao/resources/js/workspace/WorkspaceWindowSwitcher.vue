<script setup lang="ts" generic="Id extends string">
import { computed, ref, watch, type Component } from 'vue'
import { X } from '@lucide/vue'
import IconWithChanges, { changesHint } from '../iconography/IconWithChanges.vue'
import WindowSwitcherIcon from './WindowSwitcherIcon.vue'
import '../../css/workspace-sheet.css'

const props = defineProps<{
  phone: boolean
  windows: { id: Id; title: string; icon: Component; changed: boolean }[]
  active?: Id
}>()
const emit = defineEmits<{ activate: [id: Id] }>()
const sheet = ref<HTMLDialogElement>()
const expanded = ref(false)
const hasChanges = computed(() => props.windows.some(item => item.changed))

// A lista móvel começa pela janela atual. A barra mantém a ordem de abertura.
const choices = computed(() => {
  const current = props.windows.find(item => item.id === props.active)
  return current ? [current, ...props.windows.filter(item => item !== current)] : props.windows
})

function showWindows() {
  sheet.value?.showModal()
  expanded.value = true
}
function select(id: Id) {
  sheet.value?.close()
  emit('activate', id)
}
watch(() => props.phone, () => {
  sheet.value?.close()
  expanded.value = false
})
</script>

<template>
  <template v-if="phone">
    <nav class="bottom-bar" aria-label="Navegação inferior">
      <button id="show-windows" type="button" aria-label="Janelas abertas" aria-haspopup="dialog"
        v-bind="changesHint('Janelas abertas', hasChanges)" aria-controls="window-sheet" :aria-expanded="expanded" @click="showWindows">
        <IconWithChanges :dirty="hasChanges"><WindowSwitcherIcon class="switch-icon" /></IconWithChanges>
      </button>
      <span id="mobile-tools"></span>
    </nav>
    <dialog id="window-sheet" ref="sheet" class="workspace-sheet" aria-labelledby="window-sheet-title"
      @close="expanded = false" @click.self="sheet?.close()">
      <div class="sheet-body">
        <button type="button" class="icon dismiss" autofocus aria-label="Fechar lista de janelas" @click="sheet?.close()">
          <X :size="18" />
        </button>
        <h2 id="window-sheet-title"><WindowSwitcherIcon class="switch-icon" /> Janelas abertas</h2>
        <p v-if="!choices.length">Nenhuma janela aberta.</p>
        <button v-for="item in choices" :key="item.id" class="choice" type="button"
          :aria-label="item.title" v-bind="changesHint(item.title, item.changed)"
          :aria-controls="'window-' + item.id" :aria-current="active === item.id || undefined" @click="select(item.id)">
          <IconWithChanges :dirty="item.changed"><component :is="item.icon" :size="18" /></IconWithChanges>
          <span>{{ item.title }}</span>
          <strong v-if="active === item.id" aria-hidden="true">✓</strong>
          <small v-if="item.changed">Alterações pendentes</small>
        </button>
      </div>
    </dialog>
  </template>
  <nav v-else-if="windows.length" class="window-tasks" aria-label="Janelas abertas">
    <div class="tasks">
      <div v-for="item in windows" :key="item.id" class="task">
        <button :id="'task-' + item.id" type="button" :aria-pressed="active === item.id"
          :aria-controls="'window-' + item.id" v-bind="changesHint(item.title, item.changed)"
          :aria-label="'Ativar ' + item.title" @click="select(item.id)">
          <span class="task-symbol" aria-hidden="true">
            <IconWithChanges :dirty="item.changed">
              <component :is="item.icon" class="task-icon" :size="22" :stroke-width="1.8" />
            </IconWithChanges>
          </span>
          <span v-if="active === item.id" class="active-pill" aria-hidden="true"></span>
        </button>
      </div>
    </div>
  </nav>
</template>

<style scoped>
.window-tasks, .bottom-bar { position: relative; z-index: 1; color: var(--sub) }
.window-tasks {
  flex: none; width: 100%; overflow-x: auto;
  padding: var(--space-1) var(--space-2) max(var(--space-1), env(safe-area-inset-bottom));
}
.tasks {
  display: flex; width: max-content; min-width: 100%; justify-content: center;
  gap: var(--space-1); padding-inline: var(--space-3);
}
.task { display: inline-flex }
.task button {
  position: relative; display: inline-grid; place-items: center;
  width: var(--control-lg); height: var(--control-lg);
}
.task-symbol {
  display: grid; place-items: center; border-radius: var(--radius-md);
  width: calc(30 * var(--size-unit)); height: calc(30 * var(--size-unit));
}
.task button[aria-pressed="true"] .task-symbol {
  transform: translateY(calc(-1 * var(--space-half))) scale(1.1);
}
.active-pill {
  position: absolute; bottom: var(--space-half); width: var(--space-4); height: calc(3 * var(--size-unit));
  border-radius: var(--radius-xl); background: var(--primary);
}
@media (hover: hover) {
  .task button:hover, .bottom-bar :deep(button:hover) { color: var(--text) }
}
@media (prefers-reduced-motion: no-preference) {
  .task-symbol { transition: transform .12s cubic-bezier(.2,0,0,1), color .12s cubic-bezier(.2,0,0,1) }
}
@media (hover: hover) and (prefers-reduced-motion: no-preference) {
  .task button:hover .task-symbol { transform: translateY(calc(-1 * var(--space-1))) scale(1.16) }
}
.bottom-bar {
  display: grid; flex: none; grid-template-columns: repeat(4, minmax(0, 1fr));
  border-top: 1px solid var(--line); background: var(--bg);
  padding: var(--space-1) env(safe-area-inset-right) max(var(--space-1), env(safe-area-inset-bottom)) env(safe-area-inset-left);
}
#mobile-tools { display: contents }
.bottom-bar :deep(button) {
  display: grid; place-items: center; width: 100%; min-height: max(44px, var(--control-lg));
  outline-offset: -2px;
}
.bottom-bar :deep(button:active) { background: var(--hover) }
.switch-icon { width: calc(22 * var(--icon-size) / 16); height: calc(22 * var(--icon-size) / 16) }
</style>
