<script setup lang="ts">
import { FileDiff } from '@lucide/vue'
import type { Proposal } from './store'
import labels from '../briefing/pt-BR'
import ProposalDecision from './ProposalDecision.vue'

defineProps<{ proposal: Proposal; currentRevision?: string }>()

/** O mesmo cartão pode aparecer uma vez por canal na comparação. */
function title(item: { path: string; title: string }) {
  const [, section, channel, group, , field] = item.path.split('/')
  if (section !== 'contexts') return item.title
  const dictionary: Record<string, string> = labels.labels
  const title = group === 'humanText' ? dictionary[field] ?? item.title : item.title
  return (dictionary[channel] ?? channel) + ' · ' + title
}
</script>

<template>
  <section class="proposal" aria-label="Proposta de revisão">
    <header>
      <h2><FileDiff :size="16" class="highlight" />Proposta de revisão</h2>
      <p>Nenhuma alteração foi gravada no Briefing.</p>
      <div class="revision">Revisão de origem <code :title="proposal.revision">{{ proposal.revision.slice(0, 10) }}</code></div>
      <p v-if="currentRevision && proposal.revision !== currentRevision" class="highlight">A revisão atual é diferente.</p>
    </header>
    <h3>O que muda</h3>
    <p v-if="!proposal.changes.length" class="entry">Nenhuma mudança proposta.</p>
    <div v-for="change in proposal.changes" :key="change.path" class="entry">
      <strong>{{ title(change) }}</strong>
      <ProposalDecision label="Antes" :decision="change.before" />
      <ProposalDecision label="Proposta" :decision="change.after" />
    </div>
    <template v-if="proposal.preserved.length">
      <h3>O que permanece</h3>
      <div v-for="item in proposal.preserved" :key="item.path" class="entry">
        <strong>{{ title(item) }}</strong>
        <ProposalDecision label="Mantido" :decision="item.current" />
      </div>
    </template>
  </section>
</template>

<style scoped>
.proposal {margin-top:var(--space-3); background:var(--paper); border:1px solid var(--edge); border-radius:10px; overflow:hidden}
header,.entry {padding:var(--space-2-5) var(--space-3)}
h2 {display:flex; align-items:center; gap:var(--space-2); font-size:var(--font-size-base); margin-bottom:var(--space-1)}
header p,.revision {font-size:var(--font-size-xs)}
.revision {display:flex; flex-wrap:wrap; gap:var(--space-1-5); color:var(--muted); margin-top:var(--space-1)}
code {font-family:var(--mono)}
h3 {font-size:var(--font-size-xs); color:var(--sub); font-weight:600; padding:var(--space-1-5) var(--space-3); background:var(--raised)}
.entry + .entry {border-top:1px solid var(--line)}
</style>
