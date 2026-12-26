<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, watch, type Component } from 'vue'
import {
  BookOpenText, ChevronDown, ChevronLeft, ChevronRight, ChevronUp, Files, FolderClosed,
  Folders, Minus, Plus, Settings, Terminal, X,
} from '@lucide/vue'
import { readSetting, writeSetting } from '../preferences/browserSettings'
import type { Project } from './project'
import BrandLogo from './BrandLogo.vue'

export type Destination = 'projects' | 'executor' | 'briefing' | 'closeProject'
type Section = 'system' | 'project'
type Item = { id: Destination; label: string; icon: Component }
type Subgroup = { name: string; items: Item[] }
type Category = Item | { id: 'settings' | 'artifacts'; label: string; icon: Component; sections: Subgroup[] }
type Group = { id: Section; label: string; categories: Category[] }

const props = defineProps<{ useDrawer: boolean; project?: Project; documentOpen: boolean; settingsOpen: boolean }>()
const emit = defineEmits<{ navigate: [destination: Destination]; drawer: [open: boolean] }>()
const container = ref<HTMLElement>()
const compact = ref(readSetting('madhive.navigation.compact') === '1')
const collapsed = computed(() => !props.useDrawer && compact.value)
const currentCategory = computed(() => props.settingsOpen ? 'settings' : props.documentOpen ? 'artifacts' : undefined)
const folded = ref({ system: false, project: false })
const active = ref<Category['id']>()
const groups = computed<Group[]>(() => {
  return [
    { id: 'system', label: 'Sistema', categories: [
      { id: 'settings', label: 'Configurações', icon: Settings, sections: [
        { name: 'Geral', items: [
          { id: 'executor', label: 'Executor', icon: Terminal },
          { id: 'projects', label: 'Projetos', icon: Folders },
        ] },
      ] },
    ] },
    { id: 'project', label: props.project?.name ?? 'Projeto', categories: props.project ? [
      { id: 'artifacts', label: 'Artefatos', icon: Files, sections: [
        { name: 'Especificações', items: [{ id: 'briefing', label: 'Discovery Briefing', icon: BookOpenText }] },
      ] },
      { id: 'closeProject', label: 'Fechar projeto', icon: FolderClosed },
    ] : [] },
  ]
})
const railAction = computed(() => collapsed.value ? 'Expandir menu' : 'Recolher menu')

function open() {
  if (container.value instanceof HTMLDialogElement) {
    container.value.showModal()
    emit('drawer', true)
  }
}
function close() {
  active.value = undefined
  if (container.value instanceof HTMLDialogElement) container.value.close()
}
function drawerClosed() {
  active.value = undefined
  emit('drawer', false)
}
function restoreFocus() {
  container.value?.querySelector<HTMLButtonElement>('.category[aria-expanded="true"]')?.focus()
  active.value = undefined
}
function dismissOutside(event: Event) {
  if (!props.useDrawer && !container.value?.contains(event.target as Node)) active.value = undefined
}
function toggleRail() {
  active.value = undefined
  compact.value = !compact.value
  writeSetting('madhive.navigation.compact', compact.value ? '1' : '0')
}
function clickNavigation(event: MouseEvent) {
  if (props.useDrawer) {
    if (event.target === container.value) close()
    return
  }
  if (event.target instanceof HTMLElement && event.target.matches('aside, .menu, nav, section, .categories')) {
    toggleRail()
  }
}
function toggleGroup(id: Section) {
  active.value = undefined
  folded.value[id] = !folded.value[id]
}
function alignPanel() {
  const rail = container.value
  if (!rail || props.useDrawer || !active.value) return
  const anchor = rail.querySelector('.category[aria-expanded="true"]')
  const panel = rail.querySelector<HTMLElement>('.submenu')
  if (!anchor || !panel) return
  const bounds = anchor.getBoundingClientRect()
  const top = bounds.top - rail.getBoundingClientRect().top + (bounds.height - panel.offsetHeight) / 2
  panel.style.top = Math.max(0, Math.min(top, rail.clientHeight - panel.offsetHeight)) + 'px'
}
function activate(category: Category) {
  if ('sections' in category) {
    active.value = active.value === category.id ? undefined : category.id
    if (!props.useDrawer && active.value) nextTick(() => {
      alignPanel()
      container.value?.querySelector<HTMLButtonElement>('.submenu button')?.focus({ preventScroll: true })
    })
  } else {
    close()
    emit('navigate', category.id)
  }
}

