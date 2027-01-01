<script setup lang="ts">
import { computed, nextTick, ref, shallowRef } from 'vue'
import type { GitPanelContext } from './gitPanel'
import { useGitWorkspace } from './gitWorkspace'
import { useDiskReview } from './useGitRequest'
import { readProjectShareFile } from '../workspace/projectFilesApi'

const props = defineProps<{ projectId: string; repo?: GitPanelContext }>()
const emit = defineEmits<{ created: [root: string] }>()
const local = useGitWorkspace()
const { review, version, loading, error: diskError, cancel } = useDiskReview()
const titles = { init: 'Inicializar repositório', clone: 'Clonar repositório', ignore: 'Regras do .gitignore', untrack: 'Parar de rastrear', clean: 'Excluir arquivo não rastreado' }
type Action = keyof typeof titles
type IgnorePreview = { original: string | null; text: string }
const dialog = ref<HTMLDialogElement>()
const repo = shallowRef<GitPanelContext>()
const action = ref<Action>('init')
const path = ref('')
const branch = ref('main')
const url = ref('')
const depth = ref<number | ''>('')
const partial = ref(false)
const rules = ref('')
const preview = shallowRef<IgnorePreview>()
const working = ref(false)
const failed = ref('')
const copied = ref(false)
const models = { 'Node.js': 'node_modules/\ndist/\n*.log', 'PHP': 'vendor/\n.phpunit.cache/\n.env', 'Java': 'target/\n*.class\n.gradle/', 'IDE': '.idea/\n.vscode/\n*.swp' }
const submitLabel = computed(() => {
  if (action.value === 'ignore') return preview.value ? 'Gravar regras' : 'Revisar regras'
  return action.value === 'clean' ? 'Excluir do disco' : titles[action.value]
})

function show(next: Action, target: string) {
  if (working.value || dialog.value?.open) return
  repo.value = props.repo
  action.value = next
  path.value = target
  branch.value = 'main'
  url.value = ''
  depth.value = ''
  partial.value = false
  preview.value = undefined
  failed.value = ''
  copied.value = false
  if (next === 'clean' && repo.value) review(repo.value, [target])
  rules.value = next === 'ignore' && target ? '/' + [...target].map(c => '*?[]!# \\'.includes(c) ? '\\' + c : c).join('') : ''
  nextTick(() => dialog.value?.showModal())
}

async function backup() {
  if (!repo.value || working.value) return
  working.value = true
  failed.value = ''
  try {
    const full = [repo.value.status.root, path.value].filter(Boolean).join('/')
    const name = full.split('/').pop()!
    const file = await readProjectShareFile(props.projectId, full.slice(0, -(name.length + 1)), name, new AbortController().signal)
    const link = document.createElement('a')
    link.href = URL.createObjectURL(file)
    link.download = name
    link.click()
    setTimeout(() => URL.revokeObjectURL(link.href), 60000)
    copied.value = true
  } catch (error) {
    failed.value = error instanceof Error ? error.message : 'Não foi possível baixar a cópia.'
  } finally {
    working.value = false
  }
}

async function submit() {
  if (working.value || (action.value === 'clean' && !version.value)) return
  working.value = true
  failed.value = ''
  try {
    if (action.value === 'clone' || action.value === 'init') {
      const root = path.value.replaceAll('\\', '/')
      if (action.value === 'clone') await local.execute(props.projectId, root, '', 'remote-clone', {
        url: url.value, confirmed: true, depth: depth.value || undefined, partial: partial.value || undefined,
      })
      else await local.execute(props.projectId, root, '', 'init', { branch: branch.value, confirmed: true })
      emit('created', root)
    } else if (repo.value) {
      if (action.value === 'ignore') {
        if (!preview.value) {
          preview.value = await repo.value.query<IgnorePreview>('ignore-preview', { rules: rules.value })
          return
        }
        await repo.value.run('ignore', { original: preview.value.original, rules: rules.value, confirmed: true })
      } else await repo.value.run(action.value, {
        path: path.value, confirmed: true, ...(action.value === 'clean' && { diskVersion: version.value }),
      })
    }
    dialog.value?.close()
  } catch (error) {
    failed.value = error instanceof Error ? error.message : 'Não foi possível concluir a operação.'
  } finally {
    working.value = false
  }
}
defineExpose({ show })
</script>

