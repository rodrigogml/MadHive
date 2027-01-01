<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { ChevronDown, Ellipsis } from '@lucide/vue'
import { documentFormat } from '../documents/documentFormats'
import IconWithChanges from '../iconography/IconWithChanges.vue'
import { fileIconFor, iconFor } from '../iconography/symbols'
import { ancestor, disk, draft, ours, pair, theirs, type GitPanelContext, type Pair, type PanelFile } from './gitPanel'

const props = defineProps<{ repo: GitPanelContext; files: PanelFile[]; versions: Pair; folders?: boolean }>()
const Folder = iconFor('folder')
const Open = iconFor('open-document')
const modes = { chmod: 'Permissão alterada', symlink: 'Link simbólico', submodule: 'Submódulo', type: 'Tipo alterado' }
const labels: Record<string, string> = {
  A: 'Adicionado', C: 'Copiado', D: 'Excluído', M: 'Modificado', R: 'Renomeado', T: 'Tipo alterado',
  U: 'Conflito', '?': 'Não rastreado', '!': 'Ignorado',
}
const limit = ref(100)
const closed = ref(new Set<string>())
const actions = ref('')
watch(() => props.versions, (next, previous) => {
  if (next.from !== previous.from || next.to !== previous.to) actions.value = ''
})

type Row = { name: string; path: string; parent: string; depth: number; file?: PanelFile; canOpen?: boolean }
const rows = computed(() => {
  const result: Row[] = []
  const tree = props.repo.tree && !props.folders
  const files = tree ? [...props.files].sort((a, b) => a.path < b.path ? -1 : a.path > b.path ? 1 : 0) : props.files
  const folders = new Set<string>()
  for (const file of files) {
    if (file.path.endsWith('/')) {
      result.push({ name: file.path, path: file.path, parent: '', depth: 0, file })
      continue
    }
    const parts = file.path.split('/')
    const name = parts.pop()!
    let parent = ''
    if (tree) {
      for (const [depth, part] of parts.entries()) {
        const path = parent ? parent + '/' + part : part
        if (!folders.has(path)) {
          result.push({ name: part, path, depth, parent })
          folders.add(path)
        }
        parent = path
        if (closed.value.has(path)) break
      }
      if (closed.value.has(parent)) continue
    }
    const deleted = props.versions.to === 'disk' && file.status === 'D'
    result.push({
      name, path: file.path, parent: parts.join('/'), depth: tree ? parts.length : 0, file,
      canOpen: !props.repo.status.bare && !deleted && !!documentFormat(name)
        && file.mode !== 'symlink' && file.mode !== 'submodule',
    })
  }
  return result
})

function toggle(path: string) {
  if (closed.value.has(path)) closed.value.delete(path)
  else closed.value.add(path)
}

function description(file: PanelFile) {
  return [file.path, labels[file.status[0]], file.mode && modes[file.mode], props.versions.fromLabel + ' → ' + props.versions.toLabel,
    props.repo.dirty.has(file.path) ? 'Alterações não salvas' : undefined].filter(Boolean).join(' · ')
}
</script>

