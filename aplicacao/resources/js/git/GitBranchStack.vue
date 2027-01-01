<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { CornerDownRight, FolderGit2, GitBranch, History, Unlink } from '@lucide/vue'
import type { GitFile } from './gitApi'
import { pair, revision, type GitPanelContext } from './gitPanel'
import { useGitRequest } from './useGitRequest'

type Link = { child: string; parent: string; ahead: number | null; behind: number | null }
type Tree = { revision: string; items: Link[] }
type Review = {
  child: string; parent: string; hash: string; head: string; base: string; common: string; published: boolean
  review: string; risks: string[]; files: GitFile[]; commits: { hash: string; parent: string; subject: string }[]
}

const props = defineProps<{ repo: GitPanelContext; active: boolean }>()
const { run, cancel, loading, error } = useGitRequest()
const tree = ref<Tree>()
const linking = ref(false)
const child = ref('')
const mother = ref('')
const typed = ref('')
const prompt = ref<{ kind: 'detach' | 'checkout'; name: string }>()
const preview = ref<Review>()
const busy = computed(() => props.repo.busy || loading.value)
const clean = computed(() => !props.repo.status.operation && !props.repo.status.changes.length && !props.repo.status.truncated)
const locals = computed(() => new Map(props.repo.status.refs.filter(r => r.type === 'local').map(r => [r.name, r.hash])))
const parents = computed(() => new Map(tree.value?.items.map(item => [item.child, item.parent])))
const available = computed(() => [...locals.value.keys()].filter(name => !parents.value.has(name)))
const candidates = computed(() => [...locals.value.keys()].filter(name => {
  for (let next: string | undefined = name; next !== undefined; next = parents.value.get(next)) {
    if (next === child.value) return false
  }
  return true
}))
const branches = computed(() => {
  const items = tree.value?.items ?? []
  const rows: { name: string; depth: number; link?: Link }[] = []
  function add(name: string, depth: number, link?: Link) {
    rows.push({ name, depth, link })
    for (const item of items) if (item.parent === name) add(item.child, depth + 1, item)
  }
  for (const root of new Set(items.map(item => item.parent))) {
    if (!items.some(item => item.child === root)) add(root, 0)
  }
  return rows
})

watch([() => props.active, () => props.repo.status], ([active, status], [, previous]) => {
  if (status !== previous) {
    tree.value = undefined
    preview.value = prompt.value = undefined
    linking.value = false
    typed.value = ''
  }
  if (!active) cancel()
  else if (!tree.value) {
    void run(signal => props.repo.query<Tree>('stack-list', {}, signal), result => {
      tree.value = result
      child.value = available.value.find(name => name === status.branch) ?? available.value[0] ?? ''
      mother.value = ''
    })
  }
}, { immediate: true })

async function change(action: string, data: Record<string, unknown>) {
  if (busy.value || !tree.value) return
  error.value = ''
  try {
    await props.repo.run(action, action === 'checkout' ? data : { revision: tree.value.revision, ...data })
  } catch (failure) {
    error.value = failure instanceof Error ? failure.message : 'Não foi possível atualizar a pilha.'
  }
}

function review(name: string) {
  prompt.value = undefined
  typed.value = ''
  const data = { child: name, revision: tree.value!.revision }
  void run(signal => props.repo.query<Review>('stack-preview', data, signal), result => { preview.value = result })
}

function branch(name: string) {
  return { label: name, id: locals.value.get(name)! }
}

function compare(file: GitFile) {
  const { common, hash, parent } = preview.value!
  props.repo.compare(file, pair(revision(common), { id: hash, label: parent }))
}
</script>