watch(() => props.project?.id, () => {
  close()
  folded.value.project = false
})
watch(() => props.documentOpen || props.settingsOpen, value => {
  if (!props.useDrawer) compact.value = value || readSetting('madhive.navigation.compact') === '1'
})
watch(() => props.useDrawer, enabled => {
  if (!enabled) compact.value = props.documentOpen || props.settingsOpen || readSetting('madhive.navigation.compact') === '1'
  close()
  emit('drawer', false)
})
onMounted(() => {
  window.addEventListener('resize', alignPanel)
  document.addEventListener('pointerdown', dismissOutside)
  document.addEventListener('focusin', dismissOutside)
})
onUnmounted(() => {
  window.removeEventListener('resize', alignPanel)
  document.removeEventListener('pointerdown', dismissOutside)
  document.removeEventListener('focusin', dismissOutside)
})
defineExpose({ open })
</script>

<template>
  <component :is="useDrawer ? 'dialog' : 'aside'" ref="container" id="navigation" aria-label="Menu principal"
    :class="{ compact: collapsed }" @click="clickNavigation" @close="drawerClosed"
    @keydown.esc="!useDrawer && restoreFocus()">
    <div class="menu">
      <header v-if="useDrawer" data-theme="dark">
        <BrandLogo />
        <button class="icon" type="button" autofocus aria-label="Fechar menu" @click="close"><X :size="19" /></button>
      </header>
      <nav aria-label="Navegação" @scroll.passive="alignPanel">
        <section v-for="group in groups" :key="group.id" :aria-label="group.label">
          <button class="group-toggle" :aria-expanded="!folded[group.id]" :aria-controls="'group-' + group.id"
            :aria-label="(folded[group.id] ? 'Expandir ' : 'Recolher ') + group.label" :title="group.label"
            @click="toggleGroup(group.id)">
            <span v-if="!collapsed">{{ group.label }}</span>
            <component :is="folded[group.id] ? ChevronDown : ChevronUp" :size="15" aria-hidden="true" />
          </button>
          <div v-show="!folded[group.id]" :id="'group-' + group.id" class="categories">
            <template v-for="category in group.categories" :key="category.id">
              <button class="category" :title="category.label" :aria-label="category.label"
                :aria-expanded="'sections' in category ? active === category.id : undefined"
                :aria-controls="active === category.id ? 'category-' + category.id : undefined"
                :class="{ current: category.id === currentCategory }" @click="activate(category)">
                <component :is="category.icon" :size="18" aria-hidden="true" />
                <span v-if="!collapsed">{{ category.label }}</span>
                <component v-if="useDrawer && 'sections' in category" :is="active === category.id ? Minus : Plus" :size="16" />
              </button>
              <div v-if="'sections' in category && active === category.id" :id="'category-' + category.id"
                class="submenu" role="group" :aria-label="category.label">
                <header v-if="!useDrawer">
                  <div>{{ group.label }}</div>
                  <h2>{{ category.label }}</h2>
                </header>
                <div class="columns">
                  <div v-for="section in category.sections" :key="section.name" class="destinations">
                    <h3>{{ section.name }}</h3>
                    <button v-for="entry in section.items" :key="entry.id" @click="activate(entry)">
                      <component :is="entry.icon" :size="17" aria-hidden="true" />
                      {{ entry.label }}
                    </button>
                  </div>
                </div>
              </div>
            </template>
            <p v-if="!group.categories.length && !collapsed">Nenhum projeto aberto</p>
          </div>
        </section>
      </nav>
      <button v-if="!useDrawer" class="rail-toggle" :title="railAction" :aria-label="railAction"
        :aria-expanded="!collapsed" @click="toggleRail">
        <component :is="collapsed ? ChevronRight : ChevronLeft" :size="19" />
      </button>
    </div>
  </component>
</template>

