<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue'
import { iconFor } from '../iconography/symbols'

const props = defineProps<{ path: string; projectName?: string; active: boolean }>()
const emit = defineEmits<{ navigate: [path: string] }>()
const Separator = iconFor('file-child-folder')
const Folder = iconFor('folder')
const Selected = iconFor('selected')
const id = useId()
const container = ref<HTMLElement>()
const trail = ref<HTMLOListElement>()
const hierarchy = ref<HTMLElement>()
const clipped = ref(false)
const expanded = ref(false)

const crumbs = computed(() => {
  const parts = props.path ? props.path.split('/') : []
  return [
    { label: props.projectName ?? 'Raiz do projeto', path: '' },
    ...parts.map((label, index) => ({ label, path: parts.slice(0, index + 1).join('/') })),
  ]
})
const fullPath = computed(() => crumbs.value.map(item => item.label).join(' / '))

function position() {
  const panel = hierarchy.value
  const anchor = container.value?.getBoundingClientRect()
  if (!panel?.matches(':popover-open') || !anchor) return
  const above = anchor.top
  const below = window.innerHeight - anchor.bottom
  const upwards = below < 220 && above > below
  panel.style.maxHeight = Math.min(360, (upwards ? above : below) - 12) + 'px'
  panel.style.left = Math.max(8, Math.min(anchor.left, window.innerWidth - panel.offsetWidth - 8)) + 'px'
  panel.style.top = (upwards ? anchor.top - panel.offsetHeight - 4 : anchor.bottom + 4) + 'px'
}

function navigate(path: string) {
  hierarchy.value?.hidePopover()
  emit('navigate', path)
}

// A largura natural dos itens continua disponível mesmo quando a linha está truncada.
const observer = new ResizeObserver(() => {
  if (!container.value?.clientWidth || !trail.value) return
  clipped.value = trail.value.offsetWidth > container.value.clientWidth
  if (expanded.value) position()
})
onMounted(() => {
  observer.observe(container.value!)
  observer.observe(trail.value!)
})
onBeforeUnmount(() => observer.disconnect())
watch([clipped, () => props.path, () => props.active], () => hierarchy.value?.hidePopover())
watch(expanded, (open, _, cleanup) => {
  if (!open) return
  // Em beforetoggle o navegador ainda não atribuiu dimensões ao popover.
  const frame = requestAnimationFrame(position)
  window.addEventListener('resize', position)
  window.addEventListener('scroll', position, true)
  cleanup(() => {
    cancelAnimationFrame(frame)
    window.removeEventListener('resize', position)
    window.removeEventListener('scroll', position, true)
  })
}, { flush: 'post' })
</script>

<template>
  <div ref="container" class="file-path">
    <ol ref="trail" class="trail" :class="{ measuring: clipped }" :inert="clipped">
      <li v-for="(crumb, index) in crumbs" :key="crumb.path">
        <Separator v-if="index" :size="14" aria-hidden="true" />
        <span v-if="crumb.path === path" :aria-current="clipped ? undefined : 'location'">{{ crumb.label }}</span>
        <button v-else type="button" @click="navigate(crumb.path)">{{ crumb.label }}</button>
      </li>
    </ol>
    <button v-if="clipped" type="button" class="short-path" :popovertarget="id" :aria-expanded="expanded"
      :aria-label="'Mostrar hierarquia de pastas · ' + fullPath">
      <template v-for="(crumb, index) in crumbs" :key="crumb.path">
        <Separator v-if="index" :size="14" aria-hidden="true" />
        <span :class="{ current: crumb.path === path }">{{ crumb.label }}</span>
      </template>
    </button>
    <div :id="id" ref="hierarchy" class="hierarchy" popover="auto" role="group" aria-label="Hierarquia de pastas"
      @beforetoggle="expanded = $event.newState === 'open'">
      <ol v-if="clipped">
        <li v-for="(crumb, index) in crumbs" :key="crumb.path" :style="{ '--depth': index }">
          <span v-if="crumb.path === path" aria-current="location" :title="crumb.label">
            <Selected :size="16" aria-hidden="true" /><span>{{ crumb.label }}</span>
          </span>
          <button v-else type="button" :title="crumb.label" @click="navigate(crumb.path)">
            <Folder :size="16" aria-hidden="true" /><span>{{ crumb.label }}</span>
          </button>
        </li>
      </ol>
    </div>
  </div>
</template>

<style scoped>
.file-path { position: relative; overflow: clip; white-space: nowrap }
ol { margin: 0; padding: 0; list-style: none }
.trail, .trail li { display: flex; align-items: center; width: max-content; gap: var(--space-1) }
.trail.measuring { visibility: hidden }
.trail :is(span, button), .short-path span { padding: var(--space-1) }
.trail button, .short-path { color: var(--accent) }
.trail span, .short-path .current { color: var(--text); font-weight: 650 }
button { text-align: start }
button:hover, .short-path[aria-expanded="true"] { background: var(--hover) }
button:focus-visible { outline-offset: -2px }
.short-path {
  position: absolute; inset: 0; width: 100%; white-space: nowrap;
  overflow: hidden; text-overflow: ellipsis;
}
.short-path svg { vertical-align: middle; margin-inline: var(--space-1); color: var(--sub) }
.hierarchy {
  position: fixed; inset: auto; margin: 0; padding: var(--space-1); white-space: nowrap;
  width: max-content; min-width: min(17rem, 100vw - 16px); max-width: min(28rem, 100vw - 16px);
  overflow: auto; overscroll-behavior: contain; background: var(--paper); color: var(--sub);
  border: 1px solid var(--edge); border-radius: var(--radius-md); box-shadow: var(--shadow-float);
}
.hierarchy li > * {
  display: flex; align-items: center; gap: var(--space-2); width: 100%; min-height: var(--control-md);
  padding: var(--space-1-5) var(--space-3);
  padding-inline-start: calc(var(--space-3) + min(var(--depth) * var(--space-3), 4.5rem, 20vw));
}
.hierarchy li > * > span { overflow: hidden; text-overflow: ellipsis }
.hierarchy [aria-current] { border-radius: var(--radius-sm); background: var(--wash); color: var(--accent); font-weight: 650 }
@media (pointer: coarse) {
  .hierarchy li > * { min-height: var(--control-lg) }
}
</style>
