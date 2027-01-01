<script setup lang="ts">
import { computed, nextTick, ref, shallowRef, watch } from 'vue'
import { ArrowLeft, ChevronRight, Trash2 } from '@lucide/vue'
import type { ComparisonSide } from '../documents/useDocumentWindows'
import type { GitPanelContext } from './gitPanel'
import { useGitRequest } from './useGitRequest'
import GitPatch from './GitPatch.vue'

type Entry = { id: string; kind: 'list' | 'patch' | 'snapshot'; name: string; date: string; paths: string[] }
type Preview = { review: string; paths: string[]; exists: boolean; same: boolean; before: ComparisonSide; after: ComparisonSide }
const props = defineProps<{ repo: GitPanelContext; active: boolean; path?: string; revision?: string }>()
const emit = defineEmits<{ close: [] }>()
const tabs = { work: 'Trabalho', patches: 'Patches', timeline: 'Versões' }
const page = ref<keyof typeof tabs>(props.revision ? 'timeline' : 'work')
const catalog = useGitRequest()
const { run, loading, error, cancel } = useGitRequest()
const entries = shallowRef<Entry[]>([])
const patch = ref<InstanceType<typeof GitPatch>>()
const view = ref<HTMLElement>()
const destination = ref<HTMLSelectElement>()
const pending = ref(false)
const failure = ref('')
const busy = computed(() => props.repo.busy || pending.value || loading.value)
const listName = ref('')
const selection = ref(props.path ? [props.path] : [] as string[])
const filter = ref('')
const source = ref<'disk' | 'total' | 'staged'>(
  props.repo.status.changes.some(item => item.path === props.path && item.y === '.') ? 'staged' : 'disk',
)
const removing = ref('')
const path = ref(props.path || '')
const hash = ref(props.revision || props.repo.status.head || '')
const snapshotName = ref('')
const snapshot = shallowRef<Entry>()
const review = shallowRef<Preview>()
const copy = ref(true)
const target = ref('')
const file = computed(() => snapshot.value?.paths[0] ?? path.value)
const request = computed(() => ({
  path: file.value, id: snapshot.value?.id, hash: snapshot.value ? undefined : hash.value,
  copy: copy.value ? target.value : undefined,
}))
const kinds = { list: 'Lista', patch: 'Prateleira', snapshot: 'Instantâneo' }
const items = computed(() => entries.value.filter(e => (e.kind === 'snapshot') === (page.value === 'timeline')))
const candidates = computed(() => {
  const paths = props.repo.status.changes.filter(change => change.x !== '!' && !change.conflict && !change.mode)
    .flatMap(change => change.oldPath ? [change.path, change.oldPath] : [change.path])
  return Array.from(new Set([...paths, ...selection.value]))
})
const visible = computed(() => candidates.value.filter(name => name.toLowerCase().includes(filter.value.toLowerCase())).slice(0, 100))
const dates = new Intl.DateTimeFormat('pt-BR', { dateStyle: 'short', timeStyle: 'short' })

function list() {
  void catalog.run(signal => props.repo.query<{ items: Entry[] }>('shelf-list', {}, signal), data => { entries.value = data.items })
}

function switchPage(next: keyof typeof tabs) {
  cancel()
  removing.value = failure.value = ''
  review.value = undefined
  page.value = next
  void nextTick(() => {
    const container = view.value?.parentElement
    if (container) container.scrollTop = 0
  })
}

function openPatch(body: string, name: string) {
  switchPage('patches')
  patch.value?.load(body, name)
}

function openEntry(item: Entry) {
  removing.value = failure.value = ''
  if (item.kind === 'list') {
    selection.value = item.paths.slice()
    listName.value = item.name
    filter.value = ''
  } else if (item.kind === 'patch') {
    void run(signal => props.repo.query<{ body: string }>('shelf-read', { id: item.id }, signal),
      result => openPatch(result.body, item.name))
  } else {
    snapshot.value = item
    copy.value = true
    void nextTick(() => destination.value?.focus())
  }
}

function generate() {
  failure.value = ''
  void run(signal => props.repo.query<{ patch: string }>('patch-export', { paths: selection.value, source: source.value }, signal),
    result => openPatch(result.patch, listName.value || 'Alterações locais'))
}

function preview() {
  failure.value = ''
  review.value = undefined
  void run(signal => props.repo.query<Preview>('version-preview', request.value, signal), result => { review.value = result })
}

function compare() {
  const check = review.value
  if (!check) return
  const { root } = props.repo.status
  const name = (root ? root + '/' : '') + check.paths[0]
  props.repo.openConflict({
    projectId: props.repo.project, key: JSON.stringify(['recover', name, check.review]),
    before: { ...check.before, name }, after: { ...check.after, name },
  })
}

