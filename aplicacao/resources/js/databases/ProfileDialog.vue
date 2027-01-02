<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { Database, Plug, Save, X } from '@lucide/vue'
import { databaseRequest, environments, profilePath, type Profile, type ProfileFields } from './databaseApi'
import { useDatabaseWorkspace } from './databaseWorkspace'

const props = defineProps<{ profile?: Profile; mode: 'new' | 'copy' | 'edit' | 'connect' | 'delete' }>()
const emit = defineEmits<{
  close: []
  saved: [profile: Profile]
  removed: [id: string]
  connected: [profile: Profile, version: string]
}>()
const titles = { new: 'Nova conexão', copy: 'Duplicar conexão', edit: 'Editar conexão', connect: 'Conectar', delete: 'Excluir conexão' }
const original = props.profile
const { scope } = useDatabaseWorkspace()
const editing = props.mode === 'edit'
const connecting = props.mode === 'connect'
const deleting = props.mode === 'delete'
const fields = reactive<ProfileFields>({
  name: props.mode === 'copy' ? original!.name + ' (cópia)' : original?.name ?? '',
  environment: original?.environment ?? 'development', engine: 'mysql', host: original?.host ?? '127.0.0.1',
  port: original?.port ?? 3306, user: original?.user ?? '', database: original?.database ?? '', tls: original?.tls ?? false,
})
const dialog = ref<HTMLDialogElement>()
const password = ref('')
const savePassword = ref(!!original?.hasPassword && editing)
const stored = computed(() => !!original?.hasPassword && (editing || connecting)
  && fields.host === original.host && fields.port === original.port && fields.user === original.user && fields.tls === original.tls)
const remote = computed(() => !['localhost', '127.0.0.1'].includes(fields.host.toLowerCase()))
const resetMetadata = ref(false)
const changesCatalog = computed(() => editing && original && (
  (fields.host.trim().toLowerCase() === 'localhost' ? '127.0.0.1' : fields.host.trim()) !== original.host
  || original.port !== fields.port || original.user !== fields.user))
const error = ref('')
const version = ref('')
const busy = ref(false)
const cancel = new AbortController()
watch([fields, password, savePassword], () => { version.value = ''; error.value = '' })
watch(() => [fields.host, fields.port, fields.user, fields.tls], () => {
  password.value = ''
  if (!stored.value) savePassword.value = false
  resetMetadata.value = false
})

onMounted(() => dialog.value?.showModal())
onBeforeUnmount(() => {
  cancel.abort()
  password.value = ''
  dialog.value?.close()
})

