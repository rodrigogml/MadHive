<script setup lang="ts">
import { computed, nextTick, ref } from 'vue'
import { Folders, Minus, Terminal, X } from '@lucide/vue'
import ProjectsSettings from './ProjectsSettings.vue'
import CodexSettings from '../codex/CodexSettings.vue'
import ContentLoading from '../workspace/ContentLoading.vue'
import WorkspaceWindowSwitcher from '../workspace/WorkspaceWindowSwitcher.vue'
import type { Project } from '../workspace/project'
import '../../css/settings.css'

const props = defineProps<{
  layout: 'phone' | 'tablet' | 'desktop'
  projects?: Project[]
  currentProject?: string
  pilot: boolean
  failed: boolean
}>()
const emit = defineEmits<{ retry: []; catalog: [projects: Project[], moved?: string] }>()

const windows = {
  projects: { title: 'Projetos', icon: Folders },
  executor: { title: 'Executor', icon: Terminal },
}
type WindowId = keyof typeof windows
const opened = ref<WindowId[]>([])
const active = ref<WindowId>()
const dirty = ref({ projects: false, executor: false })
const tasks = computed(() => opened.value.map(id => ({ id, ...windows[id], changed: dirty.value[id] })))
const busy = ref({ projects: false, executor: false })
const hasDrafts = computed(() => dirty.value.projects || dirty.value.executor)
const stage = ref<HTMLElement>()

function open(id: WindowId) {
  if (!opened.value.includes(id)) opened.value.push(id)
  active.value = id
  nextTick(() => stage.value?.querySelector<HTMLElement>('#title-' + id)?.focus({ preventScroll: true }))
}
function minimize() {
  const id = active.value
  active.value = undefined
  if (id) nextTick(() => {
    const target = props.layout === 'phone' ? '#show-windows' : '#task-' + id
    stage.value?.querySelector<HTMLElement>(target)?.focus()
  })
}
function close(id: WindowId) {
  if (busy.value[id]) return
  if (dirty.value[id] && !window.confirm('Fechar ' + windows[id].title + ' e descartar as alterações desta janela?')) return
  dirty.value[id] = false
  opened.value = opened.value.filter(item => item !== id)
  const other = opened.value.at(-1)
  if (other) open(other)
  else active.value = undefined
}
defineExpose({ open, minimize, active, hasDrafts })
</script>

<template>
  <div ref="stage" class="stage" :class="{ flush: layout !== 'desktop' }">
    <div v-show="!active" class="work-area"><slot /></div>
    <section v-for="id in opened" v-show="active === id" :id="'window-' + id" :key="id"
      class="settings-window" :aria-labelledby="'title-' + id">
      <header class="window-header">
        <span class="window-symbol icon-frame" aria-hidden="true">
          <component :is="windows[id].icon" :size="24" />
        </span>
        <div class="title-block">
          <span>Configurações · Geral</span>
          <h1 :id="'title-' + id" tabindex="-1">{{ windows[id].title }}</h1>
        </div>
        <button class="icon" title="Minimizar" :aria-label="'Minimizar ' + windows[id].title" @click="minimize">
          <Minus :size="18" />
        </button>
        <button class="icon" title="Fechar" :aria-label="'Fechar ' + windows[id].title"
          :disabled="busy[id]" @click="close(id)"><X :size="19" /></button>
      </header>
      <template v-if="id === 'projects'">
        <ProjectsSettings v-if="projects" :projects="projects" :current-project="currentProject"
          @dirty="dirty.projects = $event" @busy="busy.projects = $event"
          @catalog="(entries, moved) => emit('catalog', entries, moved)" />
        <div v-else-if="failed" class="loading" role="alert">
          Não foi possível carregar os projetos.
          <button class="action" @click="$emit('retry')">Tentar novamente</button>
        </div>
        <ContentLoading v-else label="Carregando projetos…" />
      </template>
      <CodexSettings v-else :pilot="pilot" @dirty="dirty.executor = $event" @busy="busy.executor = $event" />
    </section>
    <WorkspaceWindowSwitcher :phone="layout === 'phone'" :windows="tasks" :active="active" @activate="open" />
  </div>
</template>

<style scoped>
.stage { display: flex; flex-direction: column; container: stage / inline-size }
.work-area { flex: 1; min-height: 0; display: flex; flex-direction: column }
.settings-window {
  display: flex; flex-direction: column; min-height: 0; flex: 1; overflow: hidden;
  background: var(--paper); border: 1px solid var(--line); border-radius: var(--radius-lg);
  margin: var(--space-3) var(--space-3) 0; box-shadow: var(--shadow-card);
}
.window-header {
  display: flex; gap: var(--space-2); align-items: center; padding: var(--space-3) var(--space-4);
  background: var(--surface); border-bottom: 1px solid var(--line);
}
.window-symbol {
  --frame-size: 44;
  margin-right: var(--space-1);
  background: var(--window-icon-bg); border: var(--window-icon-border);
}
.title-block { min-width: 0; flex: 1 }
.title-block span {
  color: var(--muted); font-size: var(--font-size-2xs); letter-spacing: .09em; font-weight: 650;
  text-transform: uppercase; display: block; white-space: nowrap; text-overflow: ellipsis; overflow: hidden;
}
h1 { font-size: var(--font-size-xl); letter-spacing: -.03em; outline: none; line-height: 1.3 }
.flush .settings-window { margin: 0; border: none; border-radius: 0; box-shadow: none }
@media (pointer: coarse) {
  .icon { min-height: 40px; min-width: 40px }
}
@container stage (max-width: 48rem) {
  .window-header { gap: var(--space-1); padding: var(--space-2) var(--space-3) }
  .window-symbol { --frame-size: 36 }
  h1 { font-size: var(--font-size-lg) }
  .title-block span { font-size: var(--font-size-2xs); letter-spacing: .05em }
}
</style>