async function change(action: 'shelf-save' | 'shelf-delete' | 'version-recover', data: Record<string, unknown>) {
  if (busy.value) return
  cancel()
  pending.value = true
  failure.value = ''
  try {
    await props.repo.run(action, data)
    if (action === 'shelf-delete' && removing.value === snapshot.value?.id) snapshot.value = undefined
    if (action === 'shelf-save') {
      if (data.kind === 'snapshot') snapshotName.value = ''
      else listName.value = ''
    }
    removing.value = ''
  } catch (cause) {
    failure.value = cause instanceof Error ? cause.message : 'Não foi possível concluir a operação.'
  } finally {
    pending.value = false
    review.value = undefined
  }
}

watch([() => props.repo.status, () => props.active], ([status], [previous]) => {
  catalog.cancel()
  cancel()
  if (previous !== status) review.value = undefined
  if (props.active) list()
}, { immediate: true })
watch(file, value => {
  target.value = value ? value.replace(/(\.[^./]+)?$/, '-copia$1') : ''
}, { immediate: true })
watch(request, () => {
  cancel()
  failure.value = ''
  review.value = undefined
})
</script>

<template>
  <div ref="view" class="git-shelves">
    <header class="git-line">
      <button type="button" class="git-icon" aria-label="Sair das prateleiras" @click="emit('close')">
        <ArrowLeft :size="16" aria-hidden="true" />
      </button>
      <strong>Prateleiras e patches</strong>
    </header>
    <nav class="row" aria-label="Trabalho local">
      <button v-for="(label, key) in tabs" :key="key" type="button" :aria-pressed="page === key"
        :disabled="pending" @click="switchPage(key)">{{ label }}</button>
    </nav>

    <section v-if="page === 'work'">
      <p>Selecione as alterações de uma tarefa. As listas guardam os caminhos e as prateleiras preservam os trechos.</p>
      <input v-if="candidates.length > 6" v-model="filter" type="search" aria-label="Filtrar caminhos" placeholder="Filtrar caminhos" />
      <div v-if="candidates.length" class="paths">
        <label v-for="candidate in visible" :key="candidate" class="choice">
          <input v-model="selection" type="checkbox" :value="candidate" :disabled="busy || (selection.length >= 50 && !selection.includes(candidate))" />
          <bdi>{{ candidate }}</bdi>
        </label>
      </div>
      <small v-else>Sem arquivos disponíveis. Você pode importar um patch ou abrir uma entrada guardada.</small>
      <small v-if="candidates.length > 100 || repo.status.truncated">Lista parcial. Filtre pelo caminho para localizar os arquivos.</small>
      <template v-if="selection.length">
        <div class="row">
          <strong>{{ selection.length }} {{ selection.length === 1 ? 'selecionado' : 'selecionados' }}</strong>
          <button type="button" class="git-action" :disabled="busy" @click="selection = []">Limpar seleção</button>
        </div>
        <label>Nome da lista<input v-model.trim="listName" maxlength="120" /></label>
        <button type="button" class="git-action" :disabled="busy || !listName"
          @click="change('shelf-save', { name: listName, paths: selection, kind: 'list' })">Guardar lista</button>
        <label>Origem do patch
          <select v-model="source">
            <option value="disk">Preparado → disco e novos</option>
            <option value="staged">HEAD → preparado</option>
            <option v-if="repo.status.head" value="total">HEAD → disco e novos</option>
          </select>
        </label>
        <button type="button" class="git-action primary" :disabled="busy" @click="generate">Escolher trechos</button>
        <button v-if="selection.length === 1" type="button" class="git-action" :disabled="busy"
          @click="snapshot = undefined; path = selection[0]; switchPage('timeline')">Ver versões do arquivo</button>
      </template>
    </section>

    <GitPatch v-show="page === 'patches'" ref="patch" :repo="repo" :active="active && page === 'patches'" @saved="switchPage('work')" />

    <section v-if="page === 'timeline'">
      <template v-if="!snapshot">
        <label>Caminho do arquivo<input v-model="path" maxlength="4096" placeholder="src/arquivo.txt" /></label>
        <details>
          <summary>Guardar instantâneo</summary>
          <label>Nome do instantâneo<input v-model.trim="snapshotName" maxlength="120" /></label>
          <small>Guarda os bytes no disco, até 2 MiB. Salve os rascunhos antes de continuar.</small>
          <button type="button" class="git-action" :disabled="busy || !snapshotName || !path"
            @click="change('shelf-save', { name: snapshotName, path, kind: 'snapshot' })">Guardar versão atual</button>
        </details>
        <label>Commit de origem<input v-model.trim="hash" maxlength="64" placeholder="Hash completo" /></label>
      </template>
      <div v-else class="group">
        <strong>{{ snapshot.name }}</strong>
        <p><bdi>{{ snapshot.paths[0] }}</bdi></p>
        <button type="button" class="git-action" @click="snapshot = undefined">Usar um commit</button>
      </div>
      <label>Destino
        <select ref="destination" v-model="copy">
          <option :value="true">Recuperar em nova cópia</option>
          <option :value="false">Restaurar no caminho original</option>
        </select>
      </label>
      <label v-if="copy">Caminho da cópia<input v-model="target" maxlength="4096" /></label>
      <button v-if="!review" type="button" class="git-action primary" @click="preview"
        :disabled="busy || !file || (!snapshot && !hash) || (copy && !target)">Conferir recuperação</button>
      <template v-else>
        <div class="git-warning">
          <bdi>{{ review.paths[0] }}</bdi>
          <p v-if="review.same">O conteúdo já é idêntico.</p>
          <p v-else-if="review.exists">Substituir {{ review.before.size }} B por {{ review.after.size }} B. A versão atual ficará na linha do tempo local.</p>
          <p v-else>Criar um novo arquivo de {{ review.after.size }} B.</p>
          <button type="button" class="git-action" @click="compare">Revisar no MadEditor</button>
        </div>
        <div class="row">
          <button type="button" :disabled="busy" @click="review = undefined">Cancelar</button>
          <button type="button" class="git-action" :disabled="busy || review.same"
            @click="change('version-recover', { ...request, review: review.review, paths: review.paths, confirmed: true })">
            {{ review.exists ? 'Confirmar restauração' : 'Confirmar criação' }}
          </button>
        </div>
      </template>
    </section>

    <p v-if="failure || error" role="alert">{{ failure || error }}</p>
    <p v-if="loading || pending" role="status">Conferindo os arquivos…</p>
    <section v-if="page !== 'patches'" class="saved">
      <strong>{{ page === 'work' ? 'Listas e prateleiras' : 'Linha do tempo local' }}</strong>
      <small>Acervo privado desta pasta · {{ entries.length }}/50</small>
      <p v-if="catalog.error.value" role="alert">{{ catalog.error.value }}</p>
      <small v-else-if="catalog.loading.value">Lendo entradas…</small>
      <small v-else-if="!items.length">Nenhuma entrada nesta seção.</small>
      <div v-for="item in items" :key="item.id" class="group">
        <div class="git-line">
          <button type="button" class="entry" :disabled="busy" @click="openEntry(item)">
            <ChevronRight :size="15" aria-hidden="true" />
            <span><strong>{{ item.name }}</strong>
              <small>{{ kinds[item.kind] }} · {{ dates.format(new Date(item.date)) }}</small>
              <small><bdi>{{ item.paths[0] }}</bdi>{{ item.paths.length > 1 ? ' +' + (item.paths.length - 1) : '' }}</small>
            </span>
          </button>
          <button type="button" :disabled="busy" class="git-icon" :aria-label="'Remover entrada · ' + item.name" @click="removing = item.id">
            <Trash2 :size="15" aria-hidden="true" />
          </button>
        </div>
        <div v-if="removing === item.id" class="git-warning">
          <p>Remover esta entrada privada? Os arquivos no disco serão mantidos.</p>
          <div class="row">
            <button type="button" :disabled="busy" @click="removing = ''">Cancelar</button>
            <button type="button" class="git-action danger" :disabled="busy"
              @click="change('shelf-delete', { id: item.id, confirmed: true })">Remover entrada</button>
          </div>
        </div>
      </div>
    </section>
  </div>
