import type { Parser, SyntaxNode, Tree } from '@lezer/common'
import { parser as cpp } from '@lezer/cpp'
import { parser as java } from '@lezer/java'
import { parser as javascript } from '@lezer/javascript'
import { parser as php } from '@lezer/php'
import { parser as python } from '@lezer/python'
import { parser as rust } from '@lezer/rust'
import { createLayout } from './layout.ts'
import type { Analysis, LayoutEdit, OutlineItem } from './types'

const parsers = new Map<string, Parser>([
  ['javascript', javascript], ['typescript', javascript.configure({ dialect: 'ts' })],
  ['jsx', javascript.configure({ dialect: 'jsx' })], ['tsx', javascript.configure({ dialect: 'ts jsx' })],
  ['cpp', cpp], ['java', java], ['php', php], ['python', python], ['rust', rust],
])

export function codeParser(language: string): Parser {
  const parser = parsers.get(language)
  if (!parser) throw new Error('Esta linguagem não tem formatador. Consulte o Raw.')
  return parser
}

const invalid = new Error('A sintaxe está incompleta ou não é reconhecida. Consulte o Raw.')
const limit = new RangeError('O código excede o limite de estrutura ou formatação. Consulte o Raw.')
const suites = new Set(('Block Body ColonBlock ClassBody ConstructorBody InterfaceBody RecordBody SwitchBlock SwitchBody '
  + 'EnumBody DeclarationList ObjectType CompoundStatement FieldDeclarationList MatchBlock EnumVariantList').split(' '))
const collections = new Set(('ArrayExpression ArrayInitializer DictionaryExpression ObjectExpression SetExpression '
  + 'InitializerList FieldInitializerList ValueList').split(' '))
const conditions = new Set(['IfStatement', 'WhileStatement', 'DoStatement', 'ForStatement', 'ForeachStatement'])
const branches = new Set(['if', 'else', 'elseif', 'elif', 'for', 'foreach', 'while', 'try', 'catch', 'except', 'finally'])
const functions = new Set(('FunctionDeclaration FunctionDefinition FunctionExpression ArrowFunction FunctionItem '
  + 'LambdaExpression ClosureExpression MethodDeclaration ConstructorDeclaration CompactConstructorDeclaration Property').split(' '))
const comments = new Set(['Comment', 'BlockComment', 'LineComment'])
const opaque = new Set(('String StringLiteral CharLiteral CharacterLiteral TemplateString TemplateType FormatString '
  + 'RawString HeredocString ShellExpression RegExp TextBlock JSXElement TextInterpolation PreprocDirective '
  + 'Macro MacroInvocation MacroDefinition Hashbang Shebang').split(' '))

/** O Lezer PHP conhece readonly em propriedades, mas marca o modificador de classe do PHP 8.2 como erro. */
function readOnlyClass(node: SyntaxNode) {
  if (node.firstChild?.name !== 'readonly' || node.firstChild.to !== node.to || node.firstChild.from !== node.from) return false
  return node.nextSibling?.name === 'ClassDeclaration' || node.parent?.name === 'ClassDeclaration'
    && node.nextSibling?.name === 'class' && (node.prevSibling?.name === 'final' || node.prevSibling?.name === 'abstract')
}

function validate(tree: Tree, language: string) {
  let depth = 0
  tree.iterate({
    enter(node) {
      if (node.type.isError && !(language === 'php' && readOnlyClass(node.node))) throw invalid
      if (++depth > 100) throw limit
    },
    leave() { depth-- },
  })
}

/** Limita também o trecho inspecionado para compor o título de uma declaração muito extensa. */
function title(text: string, from: number, to: number) {
  const header = text.slice(from, Math.min(from + 180, to)).trim().replace(/\s+/g, ' ')
    .replace(/^(if|else if|elseif|while|for|foreach|switch|catch)\s*\(\s*/, '$1 (').replace(/\s+\)$/, ')')
  return header.length > 90 ? header.slice(0, 89) + '…' : header
}

