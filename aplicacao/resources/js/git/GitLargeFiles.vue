<script setup lang="ts">
import { computed, nextTick, ref, shallowRef, watch } from 'vue'
import { ArrowLeft, ChevronDown, Download, FileBox, LockKeyhole, RotateCw, Search, Upload } from '@lucide/vue'
import { fileSize } from '../workspace/projectFileSelection'
import { revision, type GitPanelContext } from './gitPanel'
import { useGitRequest } from './useGitRequest'

type Pointer = { oid: string; size: number }
type Entry = { path: string; bytes: number | null; pointer: Pointer | null; lfs: boolean }
type Inspected = Entry & {
  oid: string | null; onDisk: Pointer | null; irregular: boolean; available: boolean; corrupt: boolean
  canStage: boolean; canCheckout: boolean; canCollapse: boolean; review: string
}
type Inventory = {
  items: Entry[]; checked: number; more: boolean; threshold: number; limit: number
  targets: { remote: string; url: string }[]
  svn: { enabled: boolean; message?: string; url?: string; tip?: string }
}
type Lock = { id: string; owner: string }

const effects = {
  'large-stage': 'Guardar o conteúdo do disco no cache local e preparar apenas o ponteiro no índice. A cópia de trabalho permanece expandida.',
  'large-checkout': 'Substituir o ponteiro no disco pelo conteúdo verificado do cache local.',
  'large-collapse': 'Trocar o conteúdo no disco pelo ponteiro preparado. O objeto verificado fica no cache local.',
  'remote-lfs-fetch': 'Receber o objeto no cache e conferir seu tamanho e SHA-256. O arquivo no disco será mantido.',
  'remote-lfs-push': 'Enviar o objeto do cache ao servidor Git LFS. O envio do commit é feito separadamente.',
  'remote-lfs-lock': 'Solicitar uma trava para este caminho no servidor Git LFS.',
  'remote-lfs-unlock': 'Solicitar a liberação da trava respeitando as permissões desta conta.',
  'remote-svn-fetch': 'Importar o histórico do espelho em svn/trunk. A branch ativa e os arquivos serão mantidos.',
}
type Action = keyof typeof effects
const props = defineProps<{ repo: GitPanelContext; active: boolean }>()
const emit = defineEmits<{ close: [] }>()
const { loading, error, cancel, run } = useGitRequest()
const data = shallowRef<Inventory>()
const file = shallowRef<Inspected>()
const search = ref('')
const query = ref('')
const offset = ref(0)
const target = ref('')
const locks = ref<Lock[]>()
const number = ref<number>()
const preview = ref<{ action: Action; lock?: Lock; refresh?: boolean }>()
const pending = ref(false)
const feedback = ref('')
const panel = ref<HTMLElement>()
const busy = computed(() => loading.value || pending.value || props.repo.busy)
const blocked = computed(() => busy.value || !!props.repo.status.operation)

function reset() {
  cancel()
  preview.value = undefined
  locks.value = undefined
  feedback.value = ''
}

function load(offsetValue = offset.value, path = file.value?.path) {
  if (!props.active || props.repo.status.bare) return
  reset()
  file.value = undefined
  data.value = undefined
  offset.value = offsetValue
  void run(signal => props.repo.query<Inventory>('large-list', { query: query.value, offset: offsetValue }, signal), result => {
    data.value = result
    if (!result.targets.some(item => item.url === target.value)) target.value = result.targets[0]?.url ?? ''
    if (path) inspect(path)
  })
}

function inspect(path: string) {
  void run(signal => props.repo.query<Inspected>('large-inspect', { path }, signal), result => {
    file.value = result
    void nextTick(() => panel.value?.focus())
  })
}

function filter() {
  query.value = search.value.trim()
  load(0)
}

function back() {
  if (!file.value) return emit('close')
  reset()
  file.value = undefined
}

function payload() {
  return { path: file.value!.path, review: file.value!.review, target: target.value }
}

