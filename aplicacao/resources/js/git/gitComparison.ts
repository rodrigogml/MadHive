import type { DocumentComparison } from '../documents/useDocumentWindows'
import { gitLocal, gitQuery, type GitComparison, type GitContents } from './gitApi'
import { fixed } from './gitReview'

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
  const input = {
    root, path, oldPath: oldPath || undefined, from: before ? 'empty' : from, to: after ? 'empty' : to,
  }
  const content = from.startsWith('worktree:') || to.startsWith('worktree:')
    ? await gitLocal<GitContents>(projectId, 'review-pair', root, '', input, signal)
    : await gitQuery(projectId, 'compare', input, signal)
  signal.throwIfAborted()
  const key = JSON.stringify(['git', root, oldPath || path, path, request.preparation?.source ?? from, to])
  const authorized = content.external && !before && !after && content.before.text !== null && content.after.text !== null
  return {
    projectId, key,
    positionKey: fixed(from) && fixed(to) ? 'madhive.git.position.' + projectId + '.' + key : undefined,
    external: !authorized ? undefined : async signal => {
      const result = await gitLocal<GitContents & { output: string }>(projectId, 'review-external', root, '', input, signal)
      if (result.before.text !== content.before.text || result.after.text !== content.after.text) {
        throw new Error('As versões mudaram. Reabra a comparação.')
      }
      return result.output
    },
    before: { ...(before ?? content.before), name: beforeName, label: fromLabel },
    after: { ...(after ?? content.after), name: afterName, label: toLabel },
  }
}
