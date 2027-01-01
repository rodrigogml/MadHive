import { inject, ref, type InjectionKey } from 'vue'
import type { DocumentSession, EditScope, ProtectEdits } from '../documents/useDocumentWindows'
import { gitLocal, type GitResult } from './gitApi'
import type { HistorySelection } from './gitPanel'

export type FileHistory = Pick<HistorySelection, 'line' | 'endLine' | 'blame'> & { path: string; folder?: boolean }

const gitKey: InjectionKey<ReturnType<typeof createGitWorkspace>> = Symbol('git-workspace')

/** As ações do painel e da margem do diff compartilham a mesma proteção das edições da sessão. */
export function createGitWorkspace(editor: DocumentSession, protect: ProtectEdits, projectKey: () => string,
  refreshFiles: () => void, investigate: (request: FileHistory) => void) {
  const busy = ref(false)

  function affectedBy(root: string, action: string, data: Record<string, unknown>): EditScope | undefined {
    const entire = ['branch-checkout', 'checkout', 'stash-push', 'stash-apply', 'stash-pop', 'integrate',
      'operation-continue', 'operation-abort', 'operation-skip', 'remote-clone', 'recovery-apply', 'stash-branch',
      'stack-update', 'remote-module-init', 'sparse-apply', 'worktree-create', 'worktree-remove'].includes(action)
      || (action === 'commit' && data.hooks === true)
    let paths: string[] = []
    if (['restore', 'patch-apply', 'version-recover'].includes(action)) paths = data.paths as string[] ?? []
    if (action === 'restore-text' || action === 'clean' || action === 'conflict-resolve') paths = [data.path as string]
    if (action === 'ignore') paths = ['.gitignore']
    if (action === 'large-checkout' || action === 'large-collapse') paths = [String(data.path)]
    if (!entire && !paths.length) return
    if (action === 'worktree-create' || action === 'worktree-remove') root = String(data.target)
    const prefix = root ? root + '/' : ''
    return doc => {
      if (doc.untitled) return false
      if (doc.comparison) return entire && doc.comparison.conflict?.root === root
      const full = doc.path ? doc.path + '/' + doc.name : doc.name
      return full.startsWith(prefix) && (entire || paths.includes(full.slice(prefix.length)))
    }
  }

  function reload(scope: EditScope) {
    for (const [id, doc] of editor.documents) {
      const edit = editor.edits.get(id)
      if (doc.comparison || !scope(doc, id) || edit?.dirty || edit?.saving) continue
      editor.initial.delete(id)
      editor.edits.delete(id)
      editor.documents.set(id, { ...doc, readerKey: (doc.readerKey ?? 0) + 1 })
    }
    refreshFiles()
  }

  async function execute<T = GitResult>(project: string, root: string, version: string, action: string,
    data: Record<string, unknown> = {}): Promise<T> {
    if (busy.value) throw new Error('Aguarde a operação Git em andamento.')
    const key = projectKey()
    const scope = affectedBy(root, action, data)
    busy.value = true
    try {
      if (scope) {
        if (editor.saving.value) throw new Error('Aguarde o salvamento antes de alterar o disco.')
        if (editor.editedTabs(scope).some(tab => tab.edit.dirty)) {
          const confirmed = await protect('revisar os arquivos antes da operação Git', scope)
          throw new Error(confirmed
            ? 'Confira os arquivos e confirme novamente a operação Git.'
            : 'Operação cancelada. O Git não alterou os arquivos.')
        }
      }
      const result = await gitLocal<T>(project, action, root, version, data)
      if (key !== projectKey()) throw new Error('O projeto ativo mudou. Atualize ao retornar.')
      if (scope) reload(scope)
      return result
    } finally {
      busy.value = false
    }
  }

  return { busy, execute, investigate }
}

export { gitKey }

export function useGitWorkspace() {
  return inject(gitKey)!
}
