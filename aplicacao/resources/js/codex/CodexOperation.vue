<script setup lang="ts">
import { computed, nextTick, ref } from 'vue'
import { CircleAlert, CircleCheck } from '@lucide/vue'
import ContentLoading from '../workspace/ContentLoading.vue'
import { codex, errorMessage, isNewer, type CodexStatus } from './api'

type Plan = { action: 'upgrade' | 'install'; version: string; current: CodexStatus }
const emit = defineEmits<{ done: [status: CodexStatus]; available: [version: string]; back: [] }>()
const dialog = ref<HTMLDialogElement>()
const plan = ref<Plan>()
const state = ref<'checking' | 'current' | 'confirm' | 'working' | 'success' | 'error'>('confirm')
const message = ref('')
const installing = computed(() => plan.value?.action === 'install')
const title = computed(() => {
  if (state.value === 'checking') return 'Verificando atualização'
  if (state.value === 'current') return 'Codex CLI atualizado'
  if (state.value === 'confirm') return installing.value ? 'Instalar uma cópia do Codex CLI?' : 'Atualizar o Codex CLI?'
  if (state.value === 'working') return installing.value ? 'Instalando o Codex CLI' : 'Atualizando o Codex CLI'
  if (state.value === 'success') return installing.value ? 'Instalação concluída' : 'Atualização concluída'
  return installing.value ? 'Falha na instalação' : 'Falha na atualização'
})
const steps: Record<string, string> = {
  check: 'Conferindo a instalação e a versão…',
  run: 'Executando o atualizador do Codex CLI…',
  download: 'Baixando o Codex CLI…',
  verify: 'Verificando o pacote e a assinatura…',
  install: 'Instalando a nova versão…',
  confirm: 'Confirmando a versão em uso…',
  activate: 'Validando e ativando a cópia do MadHive…',
}

async function open(action: Plan['action'], version: string, current: CodexStatus) {
  if (dialog.value?.open) return
  plan.value = { action, version, current }
  const pending = plan.value
  state.value = action === 'upgrade' ? 'checking' : 'confirm'
  message.value = 'Consultando a versão disponível…'
  await nextTick()
  dialog.value?.showModal()
  if (action !== 'upgrade') return
  try {
    if (!current.version) throw new Error('O Codex CLI não confirmou a versão em uso. Confira a instalação e recarregue o painel.')
    const release = await codex.release(current.installationId)
    if (plan.value !== pending) return
    pending.version = release.version
    emit('available', release.version)
    if (isNewer(release.version, current.version)) {
      state.value = 'confirm'
    } else {
      state.value = 'current'
      message.value = current.version === release.version
        ? 'O Codex CLI já está na versão mais recente (v' + current.version + ').'
        : 'A versão em uso (v' + current.version + ') é mais recente que a versão estável disponível (v' + release.version + ').'
    }
  } catch (error) {
    if (plan.value !== pending) return
    state.value = 'error'
    message.value = errorMessage(error)
  }
  await nextTick()
  dialog.value?.querySelector('button')?.focus()
}

function dismiss() {
  if (state.value === 'working') return
  dialog.value?.close()
  if (state.value === 'confirm' && installing.value) emit('back')
  plan.value = undefined
}

async function confirm() {
  if (state.value !== 'confirm' || !plan.value) return
  const { current, version } = plan.value
  state.value = 'working'
  const progress = (step: string) => {
    if (steps[step]) message.value = steps[step]
  }
  progress('check')
  try {
    const status = installing.value ? await codex.install(version, progress)
      : await codex.upgrade(current.installationId, version, progress)
    state.value = 'success'
    message.value = installing.value ? 'A cópia do MadHive foi instalada e está em uso.'
      : 'O Codex CLI foi atualizado para a versão v' + (status.version ?? version) + '.'
    emit('done', status)
  } catch (error) {
    state.value = 'error'
    message.value = errorMessage(error)
  }
  await nextTick()
  dialog.value?.querySelector('button')?.focus()
}

defineExpose({ open })
</script>

<template>
  <dialog ref="dialog" class="confirm" aria-labelledby="operation-title" @cancel.prevent="dismiss">
    <template v-if="plan">
      <h2 id="operation-title">{{ title }}</h2>
      <template v-if="state === 'confirm'">
        <p v-if="installing">O MadHive vai instalar a versão <strong>v{{ plan.version }}</strong> em uma pasta própria e passar a usá-la.
          A instalação atual será preservada.</p>
        <template v-else>
          <p>
            {{ plan.current.managedVersion ? 'A cópia do MadHive' : plan.current.sharedExecutable ? 'A instalação compartilhada' : 'A instalação do sistema' }}
            será atualizada de <strong>v{{ plan.current.version }}</strong> para <strong>v{{ plan.version }}</strong>.
            <template v-if="!plan.current.managedVersion"> A atualização pode interromper tarefas de outros aplicativos que usam essa instalação.</template>
          </p>
          <div class="path">{{ plan.current.executable }}</div>
        </template>
        <footer>
          <button class="action" autofocus @click="dismiss">{{ installing ? 'Voltar' : 'Cancelar' }}</button>
          <button class="action primary" @click="confirm">{{ installing ? 'Instalar e usar' : 'Confirmar atualização' }}</button>
        </footer>
      </template>
      <div v-else-if="state === 'working' || state === 'checking'" class="progress">
        <ContentLoading :label="message" />
      </div>
      <template v-else>
        <p class="result" :role="state === 'error' ? 'alert' : 'status'">
          <CircleAlert v-if="state === 'error'" :size="20" class="failure" />
          <CircleCheck v-else :size="20" class="success" />
          {{ message }}
        </p>
        <footer><button class="action" @click="dismiss">Fechar</button></footer>
      </template>
    </template>
  </dialog>
</template>

<style scoped>
.progress { display: flex; min-height: 7rem }
.path { color: var(--sub); font: var(--font-size-xs)/1.5 var(--mono); overflow-wrap: anywhere; user-select: text }
.result { display: flex; gap: var(--space-2); align-items: flex-start; overflow-wrap: anywhere }
.result svg { flex: none }
.success { color: var(--green) }
.failure { color: var(--red) }
footer { margin-top: var(--space-4) }
</style>
