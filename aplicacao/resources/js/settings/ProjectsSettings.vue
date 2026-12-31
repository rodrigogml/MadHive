<script setup lang="ts">
import { protectEditsKey } from '../documents/useDocumentWindows'
import { computed, inject, nextTick, onMounted, ref, watch } from 'vue'
import { Check, ImageUp, Plus, RefreshCw, Search } from '@lucide/vue'
import ContentLoading from '../workspace/ContentLoading.vue'
import { iconFor } from '../iconography/symbols'
import FloatingNotice from '../workspace/FloatingNotice.vue'
import ProjectAvatar from '../workspace/ProjectAvatar.vue'
import type { Project } from '../workspace/project'
import ServerFolderPicker from './ServerFolderPicker.vue'
import { projectError, projectsApi, type ProjectDetails } from './projectApi'
import { useProjectEditor } from './useProjectEditor'

const FolderSearchIcon = iconFor('browse-folder')
const DeleteIcon = iconFor('delete')
const protect = inject(protectEditsKey)!
const props = defineProps<{ projects: Project[]; currentProject?: string }>()
const emit = defineEmits<{
  dirty: [value: boolean]
  busy: [value: boolean]
  catalog: [projects: Project[], moved?: string]
}>()
const { draft, saved, dirty, reset, input } = useProjectEditor()
const query = ref('')
const loading = ref('')
const error = ref('')
const notice = ref('')
const confirmation = ref<HTMLDialogElement>()
const action = ref<'remove' | 'reload' | 'switch'>()
const destination = ref('')
const nameField = ref<HTMLInputElement>()
const pathField = ref<HTMLInputElement>()
const picker = ref<InstanceType<typeof ServerFolderPicker>>()
const upload = ref<HTMLInputElement>()
const filtered = computed(() => props.projects.filter(item =>
  item.name.toLocaleLowerCase().includes(query.value.trim().toLocaleLowerCase())))
const selected = computed(() => !!saved.value.id)

watch(dirty, value => emit('dirty', value))
watch(loading, label => emit('busy', !!label))

function clearMessage() {
  error.value = notice.value = ''
}

async function run(label: string, operation: () => Promise<void>) {
  if (loading.value) return
  clearMessage()
  loading.value = label
  try {
    await operation()
  } catch (reason) {
    error.value = projectError(reason)
  } finally {
    loading.value = ''
  }
}

function synchronize(project: ProjectDetails) {
  const { id, name, logo } = project
  const moved = saved.value.id === id && saved.value.path !== project.path
  const entries = props.projects.filter(item => item.id !== id)
  entries.push({ id, name, logo })
  entries.sort((left, right) => left.name.localeCompare(right.name, 'pt-BR'))
  reset(project)
  emit('catalog', entries, moved ? id : undefined)
}

function load(id: string, reload = false) {
  if (!id) {
    clearMessage()
    reset()
    nextTick(() => nameField.value?.focus())
    return
  }
  return run('Carregando projeto…', async () => {
    const project = await projectsApi.get(id)
    if (id === props.currentProject && saved.value.id === id && saved.value.path !== project.path
      && !await protect('recarregar a pasta do projeto')) return
    synchronize(project)
    if (reload) notice.value = 'Projeto recarregado.'
  })
}

function ask(kind: 'remove' | 'reload' | 'switch') {
  clearMessage()
  action.value = kind
  confirmation.value?.showModal()
}

function choose(id = '') {
  if (id && id === saved.value.id) return
  if (dirty.value) {
    destination.value = id
    ask('switch')
  } else void load(id)
}

function changeProject(event: Event) {
  const field = event.target as HTMLSelectElement
  choose(field.value)
  field.value = saved.value.id
}

function confirm() {
  confirmation.value?.close()
  if (action.value === 'switch') return load(destination.value)
  if (action.value === 'reload') return load(saved.value.id, true)
  return run('Removendo projeto…', async () => {
    if (saved.value.id === props.currentProject && !await protect('remover o projeto')) return
    await projectsApi.remove(saved.value.id)
    const entries = props.projects.filter(item => item.id !== saved.value.id)
    emit('catalog', entries)
    query.value = ''
    reset()
    if (entries.length) reset(await projectsApi.get(entries[0].id))
    notice.value = 'Projeto removido do catálogo.'
  })
}

function chooseImage() {
  const file = upload.value?.files?.[0]
  if (!file || !upload.value) return
  upload.value.value = ''
  return run('Lendo imagem…', async () => {
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) throw new Error('Escolha uma imagem PNG, JPEG ou WebP.')
    if (file.size > 1024 * 1024) throw new Error('A imagem deve ter no máximo 1 MiB.')
    const url = await new Promise<string>((resolve, reject) => {
      const reader = new FileReader()
      reader.onload = () => resolve(String(reader.result))
      reader.onerror = () => reject(new Error('Não foi possível ler a imagem.'))
      reader.readAsDataURL(file)
    })
    const image = new Image()
    image.src = url
    try {
      await image.decode()
    } catch {
      throw new Error('Não foi possível abrir a imagem. Escolha outra imagem.')
    }
    if (image.naturalWidth > 4096 || image.naturalHeight > 4096) throw new Error('Escolha uma imagem de até 4096 × 4096 pixels.')
    draft.value.logo = url
  })
}

