<script setup lang="ts">
import { nextTick, onBeforeUnmount, ref } from 'vue'
import { Copy, ExternalLink } from '@lucide/vue'
import ContentLoading from '../workspace/ContentLoading.vue'
import { codex, errorMessage, type CodexLogin, type CodexStatus } from './api'

const props = defineProps<{ status: CodexStatus }>()
const emit = defineEmits<{ changed: [status: CodexStatus] }>()
const dialog = ref<HTMLDialogElement>()
const input = ref<HTMLInputElement>()
const login = ref<CodexLogin>()
const loading = ref('')
const error = ref('')
const copied = ref('')
let timer: number | undefined
let generation = 0

function clear() {
  ++generation
  window.clearTimeout(timer)
  login.value = undefined
  error.value = loading.value = copied.value = ''
}

function done(status: CodexStatus) {
  clear()
  dialog.value?.close()
  emit('changed', status)
}

async function follow(id: number, request: Promise<CodexLogin>) {
  try {
    const state = await request
    if (id !== generation) return
    login.value = state
    if (state.state === 'starting' || state.state === 'waiting') {
      loading.value = state.state === 'starting' ? 'Solicitando código de acesso…' : ''
      timer = window.setTimeout(() => follow(id, codex.loginStatus(state.id)), 2000)
    } else if (state.state === 'success') {
      loading.value = 'Confirmando a conta…'
      const result = await codex.diagnose()
      if (id === generation) done(result)
    } else {
      error.value = state.message || 'A autorização terminou sem conectar a conta. Tente novamente.'
      loading.value = ''
    }
  } catch (e) {
    if (id !== generation) return
    error.value = errorMessage(e)
    loading.value = ''
  }
}

async function open() {
  clear()
  await nextTick()
  if (!dialog.value?.open) dialog.value?.showModal()
  if (!props.status.authenticated) {
    loading.value = 'Solicitando código de acesso…'
    void follow(generation, codex.login(props.status.installationId))
  }
}

async function logout() {
  if (loading.value) return
  loading.value = 'Encerrando a sessão do Codex CLI…'
  try {
    done(await codex.logout(props.status.installationId))
  } catch (e) {
    error.value = errorMessage(e)
    loading.value = ''
  }
}

async function close() {
  if (loading.value && !login.value) return
  const state = login.value
  clear()
  if (state && ['starting', 'waiting'].includes(state.state)) {
    loading.value = 'Cancelando a autorização…'
    try {
      const cancelled = await codex.cancelLogin(state.id)
      if (cancelled.state === 'success') return done(await codex.diagnose())
    } catch (e) {
      error.value = errorMessage(e)
      return
    } finally {
      loading.value = ''
    }
  }
  dialog.value?.close()
}

async function copy() {
  if (!input.value) return
  input.value.select()
  try {
    if (navigator.clipboard) await navigator.clipboard.writeText(input.value.value)
    else if (!document.execCommand('copy')) throw new Error()
    copied.value = 'Código copiado'
  } catch {
    copied.value = 'Copie o código selecionado'
  }
}

onBeforeUnmount(clear)
defineExpose({ open })
</script>

<template>
  <dialog ref="dialog" class="confirm account" aria-labelledby="account-title" @cancel.prevent="close">
    <h2 id="account-title">{{ status.authenticated ? 'Sair do Codex CLI?' : 'Entrar no Codex CLI' }}</h2>
    <div v-if="loading" class="progress"><ContentLoading :label="loading" /></div>
    <p v-else-if="error" role="alert">{{ error }}</p>
    <p v-else-if="status.authenticated">
      A sessão {{ status.email ? 'de ' + status.email : 'do Codex CLI' }} será encerrada no servidor.
      Outros aplicativos que usam essa conta do CLI também precisarão entrar novamente.
      Você continuará no MadHive.
    </p>
    <template v-else-if="login?.state === 'waiting'">
      <p>Copie o código e abra a página de autorização. Entre com sua conta e informe o código para conectar o Codex deste servidor.</p>
      <div class="code">
        <input ref="input" aria-label="Código de acesso" readonly :value="login.code" @click="input?.select()" />
        <button class="action" title="Copiar código" aria-label="Copiar código" @click="copy"><Copy :size="16" /></button>
      </div>
      <p class="waiting" role="status">{{ copied || 'Aguardando autorização…' }}</p>
    </template>
    <footer v-if="!loading || login?.state === 'starting'">
      <button class="action" autofocus @click="close">{{ error ? 'Fechar' : 'Cancelar' }}</button>
      <button v-if="error" class="action primary" @click="open">Tentar novamente</button>
      <button v-else-if="status.authenticated" class="action danger" @click="logout">Sair do Codex CLI</button>
      <a v-else-if="login?.state === 'waiting'" class="action primary" :href="login.url" target="_blank" rel="noopener noreferrer">
        Autorizar acesso <ExternalLink :size="15" />
      </a>
    </footer>
  </dialog>
</template>

<style scoped>
.progress { display: flex; min-height: 8rem }
.code { display: flex; gap: var(--space-2) }
.code input { font: 600 var(--font-size-lg) var(--mono); text-align: center; letter-spacing: .13em }
.waiting { font-size: var(--font-size-sm); color: var(--muted) }
[role="alert"] { color: var(--red) }
</style>
