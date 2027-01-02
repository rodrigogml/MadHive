<script setup lang="ts">
import { computed, onBeforeUnmount, reactive, ref, shallowRef, watch } from 'vue'
import {
  ChevronDown, ChevronRight, Copy, Database, Ellipsis, Link2, ListTree, Pencil,
  Plug, Plus, RefreshCw, Trash2, Unlink, Unplug,
} from '@lucide/vue'
import EditorCommandBar from '../documents/EditorCommandBar.vue'
import ContentLoading from '../workspace/ContentLoading.vue'
import { DatabaseError, databaseRequest, environments, profilePath, type Profile } from './databaseApi'
import { useDatabaseWorkspace } from './databaseWorkspace'
import DatabaseTree from './DatabaseTree.vue'
import ProfileDialog from './ProfileDialog.vue'

const props = defineProps<{ active: boolean; phone: boolean; projectId?: string; projectName?: string }>()
const { profiles, loading, failure, expired, tabs, load, change, scope, showWindow } = useDatabaseWorkspace()
type Dialog = { mode: 'new' | 'copy' | 'edit' | 'delete' | 'connect'; profile?: Profile }
const dialog = shallowRef<Dialog>()
const expanded = reactive(new Set<string>())
const menu = ref('')
const notice = ref('')
const actionError = ref('')
const versions = reactive(new Map<string, string>())
const controller = new AbortController()
const busy = ref(false)
const available = computed(() => [...profiles.value].sort((a, b) =>
  Number(!!scope(b)) - Number(!!scope(a)) || a.name.localeCompare(b.name, 'pt-BR')))

watch(() => props.active, active => {
  if (active && !busy.value && !dialog.value) void load()
}, { immediate: true })
onBeforeUnmount(() => controller.abort())

function configure(mode: Dialog['mode'], profile?: Profile) {
  notice.value = ''
  actionError.value = ''
  dialog.value = { mode, profile }
}
function toggle(profile: Profile) {
  if (!profile.connected) return configure('connect', profile)
  if (expanded.has(profile.id)) expanded.delete(profile.id)
  else expanded.add(profile.id)
}
function connected(profile: Profile, version: string) {
  expired.value = ''
  notice.value = ''
  versions.set(profile.id, version)
  expanded.add(profile.id)
  menu.value = ''
  change(profile.id, profile)
  void load()
}
function saved(profile: Profile) {
  versions.delete(profile.id)
  expanded.delete(profile.id)
  change(profile.id, profile)
  menu.value = ''
  notice.value = profile.name + ' salva. Selecione a conexão para abrir os esquemas.'
}
function removed(id: string) {
  versions.delete(id)
  expanded.delete(id)
  menu.value = ''
  change(id)
  notice.value = 'Conexão excluída da conta.'
}
async function act(profile: Profile, action: 'disconnect' | 'link' | 'unlink') {
  if (busy.value) return
  busy.value = true
  notice.value = ''
  actionError.value = ''
  const { id, revision } = profile
  try {
    const result = await databaseRequest<{ profile: Profile }>(profilePath(id) + '/' + action, 'POST',
      { revision, projectId: action === 'disconnect' ? null : props.projectId }, controller.signal)
    if (controller.signal.aborted) return
    if (action === 'disconnect') {
      expanded.delete(id)
      versions.delete(id)
      change(id, { ...profile, connected: false, favorites: [] })
    } else {
      change(id, result.profile)
      notice.value = action === 'link' ? 'Conexão vinculada a ' + props.projectName + '.' : 'Conexão desvinculada. O perfil pessoal foi mantido.'
    }
    menu.value = ''
  } catch (error) {
    if (!controller.signal.aborted) {
      actionError.value = (error as Error).message
      if (error instanceof DatabaseError && [404, 409].includes(error.status)) void load()
    }
  } finally {
    busy.value = false
  }
}
function refresh() {
  actionError.value = ''
  notice.value = ''
  void load()
}
</script>