function listLocks() {
  locks.value = undefined
  void run(signal => props.repo.query<{ locks: Lock[] }>('remote-lfs-locks', payload(), signal), result => {
    locks.value = result.locks
  })
}

function findRevision() {
  void run(signal => props.repo.query<{ hash: string }>('large-svn', { revision: number.value }, signal), result => {
    props.repo.inspect({ mode: 'local', ref: revision(result.hash) })
  })
}

function review(action: Action, lock?: Lock, refresh?: boolean) {
  feedback.value = ''
  error.value = ''
  preview.value = { action, lock, refresh }
  void nextTick(() => panel.value?.focus())
}

async function apply() {
  if (!preview.value || blocked.value) return
  const { action, lock, refresh } = preview.value
  const details = action === 'remote-svn-fetch'
    ? { url: data.value!.svn.url, tip: data.value!.svn.tip, refresh }
    : { ...payload(), id: lock?.id }
  pending.value = true
  preview.value = undefined
  try {
    const result = await props.repo.run(action, { ...details, confirmed: true })
    if (action.startsWith('remote-')) feedback.value = result.message ?? ''
  } catch (failure) {
    error.value = failure instanceof Error ? failure.message : 'Confira os dados e tente novamente.'
  } finally {
    pending.value = false
  }
}

watch(() => props.active, active => {
  if (active) load()
  else reset()
}, { immediate: true })
</script>