<template>
  <ul class="git-file-list">
    <li v-for="row in rows.slice(0, limit)" :key="(row.file ? 'f' : 'd') + row.path" :style="{ '--level': Math.min(row.depth, 5) }">
      <button v-if="!row.file" type="button" class="folder" :aria-expanded="!closed.has(row.path)" @click="toggle(row.path)">
        <ChevronDown :size="14" aria-hidden="true" /><Folder :size="16" aria-hidden="true" />{{ row.name }}
      </button>
      <div v-else-if="row.path.endsWith('/')" class="folder directory">
        <Folder :size="16" aria-hidden="true" />{{ row.path }}
      </div>
      <template v-else>
        <div class="file-row">
          <button type="button" class="file" :aria-label="'Comparar ' + description(row.file)"
            @click="repo.compare(row.file, versions)">
            <IconWithChanges :dirty="repo.dirty.has(row.path)">
              <component :is="fileIconFor(row.name)" :size="17" />
            </IconWithChanges>
            <span class="name">{{ row.name || row.path }}
              <small v-if="row.file.oldPath">De {{ row.file.oldPath }}</small>
              <small v-else-if="!repo.tree && !folders">{{ row.parent || 'Raiz' }}</small>
              <small v-if="row.file.mode">{{ modes[row.file.mode] }}</small>
            </span>
            <span v-if="row.file.status" class="status" :data-status="row.file.status[0]">{{ row.file.status[0] }}</span>
          </button>
          <button v-if="row.canOpen" type="button" class="git-icon show-file" :aria-label="'Abrir arquivo atual · ' + row.path"
            @click="repo.open(row.path)">
            <Open :size="16" aria-hidden="true" />
          </button>
          <button type="button" class="git-icon" :aria-expanded="actions === row.path" :aria-label="'Opções de ' + row.path"
            @click="actions = actions === row.path ? '' : row.path">
            <Ellipsis :size="17" aria-hidden="true" />
          </button>
        </div>
        <div v-if="actions === row.path" class="actions">
          <small>{{ description(row.file) }}</small>
          <button v-if="row.canOpen" type="button" class="compact" @click="repo.open(row.path)">Abrir arquivo atual</button>
          <template v-if="row.file.status === 'U'">
            <button type="button" @click="repo.compare(row.file, pair(ancestor, ours))">Base comum → Nosso lado</button>
            <button type="button" @click="repo.compare(row.file, pair(ancestor, theirs))">Base comum → Outro lado</button>
            <button type="button" @click="repo.compare(row.file, pair(ours, disk))">Nosso lado → Disco</button>
          </template>
          <button v-if="repo.dirty.has(row.path) && versions.to !== 'draft'" type="button"
            @click="repo.compare({ path: row.path, status: '' }, pair(disk, draft))">Disco → Rascunho</button>
          <button type="button" @click="repo.inspect({ mode: 'local', path: row.path })">Histórico do arquivo</button>
          <button type="button" @click="repo.copy(row.path, 'Caminho copiado')">Copiar caminho</button>
        </div>
      </template>
    </li>
    <li v-if="rows.length > limit"><button class="git-action" type="button" @click="limit += 100">Mostrar mais arquivos</button></li>
  </ul>
</template>

<style scoped>
ul { list-style: none; padding: 0; margin: 0 }
li { padding-left: min(calc(var(--level, 0) * var(--space-3)), 18cqi) }
.file-row, .file, .folder { display: flex; align-items: center; min-width: 0 }
.file-row { padding-inline: var(--space-1) }
.file, .folder {
  width: 100%; gap: var(--space-2); text-align: start; padding: var(--space-1) var(--space-2);
  min-height: var(--control-lg); font-weight: 500; overflow-wrap: anywhere;
}
.file { flex: 1 }
.file:hover, button.folder:hover, .actions button:hover { background: var(--hover) }
.folder.directory { color: var(--sub); font-weight: 400 }
.file :deep(svg) { color: var(--sub) }
.name { min-width: 0; font-size: var(--font-size-base) }
.name small { display: block; margin-top: var(--space-half); font-weight: 400 }
.folder { min-height: var(--git-control); color: var(--accent); padding-inline-start: var(--space-3) }
.folder[aria-expanded=false] svg:first-child { transform: rotate(-90deg) }
.status { margin-inline-start: auto; font: 600 var(--font-size-sm) var(--mono); color: var(--blue) }
.status:is([data-status=A], [data-status="?"]) { color: var(--green) }
.status[data-status=D] { color: var(--red) }
.status[data-status=U] { color: var(--accent) }
.status[data-status="!"] { color: var(--sub) }
.actions { display: grid; padding: var(--space-2); margin: var(--space-1); background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-md) }
.actions button { color: var(--accent); text-align: start; min-height: var(--git-control); padding: var(--space-1) var(--space-2) }
.actions small { padding: var(--space-1) var(--space-2) }
.compact { display: none }
@container (max-width: 18rem) {
  .file { gap: var(--space-1); padding-inline: var(--space-1) }
  .name { font-size: var(--font-size-sm) }
  .show-file { display: none }
  .compact { display: block }
}
</style>