<template>
  <div class="db-panel">
    <EditorCommandBar class="bar">
      <button class="create" :disabled="busy || loading" @click="configure('new')"><Plus :size="16" /> Nova conexão</button>
      <button v-if="tabs.length" class="icon" aria-label="Ver objetos abertos" @click="showWindow"><ListTree :size="17" /></button>
      <button class="icon" aria-label="Atualizar conexões" :disabled="loading || busy" @click="refresh"><RefreshCw :size="16" /></button>
    </EditorCommandBar>
    <ContentLoading v-if="loading && !profiles.length" label="Carregando conexões…" />
    <div v-else class="db-scroll">
      <div v-if="failure || actionError" class="notice error" role="alert">
        {{ failure || actionError }} <button @click="refresh">Tentar novamente</button>
      </div>
      <div v-else-if="expired" class="notice error" role="alert">{{ expired }}</div>
      <div v-else-if="notice" class="notice" role="status">{{ notice }}</div>
      <div v-if="!failure && !profiles.length" class="empty">
        <Database :size="26" /><strong>Nenhuma conexão cadastrada</strong>
        Cadastre um servidor MySQL para explorar os esquemas e consultar dados em modo de leitura.
      </div>
      <section v-for="p in available" :key="p.id" class="profile" :aria-label="p.name">
        <div class="profile-row">
          <button class="profile-name" :aria-expanded="p.connected && expanded.has(p.id)"
            :aria-label="(p.connected ? (expanded.has(p.id) ? 'Recolher ' : 'Expandir ') : 'Conectar a ') + p.name"
            :title="p.user + '@' + p.host + ':' + p.port" :disabled="busy" @click="toggle(p)">
            <component :is="!p.connected ? Plug : expanded.has(p.id) ? ChevronDown : ChevronRight" :size="15" />
            <span>
              <strong><bdi>{{ p.name }}</bdi> <Link2 v-if="scope(p)" :size="13" aria-label="Vinculada ao projeto" /></strong>
              <small :class="{ live: p.environment === 'production' }">{{ environments[p.environment] }}</small>
              <small class="server">{{ p.host }}:{{ p.port }}</small>
              <small :class="{ on: p.connected }">{{ p.connected ? 'Conectado' : 'Desconectado' }} · MySQL{{ p.connected && versions.has(p.id) ? ' v' + versions.get(p.id) : '' }}</small>
            </span>
          </button>
          <button class="icon" :aria-expanded="menu === p.id" :aria-label="'Opções de ' + p.name"
            :title="'Opções de ' + p.name" @click="menu = menu === p.id ? '' : p.id"><Ellipsis :size="18" /></button>
        </div>
        <div v-if="menu === p.id" class="options">
          <button v-if="p.connected" :disabled="busy" @click="act(p, 'disconnect')"><Unplug :size="15" />Desconectar</button>
          <button v-else :disabled="busy" @click="configure('connect', p)"><Plug :size="15" />Conectar</button>
          <button :disabled="busy" @click="configure('edit', p)"><Pencil :size="15" />Editar conexão</button>
          <button :disabled="busy" @click="configure('copy', p)"><Copy :size="15" />Duplicar sem senha</button>
          <button v-if="projectId" :disabled="busy" @click="act(p, scope(p) ? 'unlink' : 'link')">
            <component :is="scope(p) ? Unlink : Link2" :size="15" />
            {{ scope(p) ? 'Desvincular de' : 'Vincular a' }} {{ projectName }}
          </button>
          <button class="error" :disabled="busy" @click="configure('delete', p)"><Trash2 :size="15" />Excluir conexão</button>
        </div>
        <DatabaseTree v-if="p.connected && expanded.has(p.id)" :key="JSON.stringify([p.id, p.revision, scope(p)])"
          :profile="p" :phone="phone" />
      </section>
    </div>
    <Teleport to="body">
      <ProfileDialog v-if="dialog" v-bind="dialog" @close="dialog = undefined"
        @connected="connected" @saved="saved" @removed="removed" />
    </Teleport>
  </div>
</template>

<style scoped>
.db-panel { height: 100%; display: flex; flex-direction: column; min-width: 0; background: var(--paper); container: dbpanel / inline-size }
.bar, .profile-row, .profile-name, .options button, .create {
  display: flex; align-items: center; gap: var(--space-1-5);
}
.bar { padding: var(--space-2); background: var(--surface); border-bottom: 1px solid var(--line); flex-wrap: wrap }
.create { color: var(--accent); margin-right: auto; padding: var(--space-1); min-height: var(--control-sm); font-weight: 600 }
.db-scroll { flex: 1; overflow: auto; min-height: 0; overscroll-behavior: contain }
.empty { color: var(--muted); text-align: center; padding: var(--space-5) var(--space-3); display: grid; justify-items: center; gap: var(--space-2) }
.empty strong { color: var(--sub) }
.profile { border-bottom: 1px solid var(--line); padding: var(--space-1) }
.profile-row, .profile-name { min-width: 0; text-align: left; gap: var(--space-1) }
.profile-name { padding: var(--space-2) var(--space-1); flex: 1; align-items: flex-start }
.profile-name > svg { margin-top: var(--space-1); color: var(--muted) }
.profile-name span { min-width: 0; flex: 1 }
.profile-name strong { margin-right: var(--space-1-5); overflow-wrap: anywhere }
.profile-name strong svg { color: var(--accent); vertical-align: middle }
.profile-name small { font-size: var(--font-size-2xs); color: var(--muted); overflow-wrap: anywhere }
.profile-name .server { display: block }
.profile-name .on { color: var(--green) }
.profile-name .live, .error { color: var(--red) }
.options { display: grid; background: var(--surface); padding: var(--space-1) }
.options button { padding: var(--space-2); text-align: left; overflow-wrap: anywhere; min-width: 0 }
.notice { padding: var(--space-2-5); font-size: var(--font-size-xs); background: var(--wash); overflow-wrap: anywhere }
.notice button { text-decoration: underline }
button:hover { background: var(--hover) }
@media (pointer: coarse) {
  button { min-height: 44px }
  .icon { min-width: 44px }
}
</style>