function browse() {
  clearMessage()
  picker.value?.open(draft.value.path)
}

function checkPath() {
  const path = draft.value.path.trim()
  if (!path) {
    clearMessage()
    error.value = 'Informe ou escolha a pasta do projeto no servidor.'
    pathField.value?.focus()
    return
  }
  return run('Verificando pasta…', async () => {
    const result = await projectsApi.check(path)
    draft.value.path = result.path
    notice.value = 'Pasta encontrada e acessível no servidor.'
  })
}

function save() {
  return run('Salvando projeto…', async () => {
    const data = input()
    if (selected.value && !dirty.value) {
      notice.value = 'O projeto já está salvo.'
      return
    }
    if (saved.value.id === props.currentProject && saved.value.path !== data.path && !await protect('alterar a pasta do projeto')) return
    const result = await projectsApi.save(saved.value.id, data)
    synchronize(result)
    query.value = ''
    notice.value = 'Projeto salvo.'
  })
}

onMounted(() => {
  const id = props.currentProject ?? props.projects[0]?.id
  if (id) void load(id)
})
</script>

<template>
  <div class="settings-content">
    <div class="settings-scroll" :inert="!!loading">
      <div class="settings-page projects">
        <aside class="catalog" aria-label="Catálogo de projetos">
          <div class="catalog-title"><h2>Catálogo</h2><span>{{ projects.length }}</span></div>
          <button class="action primary" @click="choose()"><Plus :size="17" /> Novo projeto</button>
          <div class="with-icon">
            <Search :size="16" aria-hidden="true" />
            <input v-model="query" type="search" aria-label="Buscar projeto" placeholder="Buscar projeto">
          </div>
          <div class="project-list">
            <button v-for="item in filtered" :key="item.id" :aria-pressed="item.id === saved.id" @click="choose(item.id)">
              <ProjectAvatar :project="item" /><span>{{ item.name }}</span>
              <Check v-if="item.id === saved.id" class="highlight" :size="16" />
            </button>
            <p v-if="!filtered.length" class="description">{{ projects.length ? 'Nenhum resultado.' : 'Catálogo vazio.' }}</p>
          </div>
        </aside>
        <div v-if="projects.length" class="compact">
          <select :value="saved.id" aria-label="Projeto para configurar" @change="changeProject">
            <option v-if="!selected" value="" disabled>Selecionar projeto</option>
            <option v-for="item in projects" :key="item.id" :value="item.id">{{ item.name }}</option>
          </select>
          <button v-if="selected" class="action primary" aria-label="Novo projeto" @click="choose()"><Plus :size="17" /> Novo</button>
        </div>

        <form class="settings-card editor" novalidate @submit.prevent="save" @input="clearMessage">
          <ContentLoading v-if="loading" overlay :label="loading" />
          <h2>{{ selected ? 'Configurar projeto' : 'Novo projeto' }}</h2>
          <div class="identity">
            <ProjectAvatar :project="draft.name || draft.logo ? draft : undefined" />
            <div>
              <strong>Logo do projeto</strong>
              <div class="image-actions">
                <input ref="upload" type="file" accept="image/png,image/jpeg,image/webp" hidden @change="chooseImage">
                <button v-if="draft.logo" type="button" class="action danger" @click="clearMessage(); draft.logo = null">
                  <DeleteIcon :size="16" /> Remover imagem
                </button>
                <button v-else type="button" class="action" @click="upload?.click()">
                  <ImageUp :size="16" /> Escolher imagem
                </button>
              </div>
            </div>
          </div>
          <label class="field">Nome do projeto
            <input ref="nameField" v-model="draft.name" required autocomplete="off" maxlength="160" placeholder="Nome do projeto">
          </label>
          <div class="field">
            <label for="project-directory">Pasta do projeto</label>
            <div class="directory-actions">
              <div class="directory-field">
                <input id="project-directory" ref="pathField" v-model="draft.path" required spellcheck="false"
                  autocomplete="off" maxlength="4096" placeholder="Caminho da pasta no servidor">
                <button type="button" class="action browse" aria-haspopup="dialog" aria-label="Procurar pasta"
                  aria-controls="project-directory" title="Procurar pasta" @click="browse">
                  <FolderSearchIcon />
                </button>
              </div>
              <button type="button" class="action" @click="checkPath">Verificar pasta</button>
            </div>
          </div>
          <div class="editor-actions action-row">
            <button v-if="selected" type="button" class="action quiet danger" aria-haspopup="dialog" @click="ask('remove')">
              <DeleteIcon :size="16" /> Remover projeto
            </button>
            <button v-if="selected" type="button" class="action" @click="dirty ? ask('reload') : load(saved.id, true)">
              <RefreshCw :size="15" /> Recarregar
            </button>
            <button class="action primary" type="submit">Salvar</button>
          </div>
        </form>
      </div>
    </div>
    <FloatingNotice :message="error || notice" :error="!!error" @dismiss="clearMessage" />
  </div>
  <ServerFolderPicker ref="picker" @choose="draft.path = $event" />
  <dialog ref="confirmation" class="confirm" aria-labelledby="project-confirm-title">
    <h2 id="project-confirm-title">{{ action === 'remove' ? 'Remover projeto?' : action === 'reload' ? 'Recarregar projeto?' : 'Descartar alterações?' }}</h2>
    <p v-if="action === 'remove'">
      O projeto <strong>{{ saved.name }}</strong> será removido do catálogo. A pasta e seus arquivos serão mantidos.
      <template v-if="dirty">As alterações não salvas serão perdidas.</template>
    </p>
    <p v-else-if="action === 'reload'">
      Ao recarregar <strong>{{ saved.name }}</strong>, você perderá todas as alterações não salvas deste projeto.
    </p>
    <p v-else>As alterações não salvas deste projeto serão perdidas ao trocar de cadastro.</p>
    <footer>
      <button class="action" autofocus @click="confirmation?.close()">Cancelar</button>
      <button class="action" :class="action === 'reload' ? 'primary' : 'danger'" @click="confirm">
        {{ action === 'remove' ? 'Remover projeto' : action === 'reload' ? 'Recarregar' : 'Descartar' }}
      </button>
    </footer>
  </dialog>
