<script setup lang="ts">
import { computed, ref } from 'vue'
import { ChevronDown, CircleCheck } from '@lucide/vue'
import { iconFor } from '../iconography/symbols'
import { disk, draft, empty, head, index, ours, pair, theirs, type GitPanelContext, type PanelFile } from './gitPanel'
import GitFileList from './GitFileList.vue'

const props = defineProps<{ repo: GitPanelContext; ignored: boolean }>()
const emit = defineEmits<{ ignored: [value: boolean] }>()
const Warning = iconFor('warning')
const Search = iconFor('search')
const List = iconFor('list-view')
const Tree = iconFor('tree-view')
const query = ref('')
const tree = defineModel<boolean>('tree', { required: true })
const summary = computed(() => {
  const status = props.repo.status
  const changes = {
    conflict: { label: 'Conflitos', versions: pair(ours, theirs), files: [] as PanelFile[] },
    staged: { label: 'Preparados', versions: pair(head(status), index), files: [] as PanelFile[] },
    disk: { label: 'No disco', versions: pair(index, disk), files: [] as PanelFile[] },
    untracked: { label: 'Não rastreados', versions: pair(empty, disk), files: [] as PanelFile[] },
    draft: { label: 'Rascunhos', versions: pair(disk, draft), files: [] as PanelFile[] },
    ignored: { label: 'Ignorados', versions: pair(empty, disk), files: [] as PanelFile[] },
  }
  const q = query.value.trim().toLowerCase()
  let partial = 0
  for (const { path, oldPath, x, y, conflict, mode } of status.changes) {
    if (!path.toLowerCase().includes(q) && !oldPath?.toLowerCase().includes(q)) continue
    if (conflict) changes.conflict.files.push({ path, status: 'U', mode })
    else if (x === '?') changes.untracked.files.push({ path, status: x, mode })
    else if (x === '!') changes.ignored.files.push({ path, status: x, mode })
    else {
      if (x !== '.') changes.staged.files.push({ path, oldPath, status: x, mode })
      if (y !== '.') changes.disk.files.push({ path, oldPath: y === 'R' || y === 'C' ? oldPath : null, status: y, mode })
      if (x !== '.' && y !== '.') partial++
    }
  }
  for (const path of props.repo.dirty) {
    if (path.toLowerCase().includes(q)) changes.draft.files.push({ path, status: '' })
  }
  return { groups: Object.values(changes).filter(group => group.files.length), partial }
})
</script>

<template>
  <div class="git-changes">
    <p v-if="repo.status.bare" class="git-note">Repositório sem cópia de trabalho. Consulte o histórico e as referências.</p>
    <template v-else>
      <div class="git-line filter">
        <label><Search aria-hidden="true" :size="15" />
          <input v-model="query" type="search" placeholder="Filtrar arquivos" aria-label="Filtrar alterações por caminho" />
        </label>
        <button type="button" class="git-icon" :aria-label="tree ? 'Mostrar como lista' : 'Mostrar como árvore'"
          @click="tree = !tree"><component :is="tree ? List : Tree" :size="17" aria-hidden="true" /></button>
      </div>
      <p v-if="repo.status.operation" class="git-note git-warning">
        <Warning :size="16" aria-hidden="true" /> {{ repo.status.operation }} em andamento
      </p>
      <p v-if="repo.status.truncated" class="git-note git-warning">Lista parcial. O total de arquivos pode ser maior.</p>
      <p v-if="!summary.groups.length" class="git-note" role="status">
        <template v-if="query.trim()">Nenhum arquivo encontrado na lista.</template>
        <template v-else-if="!repo.status.truncated"><CircleCheck :size="16" aria-hidden="true" /> Sem alterações locais.</template>
      </p>
      <details v-for="group in summary.groups" :key="group.label" open class="git-group">
        <summary><ChevronDown :size="15" aria-hidden="true" />{{ group.label }}
          <span class="git-count">{{ group.files.length }}</span>
        </summary>
        <GitFileList :repo="repo" :files="group.files" :versions="group.versions" />
      </details>
      <p v-if="summary.partial" class="git-note">
        {{ summary.partial === 1 ? 'Um arquivo aparece' : summary.partial + ' arquivos aparecem' }} em Preparados e No disco.
        Só a versão preparada entra no próximo commit.
      </p>
      <label class="ignored">
        <input type="checkbox" :checked="ignored" @change="emit('ignored', !ignored)" /> Mostrar ignorados
      </label>
    </template>
  </div>
</template>

<style scoped>
.filter { padding: var(--space-1-5) var(--space-2); border-bottom: 1px solid var(--line) }
.filter label {
  flex: 1; display: flex; min-width: 0; color: var(--muted); align-items: center; gap: var(--space-1);
  padding-inline: var(--space-2); border-radius: var(--radius-sm);
}
.filter input { background: none; border: 0; width: 100%; height: var(--git-control); min-width: 0; color: var(--text); outline: none }
.filter label:focus-within { background: var(--field); box-shadow: inset 0 0 0 1px var(--focus-border) }
.ignored {
  display: flex; min-height: var(--git-control); align-items: center; gap: var(--space-2); cursor: pointer;
  margin: var(--space-2) var(--space-3); color: var(--sub); font-size: var(--font-size-xs);
}
.ignored input[type=checkbox] {
  flex: none; width: 1rem; height: 1rem; min-height: 0; min-width: 0;
  padding: 0; accent-color: var(--primary); margin: 0;
}
@container (max-width: 15rem) {
  .filter { padding-inline: var(--space-1) }
  .filter label { padding-inline: var(--space-1) }
  .filter input { font-size: var(--font-size-xs) }
}
</style>
