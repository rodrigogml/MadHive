<script setup lang="ts">
import { computed, ref } from 'vue'
import { iconFor } from '../iconography/symbols'
import EditorCommandBar from '../documents/EditorCommandBar.vue'
import { linksForRow, specialValue, valueText, type RowLink } from './rowRelations'
import type { DbRows, DbStructure } from './objectTypes'

const props = defineProps<{ page: DbRows; row: number; offset: number; structure: DbStructure; origin?: string }>()
defineEmits<{ follow: [link: RowLink]; dismiss: [] }>()
const Close = iconFor('close')
const close = ref<HTMLButtonElement>()
const content = ref<HTMLDivElement>()
const links = computed(() => linksForRow(props.page, props.row, props.structure))
defineExpose({ focus: () => close.value?.focus({ preventScroll: true }), content })
</script>

<template>
  <aside :aria-label="origin ? 'Origem da relação' : 'Ficha do registro'">
    <EditorCommandBar class="heading">
      <strong v-if="origin" :title="origin">{{ origin }}</strong>
      <strong>Registro {{ offset + row + 1 }}</strong>
      <button v-if="!origin" ref="close" type="button" class="icon" aria-label="Fechar registro" @click="$emit('dismiss')">
        <Close :size="17" aria-hidden="true" />
      </button>
    </EditorCommandBar>
    <div ref="content" class="content">
      <div v-if="links.length" class="links">
        <button v-for="link in links" :key="JSON.stringify([link.inverse, link.key.schema, link.key.table, link.key.name])"
          type="button" :disabled="!!link.unavailable" @click="$emit('follow', link)">
          <strong>{{ link.inverse ? '←' : '→' }} {{ link.key.schema }}.{{ link.key.table }}</strong>
          <span>{{ link.key.name }} · {{ link.key.columns.join(', ') }} {{ link.inverse ? '←' : '→' }} {{ link.key.references.join(', ') }}</span>
          <span v-if="link.unavailable">{{ link.unavailable }}</span>
        </button>
      </div>
      <dl>
        <div v-for="(cell, index) in page.rows[row]" :key="index">
          <dt><strong>{{ page.columns[index].name }}</strong> {{ page.columns[index].type }}</dt>
          <dd :class="{ special: specialValue(cell) }">{{ valueText(cell) }}</dd>
          <dd v-if="cell && typeof cell === 'object' && !cell.binary" class="muted">Prévia parcial · {{ cell.bytes }} bytes no total</dd>
        </div>
      </dl>
    </div>
  </aside>
</template>

<style scoped>
aside { display: flex; flex-direction: column; min-width: 0; min-height: 0; background: var(--paper) }
.heading {
  display: flex; align-items: center; justify-content: space-between; min-height: var(--control-md);
  gap: var(--space-2); padding-inline: var(--space-3) var(--space-1); background: var(--surface);
}
.heading strong { white-space: nowrap; overflow: hidden; text-overflow: ellipsis }
.heading strong + strong { flex: none; padding-right: var(--space-2); color: var(--sub); font-size: var(--font-size-xs) }
.content { flex: 1; overflow: auto; overscroll-behavior: contain; overflow-wrap: anywhere }
.links, .links button { display: flex; flex-direction: column }
.links { padding: var(--space-1); border-bottom: 1px solid var(--line) }
.links button { padding: var(--space-1-5) var(--space-2); text-align: left; gap: var(--space-half); font-size: var(--font-size-xs) }
.links button:hover:enabled { background: var(--hover) }
.links button:disabled { opacity: 1 }
.links strong, dt strong { color: var(--accent) }
.links span, .links button:disabled strong { color: var(--sub) }
dl { margin: 0; user-select: text }
dl div { padding: var(--space-2) var(--space-3); border-bottom: 1px solid var(--line) }
dt { font-size: var(--font-size-xs); color: var(--sub) }
dt strong { margin-right: var(--space-1) }
dd { white-space: pre-wrap; margin: var(--space-1) 0 0; font: var(--font-size-xs)/1.5 var(--mono) }
.special { color: var(--muted); font-style: italic }
@media (pointer: coarse) { button { min-height: 44px } .icon { min-width: 44px } }
</style>
