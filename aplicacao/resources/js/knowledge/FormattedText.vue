<script setup lang="ts">
import { computed, h, type VNodeChild } from 'vue'
import { ExternalLink } from '@lucide/vue'
import type { Catalog, Entry } from './catalog'
import { inlineText, textBlocks, type Inline, type TextMode } from './formattedText'
import { referenceParts } from './navigation'

const props = defineProps<{ text: string; mode?: TextMode; catalog?: Catalog }>()
const emit = defineEmits<{ follow: [entry: Entry] }>()
const blocks = computed(() => props.mode && props.mode !== 'inline' ? textBlocks(props.text, props.mode) : undefined)

function render(parts: Inline[], catalog?: Catalog): VNodeChild[] {
  return parts.map(part => {
    switch (part.kind) {
      case 'strong':
      case 'em': return h(part.kind, render(part.children, catalog))
      case 'code': return h('code', part.text)
      case 'link': return h('a', {
        href: part.href, target: '_blank', rel: 'noopener noreferrer external', title: 'Abrir em nova aba ou janela',
      }, [...render(part.children), h(ExternalLink, { size: 13, 'aria-hidden': true })])
      case 'text':
        if (!catalog) return part.text
        return referenceParts(part.text, catalog).map(({ text, target }) => target
          ? h('button', { type: 'button', title: text, onClick: () => emit('follow', target) }, target.title)
          : text)
      case 'literal': return part.text
    }
  })
}

const Line = ({ parts }: { parts: Inline[] }) => render(parts, props.catalog)
</script>

<template>
  <span v-if="!blocks" class="formatted"><Line :parts="inlineText(text)" /></span>
  <div v-else class="formatted">
    <template v-for="(block, index) in blocks" :key="index">
      <p v-if="block.kind === 'p'"><Line :parts="block.content" /></p>
      <div v-else-if="block.kind === 'table'" class="table-scroll">
        <table>
          <thead>
            <tr>
              <th v-for="(cell, column) in block.header" :key="column" scope="col"><Line :parts="cell" /></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(row, i) in block.rows" :key="i">
              <td v-for="(cell, column) in row" :key="column"><Line :parts="cell" /></td>
            </tr>
          </tbody>
        </table>
      </div>
      <component :is="block.kind" v-else :start="block.start">
        <li v-for="(item, i) in block.items" :key="i"><Line :parts="item" /></li>
      </component>
    </template>
  </div>
</template>

<style scoped>
.formatted { overflow-wrap: anywhere; white-space: pre-line }
.formatted :deep(strong) { font-weight: 650; color: var(--text) }
.formatted :deep(code) { font: .95em var(--mono); color: var(--text); background: var(--surface); padding: .08em .28em; border-radius: .25em }
.formatted :deep(a), .formatted :deep(button) {
  display: inline; font: inherit; text-align: start; color: var(--accent); text-decoration: underline; text-underline-offset: .15em
}
.formatted :deep(a svg) { display: inline; margin-inline-start: .2em; vertical-align: -.1em }
p, ol, ul { margin: 0 }
ol, ul { padding-inline-start: 1.5em }
li::marker { color: var(--accent) }
li + li { margin-top: var(--space-1) }
.formatted > * + * { margin-top: var(--space-2) }
.table-scroll { overflow-x: auto; border: 1px solid var(--line); border-radius: var(--radius-md) }
table { width: 100%; border-spacing: 0; font-size: var(--font-size-sm); line-height: 1.5 }
th, td { min-width: 7em; padding: var(--space-2) var(--space-3); text-align: start; vertical-align: top; overflow-wrap: break-word }
th { color: var(--text); background: var(--surface); font-weight: 600 }
td { border-top: 1px solid var(--line) }
@container knowledge (max-width: 28rem) {
  th, td { padding-inline: var(--space-2) }
}
</style>
