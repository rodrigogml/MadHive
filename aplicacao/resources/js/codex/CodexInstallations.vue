<script setup lang="ts">
import { computed, nextTick, ref } from 'vue'
import { Download, X } from '@lucide/vue'
import ComboBox from '../workspace/ComboBox.vue'
import ContentLoading from '../workspace/ContentLoading.vue'
import FloatingNotice from '../workspace/FloatingNotice.vue'
import { codex, errorMessage, type CodexInstallations, type CodexStatus, type ManagedInstallation } from './api'

const props = defineProps<{ status: CodexStatus }>()
const emit = defineEmits<{ selected: [status: CodexStatus]; install: [version: string] }>()
const dialog = ref<HTMLDialogElement>()
const choices = ref<CodexInstallations>()
const path = ref('')
const loading = ref('')
const message = ref('')
const failed = ref(false)
const automatic = computed(() => !props.status.sharedExecutable && !props.status.managedVersion)
let request = 0
const changing = ref(false)
const removal = ref<ManagedInstallation>()

async function open(reload = true) {
  const id = ++request
  removal.value = undefined
  message.value = ''
  if (reload) {
    choices.value = undefined
    path.value = props.status.sharedExecutable || ''
    loading.value = 'Consultando instalações…'
  }
  await nextTick()
  if (!dialog.value?.open) dialog.value?.showModal()
  if (!reload) return
  try {
    const result = await codex.installations()
    if (id === request) choices.value = result
  } catch (error) {
    if (id === request) message.value = errorMessage(error)
  } finally {
    if (id === request) loading.value = ''
  }
}

function close() {
  if (changing.value) return
  request++
  loading.value = ''
  dialog.value?.close()
}

function useExecutable() {
  if (!path.value) {
    failed.value = true
    message.value = 'Selecione um executável ou informe o caminho completo no servidor.'
    return
  }
  if (path.value === props.status.sharedExecutable && props.status.executable) return close()
  void select(() => codex.useSystem(path.value))
}

async function remove() {
  if (!removal.value || loading.value) return
  changing.value = true
  loading.value = 'Excluindo a cópia do MadHive…'
  try {
    choices.value = await codex.remove(removal.value)
    failed.value = false
    message.value = 'Cópia excluída.'
  } catch (error) {
    failed.value = true
    message.value = errorMessage(error)
  } finally {
    removal.value = undefined
    changing.value = false
    loading.value = ''
  }
}

async function select(operation: () => Promise<CodexStatus>) {
  if (loading.value) return
  message.value = ''
  changing.value = true
  loading.value = 'Validando e selecionando o executável…'
  try {
    const result = await operation()
    dialog.value?.close()
    emit('selected', result)
  } catch (error) {
    failed.value = true
    message.value = errorMessage(error)
  } finally {
    changing.value = false
    loading.value = ''
  }
}

async function prepareInstall() {
  if (loading.value) return
  const id = ++request
  loading.value = 'Consultando a versão disponível…'
  message.value = ''
  failed.value = false
  try {
    const { version } = await codex.release()
    if (id !== request) return
    if (choices.value?.managed.some(item => item.version === version)) {
      message.value = 'A versão v' + version + ' já está na lista de cópias do MadHive.'
    } else {
      close()
      emit('install', version)
    }
  } catch (error) {
    if (id !== request) return
    failed.value = true
    message.value = errorMessage(error)
  } finally {
    if (id === request) loading.value = ''
  }
}

defineExpose({ open })
</script>

<template>
  <dialog ref="dialog" class="confirm manager" aria-labelledby="installations-title"
    @cancel.prevent="removal && !changing ? removal = undefined : close()">
    <header>
      <h2 id="installations-title">{{ removal ? 'Excluir cópia do MadHive?' : 'Gerenciar instalações' }}</h2>
      <button v-if="!removal" class="icon" autofocus aria-label="Fechar" :disabled="changing" @click="close"><X :size="18" /></button>
    </header>
    <div class="body">
      <ContentLoading v-if="loading" :label="loading" :overlay="!!choices" />
      <div v-if="removal" :inert="!!loading">
        <p>A cópia gerenciada da versão <strong>v{{ removal.version }}</strong> será excluída do servidor.
          A instalação em uso será preservada.</p>
        <footer>
          <button class="action" @click="removal = undefined">Cancelar</button>
          <button class="action danger" @click="remove">Confirmar exclusão</button>
        </footer>
      </div>
      <div v-else-if="choices" class="sections" :inert="!!loading">
        <form novalidate @submit.prevent="useExecutable">
          <h3>Instalação compartilhada</h3>
          <ComboBox v-model.trim="path" :options="choices.shared" label="Caminho do executável no servidor"
            placeholder="Selecione ou digite o caminho" required />
          <div class="action-row">
            <button v-if="choices.system && !automatic" class="action" type="button"
              @click="select(() => codex.useSystem())">Usar instalação do sistema</button>
            <button class="action" type="submit">Usar executável</button>
          </div>
        </form>
        <section class="copies">
          <h3>Cópias do MadHive</h3>
          <div v-for="item in choices.managed" :key="item.id" class="copy">
            <span>Versão v{{ item.version }}</span>
            <strong v-if="status.managedVersion === item.id">Em uso</strong>
            <div v-else class="action-row">
              <button class="action" @click="select(() => codex.useManaged(item))">Usar esta cópia</button>
              <button class="action danger" @click="message = ''; removal = item">Excluir cópia</button>
            </div>
          </div>
          <div v-if="!choices.managed.length" class="action-row">
            <button class="action" @click="prepareInstall"><Download :size="15" /> Instalar cópia do MadHive</button>
          </div>
        </section>
      </div>
      <div v-else-if="!loading" role="alert" class="loading">
        {{ message }}
        <button class="action" @click="open()">Tentar novamente</button>
      </div>
    </div>
    <FloatingNotice v-if="choices" :message="message" :error="failed" @dismiss="message = ''" />
  </dialog>
</template>

<style scoped>
dialog.manager { width: min(33rem, 94vw); max-height: 90dvh }
.manager[open] { display: flex; flex-direction: column }
header, .copy { display: flex; align-items: center; justify-content: space-between; gap: var(--space-2) }
header { margin-bottom: var(--space-4) }
.body { position: relative; display: flex; flex-direction: column; min-height: 0 }
.body > .content-loading:not(.overlay) { min-height: min(13rem, 54dvh) }
.sections { min-height: 0; overflow-y: auto; overscroll-behavior: contain; padding: 3px; margin: -3px }
form, .copies { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3) }
.copies { border-top: 1px solid var(--line); padding-top: var(--space-4); margin-top: var(--space-4) }
h3 { margin: 0; font-size: var(--font-size-md); font-weight: 620 }
.copy { flex-wrap: wrap }
.copy .action-row { margin-left: auto }
.copy strong { color: var(--green) }
@media (max-width: 31rem) {
  dialog.confirm { padding: var(--space-4) }
}
</style>