<template>
  <div ref="panel" class="git-large" tabindex="-1" @keydown.esc.stop="preview = undefined">
    <header class="git-line">
      <button type="button" class="git-icon" :aria-label="file ? 'Voltar à lista de arquivos' : 'Voltar ao painel Git'"
        :disabled="pending" @click="back"><ArrowLeft :size="17" aria-hidden="true" /></button>
      <strong>{{ file ? 'Git LFS' : 'Arquivos grandes e SVN' }}</strong>
      <button type="button" class="git-icon" aria-label="Atualizar consulta" :disabled="busy || !!preview" @click="load()">
        <RotateCw :size="16" aria-hidden="true" />
      </button>
    </header>
    <p v-if="repo.status.bare" class="git-note">Selecione uma cópia de trabalho para consultar arquivos grandes.</p>
    <p v-else-if="repo.status.operation" class="git-warning">Conclua a operação Git atual antes de alterar arquivos.</p>
    <p v-if="error" role="alert" class="git-warning">{{ error }}</p>
    <p v-if="feedback" role="status" class="result">{{ feedback }}</p>
    <p v-if="pending || loading" role="status">{{ pending ? 'Executando operação…' : 'Consultando…' }}</p>
    <template v-if="data">
      <template v-if="preview">
        <strong>{{ preview.action === 'remote-svn-fetch' ? 'Revisar importação SVN' : 'Revisar operação Git LFS' }}</strong>
        <bdi v-if="file">{{ file.path }}</bdi>
        <code v-if="preview.action.startsWith('remote-')">{{ file ? target : data.svn.url }}</code>
        <p v-if="preview.action === 'remote-svn-fetch'">{{ preview.refresh ? 'Atualizar o espelho a partir do SVN antes de importar.' : 'Usar a versão local do espelho.' }}</p>
        <p v-if="preview.lock">Trava de {{ preview.lock.owner }} · {{ preview.lock.id }}</p>
        <p class="git-warning">{{ effects[preview.action] }}</p>
        <div class="actions">
          <button type="button" class="git-action" @click="preview = undefined">Cancelar</button>
          <button type="button" class="git-action primary" :disabled="blocked" @click="apply">Confirmar operação</button>
        </div>
      </template>
      <template v-else-if="file">
        <strong class="git-line"><FileBox :size="17" aria-hidden="true" /><bdi>{{ file.path }}</bdi></strong>
        <dl>
          <dt>Disco</dt><dd>{{ file.bytes === null ? 'Ausente' : fileSize(file.bytes) }}{{ file.onDisk ? ' · ponteiro' : '' }}</dd>
          <dt>Índice</dt><dd>{{ file.pointer ? 'Ponteiro de ' + fileSize(file.pointer.size) : 'Sem ponteiro' }}</dd>
          <template v-if="file.pointer">
            <dt>Cache LFS</dt><dd>{{ file.available ? 'Verificado' : 'Indisponível' }}</dd>
          </template>
        </dl>
        <small v-if="file.pointer">SHA-256 do objeto <code>{{ file.pointer.oid }}</code></small>
        <p v-if="file.irregular" class="git-warning">O arquivo parece um ponteiro fora do formato Git LFS v1. Verifique o conteúdo.</p>
        <p v-if="file.corrupt" class="git-warning">Objeto local corrompido ou inacessível. Confira o cache LFS antes de transferir.</p>
        <p v-if="(file.pointer?.size ?? 0) > data.limit || (file.bytes ?? 0) > data.limit" class="git-warning">
          Limite do servidor de {{ fileSize(data.limit) }} por objeto.
        </p>
        <p v-if="!file.lfs">Para preparar via Git LFS, defina o padrão em <code>.gitattributes</code> com <code>filter=lfs diff=lfs merge=lfs -text</code> e prepare o arquivo de atributos.</p>
        <p v-if="file.canCollapse"><small>A cópia expandida pode aparecer como alterada porque os filtros externos ficam desativados.</small></p>
        <p v-if="repo.dirty.has(file.path)" class="git-warning">Há alterações sem salvar no MadEditor. O preparo considera apenas o disco.</p>
        <div class="actions">
          <button v-if="file.canStage" type="button" class="git-action primary" :disabled="blocked" @click="review('large-stage')">Preparar ponteiro</button>
          <button v-if="file.canCheckout" type="button" class="git-action primary" :disabled="blocked" @click="review('large-checkout')">Expandir no disco</button>
          <button v-if="file.canCollapse" type="button" class="git-action" :disabled="blocked" @click="review('large-collapse')">Repor ponteiro</button>
          <button v-if="file.bytes !== null" type="button" class="git-action" :disabled="busy" @click="repo.open(file.path)">Abrir no MadEditor</button>
        </div>
        <strong>Transferências e travas</strong>
        <small v-if="!data.targets.length">Cadastre um remoto HTTPS autorizado em Remotos para usar o servidor Git LFS.</small>
        <template v-else>
          <select v-model="target" aria-label="Servidor Git LFS" :disabled="busy" @change="reset">
            <option v-for="item in data.targets" :key="item.url" :value="item.url">{{ item.remote }} · {{ item.url }}</option>
          </select>
          <div v-if="file.pointer && file.pointer.size && file.pointer.size <= data.limit && !file.corrupt" class="actions">
            <button v-if="file.available" type="button" class="git-action" :disabled="blocked" @click="review('remote-lfs-push')">
              <Upload :size="15" aria-hidden="true" />Enviar objeto
            </button>
            <button v-else type="button" class="git-action" :disabled="blocked" @click="review('remote-lfs-fetch')">
              <Download :size="15" aria-hidden="true" />Receber objeto
            </button>
          </div>
          <div class="actions">
            <button type="button" class="git-action" :disabled="busy" @click="listLocks">Consultar travas</button>
            <button v-if="!locks?.length" type="button" class="git-action" :disabled="blocked" @click="review('remote-lfs-lock')">
              <LockKeyhole :size="15" aria-hidden="true" />Travar
            </button>
          </div>
          <small v-if="locks && !locks.length">Sem trava para este arquivo.</small>
          <div v-for="lock in locks" :key="lock.id" class="actions">
            <span>Trava de <bdi>{{ lock.owner }}</bdi></span>
            <button type="button" class="git-action" :disabled="blocked" @click="review('remote-lfs-unlock', lock)">Liberar trava</button>
          </div>
        </template>
      </template>
      <template v-else>
        <form class="git-line" @submit.prevent="filter">
          <input v-model="search" type="search" aria-label="Filtrar por caminho" placeholder="Filtrar por caminho" :disabled="busy">
          <button type="submit" class="git-icon" aria-label="Buscar arquivos grandes" :disabled="busy"><Search :size="16" aria-hidden="true" /></button>
        </form>
        <small>Git LFS e arquivos a partir de {{ fileSize(data.threshold) }} · {{ data.checked }} caminhos verificados nesta página</small>
        <p v-if="!data.items.length">Nenhum arquivo encontrado nesta página.</p>
        <div v-else class="entries">
          <button v-for="entry in data.items" :key="entry.path" type="button" :aria-label="'Inspecionar ' + entry.path"
            :disabled="busy" @click="inspect(entry.path)">
            <FileBox :size="16" aria-hidden="true" />
            <bdi>{{ entry.path }}</bdi>
            <small>{{ entry.pointer ? 'Ponteiro LFS' : entry.lfs ? 'Filtro LFS' : 'Disco' }} · {{ fileSize(entry.pointer?.size ?? entry.bytes ?? 0) }}</small>
          </button>
        </div>
        <div v-if="offset || data.more" class="actions">
          <button v-if="offset" type="button" class="git-action" :disabled="busy" @click="load(0)">Início</button>
          <button v-if="data.more" type="button" class="git-action" :disabled="busy" @click="load(offset + data.checked)">Próxima página</button>
        </div>
        <details class="git-group">
          <summary><ChevronDown :size="16" aria-hidden="true" />Ponte Git SVN</summary>
          <small v-if="!data.svn.enabled">{{ data.svn.message }}</small>
          <div v-else class="bridge">
            <code>{{ data.svn.url }}</code>
            <small>{{ data.svn.tip ? 'Espelho local · ' + data.svn.tip.slice(0, 8) : 'Espelho sem revisões' }}</small>
            <div class="actions">
              <button type="button" class="git-action" :disabled="blocked || !data.svn.tip" @click="review('remote-svn-fetch', undefined, false)">Importar espelho</button>
              <button type="button" class="git-action" :disabled="blocked" @click="review('remote-svn-fetch', undefined, true)">Atualizar do SVN e importar</button>
            </div>
            <form class="git-line" @submit.prevent="findRevision">
              <input v-model.number="number" type="number" required min="1" max="2147483647" aria-label="Revisão SVN" placeholder="Revisão SVN" :disabled="busy">
              <button type="submit" class="git-action" :disabled="busy">Localizar</button>
            </form>
          </div>
        </details>
      </template>
    </template>
  </div>