<style scoped>
aside {
  position: relative; flex: none; min-height: 0; z-index: 2;
  width: max(calc(192 * var(--size-unit)), calc(12rem * var(--font-scale)));
}
aside.compact { width: max(calc(56 * var(--size-unit)), 52px) }
aside .menu { cursor: pointer }
aside :is(.submenu, p) { cursor: default }
.menu {
  display: flex; flex-direction: column; height: 100%; background: var(--paper); color: var(--text);
  border-inline-end: 1px solid var(--line); padding: var(--space-2); gap: var(--space-2);
}
nav { min-height: 0; overflow-y: auto; overscroll-behavior: contain; flex: 1 }
section { padding: var(--space-1) 0 var(--space-2) }
section + section::before {
  display: block; content: ''; height: 1px; margin-bottom: var(--space-2);
  background: linear-gradient(90deg, color-mix(in srgb, var(--primary) 35%, var(--line)), var(--line) 38%, transparent);
}
button {
  display: flex; width: 100%; align-items: center; gap: var(--space-3);
  min-height: var(--control-lg); padding-inline: var(--space-2-5);
  color: var(--sub); text-align: start; font-weight: 550; border-radius: var(--radius-md);
}
button:hover { color: var(--text); background: var(--hover) }
button:focus-visible { outline-offset: -2px }
button span { min-width: 0; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; flex: 1 }
.group-toggle {
  color: color-mix(in srgb, var(--text) 82%, var(--accent)); font-size: var(--font-size-xs);
  font-weight: 700; text-transform: uppercase; letter-spacing: .1em;
  min-height: var(--control-sm); margin-bottom: var(--space-1); padding-inline: var(--space-1-5);
}
.categories { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-1) }
.category[aria-expanded="true"], .category.current { background: var(--wash); color: var(--accent) }
p { margin: 0; font-size: var(--font-size-xs); color: var(--muted); padding: var(--space-2) var(--space-1-5) }
.compact button:not(.submenu button) { padding-inline: 0; justify-content: center }
.compact .group-toggle { min-height: var(--space-5) }
aside .submenu {
  position: absolute; z-index: 1; inset: 0 auto auto 100%; width: calc(100vw - 100%); padding: var(--space-5);
  max-height: 100%; overflow-y: auto; overscroll-behavior: contain;
  border-block: 2px solid var(--primary); background: var(--paper); box-shadow: var(--shadow-float);
}
.submenu header { padding-bottom: var(--space-3); margin-bottom: var(--space-4); border-bottom: 1px solid var(--line) }
.submenu header div, dialog h3 {
  color: var(--accent); font-size: var(--font-size-xs); font-weight: 700; letter-spacing: .1em;
  text-transform: uppercase; overflow-wrap: anywhere;
}
.submenu h2 { font-size: var(--font-size-xl); margin-top: var(--space-1) }
aside .columns { display: flex; flex-wrap: wrap; gap: var(--space-4) }
aside .destinations {
  min-width: 0; padding: var(--space-2) var(--space-3); border-inline-start: 3px solid var(--primary);
  border-radius: var(--radius-lg); background: var(--surface);
}
aside .destinations button { min-height: var(--control-sm); padding-block: var(--space-1) }
@media (pointer: coarse) {
  aside .destinations button { min-height: var(--control-lg) }
}
.destinations h3 { margin: 0 var(--space-2) var(--space-1); color: var(--muted); font-size: var(--font-size-sm) }
.destinations button { padding-inline: var(--space-2); gap: var(--space-2); color: var(--text) }
dialog {
  position: fixed; inset: 0 auto 0 0; padding: 0; margin: 0;
  width: 80vw; height: 100dvh; max-height: none; max-width: none; border: none; border-radius: 0;
  overflow: hidden; box-shadow: var(--shadow-float);
}
dialog .menu { padding: 0 0 env(safe-area-inset-bottom); gap: 0 }
dialog header {
  display: flex; align-items: center; justify-content: space-between; background: var(--topbar-bg);
  padding: env(safe-area-inset-top) var(--space-2) 0 var(--space-3); min-height: var(--topbar-height);
}
dialog header button { width: 42px; min-height: 42px; padding: 0; justify-content: center; color: var(--sub) }
dialog nav { padding: var(--space-3) }
dialog .group-toggle { min-height: var(--control-md); color: var(--muted) }
dialog .submenu { padding: var(--space-2) 0 0 var(--space-4) }
dialog .destinations + .destinations { margin-top: var(--space-3) }
dialog .destinations h3 { font-size: var(--font-size-2xs) }
@media (prefers-reduced-motion: no-preference) {
  aside { transition: width .16s ease-out }
  dialog[open] { animation: slide-in .18s ease-out }
  @keyframes slide-in { from { transform: translateX(-100%) } }
}
</style>
