import { syntaxTree, syntaxTreeAvailable } from '@codemirror/language'
import { Annotation, EditorSelection, StateField, type EditorState, type StateCommand } from '@codemirror/state'
import type { SyntaxNode } from '@lezer/common'
import { bodyHeader, suites } from './analysis/codeBodies.ts'

const direction = Annotation.define<'expand' | 'shrink'>()

/** O histórico de escopo pertence ao documento e não altera o histórico de edições. */
export const editorScopes = StateField.define<readonly EditorSelection[]>({
  create: () => [],
  update(stack, tr) {
    if (tr.docChanged) return []
    const action = tr.annotation(direction)
    if (action === 'expand') return [...stack, tr.startState.selection]
    if (action === 'shrink') return stack.slice(0, -1)
    return tr.selection && !tr.selection.eq(tr.startState.selection) ? [] : stack
  },
})

/** O Lezer pode encerrar uma condição ou chamada incompleta com um nó de erro de comprimento zero. */
function unfinished(node: SyntaxNode | null) {
  while (node?.lastChild) node = node.lastChild
  return node?.type.isError
}

function complete(body: SyntaxNode) {
  if (unfinished(body.prevSibling)) return false
  if (body.firstChild?.name === '{') return body.lastChild?.name === '}'
  return body.firstChild?.name === ':' && !unfinished(body)
}

/** O corpo indentado de Python pode incluir a quebra que antecede a próxima instrução. */
function contentEnd(state: EditorState, node: SyntaxNode) {
  let end = node.to
  while (end > node.from && /\s/.test(state.sliceDoc(end - 1, end))) end--
  return end
}

/** Percorre apenas a cadeia de ancestrais do cursor e os ramos de cada declaração. */
function nextScope(state: EditorState) {
  const range = state.selection.main
  if (!syntaxTreeAvailable(state, range.to)) return
  const expands = (from: number, to: number) =>
    from <= range.from && to >= range.to && (from < range.from || to > range.to)
  const tree = syntaxTree(state)
  let start = tree.resolveInner(range.from, 1)
  if (range.empty) {
    const left = tree.resolveInner(range.from, -1)
    if (left.from >= start.from && left.to <= start.to) start = left
  }
  // Em Java, o token "else" de um "else if" pertence à condição externa.
  if (start.name === 'else' && start.nextSibling?.name.startsWith('If')) start = start.nextSibling

  for (let owner: SyntaxNode | null = start; owner; owner = owner.parent) {
    // Blocos locais sem cabeçalho também delimitam um escopo próprio.
    if ((owner.name === 'Block' || owner.name === 'CompoundStatement') && owner.parent
      && /^(Block|CompoundStatement|Script|Program|Template)$/.test(owner.parent.name)
      && complete(owner) && expands(owner.from, owner.to)) return EditorSelection.single(owner.from, owner.to)
    if (suites.has(owner.name) || owner.to < range.to) continue
    const statement = bodyHeader(owner)
    if (!statement) continue
    let hasBody = false
    for (let body = owner.firstChild; body; body = body.nextSibling) {
      if (!suites.has(body.name) || body.name === 'ObjectType') continue
      if (!complete(body)) return
      hasBody = true
      const { from } = bodyHeader(owner, body)!
      const to = contentEnd(state, body)
      if (expands(from, to)) return EditorSelection.single(from, to)
    }
    // Um else if aninhado forma uma cadeia única com o primeiro if.
    if (!hasBody || owner.prevSibling?.name === 'else') continue
    if (unfinished(owner)) return
    const to = contentEnd(state, owner)
    if (expands(statement.from, to)) return EditorSelection.single(statement.from, to)
  }
}

export function canExpandScope(state: EditorState) {
  return !!nextScope(state)
}

export function canShrinkScope(state: EditorState) {
  return state.field(editorScopes).length > 0
}

export const expandScope: StateCommand = ({ state, dispatch }) => {
  const selection = nextScope(state)
  if (!selection) return false
  dispatch(state.update({ selection, annotations: direction.of('expand'), scrollIntoView: true }))
  return true
}

export const shrinkScope: StateCommand = ({ state, dispatch }) => {
  const selection = state.field(editorScopes).at(-1)
  if (!selection) return false
  dispatch(state.update({ selection, annotations: direction.of('shrink'), scrollIntoView: true }))
  return true
}