async function submit(test = false) {
  if (busy.value || !dialog.value?.querySelector('form')?.reportValidity()) return
  busy.value = true
  error.value = ''
  version.value = ''
  const signal = cancel.signal
  const path = original ? profilePath(original.id) : ''
  try {
    if (deleting) {
      await databaseRequest(path, 'DELETE', { revision: original!.revision }, signal)
      if (!signal.aborted) emit('removed', original!.id)
    } else if (connecting) {
      const result = await databaseRequest<{ version: string }>(path + '/connect', 'POST',
        { revision: original!.revision, projectId: scope(original!), password: password.value || undefined }, signal)
      if (!signal.aborted) emit('connected', { ...original!, connected: true }, result.version)
    } else {
      const data = {
        ...fields, tls: remote.value || fields.tls, database: fields.database || null, savePassword: savePassword.value,
        password: (test || savePassword.value) && password.value ? password.value : undefined,
        revision: editing ? original!.revision : undefined,
        resetMetadata: changesCatalog.value && resetMetadata.value,
      }
      if (test) {
        const result = await databaseRequest<{ version: string }>('/test', 'POST',
          { ...data, id: editing && savePassword.value ? original!.id : undefined }, signal)
        version.value = result.version
        return
      }
      const result = await databaseRequest<{ profile: Profile }>(editing ? path : '', editing ? 'PUT' : 'POST', data, signal)
      if (!signal.aborted) emit('saved', result.profile)
    }
    if (!signal.aborted) emit('close')
  } catch (reason) {
    if (!signal.aborted) error.value = (reason as Error).message
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <dialog ref="dialog" class="workspace-dialog db-dialog" aria-labelledby="db-form-title"
    @cancel.prevent="!busy && emit('close')" @keydown.esc.stop>
    <form autocomplete="off" @submit.prevent="submit()">
      <header>
        <Database :size="20" />
        <h2 id="db-form-title">{{ titles[mode] }}</h2>
        <button type="button" aria-label="Fechar formulário" class="icon" :disabled="busy" @click="emit('close')"><X :size="18" /></button>
      </header>
      <fieldset :disabled="busy">
        <div v-if="deleting || connecting" class="summary">
          <strong>{{ fields.name }} · {{ environments[fields.environment] }}</strong>
          <span>MySQL · {{ fields.user }}@{{ fields.host }}:{{ fields.port }}</span>
          <span v-if="deleting">O perfil, vínculos, favoritos e vistas salvas serão removidos da sua conta. As abas desta conexão serão fechadas. Os bancos no servidor permanecerão intactos.</span>
          <span v-else-if="stored">Será usada a senha protegida deste perfil.</span>
        </div>
        <template v-else>
          <label>Nome da conexão<input v-model.trim="fields.name" required maxlength="120" placeholder="Loja local" autofocus /></label>
          <label>Ambiente<select v-model="fields.environment">
            <option v-for="(label, id) in environments" :key="id" :value="id">{{ label }}</option>
          </select></label>
          <label>Tipo de banco<select v-model="fields.engine"><option value="mysql">MySQL</option></select></label>
          <label>Banco inicial (opcional)<input v-model="fields.database" maxlength="64" placeholder="Todos os esquemas visíveis" /></label>
          <label>Servidor<input v-model.trim="fields.host" required spellcheck="false" placeholder="IPv4 ou localhost" /></label>
          <label>Porta<input v-model.number="fields.port" required type="number" min="1" max="65535" /></label>
          <small>Informe um IPv4 autorizado. O endereço local se refere ao servidor do MadHive.</small>
          <label class="check"><input type="checkbox" :checked="remote || fields.tls" :disabled="remote"
            @change="fields.tls = ($event.target as HTMLInputElement).checked" /> Verificar identidade com TLS{{ remote ? ' (obrigatório)' : '' }}</label>
          <label>Usuário do banco<input v-model.trim="fields.user" required maxlength="128" autocomplete="off" autocapitalize="off" /></label>
        </template>
        <label v-if="!deleting && (!connecting || !stored)" :class="{ wide: connecting }">Senha
          <input v-model="password" type="password" autocomplete="new-password" :autofocus="connecting"
            :placeholder="stored && savePassword ? 'Manter a senha salva' : 'Senha do banco'" />
        </label>
        <template v-if="!deleting && !connecting">
          <label class="check"><input v-model="savePassword" type="checkbox" /> Guardar senha protegida na minha conta</label>
          <small v-if="!savePassword">A senha informada serve para testar. Ao conectar, ela será solicitada novamente.</small>
          <label v-if="changesCatalog" class="check">
            <input v-model="resetMetadata" type="checkbox" />
            Excluir favoritos e vistas do destino anterior, se houver. Para preservá-los, duplique o perfil.
          </label>
          <small v-if="editing && original?.connected">Salvar encerra esta conexão e fecha as abas dela.</small>
        </template>
      </fieldset>
      <div v-if="error" class="feedback fail" role="alert">{{ error }}</div>
      <div v-else-if="version" class="feedback" role="status">MySQL v{{ version }} · conexão e acesso ao catálogo verificados.</div>
      <footer>
        <button v-if="!deleting && !connecting" type="button" class="action test" :disabled="busy" @click="submit(true)">
          <Plug :size="16" /> Testar conexão
        </button>
        <button type="button" class="action quiet" :disabled="busy" @click="emit('close')">Cancelar</button>
        <button type="submit" class="action" :class="deleting ? 'danger' : 'primary'" :disabled="busy">
          <component v-if="!deleting" :is="connecting ? Plug : Save" :size="16" />
          {{ busy ? 'Aguarde…' : deleting ? 'Excluir conexão' : connecting ? 'Conectar' : 'Salvar' }}
        </button>
      </footer>
    </form>
  </dialog>
</template>

<style scoped>
.db-dialog { max-height: min(92dvh, 55rem); width: min(94vw, 37rem); padding: 0; overscroll-behavior: contain }
header, footer { display: flex; align-items: center; gap: var(--space-2); background: var(--surface); padding: var(--space-3) var(--space-4) }
header { color: var(--accent); border-bottom: 1px solid var(--line) }
header h2 { color: var(--text); flex: 1 }
footer { justify-content: flex-end; flex-wrap: wrap; border-top: 1px solid var(--line) }
footer .test { margin-right: auto }
fieldset {
  margin: 0; padding: var(--space-4); border: 0; min-width: 0; display: grid;
  grid-template-columns: repeat(2,minmax(0,1fr)); gap: var(--space-3);
}
label, .summary { display: grid; gap: var(--space-1); min-width: 0; font-weight: 550; color: var(--sub) }
.summary, small, .wide, .check { grid-column: 1/-1; overflow-wrap: anywhere }
.summary span, small { font-weight: 400; color: var(--muted); font-size: var(--font-size-xs) }
.summary strong { color: var(--text) }
.check { display: flex; gap: var(--space-2); align-items: center; font-weight: 450 }
.db-dialog :is(input, select) {
  min-width: 0; background: var(--field); border: 1px solid var(--edge); border-radius: var(--radius-md);
  width: 100%; padding: var(--space-2); color: var(--text); font-weight: 400; min-height: var(--control-md);
}
.db-dialog input[type=checkbox] { accent-color: var(--primary); padding: 0; width: 16px; min-height: 16px; flex: none }
.feedback { margin: 0 var(--space-4) var(--space-3); color: var(--green); overflow-wrap: anywhere }
.fail { color: var(--red) }
@media (max-width: 540px) {
  fieldset { grid-template-columns: minmax(0,1fr) }
  .db-dialog :is(input, select) { font-size: 16px }
  footer .test { width: 100% }
}
</style>