</template>

<style>
.git-shelves, .git-shelves :is(section, label, details[open]) {
  display: grid; min-width: 0; grid-template-columns: minmax(0,1fr); gap: var(--space-2);
}
.git-shelves { padding: var(--space-2); font-size: var(--font-size-sm) }
.git-shelves .row { display: flex; align-items: center; flex-wrap: wrap; justify-content: space-between; gap: var(--space-1) }
.git-shelves nav { padding: var(--space-half); border-radius: var(--radius-md); background: var(--surface) }
.git-shelves nav button { flex: 1 0 auto; font-size: var(--font-size-xs); min-height: var(--git-control); padding-inline: var(--space-1) }
.git-shelves nav button[aria-pressed=true], .git-shelves .primary { color: var(--accent); background: var(--wash) }
.git-shelves button:hover:not(:disabled), .git-shelves .choice:hover { background: var(--hover) }
.git-shelves .git-action { margin: 0 }
.git-shelves :is(input,select) { max-width: 100% }
.git-shelves :is([role=alert],.danger) { color: var(--red) }
.git-shelves .paths { max-height: 26dvh; overflow: auto; overscroll-behavior: contain }
.git-shelves :is(.group,.saved) { border-top: 1px solid var(--line); padding-top: var(--space-2) }
.git-shelves label.choice, .git-shelves .entry, .git-shelves summary { display: flex; align-items: center; cursor: pointer;
  min-height: var(--git-control); min-width: 0; gap: var(--space-2); text-align: start; flex: 1 }
.git-shelves summary { color: var(--accent) }
.git-shelves .choice input[type=checkbox] { flex: none; width: 1rem; height: 1rem; accent-color: var(--primary) }
.git-shelves .git-warning strong + bdi { margin-inline-start: var(--space-1) }
.git-shelves .entry small { display: block }
.git-shelves .entry svg { flex: none }
</style>
