<script setup lang="ts">
import { computed, nextTick, ref, shallowRef, watch } from 'vue'
import { ChevronDown, GitCommitHorizontal } from '@lucide/vue'
import type { GitFile } from './gitApi'
import { empty, index, pair, revision, type GitPanelContext } from './gitPanel'
import GitMessage from './GitMessage.vue'
import { useGitRequest } from './useGitRequest'

type Preview = {
  review: string; base: string; files: GitFile[]; warnings: string[]; recent: string[]; lastAuthor: string
  name: string; email: string; signing: boolean; signByDefault: boolean; hooks: string[]; hooksAllowed: boolean
}
const props = defineProps<{ repo: GitPanelContext; active: boolean }>()
const emit = defineEmits<{ publish: [hash: string] }>()
const { run, loading, error, cancel } = useGitRequest()
const group = ref<HTMLDetailsElement>()
const summary = ref<HTMLElement>()
const identity = ref<HTMLDetailsElement>()
const expanded = ref(false)
const reviewing = ref(false)
const preview = shallowRef<Preview>()
const message = ref('')
const amend = ref(false)
const sign = ref(false)
const signOff = ref(false)
const hooks = ref(false)
const acknowledge = ref(false)
const name = ref('')
const email = ref('')
const author = ref('')
const coauthors = ref('')
const warning = ref('')
const saving = ref(false)
let committing = false
const disabled = computed(() => loading.value || saving.value || props.repo.busy)
const coauthorList = computed(() => coauthors.value.split('\n').map(item => item.trim()).filter(Boolean))
const stagedCount = computed(() => props.repo.status.changes.filter(file => !file.conflict && !['.', '?', '!'].includes(file.x)).length)
const outside = computed(() => props.repo.status.changes.filter(file => !file.conflict && !['.', '!'].includes(file.y)))
const branchKey = computed(() => JSON.stringify([props.repo.project, props.repo.status.root,
  props.repo.status.branch ?? props.repo.status.head]))
const key = computed(() => 'madhive.git.commit.' + branchKey.value + (amend.value ? '.' + props.repo.status.head : ''))
const warnings = computed(() => {
  const state = preview.value
  if (!state) return []
  const notices = [...state.warnings]
  if (props.repo.dirty.size) notices.push('Há rascunhos no MadEditor. As edições não salvas ficam fora do commit.')
  if (Array.from(message.value.trim().split('\n')[0]).length > 72) notices.push('O assunto tem mais de 72 caracteres.')
  if (state.hooks.length && !hooks.value) notices.push('Os hooks do projeto serão ignorados.')
  if (state.signByDefault && !sign.value) notices.push('A assinatura configurada por padrão não será usada.')
  return notices
})
const finalMessage = computed(() => {
  const trailers = [...new Set(coauthorList.value)].map(entry => 'Co-authored-by: ' + entry)
  if (signOff.value) trailers.push('Signed-off-by: ' + name.value.trim() + ' <' + email.value.trim() + '>')
  return [message.value.trim(), trailers.join('\n')].filter(Boolean).join('\n\n')
})

function storeDraft(storageKey: string, value: string) {
  try {
    if (value) sessionStorage.setItem(storageKey, value)
    else sessionStorage.removeItem(storageKey)
  } catch { /* Sem armazenamento disponível, a mensagem permanece no formulário. */ }
}

watch(branchKey, () => {
  amend.value = false
  name.value = email.value = author.value = coauthors.value = ''
  signOff.value = false
}, { flush: 'sync' })
watch(key, value => {
  try { message.value = sessionStorage.getItem(value) ?? '' } catch { message.value = '' }
  author.value = ''
}, { immediate: true, flush: 'sync' })
watch(message, value => storeDraft(key.value, value), { flush: 'sync' })
watch(warnings, () => { acknowledge.value = false })

function loadPreview() {
  if (committing) return
  cancel()
  preview.value = undefined
  warning.value = ''
  reviewing.value = false
  acknowledge.value = false
  if (!expanded.value || !props.active || props.repo.status.bare) return
  void run(signal => props.repo.query<Preview>('commit-preview', { amend: amend.value }, signal), data => {
    preview.value = data
    name.value ||= data.name
    email.value ||= data.email
    sign.value = data.signing && data.signByDefault
    hooks.value = false
    if (amend.value && !message.value) message.value = data.recent[0] || ''
    if (identity.value && (!name.value || !email.value)) identity.value.open = true
  })
}

watch([key, expanded, () => props.repo.status.version], loadPreview)
watch(() => props.active, active => {
  if (!active && loading.value) cancel()
  if (active && !preview.value && !loading.value) loadPreview()
})

