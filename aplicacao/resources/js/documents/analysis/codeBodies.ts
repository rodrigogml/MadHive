import type { SyntaxNode } from '@lezer/common'

export const suites = new Set(('Block Body ColonBlock ClassBody ConstructorBody InterfaceBody RecordBody SwitchBlock SwitchBody '
  + 'EnumBody DeclarationList ObjectType CompoundStatement FieldDeclarationList MatchBlock EnumVariantList').split(' '))
export const branches = new Set(['if', 'else', 'elseif', 'elif', 'for', 'foreach', 'while', 'try', 'catch', 'except', 'finally'])
const functions = new Set(('FunctionDeclaration FunctionDefinition FunctionExpression ArrowFunction FunctionItem '
  + 'LambdaExpression ClosureExpression MethodDeclaration ConstructorDeclaration CompactConstructorDeclaration Property').split(' '))

/** O Lezer PHP conhece readonly em propriedades, mas marca o modificador de classe do PHP 8.2 como erro. */
export function readOnlyClass(node: SyntaxNode) {
  if (node.firstChild?.name !== 'readonly' || node.firstChild.to !== node.to || node.firstChild.from !== node.from) return false
  return node.nextSibling?.name === 'ClassDeclaration' || node.parent?.name === 'ClassDeclaration'
    && node.nextSibling?.name === 'class' && (node.prevSibling?.name === 'final' || node.prevSibling?.name === 'abstract')
}

export function declarationStart(node: SyntaxNode) {
  const owner = node.parent
  if (owner && ['VariableDeclaration', 'AssignmentExpression', 'Property', 'LetDeclaration', 'VariableDeclarator'].includes(owner.name)
    && !owner.getChild(',')) return owner.from
  return node.from
}

/** O leitor e o editor usam o mesmo cabeçalho. Com o corpo, o início acompanha o ramo de if, else ou elif. */
export function bodyHeader(owner: SyntaxNode, body?: SyntaxNode) {
  let from = owner.from
  let kind = 'block'
  if (functions.has(owner.name)) {
    kind = /Method|Constructor|Property/.test(owner.name) ? 'method' : 'function'
    from = declarationStart(owner)
  } else if (/^(Class|Interface|Struct|Trait|Enum|Record|Impl|TypeAlias)/.test(owner.name)) {
    kind = owner.name.startsWith('Class') ? 'class' : 'type'
    if (owner.prevSibling?.type.isError && readOnlyClass(owner.prevSibling)) from = owner.prevSibling.from
  } else if (owner.name.startsWith('Namespace')) {
    kind = 'namespace'
  } else if (/^(Switch|Match)/.test(owner.name)) {
    kind = 'switch'
  } else if (/^(If|While|Do|Loop|For|EnhancedFor|Try|With|Catch|Finally|Synchronized)/.test(owner.name)) {
    for (let previous = body?.prevSibling; previous; previous = previous.prevSibling) {
      if (!branches.has(previous.name)) continue
      from = previous.from
      kind = previous.name
      if (kind === 'if' && owner.prevSibling?.name === 'else') {
        from = owner.prevSibling.from
        kind = 'elseif'
      }
      break
    }
  } else if (body?.name !== 'ObjectType') {
    return
  } else {
    from = body.from
    kind = 'type'
  }
  return { from, kind }
}
