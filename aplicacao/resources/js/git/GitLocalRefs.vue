<script setup lang="ts">
import { computed, nextTick, ref, shallowRef, watch } from 'vue'
import { Archive, GitBranch, GitCommitHorizontal, Tag, X } from '@lucide/vue'
import type { GitRef } from './gitApi'
import type { GitPanelContext } from './gitPanel'
import GitStash from './GitStash.vue'

type Target = GitRef | { type: 'commit'; name: string; hash: string }
type Operation = 'menu' | 'stash' | 'branch' | 'tag' | 'switch' | 'rename' | 'delete' | 'verify'
const props = defineProps<{ repo: GitPanelContext; commit?: string; active: boolean }>()
const operation = ref<Operation>()
const target = shallowRef<Target>()
const branchName = ref('')
const tagName = ref('')
const checkout = ref(false)
const tagKind = ref<'light' | 'annotated' | 'signed'>('light')
const message = ref('')
const area = ref<HTMLElement>()
const error = ref('')
const pending = ref(false)
const checking = ref<AbortController>()
const disabled = computed(() => props.repo.busy || pending.value)
const current = computed(() => target.value?.type === 'local' && props.repo.status.branch === target.value.name)
const detached = computed(() => target.value?.type !== 'local')
const source = computed<Target | undefined>(() => {
  const hash = props.commit || props.repo.status.head
  if (!hash) return
  return { type: 'commit', name: props.commit ? 'Commit' : 'HEAD', hash }
})
const switching = computed(() => operation.value === 'switch' || (operation.value === 'branch' && checkout.value))
const changed = computed(() => props.repo.status.changes.some(entry => entry.x !== '!'))
const blocked = computed(() => switching.value && changed.value && target.value?.hash !== props.repo.status.head)

function show(next: Operation, item = source.value) {
  if (disabled.value) return
  operation.value = next
  target.value = item
  error.value = ''
  branchName.value = next === 'rename' && item ? item.name : ''
  checkout.value = false
  tagName.value = message.value = ''
  tagKind.value = 'light'
  nextTick(() => {
    area.value?.scrollIntoView({ block: 'nearest' })
    const focus = area.value?.querySelector<HTMLElement>('input:not([type=checkbox])') ?? area.value
    focus?.focus({ preventScroll: true })
  })
}

function close() {
  checking.value?.abort()
  operation.value = undefined
  error.value = ''
}

function manage(item: GitRef) {
  show('menu', item)
}

const primary = computed(() => {
  switch (operation.value) {
    case 'branch': return 'Criar branch'
    case 'switch': return detached.value ? 'Destacar HEAD' : 'Trocar de branch'
    case 'rename': return 'Renomear branch'
    case 'tag': return 'Criar tag'
    case 'delete': return target.value?.type === 'local' ? 'Excluir branch' : 'Excluir tag'
    default: return ''
  }
})

async function submit() {
  if (disabled.value || blocked.value || !target.value) return
  pending.value = true
  error.value = ''
  const { name, hash, type } = target.value
  try {
    switch (operation.value) {
      case 'branch':
        await props.repo.run(checkout.value ? 'branch-checkout' : 'branch-create', { name: branchName.value, hash })
        break
      case 'switch':
        await props.repo.run('checkout', { hash, branch: type === 'local' ? name : undefined })
        break
      case 'rename':
        await props.repo.run('branch-rename', { hash, name, newName: branchName.value })
        break
      case 'delete':
        await props.repo.run(type === 'local' ? 'branch-delete' : 'tag-delete', { hash, name })
        break
      case 'tag':
        await props.repo.run('tag-create', { name: tagName.value, hash, kind: tagKind.value,
          message: tagKind.value !== 'light' ? message.value : undefined })
        break
      case 'verify': {
        checking.value = new AbortController()
        const result = await props.repo.query<{ message: string }>('tag-verify', { name, hash }, checking.value.signal)
        message.value = result.message
        return
      }
      default: return
    }
    close()
  } catch (failure) {
    if (!checking.value?.signal.aborted) error.value = failure instanceof Error ? failure.message : 'Falha ao alterar a referência.'
  } finally {
    pending.value = false
    checking.value = undefined
  }
}

