<script setup lang="ts">
import { computed, ref, shallowRef, watch } from 'vue'
import type { GitFiles, GitRef } from './gitApi'
import { pair, revision, type GitPanelContext } from './gitPanel'
import GitFileList from './GitFileList.vue'
import { useGitRequest } from './useGitRequest'

type Strategy = 'ff' | 'merge' | 'rebase'
type Preview = GitFiles & {
  strategy: Strategy; head: string; hash: string; base: string; review: string; canIntegrate: boolean
  reason: string; ahead: number; behind: number; fastForward: boolean; risks: string[]
}
const props = defineProps<{ repo: GitPanelContext; name: string; syncTarget: string }>()
const emit = defineEmits<{ integrated: [message: string]; conflicts: [] }>()
const { run, loading, error, cancel } = useGitRequest()
const types = { remote: 'Branches remotas', local: 'Branches locais', tag: 'Tags' }
const labels = { ff: 'Avanço direto', merge: 'Merge', rebase: 'Rebase' }
const key = (item: GitRef) => item.type + ':' + item.name
const strategy = ref<Strategy>('ff')
const selected = ref('')
const acknowledged = ref(false)
const pending = ref(false)
const failure = ref('')
const preview = shallowRef<Preview>()
const fixed = computed(() => props.syncTarget ? props.name + '/' + props.syncTarget : '')
const choices = computed(() => props.repo.status.refs.filter(item => fixed.value
  ? item.type === 'remote' && item.name === fixed.value
  : item.type !== 'local' || item.name !== props.repo.status.branch))
const groups = computed(() => Object.entries(types).map(([type, label]) =>
  ({ label, items: choices.value.filter(item => item.type === type) })).filter(group => group.items.length))
const target = computed(() => choices.value.find(item => key(item) === selected.value))
const rewrite = computed(() => preview.value?.strategy === 'rebase' && preview.value.ahead > 0 && preview.value.behind > 0)
const busy = computed(() => props.repo.busy || loading.value || pending.value)

watch([() => props.repo.status, () => props.name, fixed], () => {
  const { branch, upstream } = props.repo.status
  const remote = choices.value.filter(item => item.type === 'remote')
  const preferred = remote.find(item => item.name === props.name + '/' + branch)
    ?? remote.find(item => item.name === upstream)
    ?? remote.find(item => item.name.startsWith(props.name + '/'))
    ?? remote[0] ?? choices.value[0]
  selected.value = preferred ? key(preferred) : ''
}, { immediate: true })

function clear() {
  cancel()
  failure.value = ''
  preview.value = undefined
  acknowledged.value = false
}
watch([strategy, selected, () => props.repo.status.version], clear)
function review() {
  if (!target.value || busy.value) return
  clear()
  const input = { hash: target.value.hash, strategy: strategy.value }
  void run(signal => props.repo.query<Preview>('integration-preview', input, signal), data => { preview.value = data })
}

async function integrate() {
  const item = preview.value
  if (!item?.canIntegrate || busy.value || (rewrite.value && !acknowledged.value)) return
  failure.value = ''
  pending.value = true
  try {
    const result = await props.repo.run<{ conflicts: boolean; message: string }>('integrate', {
      hash: item.hash, strategy: item.strategy, review: item.review, confirmed: true,
    })
    if (result.conflicts) emit('conflicts')
    else emit('integrated', result.message)
  } catch (reason) {
    clear()
    failure.value = reason instanceof Error ? reason.message : 'Falha ao integrar. Atualize o estado local.'
  } finally {
    pending.value = false
  }
}
</script>

<template>
  <section class="stack">
    <p v-if="repo.status.branch === null || !repo.status.head" class="note">Entre em uma branch local com pelo menos um commit para integrar.</p>
    <p v-else-if="repo.status.operation" class="git-warning">{{ repo.status.operation }} em andamento. Consulte Alterações.</p>
    <p v-else-if="!choices.length" class="note">
      {{ fixed ? 'A referência ' + fixed + ' ainda não está disponível. Atualize as referências do remoto.' : 'Nenhuma outra branch ou tag disponível para integrar.' }}
    </p>
    <template v-else>
      <strong v-if="fixed">{{ fixed }} → {{ repo.status.branch }}</strong>
      <label v-else>Revisão de entrada
        <select v-model="selected" :disabled="pending" aria-label="Revisão de entrada">
          <optgroup v-for="group in groups" :key="group.label" :label="group.label">
            <option v-for="item in group.items" :key="key(item)" :value="key(item)">{{ item.name }}</option>
          </optgroup>
        </select>
      </label>
      <label>Estratégia de integração
        <select v-model="strategy" :disabled="pending" aria-label="Estratégia de integração">
          <option v-for="(label, id) in labels" :key="id" :value="id">{{ label }}</option>
        </select>
      </label>
      <small v-if="strategy === 'ff'">Avança {{ repo.status.branch }} apenas quando os históricos não divergiram.</small>
      <small v-else-if="strategy === 'merge'">Cria um commit de merge em {{ repo.status.branch }} com as duas revisões.</small>
      <small v-else>Reaplica os commits locais sobre a entrada em uma sequência linear. Os identificadores podem mudar.</small>
      <p v-if="error || failure" class="git-warning" role="alert">{{ error || failure }}</p>
      <button v-if="!preview" class="primary" type="button" :disabled="busy || !target" @click="review">
        {{ loading ? 'Conferindo revisões…' : 'Revisar integração' }}
      </button>
      <template v-else>
        <strong v-if="!fixed">{{ target?.name }} → {{ repo.status.branch }}</strong>
        <small>Entrada · {{ preview.hash.slice(0, 8) }} · Atual · {{ preview.head.slice(0, 8) }}</small>
        <small>Commits exclusivos · {{ preview.ahead }} locais · {{ preview.behind }} na entrada</small>
        <p v-if="preview.reason" :class="preview.behind ? 'git-warning' : 'note'">{{ preview.reason }}</p>
        <details v-if="preview.risks.length" class="git-group" open>
          <summary>Possíveis conflitos · {{ preview.risks.length }}</summary>
          <small>Os dois lados alteraram estes caminhos desde a base comum.</small>
          <p v-for="path in preview.risks.slice(0, 50)" :key="path"><bdi>{{ path }}</bdi></p>
          <small v-if="preview.risks.length > 50">Exibindo os primeiros 50 caminhos.</small>
        </details>
        <details v-if="preview.files.length" class="git-group" open>
          <summary>Alterações de entrada · {{ preview.files.length }}{{ preview.truncated ? '+' : '' }}</summary>
          <GitFileList :repo="repo" :files="preview.files" :versions="pair(revision(preview.base), revision(preview.hash))" />
        </details>
        <template v-if="preview.canIntegrate">
          <label v-if="rewrite" class="check"><input v-model="acknowledged" type="checkbox" />
            Conferi a reescrita dos commits locais
          </label>
          <button class="primary" type="button" :disabled="busy || (rewrite && !acknowledged)" @click="integrate">
            {{ pending ? 'Integrando…' : 'Confirmar integração' }}
          </button>
        </template>
        <button v-else-if="fixed && !preview.behind" class="primary" type="button" :disabled="busy"
          @click="emit('integrated', preview.reason)">Prosseguir para envio</button>
        <button class="subtle" type="button" :disabled="busy" @click="clear">Fechar prévia</button>
      </template>
    </template>
  </section>
</template>