</template>

<style scoped>
.git-large, .bridge { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2) }
.git-large { padding: var(--space-2) var(--space-3); font-size: var(--font-size-sm) }
.git-large:focus { outline: none }
header { margin-inline: calc(-1 * var(--space-1)) }
header strong, input { flex: 1 }
svg { flex: none; color: var(--accent) }
code { font-family: var(--mono); color: var(--blue) }
.entries { border: 1px solid var(--line); border-radius: var(--radius-sm); overflow: auto; max-height: 42dvh }
.entries button { width: 100%; display: grid; grid-template-columns: auto minmax(0, 1fr); gap: var(--space-half) var(--space-2); text-align: start; padding: var(--space-2) }
.entries button + button { border-top: 1px solid var(--line) }
.entries button:hover { background: var(--hover) }
.entries small { grid-column: 2 }
.actions { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) }
.actions button { flex: 1 1 auto; margin: 0 }
.primary, .result { background: var(--wash) }
.result { padding: var(--space-2); border-inline-start: 3px solid var(--green) }
dl { display: grid; grid-template-columns: auto 1fr; gap: var(--space-1) var(--space-3); padding: var(--space-2); margin: 0; background: var(--surface) }
dt { color: var(--sub) }
dd { margin: 0 }
@container (max-width: 18rem) { .git-large { padding-inline: var(--space-2); font-size: var(--font-size-xs) } }
</style>
