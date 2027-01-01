import type { DocumentComparison } from '../documents/useDocumentWindows'
import { gitQuery, type GitComparison } from './gitApi'

/** O servidor lê somente as versões do repositório. O rascunho é capturado no instante do clique. */
export async function readGitComparison(projectId: string, request: GitComparison,
  readDraft: (path: string) => string | undefined, signal: AbortSignal): Promise<DocumentComparison> {
  const { root, path, oldPath, from, to, fromLabel, toLabel } = request
  const inProject = (relative: string) => root ? root + '/' + relative : relative
  const beforeName = inProject(oldPath || path)
  const afterName = inProject(path)
  const snapshot = (version: string, name: string) => {
    if (version !== 'draft') return
    const text = readDraft(name)
    if (text === undefined) throw new Error('O rascunho não está mais disponível. Atualize a lista de alterações.')
    return { text }
  }
  const before = snapshot(from, beforeName)
  const after = snapshot(to, afterName)
  const content = await gitQuery(projectId, 'compare', {
    root, path, oldPath: oldPath || undefined, from: before ? 'empty' : from, to: after ? 'empty' : to,
  }, signal)
  signal.throwIfAborted()
  return {
    projectId, key: JSON.stringify(['git', root, oldPath || path, path, request.preparation?.source ?? from, to]),
    before: { ...(before ?? content.before), name: beforeName, label: fromLabel },
    after: { ...(after ?? content.after), name: afterName, label: toLabel },
  }
}