function declarationStart(node: SyntaxNode) {
  const owner = node.parent
  if (owner && ['VariableDeclaration', 'AssignmentExpression', 'Property', 'LetDeclaration', 'VariableDeclarator'].includes(owner.name)
    && !owner.getChild(',')) return owner.from
  return node.from
}

/** Delimita cada ramo pelo próprio corpo. O intervalo de um if termina antes do else correspondente. */
function bodyItem(text: string, body: SyntaxNode, owner: SyntaxNode): OutlineItem | undefined {
  const brace = body.firstChild?.name === '{' && body.lastChild?.name === '}'
  const colon = body.firstChild?.name === ':'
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
    for (let previous = body.prevSibling; previous; previous = previous.prevSibling) {
      if (!branches.has(previous.name)) continue
      from = previous.from
      kind = previous.name
      if (kind === 'if' && owner.prevSibling?.name === 'else') {
        from = owner.prevSibling.from
        kind = 'elseif'
      }
      break
    }
  } else if (body.name !== 'ObjectType') {
    return
  } else {
    from = body.from
    kind = 'type'
  }

  let to = body.to
  while (to > body.from && /\s/.test(text[to - 1])) to--
  const label = title(text, from, body.from) || 'Tipo'
  const item: OutlineItem = { from, to, label, kind }
  const foldFrom = brace || colon ? body.firstChild!.to : body.from
  const foldTo = brace ? body.lastChild!.from : to
  if (foldTo > foldFrom) Object.assign(item, { foldFrom, foldTo })
  return item
}

function outlineItem(text: string, node: SyntaxNode, parent: SyntaxNode): OutlineItem | undefined {
  const { from, to, name } = node
  if (name === 'BlockComment' && to - from > 4) {
    return { from, to, kind: 'comment', label: title(text, from, to), foldFrom: from + 2, foldTo: to - 2 }
  }
  if (name === 'LineComment' || name === 'Comment') {
    if (node.prevSibling?.name === name) return
    let last = node
    while (last.nextSibling?.name === name) last = last.nextSibling
    if (last.to > to) return { from, to: last.to, label: title(text, from, to), kind: 'comment', foldFrom: to, foldTo: last.to }
  }
  if (collections.has(name)) {
    const open = name === 'ArrayExpression' && node.firstChild?.name === 'array' ? node.getChild('ValueList') : node
    if (!open || (name === 'ValueList' && parent.name === 'ArrayExpression')) return
    const foldFrom = open.firstChild?.to
    const foldTo = open.lastChild?.from
    if (foldFrom === undefined || foldTo === undefined || foldFrom >= foldTo) return
    const array = text[open.from] !== '{' || name === 'ArrayInitializer'
    const label = title(text, declarationStart(node), from) || (array ? 'Lista' : 'Objeto')
    return { from, to, label, kind: array ? 'array' : 'object', foldFrom, foldTo }
  }
  if (name === 'ArrowFunction' && !node.getChild('Block')) {
    const start = declarationStart(node)
    const arrow = node.getChild('Arrow') ?? node.getChild('=>')
    if (arrow) return { from: start, to, label: title(text, start, arrow.to), kind: 'function', foldFrom: arrow.to, foldTo: to }
  }
  if (suites.has(name) || (conditions.has(parent.name) && name.endsWith('Statement')
      && !(name === 'IfStatement' && node.prevSibling?.name === 'else'))) {
    return bodyItem(text, node, parent)
  }
}

type Condition = 'short' | 'long' | undefined
const adjacent = new Set(['.', '?.', '::', '->', '?->', '\\'])
const parameters = new Set(['ArgList', 'ArgumentList', 'FormalParameters', 'ParameterList', 'ParamList', 'RecordHeader'])
const operators = /^(?:LogicOp|BitOp|ArithOp|CompareOp|AssignOp|Equals|UpdateOp|ConcatOp|Arrow|=|=>)$/
const caseLabels = new Set(['CaseLabel', 'DefaultLabel', 'SwitchLabel'])
const switchBodies = new Set(['SwitchBody', 'SwitchBlock'])