<template>
  <div class="block">
    <p v-if="error" role="alert">{{ error }}</p>
    <p v-if="loading" role="status">Conferindo dependências…</p>
    <form v-if="preview" class="block"
      @submit.prevent="change('stack-update', { child: preview.child, typed, review: preview.review, confirmed: true })">
      <strong>Atualizar {{ preview.child }} a partir de {{ preview.parent }}</strong>
      <small>Base da filha · {{ preview.base.slice(0, 8) }} → {{ preview.hash.slice(0, 8) }}</small>
      <p class="git-warning">O rebase reescreve a filha. Se houver conflitos, resolva cada commit em Alterações. A mãe e as outras branches serão mantidas.</p>
      <p v-if="preview.published" class="git-warning">Uma referência remota conhecida contém commits a reaplicar. Combine a reescrita com quem usa essa branch.</p>
      <section class="block box">
        <strong>Commits a reaplicar · {{ preview.commits.length }}</strong>
        <small v-if="!preview.commits.length">A filha apontará para a ponta da mãe.</small>
        <button v-for="commit in preview.commits" :key="commit.hash" type="button" class="entry"
          @click="repo.selectBase(revision(commit.parent), revision(commit.hash))">{{ commit.hash.slice(0, 8) }} · {{ commit.subject }}</button>
      </section>
      <section class="block box">
        <strong>Mudanças da mãe · {{ preview.files.length }}</strong>
        <small v-if="preview.risks.length">Caminhos modificados nos dois lados · {{ preview.risks.join(', ') }}</small>
        <button v-for="file in preview.files" :key="file.path" type="button" class="entry"
          @click="compare(file)">{{ file.status }} · {{ file.path }}</button>
      </section>
      <label>Digite {{ preview.child }} para confirmar
        <input v-model="typed" type="text" :disabled="busy" autocomplete="off">
      </label>
      <div class="buttons">
        <button type="button" :disabled="busy" @click="preview = undefined">Cancelar</button>
        <button type="submit" class="primary" :disabled="busy || typed !== preview.child">Atualizar a partir da mãe</button>
      </div>
    </form>
    <template v-else-if="tree">
      <small>Vincule branches locais e atualize da raiz para as filhas, uma por vez.</small>
      <button v-if="branches.length && candidates.length" type="button" :aria-expanded="linking" class="primary"
        @click="linking = !linking">Adicionar dependência</button>
      <form v-if="candidates.length && (!branches.length || linking)" class="block box"
        @submit.prevent="change('stack-link', { child, parent: mother })">
        <label>Branch filha
          <select v-model="child" :disabled="busy" @change="mother = ''">
            <option v-for="name in available" :key="name">{{ name }}</option>
          </select>
        </label>
        <label>Depende da branch mãe
          <select v-model="mother" :disabled="busy">
            <option value="">Escolha a mãe</option>
            <option v-for="name in candidates" :key="name">{{ name }}</option>
          </select>
        </label>
        <button class="primary" type="submit" :disabled="busy || !mother || mother === child">Vincular branches</button>
      </form>
      <small v-if="!branches.length && !candidates.length">A pilha precisa de duas branches locais. Crie uma branch em Referências.</small>
      <p v-if="!branches.length">Nenhuma dependência registrada.</p>
      <small v-else-if="!clean">Conclua a operação ou guarde as mudanças antes de trocar ou atualizar branches.</small>
      <section v-for="{ name, link, depth } in branches" :key="name" class="box"
        :aria-label="name" :style="{ marginInlineStart: Math.min(depth, 5) * 0.65 + 'rem' }">
        <div class="git-line">
          <CornerDownRight v-if="depth" :size="15" aria-hidden="true" />
          <GitBranch v-else :size="15" aria-hidden="true" />
          <strong>{{ name }}</strong>
          <span v-if="repo.status.branch === name" class="git-count">atual</span>
        </div>
        <small v-if="!locals.has(name)">Branch local indisponível</small>
        <small v-if="link">Mãe · {{ link.parent }}</small>
        <small v-if="link && link.ahead !== null">↑ {{ link.ahead }} à frente · ↓ {{ link.behind }} atrás</small>
        <div v-if="prompt?.name === name" class="git-warning">
          <p>{{ prompt.kind === 'detach' ? 'Retirar da pilha? A branch e seus commits serão preservados.' : 'Abrir esta branch na pasta atual?' }}</p>
          <div class="buttons">
            <button type="button" :disabled="busy" @click="prompt = undefined">Cancelar</button>
            <button v-if="prompt.kind === 'detach'" type="button" class="danger" :disabled="busy"
              @click="change('stack-detach', { child: name, confirmed: true })">Retirar da pilha</button>
            <button v-else type="button" class="primary" :disabled="busy || !clean"
              @click="change('checkout', { hash: locals.get(name), branch: name })">Trocar branch</button>
          </div>
        </div>
        <div v-else class="buttons">
          <template v-if="locals.has(name)">
            <button type="button" class="git-icon" :aria-label="'Histórico · ' + name"
              @click="repo.inspect({ mode: 'local', ref: branch(name) })"><History :size="15" aria-hidden="true" /></button>
            <button type="button" class="git-icon" :aria-label="'Pasta de trabalho · ' + name"
              @click="repo.worktrees(undefined, name)"><FolderGit2 :size="15" aria-hidden="true" /></button>
            <button v-if="repo.status.branch !== name" type="button" :disabled="busy || !clean"
              @click="prompt = { kind: 'checkout', name }">Abrir</button>
            <button v-if="link && locals.has(link.parent)" type="button"
              @click="repo.selectBase(branch(link.parent), branch(name))">Comparar</button>
          </template>
          <button v-if="link" type="button" class="git-icon" :disabled="busy" :aria-label="'Retirar da pilha · ' + name"
            @click="prompt = { kind: 'detach', name }"><Unlink :size="15" aria-hidden="true" /></button>
          <button v-if="repo.status.branch === name && link?.behind" type="button" class="primary" :disabled="busy || !clean"
            @click="review(name)">Revisar atualização</button>
        </div>
      </section>
    </template>
  </div>
</template>

<style scoped>
.git-line strong { flex: 1 }
.entry { text-align: left; color: var(--accent) }
</style>
