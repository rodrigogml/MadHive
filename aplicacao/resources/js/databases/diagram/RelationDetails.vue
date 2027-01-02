<script setup lang="ts">
import { ArrowRight, X } from '@lucide/vue'
import { qualified, type DiagramTable, type Relation } from './model'

defineProps<{ edge: Relation; closable?: boolean }>()
defineEmits<{ open: [table: DiagramTable]; close: [] }>()
</script>

<template>
  <section :aria-label="'Relacionamento ' + edge.fk.name">
    <header>
      <strong><bdi>{{ edge.fk.name }}</bdi></strong>
      <span>ON UPDATE {{ edge.fk.onUpdate }}</span>
      <span>ON DELETE {{ edge.fk.onDelete }}</span>
      <button v-if="closable" class="icon" aria-label="Fechar relacionamento" @click="$emit('close')">
        <X :size="16" />
      </button>
    </header>
    <div class="pairs">
      <button :aria-label="'Abrir origem ' + qualified(edge.from)" @click="$emit('open', edge.from)">
        <bdi>{{ qualified(edge.from) }}</bdi> <b>{{ edge.fromCount }}</b>
      </button>
      <ArrowRight :size="15" aria-label="Referencia" />
      <button :aria-label="'Abrir destino ' + qualified(edge.to)" @click="$emit('open', edge.to)">
        <bdi>{{ qualified(edge.to) }}</bdi> <b>{{ edge.toCount }}</b>
      </button>
      <template v-for="(name, i) in edge.fk.columns" :key="i">
        <code>{{ name }}</code><span>→</span><code>{{ edge.fk.references[i] }}</code>
      </template>
    </div>
    <span v-if="edge.fromCount === '?' || edge.toCount === '?'">? indica cardinalidade não comprovada pelo catálogo.</span>
  </section>
</template>

<style scoped>
section { padding: var(--space-2) var(--space-3); background: var(--surface); user-select: text; overflow-wrap: anywhere }
header { display: flex; align-items: center; flex-wrap: wrap; gap: var(--space-1) var(--space-3) }
header .icon { margin-left: auto }
strong { color: var(--accent) }
span { color: var(--sub); font-size: var(--font-size-2xs) }
.pairs { display: grid; grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr); gap: var(--space-1) var(--space-2); align-items: center }
.pairs button { justify-self: start; text-align: left; font-weight: 600; color: var(--blue); min-height: var(--control-sm); overflow-wrap: anywhere }
.pairs button:hover { text-decoration: underline }
.pairs span { justify-self: center }
b { color: var(--text); white-space: nowrap }
code { font: var(--font-size-xs)/1.5 var(--mono) }
@media (pointer: coarse) { button { min-height: 44px; min-width: 44px } }
</style>
