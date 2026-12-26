<script setup lang="ts" generic="Id extends string">
import { computed, ref, watch, type Component } from 'vue'
import { X } from '@lucide/vue'
import WindowSwitcherIcon from './WindowSwitcherIcon.vue'

const props = defineProps<{
  phone: boolean
  windows: { id: Id; title: string; icon: Component; changed: boolean }[]
  active?: Id
}>()
const emit = defineEmits<{ activate: [id: Id] }>()
const sheet = ref<HTMLDialogElement>()
const expanded = ref(false)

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
        aria-controls="window-sheet" :aria-expanded="expanded" @click="showWindows">
        <WindowSwitcherIcon class="switch-icon" />
      </button>
    </nav>
    <dialog id="window-sheet" ref="sheet" aria-labelledby="window-sheet-title"
      @close="expanded = false" @click.self="sheet?.close()">
      <div class="sheet-body">
        <button type="button" class="icon dismiss" autofocus aria-label="Fechar lista de janelas" @click="sheet?.close()">
          <X :size="18" />
        </button>
        <h2 id="window-sheet-title"><WindowSwitcherIcon class="switch-icon" /> Janelas abertas</h2>
        <p v-if="!choices.length">Nenhuma janela aberta.</p>
        <button v-for="item in choices" :key="item.id" class="choice" type="button"
          :aria-controls="'window-' + item.id" :aria-current="active === item.id || undefined" @click="select(item.id)">
          <component :is="item.icon" :size="18" aria-hidden="true" />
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
          :aria-controls="'window-' + item.id" :title="item.changed ? item.title + ' · Alterações não salvas' : item.title"
          :aria-label="'Ativar ' + item.title + (item.changed ? ', alterações pendentes' : '')"
          @click="select(item.id)">
          <span class="task-symbol" aria-hidden="true">
            <component :is="item.icon" class="task-icon" :size="22" :stroke-width="1.8" />
          </span>
          <span v-if="item.changed" class="changed" aria-hidden="true"></span>
          <span v-if="active === item.id" class="active-pill" aria-hidden="true"></span>
        </button>
      </div>
    </div>
  </nav>
</template>

<style scoped>
.window-tasks, .bottom-bar { color: var(--sub) }
.window-tasks {
  position: relative; z-index: 1; flex: none; width: 100%; overflow-x: auto;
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
.changed {
  position: absolute; top: var(--space-1); right: var(--space-1);
  width: var(--space-1-5); height: var(--space-1-5); border-radius: 50%; background: var(--accent);
}
@media (hover: hover) {
  .task button:hover, .bottom-bar button:hover { color: var(--text) }
}
@media (prefers-reduced-motion: no-preference) {
  .task-symbol { transition: transform .12s cubic-bezier(.2,0,0,1), color .12s cubic-bezier(.2,0,0,1) }
}
@media (hover: hover) and (prefers-reduced-motion: no-preference) {
  .task button:hover .task-symbol { transform: translateY(calc(-1 * var(--space-1))) scale(1.16) }
}
.bottom-bar {
  display: flex; flex: none; align-items: center; justify-content: center;
  border-top: 1px solid var(--line); background: var(--bg);
  padding: var(--space-1) var(--space-3) max(var(--space-1), env(safe-area-inset-bottom));
}
.bottom-bar button, .dismiss { display: grid; place-items: center; width: var(--control-lg); height: var(--control-lg) }
.bottom-bar button:active { background: var(--hover) }
.switch-icon { width: calc(22 * var(--icon-size) / 16); height: calc(22 * var(--icon-size) / 16) }
#window-sheet {
  position: fixed; inset: auto 0 0; margin: 0; padding: 0; width: 100%; max-width: none;
  max-height: min(80dvh, calc(100dvh - env(safe-area-inset-top) - env(safe-area-inset-bottom) - var(--space-4)));
  overflow-y: auto; overscroll-behavior: contain; background: var(--raised); border-color: var(--line);
  border-radius: calc(20 * var(--size-unit)) calc(20 * var(--size-unit)) 0 0;
}
.sheet-body {
  display: grid; gap: var(--space-3);
  padding: calc(var(--space-6) + var(--space-4)) var(--space-4) calc(var(--space-4) + max(var(--space-3), env(safe-area-inset-bottom)));
}
.dismiss { position: absolute; top: var(--space-2); right: var(--space-3) }
h2 { display: flex; align-items: center; gap: var(--space-2); font-size: var(--font-size-lg) }
p, small { display: block; margin: 0; color: var(--sub); font-size: var(--font-size-sm) }
.choice {
  display: grid; grid-template-columns: auto 1fr auto; align-items: center; column-gap: var(--space-2-5);
  min-height: max(2.5rem, calc(40 * var(--size-unit))); padding-inline: var(--space-5) var(--space-3);
  border: 1px solid transparent; background: transparent; color: var(--text); text-align: start;
  font-size: var(--font-size-base); overflow-wrap: anywhere;
}
.choice:hover, .choice[aria-current="true"] { background: var(--hover) }
.choice strong { color: var(--accent); font-weight: 700 }
.choice small { grid-column: 2 }
@media (prefers-reduced-motion: no-preference) {
  #window-sheet[open] { animation: rise .18s ease-out }
  @keyframes rise { from { transform: translateY(100%) } }
}
</style>