function showError(text: string) {
  warning.value = text
  void nextTick(() => group.value?.querySelector<HTMLElement>('[role=alert]')?.scrollIntoView({ block: 'nearest' }))
}

function review() {
  if (disabled.value || !preview.value) return
  if (!amend.value && !preview.value.files.length) return showError('Prepare ao menos uma alteração antes do commit.')
  if (!message.value.trim()) return showError('Informe a mensagem de commit.')
  if (!name.value.trim() || !email.value.trim()) {
    if (identity.value) identity.value.open = true
    return showError('Informe o nome e o e-mail da pessoa responsável.')
  }
  warning.value = ''
  acknowledge.value = false
  summary.value?.focus({ preventScroll: true })
  reviewing.value = true
  void nextTick(() => summary.value?.scrollIntoView({ block: 'nearest' }))
}

function back() {
  summary.value?.focus({ preventScroll: true })
  reviewing.value = false
  void nextTick(() => group.value?.querySelector('textarea')?.focus())
}

async function save(action: 'commit' | 'identity', publish = false) {
  if (disabled.value || !preview.value) return
  const currentKey = key.value
  saving.value = true
  warning.value = ''
  try {
    const owner = { name: name.value, email: email.value }
    if (action === 'identity') {
      await props.repo.run('identity', owner)
      return
    }
    committing = true
    const result = await props.repo.run<{ hash: string }>('commit', {
      ...owner, review: preview.value.review, message: message.value, amend: amend.value,
      author: author.value.trim(), coauthors: coauthorList.value, signOff: signOff.value,
      sign: sign.value, hooks: hooks.value, acknowledge: acknowledge.value,
    })
    storeDraft(currentKey, '')
    if (key.value === currentKey) message.value = ''
    if (group.value) {
      summary.value?.focus({ preventScroll: true })
      group.value.open = false
    }
    reviewing.value = amend.value = signOff.value = false
    author.value = coauthors.value = ''
    if (publish) emit('publish', result.hash)
  } catch (failure) {
    summary.value?.focus({ preventScroll: true })
    reviewing.value = false
    showError(failure instanceof Error ? failure.message : 'A operação não foi concluída. Revise e tente novamente.')
  } finally {
    committing = false
    saving.value = false
  }
}
</script>