function verify() {
  show('verify', target.value)
  void submit()
}
function goBack() {
  if (!operation.value) return false
  if (!disabled.value) close()
  return true
}
watch(() => props.repo.status, () => {
  if (operation.value !== 'stash') close()
})
watch(() => props.active, active => { if (!active) checking.value?.abort() })
defineExpose({ manage, goBack })
</script>

<template>
  <div v-if="!repo.status.bare" class="local-refs">
    <div class="shortcuts" :class="{ embedded: commit }">
      <button v-if="source" type="button" :disabled="disabled" aria-label="Nova branch" @click="show('branch')">
        <GitBranch :size="15" aria-hidden="true" /> <span>Nova branch</span>
      </button>
      <button v-if="source" type="button" :disabled="disabled" aria-label="Nova tag" @click="show('tag')">
        <Tag :size="15" aria-hidden="true" /> <span>Nova tag</span>
      </button>
      <button v-if="commit" type="button" :disabled="disabled" aria-label="Checkout do commit" @click="show('switch')">
        <GitCommitHorizontal :size="15" aria-hidden="true" /> <span>Checkout</span>
      </button>
      <button v-else type="button" :disabled="disabled" :aria-expanded="operation === 'stash'"
        @click="operation === 'stash' ? close() : show('stash')">
        <Archive :size="15" aria-hidden="true" /> <span>Stash</span>
      </button>
    </div>
    <div v-if="operation" ref="area" class="operation" tabindex="-1" @keydown.esc.stop.prevent="goBack">
      <div class="git-line heading">
        <strong v-if="operation === 'stash'">Stash local</strong>
        <strong v-else-if="target">{{ target.name }} · {{ target.hash.slice(0, 8) }}</strong>
        <button type="button" class="git-icon" aria-label="Fechar ações locais" :disabled="disabled" @click="close">
          <X :size="16" aria-hidden="true" />
        </button>
      </div>
      <GitStash v-if="operation === 'stash'" :repo="repo" :active="active" />
      <div v-else-if="operation === 'menu' && target" class="options">
        <button v-if="!current" type="button" @click="show('switch', target)">
          {{ detached ? 'Checkout destacado…' : 'Trocar para esta branch…' }}
        </button>
        <button type="button" @click="show('branch', target)">Criar branch a partir daqui…</button>
        <button type="button" @click="show('tag', target)">Criar tag a partir daqui…</button>
        <button v-if="target.type === 'local'" type="button" @click="show('rename', target)">Renomear branch…</button>
        <button v-if="target.type === 'tag'" type="button" @click="verify">Verificar assinatura</button>
        <button v-if="!current && target.type !== 'remote'" type="button" class="remove" @click="show('delete', target)">
          {{ target.type === 'local' ? 'Excluir branch local…' : 'Excluir tag local…' }}
        </button>
      </div>
      <p v-else-if="operation === 'verify'" role="status">{{ pending ? 'Verificando assinatura…' : message }}</p>
      <form v-else-if="target" @submit.prevent="submit">
        <template v-if="operation === 'branch' || operation === 'rename'">
          <label>{{ operation === 'rename' ? 'Novo nome da branch' : 'Nome da branch' }}
            <input v-model.trim="branchName" required maxlength="240" autocomplete="off" autocapitalize="none" spellcheck="false" />
          </label>
          <label v-if="operation === 'branch'" class="check">
            <input v-model="checkout" type="checkbox" /> Entrar na nova branch
          </label>
        </template>
        <template v-if="operation === 'tag'">
          <label>Nome da tag
            <input v-model.trim="tagName" required maxlength="240" autocomplete="off" autocapitalize="none" spellcheck="false" />
          </label>
          <label>Tipo de tag
            <select v-model="tagKind" aria-label="Tipo de tag">
              <option value="light">Leve</option>
              <option value="annotated">Anotada</option>
              <option value="signed">Assinada (OpenPGP)</option>
            </select>
          </label>
          <label v-if="tagKind !== 'light'">Mensagem da tag
            <textarea v-model.trim="message" rows="3" maxlength="4000" required></textarea>
          </label>
          <small v-if="tagKind === 'signed'">Requer uma chave local de assinatura configurada no servidor.</small>
        </template>
        <p v-if="operation === 'delete'" class="git-warning">
          Excluir a referência local <strong>{{ target.name }}</strong>? O remoto será preservado.
          <template v-if="target.type === 'local'">A branch precisa estar integrada.</template>
        </p>
        <template v-if="switching">
          <p v-if="blocked" class="git-warning">Há alterações no disco ou no índice. Faça commit ou guarde-as antes de trocar.</p>
          <p v-else-if="changed">As alterações locais serão mantidas na mesma revisão.</p>
          <p v-else>O índice e o disco passarão a exibir a revisão selecionada.</p>
          <small v-if="repo.dirty.size">Há rascunhos abertos. Resolva as edições no MadEditor antes de continuar.</small>
          <p v-if="operation === 'switch' && detached" class="git-warning">
            HEAD ficará destacado. Crie uma branch para manter novos commits.
          </p>
          <div v-if="blocked || (operation === 'switch' && detached)" class="options">
            <button v-if="blocked" type="button" @click="show('stash')">Guardar em stash…</button>
            <button v-if="blocked && repo.status.head" type="button"
              @click="show('branch', { type: 'commit', name: 'HEAD', hash: repo.status.head })">Criar branch no HEAD atual…</button>
            <button v-else type="button" @click="show('branch', target)">Criar branch nesta revisão…</button>
          </div>
        </template>
        <div class="confirm">
          <button type="button" :disabled="disabled" @click="close">Cancelar</button>
          <button v-if="!blocked" type="submit" class="git-action" :class="{ remove: operation === 'delete' }"
            :disabled="disabled">{{ primary }}</button>
        </div>
      </form>
      <p v-if="error" role="alert">{{ error }}</p>
    </div>
  </div>