/** Espaçamento entre nós irmãos. Comentários, strings e o conteúdo de JSX e macros são indivisíveis. */
function inlineSpace(parent: string, left: string, right: string, gap: string, language: string) {
  if ([')', ']', '}', ',', ';', 'Body', 'ColonBlock'].includes(right) || ['(', '[', '{', '...', 'Spread', '@'].includes(left)) return ''
  if (right === ':' && !['ConditionalExpression', 'TernaryExpression'].includes(parent)) return ''
  if (left === ',' || left === ';' || left === ':') return ' '
  if (parent === 'UnaryExpression' && right === 'UnaryExpression') return gap ? ' ' : ''
  if (parent === 'UnaryExpression' && ['LogicOp', 'ArithOp', 'BitOp', 'ControlOp'].includes(left)) return ''
  if (parent === 'PostfixExpression' || parent === 'UpdateExpression' || parent === 'OptionalType') return ''
  if (language === 'python' && ['ParamList', 'ArgList'].includes(parent) && (left === 'AssignOp' || right === 'AssignOp')) return ''
  if (language === 'rust' && (left === '->' || right === '->')) return ' '
  if (operators.test(left) || operators.test(right)) return ' '
  if (adjacent.has(left) || adjacent.has(right)) return ''
  if (left === 'async' && parent === 'ArrowFunction') return ' '
  if (parameters.has(right) && left !== 'function') return ''
  if (['TypeArgList', 'TypeParamList', 'TypeParameters', 'TypeArguments', 'TypeAnnotation', 'Optional', '['].includes(right)) return ''
  if (['TypeArgList', 'TypeParamList', 'TemplateParameterList'].includes(parent) && (left === '<' || right === '>')) return ''
  if (suites.has(right) || branches.has(left) || branches.has(right) || ['CatchClause', 'FinallyClause'].includes(right)
    || conditions.has(parent) && right.endsWith('Statement')
    || ['return', 'throw', 'switch', 'echo', 'yield', 'new', 'await'].includes(left)) return ' '
  return gap ? ' ' : ''
}

/**
 * Reutiliza a árvore do realce para a mesma fonte, exceto em arquivos com BOM. Depois
 * do recuo e do ajuste de condições, verifica se a estrutura sintática foi preservada.
 */