<template>
  <details v-if="!repo.status.bare" ref="group" class="git-group git-composer"
    @toggle="expanded = !!group?.open">
    <summary ref="summary">
      <ChevronDown :size="15" /><GitCommitHorizontal :size="16" />Commit local
      <span v-if="stagedCount" class="git-count">{{ stagedCount }}</span>
      <small v-if="message && !expanded">Rascunho</small>
    </summary>
    <div v-if="expanded" class="fields">
      <p v-if="warning" class="git-warning" role="alert">{{ warning }}</p>
      <p v-if="error" class="git-warning" role="alert">{{ error }}</p>
      <button v-if="error" type="button" class="git-action" @click="loadPreview">Recarregar prévia</button>
      <template v-if="!reviewing">
        <label v-if="repo.status.head" class="option">
          <input v-model="amend" type="checkbox" :disabled="disabled" /> Corrigir último commit
        </label>
        <GitMessage :key="key" v-model="message" :recent="preview?.recent ?? []" />
        <p v-if="loading" role="status">Conferindo o índice…</p>
        <details ref="identity" class="git-group">
          <summary><ChevronDown :size="15" />Autoria e identidade</summary>
          <div class="fields">
            <label>Responsável pelo commit<input v-model.trim="name" maxlength="200" autocomplete="off" /></label>
            <label>E-mail do responsável<input v-model.trim="email" maxlength="254" inputmode="email" autocomplete="off" /></label>
            <button type="button" class="git-action" :disabled="!preview || disabled" @click="save('identity')">
              Salvar identidade neste repositório
            </button>
            <label>Autor opcional
              <input v-model.trim="author" :placeholder="amend ? preview?.lastAuthor : 'Nome <email@exemplo.com>'" />
            </label>
            <small>{{ amend ? 'Em branco preserva a autoria original.' : 'Em branco usa os dados de quem faz o commit.' }}</small>
            <label>Coautores<textarea v-model="coauthors" rows="2" placeholder="Um Nome <email@exemplo.com> por linha" /></label>
            <label class="option"><input v-model="signOff" type="checkbox" /> Acrescentar Signed-off-by</label>
          </div>
        </details>
        <label v-if="preview?.signing" class="option"><input v-model="sign" type="checkbox" /> Assinar com OpenPGP</label>
        <template v-if="preview?.hooks.length">
          <small>Hooks encontrados · {{ preview.hooks.join(', ') }}</small>
          <label v-if="preview.hooksAllowed" class="option">
            <input v-model="hooks" type="checkbox" /> Autorizar hooks neste commit
          </label>
          <small v-else>Execução de hooks desativada pelo servidor.</small>
          <small v-if="hooks">Scripts do projeto serão executados no servidor e poderão modificar arquivos e a mensagem. Ative apenas se confiar neles.</small>
        </template>
        <button type="button" class="primary" :disabled="disabled || !preview" @click="review">Revisar commit</button>
      </template>
      <template v-else-if="preview">
        <strong>{{ amend ? 'Corrigir ' + repo.status.head?.slice(0, 8) : 'Commit local' }} · {{ repo.status.branch || 'HEAD destacado' }}</strong>
        <div class="message">{{ finalMessage }}</div>
        <small>Responsável · {{ name }} &lt;{{ email }}&gt;</small>
        <small v-if="author || amend">Autor · {{ author || preview.lastAuthor }}</small>
        <small v-if="sign">Assinatura OpenPGP</small>
        <small v-if="hooks">Hooks autorizados · {{ preview.hooks.join(', ') }}</small>
        <strong>{{ preview.files.length }} {{ preview.files.length === 1 ? 'arquivo' : 'arquivos' }} no commit</strong>
        <button v-for="file in preview.files" :key="file.path" type="button" class="file"
          :aria-label="'Revisar ' + file.path" @click="repo.compare(file, pair(preview.base ? revision(preview.base) : empty, index))">
          <b>{{ file.status }}</b><span>{{ file.oldPath ? file.oldPath + ' → ' : '' }}{{ file.path }}</span>
        </button>
        <details v-if="outside.length" class="git-group">
          <summary><ChevronDown :size="15" />Fora do commit · {{ outside.length }}{{ repo.status.truncated ? '+' : '' }}</summary>
          <small>Estes caminhos têm alterações no disco que ainda não foram preparadas.</small>
          <p v-for="item in outside.slice(0, 50)" :key="item.path">{{ item.path }}</p>
          <small v-if="outside.length > 50">Veja os demais na lista de alterações.</small>
        </details>
        <template v-if="warnings.length">
          <p v-for="text in warnings" :key="text" class="git-warning">{{ text }}</p>
          <label class="option"><input v-model="acknowledge" type="checkbox" /> Conferi os avisos e quero continuar</label>
        </template>
        <button type="button" class="primary" :disabled="disabled || (!!warnings.length && !acknowledge)" @click="save('commit')">
          {{ amend ? 'Confirmar correção' : 'Confirmar commit' }}
        </button>
        <button v-if="repo.status.branch && !amend" type="button" class="git-action"
          :disabled="disabled || (!!warnings.length && !acknowledge)" @click="save('commit', true)">Commit e enviar…</button>
        <small v-if="repo.status.branch && !amend">O envio terá uma prévia e confirmação separada.</small>
        <button type="button" class="git-action" :disabled="disabled" @click="back">Voltar à mensagem</button>
      </template>
    </div>
  </details>
</template>

<style scoped>
.git-composer { font-size: var(--font-size-sm) }
.git-composer > summary small { margin-left: auto; font-weight: 400 }
.git-composer :deep(.fields) { display: grid; gap: var(--space-2); padding: var(--space-2) var(--space-3); grid-template-columns: minmax(0, 1fr) }
.git-composer :deep(.fields .fields) { padding-inline: 0 }
.git-composer :deep(.fields summary) { padding-inline: 0; font-size: var(--font-size-xs) }
.git-composer :deep(label:not(.option)) { display: grid; min-width: 0; gap: var(--space-1); color: var(--sub) }
.git-composer :deep(:is(textarea, select, input:not([type=checkbox]))) {
  width: 100%; min-width: 0; border: 1px solid var(--edge); border-radius: var(--radius-sm);
  background: var(--field); color: var(--text); padding: var(--space-1-5); font: inherit;
}
.git-composer :deep(textarea) { resize: vertical; line-height: 1.45 }
.option { display: flex; align-items: center; gap: var(--space-2); min-height: var(--git-control) }
.option input[type=checkbox] { flex: none; width: 1rem; height: 1rem; min-width: 0; min-height: 0; accent-color: var(--primary) }
.primary, .file { min-height: var(--git-control); text-align: center; padding: var(--space-1) var(--space-2); border-radius: var(--radius-sm) }
.primary { font-weight: 650; background: var(--primary); color: var(--on-primary) }
.file { display: flex; align-items: center; gap: var(--space-2); text-align: left }
.file span { min-width: 0 }
.file b { color: var(--accent) }
.file:hover { background: var(--hover) }
.message { padding: var(--space-2); background: var(--surface); white-space: pre-wrap }
</style>