</template>

<style scoped>
.local-refs { border-bottom: 1px solid var(--line) }
.shortcuts { display: flex; flex-wrap: wrap; gap: var(--space-half); padding: var(--space-1) }
.shortcuts button, .options button, .confirm button {
  min-height: var(--git-control); display: flex; align-items: center; justify-content: center;
  gap: var(--space-1); color: var(--sub); font-size: var(--font-size-xs); border-radius: var(--radius-sm);
}
.shortcuts button { flex: 1 1 auto; padding-inline: var(--space-1); white-space: nowrap }
.shortcuts button:hover, .options button:hover, .confirm button:hover, .shortcuts button[aria-expanded=true] {
  color: var(--accent); background: var(--wash)
}
.operation { padding: var(--space-2) var(--space-3); background: var(--surface); outline: none; font-size: var(--font-size-xs) }
.heading { justify-content: space-between; gap: var(--space-1); margin-bottom: var(--space-1) }
.heading strong { min-width: 0 }
.options { display: grid; gap: var(--space-half) }
.options button { justify-content: flex-start; padding-inline: var(--space-1); text-align: start }
form, label { display: grid; gap: var(--space-2); min-width: 0 }
form { grid-template-columns: minmax(0, 1fr) }
label { gap: var(--space-1); color: var(--sub) }
label.check { display: flex; align-items: center; min-height: var(--git-control) }
.check input[type=checkbox] { min-width: 0; min-height: 0; width: 1rem; height: 1rem; padding: 0; flex: none; accent-color: var(--primary) }
textarea { resize: vertical; background: var(--field); color: var(--text); border: 1px solid var(--edge); padding: var(--space-2) }
.confirm { display: flex; flex-wrap: wrap; justify-content: space-between; gap: var(--space-1) }
.confirm button.git-action { margin: 0; background: var(--wash); color: var(--accent) }
.options .remove, .confirm .remove.git-action, [role=alert] { color: var(--red) }
@container (max-width: 20rem) {
  .shortcuts button { flex-direction: column; padding-block: var(--space-1); font-size: var(--font-size-2xs) }
  .operation { padding-inline: var(--space-2) }
}
</style>