export function analyzeCode(text: string, language: string, highlighted?: Tree): Analysis {
  if (text.length > 512 * 1024) throw limit
  const parser = codeParser(language)
  const bom = text.startsWith('\uFEFF') ? 1 : 0
  const input = text.slice(bom)
  const tree = !bom && highlighted ? highlighted : parser.parse(input)
  validate(tree, language)
  const blocks: OutlineItem[] = []
  const edits: LayoutEdit[] = []
  const pythonCode = language === 'python'
  const indent = ['javascript', 'typescript', 'jsx', 'tsx'].includes(language) ? '  ' : '    '
  const line = (level: number) => '\n' + indent.repeat(level)

  function edit(from: number, to: number, insert: string) {
    if (insert === input.slice(from, to)) return
    if (edits.length >= 60_000) throw limit
    edits.push({ from: from + bom, to: to + bom, insert })
  }

  /** Mede a versão compacta para que a decisão de quebrar linhas não dependa dos espaços originais. */
  function fitsLine(node: SyntaxNode, available: number) {
    function measure(part: SyntaxNode) {
      if (opaque.has(part.name) || !part.firstChild) {
        available -= part.to - part.from
        return
      }
      let previous: SyntaxNode | null = null
      for (let child: SyntaxNode | null = part.firstChild; child && available >= 0; child = child.nextSibling) {
        if (previous) {
          const gap = input.slice(previous.to, child.from)
          available -= /[^ \t\r\n]/.test(gap) ? gap.length : inlineSpace(part.name, previous.name, child.name, gap, language).length
        }
        measure(child)
        previous = child
      }
    }
    measure(node)
    return available >= 0
  }

  function visit(node: SyntaxNode, parent: SyntaxNode | null, depth: number, condition?: Condition) {
    const { name } = node
    if (parent) {
      const item = outlineItem(input, node, parent)
      if (item) {
        if (blocks.length >= 4000) throw limit
        if (bom) {
          item.from++
          item.to++
          if (item.foldFrom !== undefined) item.foldFrom++
          if (item.foldTo !== undefined) item.foldTo++
        }
        blocks.push(item)
      }
    }
    if (opaque.has(name) || !node.firstChild) return

    const group = parent && conditions.has(parent.name) && ['ParenthesizedExpression', 'ConditionClause', 'ForSpec'].includes(name)
    const collection = collections.has(name) && ['[', '{', '('].includes(node.firstChild.name)
    const wide = !pythonCode && (group || collection) && !fitsLine(node, 90 - indent.length * depth - (group ? 5 : 0))
    if (group) condition = wide ? 'long' : 'short'
    const vertical = !pythonCode && (suites.has(name) || (collection && (wide || name === 'ObjectExpression')) || (group && wide))
    const root = !parent
    const open = node.firstChild
    const close = node.lastChild!
    const delimited = vertical && ['(', '[', '{'].includes(open.name)
    const inner = depth + (vertical ? 1 : 0)
    function levelOf(child: SyntaxNode) {
      if (switchBodies.has(name) && !caseLabels.has(child.name) && !['{', '}', ':'].includes(child.name)) return inner + 1
      if (conditions.has(name) && child.name.endsWith('Statement') && !suites.has(child.name)
        && !(child.name === 'IfStatement' && child.prevSibling?.name === 'else')) return inner + 1
      return inner
    }

    function space(left: SyntaxNode, right: SyntaxNode) {
      const from = left.to
      const to = right.from
      const gap = input.slice(from, to)
      if (from > to || left.name === 'PreprocDirective' || right.name === 'TextInterpolation') return
      if (left.name === 'TextInterpolation' && input.slice(from - 5, from).toLowerCase() !== '<?php') return
      const opening = delimited && left.from === open.from
      const closing = delimited && right.to === close.to
      const level = closing ? depth : levelOf(right)
      // Algumas pontuações anônimas de C++ ficam entre os nós, sem um token próprio.
      if (/[^ \t\r\n]/.test(gap)) {
        if (language === 'cpp' && /^[ \t\r\n]*[=;][ \t\r\n]*$/.test(gap)) {
          const operator = from + gap.search(/[=;]/)
          const terminal = input[operator] === ';'
          edit(from, operator, terminal ? '' : ' ')
          edit(operator + 1, to, terminal && (root || vertical) ? line(level) : ' ')
        }
        return
      }
      const newline = /[\r\n]/.test(gap)
      if (pythonCode && (newline || left.name === 'Body' || /[\r\n]/.test(input[from - 1]))) return
      let insert: string
      if (opening && closing) insert = ''
      else if (opening || closing) insert = line(level)
      else if (left.type.isError && language === 'php' && readOnlyClass(left)) insert = ' '
      else if (comments.has(left.name) || comments.has(right.name)) {
        if (pythonCode) return
        insert = newline || left.name === 'LineComment' ? line(level) : ' '
      } else if (root || (vertical && !group) || name === 'EnumBodyDeclarations') {
        insert = [',', ';', ':', 'EnumBodyDeclarations'].includes(right.name) ? '' : line(level)
      } else if ((name === 'ForSpec' || name === 'ForStatement') && input[from - 1] === ';' && ![';', ')'].includes(right.name)) {
        insert = ' '
      } else if (condition === 'long' && left.name === 'LogicOp' && ['&&', '||'].includes(input.slice(left.from, left.to))) {
        insert = line(level)
      } else if (newline && !condition && !suites.has(right.name) && !(suites.has(left.name) && branches.has(right.name))) {
        insert = line(level)
      } else {
        insert = inlineSpace(name, left.name, right.name, gap, language)
      }
      edit(from, to, insert)
    }

    let previous: SyntaxNode | null = null
    for (let child: SyntaxNode | null = open; child; child = child.nextSibling) {
      if (previous) space(previous, child)
      visit(child, node, levelOf(child), condition)
      previous = child
    }
  }

  visit(tree.topNode, null, 0)
  if (edits.length) {
    const formatted = createLayout(text, edits).text
    const result = parser.parse(formatted.slice(bom))
    validate(result, language)
    if (result.toString() !== tree.toString()) throw invalid
  }
  return { blocks, edits }
}
