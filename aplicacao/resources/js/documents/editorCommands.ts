import { countColumn, type EditorState } from '@codemirror/state'
import type { Command, KeyBinding } from '@codemirror/view'
import {
  cursorMatchingBracket, redo, redoDepth, selectParentSyntax, toggleComment, toggleTabFocusMode, undo, undoDepth,
} from '@codemirror/commands'
import { foldAll, unfoldAll, language } from '@codemirror/language'
import { canExpandScope, canShrinkScope, expandScope, shrinkScope } from './editorScopes.ts'
import { convertIndentation, indentBackward, indentForward } from './editorIndentation.ts'
import { editorLineEnding } from './editorLineEndings.ts'
import {
  copyLineDown, copyLineUp, deleteLine, duplicateSelection, insertLineAbove, insertLineBelow, joinLines,
  moveLineDown, moveLineUp, selectLine,
} from './editorLines.ts'
import type { KeyProfile } from './editorPreferences.ts'

export type EditorCommand = {
  label: string
  key?: string
  run: Command
  available?: (state: EditorState) => boolean
}

const hasLanguage = (state: EditorState) => !!state.facet(language)

export function editorCommands(profile: KeyProfile, mac = false): EditorCommand[] {
  const mod = mac ? 'Meta' : 'Ctrl'
  const scope = profile === 'blocks' ? 'Alt-Shift' : mod + '-Alt'
  const copy = profile === 'blocks' ? mod + '-Alt' : 'Alt-Shift'
  return [
    { label: 'Ampliar escopo', key: scope + '-ArrowUp', run: expandScope, available: canExpandScope },
    { label: 'Reduzir escopo', key: scope + '-ArrowDown', run: shrinkScope, available: canShrinkScope },
    { label: 'Selecionar linha', key: mac ? 'Ctrl-l' : 'Alt-l', run: selectLine },
    { label: 'Mover linhas para cima', key: 'Alt-ArrowUp', run: moveLineUp },
    { label: 'Mover linhas para baixo', key: 'Alt-ArrowDown', run: moveLineDown },
    { label: 'Duplicar linhas acima', key: copy + '-ArrowUp', run: copyLineUp },
    { label: 'Duplicar linhas abaixo', key: copy + '-ArrowDown', run: copyLineDown },
    { label: 'Duplicar seleção', key: 'Alt-Shift-d', run: duplicateSelection, available: state => !state.selection.main.empty },
    { label: 'Inserir linha acima', key: mod + '-Shift-Enter', run: insertLineAbove },
    { label: 'Inserir linha abaixo', key: mod + '-Enter', run: insertLineBelow },
    { label: 'Juntar linhas', key: 'Alt-j', run: joinLines },
    { label: 'Excluir linhas', key: mod + '-Shift-k', run: deleteLine },
    { label: 'Aumentar recuo', key: 'Tab', run: indentForward },
    { label: 'Diminuir recuo', key: 'Shift-Tab', run: indentBackward },
    { label: 'Converter recuos do arquivo', run: convertIndentation },
    { label: 'Alternar navegação com Tab', key: mac ? 'Alt-Shift-m' : 'Ctrl-m', run: toggleTabFocusMode },
    { label: 'Comentar ou descomentar', key: mod + '-/', run: toggleComment, available: hasLanguage },
    { label: 'Ampliar seleção por expressão', key: mod + '-i', run: selectParentSyntax, available: hasLanguage },
    { label: 'Ir ao delimitador correspondente', key: mod + '-Shift-\\', run: cursorMatchingBracket },
    { label: 'Recolher todos os blocos', run: foldAll, available: hasLanguage },
    { label: 'Expandir todos os blocos', run: unfoldAll, available: hasLanguage },
    { label: 'Desfazer', key: mod + '-z', run: undo, available: state => undoDepth(state) > 0 },
    { label: 'Refazer', key: mod + '-Shift-z', run: redo, available: state => redoDepth(state) > 0 },
  ]
}

export function shortcutLabel(key: string) {
  return key.split('-').map(part => {
    if (part === 'ArrowUp') return '↑'
    if (part === 'ArrowDown') return '↓'
    if (part === 'Meta') return '⌘'
    return part.length === 1 ? part.toUpperCase() : part
  }).join('+')
}

export function commandBindings(commands: EditorCommand[]): KeyBinding[] {
  return commands.filter(command => command.key).map(({ key, run }) => ({
    key,
    run(view) {
      if (!view.state.readOnly) run(view)
      // Consome também os limites de escopo para não acionar a duplicação do mapa padrão.
      return true
    },
  }))
}

export function editorPosition(state: EditorState) {
  const { head, from, to } = state.selection.main
  const line = state.doc.lineAt(head)
  // A seleção conta cada quebra como um caractere e não divide pares UTF-16.
  const selected = state.sliceDoc(from, to)
  return {
    line: line.number, column: countColumn(line.text, state.tabSize, head - line.from) + 1,
    size: selected.length - (selected.match(/[\uD800-\uDBFF][\uDC00-\uDFFF]/g)?.length ?? 0),
    ending: editorLineEnding(state),
  }
}
