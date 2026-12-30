<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, watch, type Component } from 'vue'
import { ChevronDown, ChevronLeft, ChevronRight, ChevronUp, X } from '@lucide/vue'
import { iconFor } from '../iconography/symbols'
import { readSetting, writeSetting } from '../preferences/browserSettings'
import type { Project } from './project'
import BrandLogo from './BrandLogo.vue'
import { useDrawerEdge } from './useDrawerEdge'
import { projectMenu, systemMenu, type WindowCategory, type WindowId } from './systemWindows'

export type Destination = WindowId | 'closeProject'
type Section = 'system' | 'project'
type Item = { id: Destination; label: string; icon: Component }
type Subgroup = { name: string; items: readonly Item[] }
type Category = Item | { id: WindowCategory; label: string; menuTitle?: string; icon: Component; sections: readonly Subgroup[] }
type Group = { id: Section; label: string; categories: readonly Category[] }

const props = defineProps<{ useDrawer: boolean; project?: Project; windowCategory?: WindowCategory | 'document' }>()
const emit = defineEmits<{ navigate: [destination: Destination]; drawer: [open: boolean] }>()
const container = ref<HTMLElement>()
const compact = ref(readSetting('madhive.navigation.compact') === '1')
const collapsed = computed(() => !props.useDrawer && compact.value)
const folded = ref({ system: false, project: false })
const active = ref<Category['id']>()
const groups = computed<Group[]>(() => {
  return [
    { id: 'system', label: 'Sistema', categories: systemMenu },
    { id: 'project', label: props.project?.name ?? 'Projeto', categories: props.project ? [
      ...projectMenu,
      { id: 'closeProject', label: 'Fechar projeto', icon: iconFor('close-project') },
    ] : [] },
  ]
})
const railAction = computed(() => collapsed.value ? 'Expandir menu' : 'Recolher menu')
const ExpandGroup = iconFor('expand-group')
const CollapseGroup = iconFor('collapse-group')
const { preview, start: startDrag, cancel: cancelDrag } = useDrawerEdge(open)
const openingFrom = ref(0)

function startEdge(event: TouchEvent) {
  if (event.touches.length !== 1) return cancelDrag()
  if (!props.useDrawer || window.innerWidth >= 640 || !(event.target instanceof Element)) return
  if (event.target.closest('.topbar, .bottom-bar, input, textarea, select, [contenteditable], a')
    || document.querySelector('dialog[open]') || ('popover' in HTMLElement.prototype && document.querySelector(':popover-open'))) return
  startDrag(event, window.innerWidth * 0.8)
}

function open(revealed = 0) {
  cancelDrag()
  if (container.value instanceof HTMLDialogElement) {
    container.value.inert = false
    openingFrom.value = revealed
    container.value.showModal()
    emit('drawer', true)
  }
}
function close() {
  cancelDrag()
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
watch(() => !!props.windowCategory, value => {
  if (!props.useDrawer) compact.value = value || readSetting('madhive.navigation.compact') === '1'
})
watch(() => props.useDrawer, enabled => {
  if (!enabled) compact.value = !!props.windowCategory || readSetting('madhive.navigation.compact') === '1'
  close()
  emit('drawer', false)
})
onMounted(() => {
  window.addEventListener('resize', alignPanel)
  window.addEventListener('resize', cancelDrag)
  document.addEventListener('visibilitychange', cancelDrag)
  document.addEventListener('touchstart', startEdge, { capture: true, passive: true })
  document.addEventListener('pointerdown', dismissOutside)
  document.addEventListener('focusin', dismissOutside)
})
onUnmounted(() => {
  cancelDrag()
  window.removeEventListener('resize', alignPanel)
  window.removeEventListener('resize', cancelDrag)
  document.removeEventListener('visibilitychange', cancelDrag)
  document.removeEventListener('touchstart', startEdge, true)
  document.removeEventListener('pointerdown', dismissOutside)
  document.removeEventListener('focusin', dismissOutside)
})
defineExpose({ open })
</script>

<template>
  <component :is="useDrawer ? 'dialog' : 'aside'" ref="container" id="navigation" aria-label="Menu principal"
    :inert="preview > 0" :style="useDrawer ? { '--drawer-offset': (preview || openingFrom) + 'px' } : undefined"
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
                :aria-current="category.id === windowCategory || undefined"
                :aria-expanded="'sections' in category ? active === category.id : undefined"
                :aria-controls="active === category.id ? 'category-' + category.id : undefined"
                :class="{ current: category.id === windowCategory }" @click="activate(category)">
                <component :is="category.icon" :size="20" aria-hidden="true" />
                <span v-if="!collapsed">{{ category.label }}</span>
                <component v-if="useDrawer && 'sections' in category" :is="active === category.id ? CollapseGroup : ExpandGroup" :size="16" />
              </button>
              <div v-if="'sections' in category && active === category.id" :id="'category-' + category.id"
                class="submenu" role="group" :aria-label="useDrawer ? category.label : category.menuTitle ?? category.label">
                <header v-if="!useDrawer">
                  <div>{{ group.label }}</div>
                  <h2>{{ category.menuTitle ?? category.label }}</h2>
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
  background: var(--rail-divider);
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
dialog[inert]:not([open]) {
  display: block; pointer-events: none; z-index: 4;
  transform: translateX(calc(-100% + var(--drawer-offset)));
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
  @keyframes slide-in { from { transform: translateX(calc(-100% + var(--drawer-offset))) } }
}
</style>