<template>
  <dialog ref="dialog" aria-labelledby="git-maintenance-title" @keydown.esc.stop @cancel="working && $event.preventDefault()" @close="cancel">
    <form @submit.prevent="submit">
      <h3 id="git-maintenance-title">{{ titles[action] }}</h3>
      <template v-if="action === 'clone' || action === 'init'">
        <label v-if="action === 'clone'">Origem do clone<input v-model.trim="url" placeholder="HTTPS, SSH ou pasta do projeto" maxlength="4096" required /></label>
        <label>Pasta relativa ao projeto<input v-model="path" placeholder="Raiz do projeto" maxlength="4096" /></label>
        <template v-if="action === 'clone'">
          <p>Escolha uma pasta vazia já existente. Use um endereço sem senhas ou tokens.</p>
          <label>Profundidade do histórico
            <input v-model.number="depth" type="number" min="1" max="100000" step="1" placeholder="Histórico completo" />
          </label>
          <label class="clone-partial"><input v-model="partial" type="checkbox" />Clone parcial</label>
          <p v-if="partial">Baixa o conteúdo da revisão atual. As versões antigas podem exigir uma busca explícita. O servidor de origem pode enviar a cópia completa.</p>
        </template>
        <template v-else>
          <label>Branch inicial<input v-model="branch" required maxlength="200" /></label>
          <p>O Git usará a pasta existente. Os arquivos continuarão no disco, sem preparo ou commit automático.</p>
        </template>
      </template>
      <template v-else-if="action === 'ignore'">
        <template v-if="!preview">
          <div class="models">
            <button v-for="(value, key) in models" :key="key" type="button" @click="rules = [rules, value].filter(Boolean).join('\n')">{{ key }}</button>
          </div>
          <label>Novas regras, uma por linha<textarea v-model="rules" required rows="6" spellcheck="false" /></label>
        </template>
        <template v-else>
          <strong>Prévia do .gitignore</strong><pre>{{ preview.text }}</pre>
          <button type="button" @click="preview = undefined">Editar regras</button>
        </template>
        <p>As regras serão acrescentadas à raiz do repositório. Arquivos já rastreados continuam no índice.</p>
      </template>
      <template v-else>
        <strong>{{ path }}</strong>
        <p v-if="action === 'untrack'">O arquivo permanece no disco. A remoção do controle de versão entrará no próximo commit.</p>
        <template v-else>
          <p>O Git não tem uma versão deste arquivo para recuperar. A exclusão no disco é permanente.</p>
          <button type="button" :disabled="working" @click="backup">Baixar cópia de segurança</button>
          <p v-if="copied" role="status">Confira a cópia na pasta de downloads antes de excluir.</p>
        </template>
      </template>
      <p v-if="loading" role="status">Conferindo o destino…</p>
      <p v-if="failed || diskError" role="alert">{{ failed || diskError }}</p>
      <footer>
        <button type="button" :disabled="working" @click="dialog?.close()">Cancelar</button>
        <button type="submit" :class="{ danger: action === 'clean' }" :disabled="working || (action === 'clean' && !version)">
          {{ working ? 'Aguarde…' : submitLabel }}
        </button>
      </footer>
    </form>
  </dialog>
</template>

<style scoped>
dialog {
  margin: auto; width: min(30rem, calc(100vw - 2rem)); max-height: 90dvh; color: var(--text); background: var(--paper);
  border: 1px solid var(--edge); border-radius: var(--radius-md); box-shadow: var(--shadow-float);
}
dialog::backdrop { background: var(--backdrop) }
form { display: grid; gap: var(--space-3); padding: var(--space-4); font-size: var(--font-size-sm); overflow-wrap: anywhere }
label { display: grid; min-width: 0; gap: var(--space-1) }
.clone-partial { display: flex; align-items: center; gap: var(--space-2) }
.clone-partial input { accent-color: var(--accent) }
p { color: var(--sub) }
textarea, pre { font: var(--font-size-xs) var(--mono); white-space: pre-wrap; overflow: auto; max-height: 45dvh; padding: var(--space-2); background: var(--field); border: 1px solid var(--edge); color: var(--text) }
.models, footer { display: flex; gap: var(--space-2); flex-wrap: wrap }
footer { justify-content: end }
button { min-height: var(--git-control); background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-sm); padding-inline: var(--space-2) }
button:hover { background: var(--hover) }
button[type=submit] { background: var(--primary); color: var(--on-primary); font-weight: 650 }
button.danger, [role=alert] { color: var(--red); background: var(--error-bg) }
</style>