</template>

<style scoped>
.settings-window .projects { grid-template-columns: minmax(13rem, 29%) minmax(0, 1fr); align-items: start }
.catalog, .editor { display: grid; gap: var(--space-4); grid-template-columns: minmax(0, 1fr) }
.catalog-title, .identity, .image-actions, .project-list button {
  display: flex; gap: var(--space-2); align-items: center;
}
.catalog-title span {
  padding: var(--space-half) var(--space-2); border-radius: 2rem;
  font-size: var(--font-size-xs); font-weight: 600; background: var(--hover); color: var(--sub);
}
.with-icon { display: block; position: relative }
.with-icon svg { position: absolute; top: 50%; transform: translateY(-50%); left: var(--space-3); color: var(--muted); pointer-events: none }
.with-icon input { padding-left: calc(var(--space-5) + 18px) }
.project-list { display: grid; gap: var(--space-1); grid-template-columns: minmax(0, 1fr) }
.project-list button {
  width: 100%; padding: var(--space-2-5); text-align: left; font-weight: 570; gap: var(--space-3);
  border: 1px solid transparent; border-radius: var(--radius-md);
}
.project-list button:hover { background: var(--hover) }
.project-list button[aria-pressed="true"] { background: var(--wash); border-color: var(--primary) }
.project-list button > span:last-of-type { flex: 1; overflow-wrap: anywhere }
.identity { gap: var(--space-4); padding-bottom: var(--space-4); border-bottom: 1px solid var(--line) }
.identity .project-avatar { width: calc(68 * var(--size-unit)); height: calc(68 * var(--size-unit)); font-size: var(--font-size-xl) }
.identity strong { font-weight: 550; color: var(--sub) }
.image-actions { margin-top: var(--space-1-5); gap: var(--space-1); font-size: var(--font-size-sm) }
.image-actions input[hidden] { display: none }
.image-actions button { min-height: var(--control-sm); padding-block: var(--space-1-5) }
.editor-actions { border-top: 1px solid var(--line); padding-top: var(--space-4) }
.directory-actions { display: flex; gap: var(--space-2); min-width: 0 }
.directory-field { display: flex; flex: 1; min-width: 0 }
.directory-field input { border-start-end-radius: 0; border-end-end-radius: 0 }
.directory-field input:focus { position: relative }
.directory-actions .action { flex: none; white-space: nowrap }
.directory-field .browse {
  width: calc(40 * var(--size-unit)); padding: 0; color: var(--sub);
  border-inline-start: 0; border-start-start-radius: 0; border-end-start-radius: 0;
}
.editor .field { grid-template-columns: minmax(0, 1fr) }
.compact { display: none }
@container stage (max-width: 36rem) {
  .directory-actions { flex-direction: column; align-items: flex-end }
  .directory-field { width: 100% }
  .editor-actions { gap: var(--space-1) }
  .editor-actions .action { padding-inline: var(--space-1-5) }
}
@container stage (max-width: 23rem) {
  .editor-actions .danger { margin-inline-start: auto }
}
@media (pointer: coarse) {
  .image-actions button, .directory-field .browse { min-height: 44px; min-width: 44px }
}
@container stage (max-width: 41rem) {
  .settings-window .projects { grid-template-columns: minmax(0, 1fr) }
  .catalog { display: none }
  .compact { display: flex; align-items: center; gap: var(--space-2) }
  .editor-actions { font-size: var(--font-size-sm) }
  .identity { gap: var(--space-3) }
  .identity .project-avatar { width: 54px; height: 54px }
}

</style>
