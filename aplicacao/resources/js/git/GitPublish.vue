<script setup lang="ts">
import { computed, ref, shallowRef, watch } from 'vue'
import type { GitFiles } from './gitApi'
import { empty, pair, revision, type GitPanelContext } from './gitPanel'
import GitFileList from './GitFileList.vue'
import { useGitRequest } from './useGitRequest'

type Preview = GitFiles & {
  review: string; expected: string; head: string; base: string; oid: string; source: string; target: string
  track: boolean; delete: boolean; rewrite: boolean; count: number; commits: { hash: string; subject: string }[]
}
const props = defineProps<{ repo: GitPanelContext; name: string; same: boolean; commit: string; syncTarget: string }>()
const emit = defineEmits<{ sent: [message: string] }>()
const { run, loading, error, cancel } = useGitRequest()
const kind = ref<'branch' | 'tag'>('branch')
const remove = ref(false)
const source = ref(props.repo.status.branch ?? '')
const target = ref(props.syncTarget || source.value)
const track = ref(!props.repo.status.upstream)
const confirmed = ref('')
const preview = shallowRef<Preview>()
const failure = ref('')
const sending = ref(false)
const versions = computed(() => props.repo.status.refs.filter(item => item.type === (kind.value === 'branch' ? 'local' : 'tag')))
const full = computed(() => props.name + '/' + target.value)
const danger = computed(() => preview.value?.delete || preview.value?.rewrite)
const params = computed(() => ({
  name: props.name, kind: kind.value, target: target.value, delete: remove.value,
  source: remove.value ? undefined : source.value, track: track.value && !remove.value && props.same && kind.value === 'branch',
}))
watch([kind, remove], () => {
  source.value = (kind.value === 'branch' ? props.repo.status.branch : versions.value[0]?.name) || ''
  target.value = remove.value ? '' : source.value
})
watch(source, value => { if (!remove.value) target.value = value })
function reset() {
  cancel()
  preview.value = undefined
  failure.value = confirmed.value = ''
}
watch([params, () => props.repo.status.version], reset)
function review() {
  reset()
  void run(signal => props.repo.query<Preview>('remote-push-preview', params.value, signal), result => {
    preview.value = result
  })
}
async function send() {
  const item = preview.value
  if (!item || sending.value || (danger.value && confirmed.value !== full.value)) return
  sending.value = true
  failure.value = ''
  try {
    const result = await props.repo.run('remote-push', {
      ...params.value, expected: item.expected, review: item.review, confirmed: true, confirmation: confirmed.value,
    })
    emit('sent', result.message || 'Envio concluído.')
  } catch (reason) {
    preview.value = undefined
    confirmed.value = ''
    failure.value = reason instanceof Error ? reason.message : 'Falha no envio. Confira o destino antes de repetir.'
  } finally {
    sending.value = false
  }
}
</script>

<template>
  <section class="stack">
    <p v-if="commit" class="note">Commit {{ commit.slice(0, 8) }} salvo localmente. Se o envio falhar, tente apenas o envio.</p>
    <form v-if="!preview" class="stack" @submit.prevent="review">
      <label>Publicar
        <select v-model="kind"><option value="branch">Branch</option><option value="tag">Tag</option></select>
      </label>
      <label class="check"><input v-model="remove" type="checkbox" />Excluir no remoto</label>
      <label v-if="!remove">Origem local
        <select v-model="source" required>
          <option disabled value="">Selecione…</option>
          <option v-for="item in versions" :key="item.name" :value="item.name">{{ item.name }}</option>
        </select>
      </label>
      <label>Nome no remoto<input v-model.trim="target" required maxlength="240" spellcheck="false" autocapitalize="none" /></label>
      <label v-if="kind === 'branch' && !remove && same" class="check">
        <input v-model="track" type="checkbox" />Acompanhar a branch após o envio
      </label>
      <p v-if="error || failure" class="git-warning" role="alert">{{ error || failure }}</p>
      <button class="primary" :disabled="loading || repo.busy">{{ loading ? 'Consultando destino…' : remove ? 'Revisar exclusão' : 'Revisar envio' }}</button>
    </form>
    <template v-else>
      <strong>{{ preview.delete ? 'Excluir' : preview.source + ' →' }} {{ full }}</strong>
      <small>Destino atual · {{ preview.expected || 'Nova referência' }}</small>
      <template v-if="!preview.delete">
        <small>Enviar · {{ preview.oid }}</small>
        <details class="git-group" open>
          <summary>Commits · {{ preview.count }}</summary>
          <p v-for="item in preview.commits" :key="item.hash" class="subject"><code>{{ item.hash.slice(0, 8) }}</code> {{ item.subject }}</p>
          <small v-if="preview.count > preview.commits.length">Exibindo os 100 mais recentes.</small>
        </details>
        <details class="git-group" open>
          <summary>{{ preview.base ? 'Alterações' : 'Arquivos da revisão' }} · {{ preview.files.length }}{{ preview.truncated ? '+' : '' }}</summary>
          <GitFileList :repo="repo" :files="preview.files" :versions="pair(preview.base ? revision(preview.base) : empty, revision(preview.head))" />
          <small v-if="preview.truncated">Lista parcial de arquivos.</small>
        </details>
        <small v-if="preview.track">Acompanhamento de {{ full }} após o envio.</small>
      </template>
      <template v-if="danger">
        <p class="git-warning">{{ preview.delete ? 'A referência será excluída no servidor.' : 'A referência será reescrita. O destino pode perder commits ou uma anotação anterior.' }}
          A operação exige que a revisão remota continue igual.</p>
        <label>Digite {{ full }} para confirmar<input v-model="confirmed" autocomplete="off" spellcheck="false" /></label>
      </template>
      <button class="primary" :class="{ danger }" :disabled="sending || repo.busy || (danger && confirmed !== full)" @click="send">
        {{ sending ? 'Enviando…' : preview.delete ? 'Excluir no servidor' : preview.rewrite ? 'Confirmar reescrita' : 'Confirmar envio' }}
      </button>
      <button class="subtle" :disabled="sending" @click="reset">Voltar ao destino</button>
    </template>
  </section>
</template>
