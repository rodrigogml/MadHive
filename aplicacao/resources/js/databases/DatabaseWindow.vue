<script setup lang="ts">
import { defineAsyncComponent, nextTick, ref, watch } from 'vue'
import { Eye, ListTree, LockKeyhole, Table2, X, Workflow, Braces } from '@lucide/vue'
import { useDatabaseWorkspace } from './databaseWorkspace'
import { environments } from './databaseApi'
import DatabaseObject from './DatabaseObject.vue'

const DatabaseDiagram = defineAsyncComponent(() => import('./DatabaseDiagram.vue'))
const DatabaseExtras = defineAsyncComponent(() => import('./DatabaseExtras.vue'))

const { tabs, active, current, showPanel, closeTab, expired } = useDatabaseWorkspace()
const strip = ref<HTMLElement>()
function tabButton() {
  return strip.value?.querySelector<HTMLButtonElement>('[aria-selected="true"]')
}
function reveal() {
  tabButton()?.parentElement?.scrollIntoView({ block: 'nearest', inline: 'nearest' })
}
watch([current, tabs], reveal, { flush: 'post' })
watch(strip, (element, _, cleanup) => {
  if (!element) return
  const resize = new ResizeObserver(reveal)
  resize.observe(element)
  cleanup(() => resize.disconnect())
})

function close(key: string) {
  closeTab(key)
  nextTick(() => tabButton()?.focus())
}
function move(event: KeyboardEvent, index: number) {
  const length = tabs.value.length
  const keys: Record<string, number> = {
    ArrowLeft: (index + length - 1) % length, ArrowRight: (index + 1) % length, Home: 0, End: length - 1,
  }
  if (!Object.hasOwn(keys, event.key)) return
  event.preventDefault()
  current.value = tabs.value[keys[event.key]].key
  nextTick(() => tabButton()?.focus())
}
</script>

<template>
  <div v-if="!active" class="db-empty">
    <p v-if="expired" role="alert">{{ expired }}</p>
    <p>Escolha uma tabela ou view para inspecionar sua estrutura.</p>
    <button class="action" @click="showPanel"><ListTree :size="16" /> Explorar conexões</button>
  </div>
  <template v-else>
    <div class="db-toolbar">
      <button class="objects" title="Revelar no painel" @click="showPanel"><ListTree :size="16" /> Objetos</button>
      <div ref="strip" role="tablist" aria-label="Objetos abertos">
        <div v-for="(tab, i) in tabs" :key="tab.key" role="presentation" :class="{ selected: tab.key === current }"
          @auxclick.middle.prevent="close(tab.key)">
          <button role="tab" :id="'db-tab-' + i" :aria-controls="'db-page-' + i"
            :aria-selected="tab.key === current" :tabindex="tab.key === current ? 0 : -1"
            :title="[tab.profile.name, environments[tab.profile.environment], tab.profile.user + '@' + tab.profile.host + ':' + tab.profile.port, tab.target.schema, tab.target.object].join(' · ')"
            @click="current = tab.key" @keydown="move($event, i)" @keydown.delete.prevent="close(tab.key)">
            <component :is="({ view: Eye, table: Table2, diagram: Workflow, extras: Braces })[tab.target.type]" :size="16" />
            <span><bdi>{{ tab.target.object }}</bdi><small>{{ tab.profile.name }} · {{ tab.target.schema }}</small>
              <small v-if="tabs.some(other => other.profile.id !== tab.profile.id && other.profile.name === tab.profile.name)">
                {{ tab.profile.user }}@{{ tab.profile.host }}:{{ tab.profile.port }}
              </small>
            </span>
          </button>
          <button class="icon" :aria-label="'Fechar ' + tab.target.object + ' de ' + tab.profile.name"
            @click="close(tab.key)"><X :size="15" /></button>
        </div>
      </div>
    </div>
    <div class="db-context">
      <span :class="{ live: active.profile.environment === 'production' }">{{ environments[active.profile.environment] }}</span>
      <span class="address" :title="active.profile.user + '@' + active.profile.host + ':' + active.profile.port">
        {{ active.profile.host }}:{{ active.profile.port }}
      </span>
      <span><LockKeyhole :size="13" /> Somente leitura</span>
    </div>
    <div v-for="(tab, i) in tabs" :key="tab.key" v-show="tab.key === current" class="db-page"
      role="tabpanel" :id="'db-page-' + i" :aria-labelledby="'db-tab-' + i">
      <DatabaseDiagram v-if="tab.target.type === 'diagram'" :target="tab.target" :permissions="tab.profile.metadata" />
      <div v-else-if="tab.target.type === 'extras'" class="extras">
        <DatabaseExtras :target="{ id: tab.target.id, revision: tab.target.revision, projectId: tab.target.projectId, schema: tab.target.schema }" />
      </div>
      <DatabaseObject v-else-if="tab.target.type === 'view' || tab.target.type === 'table'" :target="tab.target" />
    </div>
  </template>
</template>

<style scoped>
.extras { overflow: auto; padding: var(--space-3) }
.db-empty { margin: auto; padding: var(--space-5); color: var(--muted); text-align: center }
.db-empty p { margin-bottom: var(--space-3) }
.db-page { min-height: 0; min-width: 0; display: flex; flex: 1; flex-direction: column; overflow: hidden }
.db-toolbar, .db-context { display: flex; align-items: stretch; background: var(--surface); border-bottom: 1px solid var(--line) }
.db-toolbar { min-width: 0; flex: none }
.objects, [role="tab"], .db-context span {
  display: flex; align-items: center; gap: var(--space-1-5); font-size: var(--font-size-xs);
}
.objects, [role="presentation"] { border-right: 1px solid var(--line); flex: none; border-radius: 0 }
.objects { padding: var(--space-2) var(--space-3); color: var(--accent) }
.objects:hover, [role="presentation"]:hover { background: var(--hover) }
[role="tablist"] { min-width: 0; display: flex; overflow-x: auto; scrollbar-width: thin }
[role="presentation"] { display: flex; align-items: center; color: var(--sub); padding-right: var(--space-1) }
[role="presentation"].selected { color: var(--text); background: var(--paper); box-shadow: inset 0 3px var(--accent) }
[role="tab"] { padding: var(--space-2) var(--space-2-5); text-align: left; font-weight: 600; outline-offset: -3px }
[role="tab"][aria-selected=true] svg { color: var(--accent) }
[role="tab"] :is(bdi, small) { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: min(15rem, 35cqi) }
[role="tab"] small { color: var(--muted); font-size: var(--font-size-2xs); font-weight: 500 }
.db-context { flex-wrap: wrap; gap: var(--space-1) var(--space-3); padding: var(--space-1-5) var(--space-3); color: var(--sub) }
.db-context span { font-size: var(--font-size-2xs) }
.db-context .address { display: block; flex: 1; min-width: 4rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap }
.db-context .live { color: var(--red); font-weight: 650 }
@media (pointer: coarse) { .icon { width: 44px; height: 44px } }
</style>
