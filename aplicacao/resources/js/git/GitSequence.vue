<script setup lang="ts">
import { ref, watch } from 'vue'
import { ArrowDown, ArrowUp } from '@lucide/vue'
import { gitQuery } from './gitApi'
import type { GitPanelContext } from './gitPanel'
import { arrangeFixups, type SequenceEntry, type SequenceStep } from './gitSequence'
import { useGitRequest } from './useGitRequest'

const props = defineProps<{ repo: GitPanelContext; base: string; active: boolean }>()
const items = defineModel<SequenceStep[]>({ required: true })
const { loading, error, cancel, run } = useGitRequest()
const files = ref<Record<string, string[]>>({})
const note = ref('')
const labels = { pick: 'Manter', edit: 'Editar mensagem', squash: 'Juntar ao anterior', fixup: 'Corrigir o anterior',
  drop: 'Descartar', split: 'Dividir por arquivo' }

watch([() => props.base, () => props.repo.status.version], () => {
  cancel()
  items.value = []
  files.value = {}
  note.value = ''
})
watch(() => props.active, active => { if (!active) cancel() })

function load() {
  note.value = ''
  void run(signal => props.repo.query<{ items: SequenceEntry[] }>('recovery-sequence', { hash: props.base }, signal), result => {
    items.value = result.items.map(item => ({ ...item, step: 'pick', paths: [], second: '' }))
  })
}

function organize() {
  const result = arrangeFixups(items.value)
  items.value = result.items
  note.value = result.moved ? 'Correções organizadas · ' + result.moved : 'Nenhum destino anterior inequívoco para organizar.'
}

function move(index: number, delta: number) {
  const rows = items.value.slice()
  rows.splice(index + delta, 0, ...rows.splice(index, 1))
  items.value = rows
}

function change(item: SequenceStep) {
  note.value = ''
  if (item.step !== 'split' || files.value[item.hash]) return
  const { project, status: { root } } = props.repo
  void run(signal => gitQuery(project, 'commit', { root, hash: item.hash }, signal), result => {
    files.value[item.hash] = result.truncated ? [] : result.files.map(file => file.path)
  })
}
</script>

<template>
  <section class="sequence" aria-label="Sequência de rebase">
    <small>Escolha a base anterior aos commits que deseja alterar. Use um intervalo linear de até 30 commits.</small>
    <div class="actions">
      <button type="button" :disabled="loading || !base" @click="load">{{ items.length ? 'Reiniciar sequência' : 'Carregar sequência' }}</button>
      <button v-if="items.length" type="button" :disabled="loading" @click="organize">Organizar fixups</button>
    </div>
    <small v-if="note || loading" role="status">{{ loading ? 'Carregando…' : note }}</small>
    <p v-if="error" role="alert" class="git-warning">{{ error }}</p>
    <article v-for="(item, i) in items" :key="item.hash">
      <div class="git-line">
        <code>{{ i + 1 }} · {{ item.hash.slice(0, 8) }}</code>
        <button type="button" class="git-icon" :aria-label="'Subir · ' + item.subject" :disabled="!i" @click="move(i, -1)">
          <ArrowUp :size="15" aria-hidden="true" />
        </button>
        <button type="button" class="git-icon" :aria-label="'Descer · ' + item.subject" :disabled="i === items.length - 1" @click="move(i, 1)">
          <ArrowDown :size="15" aria-hidden="true" />
        </button>
      </div>
      <strong :class="{ dropped: item.step === 'drop' }">{{ item.subject || 'Sem mensagem' }}</strong>
      <select v-model="item.step" :aria-label="'Ação · ' + item.subject" :disabled="loading" @change="change(item)">
        <option v-for="(label, id) in labels" :key="id" :value="id">{{ label }}</option>
      </select>
      <label v-if="item.step === 'edit' || item.step === 'split'">
        {{ item.step === 'split' ? 'Mensagem da primeira parte' : 'Nova mensagem' }}
        <textarea v-model="item.message" rows="3" maxlength="65536"></textarea>
      </label>
      <template v-if="item.step === 'split'">
        <button v-if="!files[item.hash] && !loading" type="button" class="git-action" @click="change(item)">Ler arquivos novamente</button>
        <small v-else-if="files[item.hash]?.length < 2">A divisão exige uma lista completa com pelo menos dois arquivos.</small>
        <template v-else-if="files[item.hash]">
          <small>Marque os arquivos da primeira parte. Os demais ficam na segunda.</small>
          <label v-for="path in files[item.hash]" :key="path" class="check">
            <input v-model="item.paths" type="checkbox" :value="path" />{{ path }}
          </label>
          <label>Mensagem da segunda parte
            <textarea v-model="item.second" rows="2" maxlength="65536"></textarea>
          </label>
        </template>
      </template>
    </article>
  </section>
</template>

<style scoped>
.sequence, article, label { display: grid; gap: var(--space-2); grid-template-columns: minmax(0,1fr) }
article { padding: var(--space-2); background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-md) }
.dropped { text-decoration: line-through; color: var(--red) }
.actions { display: flex; flex-wrap: wrap; gap: var(--space-1) }
.actions button { color: var(--accent); background: var(--wash); padding-inline: var(--space-2); min-height: var(--git-control) }
code { margin-right: auto; color: var(--blue); font-family: var(--mono) }
textarea { padding: var(--space-1); color: var(--text); background: var(--field); border: 1px solid var(--edge); min-width: 0; resize: vertical }
.check { display: flex; align-items: center; min-height: var(--git-control) }
.check input { flex: none; accent-color: var(--primary) }
</style>
