<script setup lang="ts">
import { computed, ref } from 'vue'
import { Check, X } from '@lucide/vue'
import { iconFor } from '../iconography/symbols'
import ProjectAvatar from './ProjectAvatar.vue'
import type { Project } from './project'

const ProjectPicker = iconFor('project-picker')
const CloseProject = iconFor('close-project')
const props = defineProps<{ projects: Project[]; pending: boolean; selected?: Project }>()
const emit = defineEmits<{ select: [id: string | null] }>()
const trigger = ref<HTMLButtonElement>()
const panel = ref<HTMLDialogElement>()
const expanded = ref(false)
const search = ref('')
const label = computed(() => props.selected ? `Selecionar projeto · ${props.selected.name}` : 'Selecionar projeto')
const visibleProjects = computed(() => {
  const query = search.value.trim().toLowerCase()
  const items = props.projects.filter(project => project.name.toLowerCase().includes(query))
  return items.sort((a, b) => Number(b.id === props.selected?.id) - Number(a.id === props.selected?.id))
})

function open() {
  if (!panel.value || panel.value.open) return
  panel.value.showModal()
  expanded.value = true
}

function closed() {
  expanded.value = false
  search.value = ''
  if (document.activeElement === document.body) trigger.value?.focus()
}

function select(id: string | null) {
  panel.value?.close()
  if (id !== props.selected?.id) emit('select', id)
}

defineExpose({ open })
</script>

<template>
  <button ref="trigger" type="button" class="project-trigger" :title="label" :aria-label="label" :disabled="pending"
    aria-controls="project-selector" aria-haspopup="dialog" :aria-expanded="expanded" @click="open">
    <ProjectAvatar :project="selected" />
  </button>
  <Teleport to="body">
    <dialog id="project-selector" ref="panel" aria-labelledby="project-title" @click.self="panel?.close()" @close="closed">
      <div class="panel">
        <header>
          <ProjectPicker :size="18" aria-hidden="true" class="highlight" />
          <h2 id="project-title">Projetos</h2>
          <button class="icon" type="button" aria-label="Fechar seletor de projetos" @click="panel?.close()">
            <X :size="17" />
          </button>
        </header>
        <input v-if="projects.length > 5" v-model="search" type="search" placeholder="Buscar projeto" aria-label="Buscar projeto">
        <div v-if="visibleProjects.length" class="projects">
          <button v-for="project in visibleProjects" :key="project.id" type="button"
            :aria-current="selected?.id === project.id" @click="select(project.id)">
            <ProjectAvatar :project="project" />
            <span>{{ project.name }}</span>
            <Check v-if="selected?.id === project.id" :size="17" class="highlight" aria-hidden="true" />
          </button>
        </div>
        <p v-else>{{ projects.length ? 'Nenhum projeto encontrado.' : 'Nenhum projeto disponível.' }}</p>
        <footer v-if="selected">
          <button type="button" @click="select(null)">
            <CloseProject :size="16" aria-hidden="true" /> Fechar projeto
          </button>
        </footer>
      </div>
    </dialog>
  </Teleport>
</template>

<style scoped>
.project-trigger {
  display: inline-grid; place-items: center; flex: none;
  width: max(40px, var(--control-md)); height: max(40px, var(--control-md)); border-radius: 50%;
}
.project-trigger:hover > span, .project-trigger[aria-expanded="true"] > span { border-color: var(--accent) }
#project-selector {
  --offset: calc(var(--topbar-height) + var(--space-2));
  position: fixed; inset: var(--offset) var(--space-3) auto auto;
  width: min(21rem, 96vw); max-height: calc(100dvh - var(--offset) - var(--space-4));
  margin: 0; padding: 0; overflow-y: auto; overscroll-behavior: contain; box-shadow: var(--shadow-float);
}
#project-selector::backdrop { background: transparent }
header, .projects button, footer button { display: flex; align-items: center; gap: var(--space-2-5) }
header { padding: var(--space-3) var(--space-4); border-bottom: 1px solid var(--line); background: var(--surface) }
header button { margin-inline-start: auto }
input {
  width: calc(100% - 2 * var(--space-4)); padding: var(--space-2) var(--space-3); margin: var(--space-3) var(--space-4) 0;
  border: 1px solid var(--field-edge); border-radius: var(--radius-md); background: var(--field);
}
.projects, footer { padding: var(--space-2) }
.projects button, footer button {
  width: 100%; text-align: start; min-height: var(--control-lg); padding: var(--space-1-5) var(--space-2);
}
.projects button:hover, footer button:hover { background: var(--hover) }
.projects button[aria-current="true"] { background: var(--wash); font-weight: 600 }
.projects button > span:last-of-type { flex: 1; overflow-wrap: anywhere }
p { margin: 0; padding: var(--space-5) var(--space-4); color: var(--muted) }
footer { border-top: 1px solid var(--line); color: var(--sub) }
@media (pointer: coarse) {
  header button { width: 40px; height: 40px }
  input { font-size: max(1rem, var(--font-size-md)) }
}
@media (max-width: 639px) {
  #project-selector {
    inset: auto 0 0; width: 100%; max-width: none; max-height: 80dvh;
    border-radius: var(--radius-xl) var(--radius-xl) 0 0;
  }
  #project-selector::backdrop { background: var(--backdrop) }
  .panel { padding-bottom: env(safe-area-inset-bottom) }
}
</style>
