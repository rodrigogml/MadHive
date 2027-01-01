import { inject, ref, type InjectionKey } from 'vue'
import type { DocumentSession, EditScope, ProtectEdits } from '../documents/useDocumentWindows'
import { gitLocal, type GitResult } from './gitApi'

const gitKey: InjectionKey<ReturnType<typeof createGitWorkspace>> = Symbol('git-workspace')

/** As ações do painel e da margem do diff compartilham a mesma proteção das edições da sessão. */
export function createGitWorkspace(editor: DocumentSession, protect: ProtectEdits, projectKey: () => string,
  refreshFiles: () => void) {
  const busy = ref(false)

  function affectedBy(root: string, action: string, data: Record<string, unknown>): EditScope | undefined {
    const entire = ['branch-checkout', 'checkout', 'stash-push', 'stash-apply', 'stash-pop', 'integrate',
      'operation-continue', 'operation-abort', 'operation-skip', 'remote-clone'].includes(action)
      || (action === 'commit' && data.hooks === true)
    let paths: string[] = []
    if (action === 'restore') paths = data.paths as string[]
    if (action === 'restore-text' || action === 'clean' || action === 'conflict-resolve') paths = [data.path as string]
    if (action === 'ignore') paths = ['.gitignore']
    if (!entire && !paths.length) return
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

  return { busy, execute }
}

export { gitKey }

export function useGitWorkspace() {
  return inject(gitKey)!
}
