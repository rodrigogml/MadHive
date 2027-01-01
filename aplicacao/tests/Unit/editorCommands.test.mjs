import assert from 'node:assert/strict'
import test from 'node:test'
import { EditorState } from '@codemirror/state'
import { history } from '@codemirror/commands'
import { editorCommands, commandBindings, editorPosition, shortcutLabel } from '../../resources/js/documents/editorCommands.ts'
import { editorScopes } from '../../resources/js/documents/editorScopes.ts'
import { editorLineEndings } from '../../resources/js/documents/editorLineEndings.ts'
import { editorLanguage } from '../../resources/js/documents/editorLanguage.ts'

test('A paleta identifica o sentido de cada atalho do histórico de navegação', () => {
  assert.equal(shortcutLabel('Alt-ArrowLeft'), 'Alt+←')
  assert.equal(shortcutLabel('Alt-ArrowRight'), 'Alt+→')
})

test('O perfil é compartilhado entre abas e continua disponível quando o navegador recusa armazenamento', async t => {
  const original = Object.getOwnPropertyDescriptor(globalThis, 'localStorage')
  t.after(() => {
    if (original) Object.defineProperty(globalThis, 'localStorage', original)
    else delete globalThis.localStorage
  })
  const settings = new Map([['madhive.editor.keyboard', 'desconhecido']])
  Object.defineProperty(globalThis, 'localStorage', {
    configurable: true, value: { getItem: key => settings.get(key), setItem: (key, value) => settings.set(key, value) },
  })
  const first = await import('../../resources/js/documents/editorPreferences.ts')
  assert.equal(first.keyProfile.value, 'classic')
  first.chooseProfile('blocks')
  const other = await import('../../resources/js/documents/editorPreferences.ts')
  assert.equal(other.keyProfile.value, 'blocks')
  assert.equal(other.readKeyProfile(), 'blocks')
  delete globalThis.localStorage
  other.chooseProfile('classic')
  assert.equal(first.keyProfile.value, 'classic')
})

test('Os perfis têm atalhos únicos e trocam duplicação por escopo nos dois sentidos', () => {
  for (const mac of [false, true]) {
    const mod = mac ? '⌘' : 'Ctrl'
    for (const profile of ['classic', 'blocks']) {
      const actions = editorCommands(profile, mac)
      const bindings = commandBindings(actions)
      const keys = bindings.map(binding => binding.key)
      assert.equal(new Set(keys).size, keys.length)
      const label = name => shortcutLabel(actions.find(command => command.label === name).key)
      assert.equal(label('Ampliar escopo'), (profile === 'blocks' ? 'Alt+Shift' : mod + '+Alt') + '+↑')
      assert.equal(label('Reduzir escopo'), (profile === 'blocks' ? 'Alt+Shift' : mod + '+Alt') + '+↓')
      assert.equal(label('Duplicar linhas acima'), (profile === 'blocks' ? mod + '+Alt' : 'Alt+Shift') + '+↑')
      assert.equal(label('Duplicar linhas abaixo'), (profile === 'blocks' ? mod + '+Alt' : 'Alt+Shift') + '+↓')
      assert.equal(label('Selecionar linha'), mac ? 'Ctrl+L' : 'Alt+L')
      assert.equal(label('Alternar navegação com Tab'), mac ? 'Alt+Shift+M' : 'Ctrl+M')
      assert.equal(label('Aumentar recuo'), 'Tab')
    }
  }
})

test('As opções acompanham a gramática, o histórico e a seleção e não deixam o comando padrão alterar o texto', async () => {
  const actions = editorCommands('blocks')
  const target = {
    state: EditorState.create({ doc: 'uma linha', extensions: [history(), editorScopes] }),
    dispatch(tr) { target.state = tr.state },
  }
  const enabled = label => actions.find(command => command.label === label).available(target.state)
  const key = name => commandBindings(actions).find(command => command.key === name).run(target)
  for (const label of ['Desfazer', 'Refazer', 'Duplicar seleção', 'Comentar ou descomentar', 'Ampliar escopo', 'Reduzir escopo']) {
    assert.equal(enabled(label), false)
  }
  assert.ok(key('Alt-Shift-ArrowUp'))
  assert.ok(key('Alt-Shift-ArrowDown'))
  assert.equal(target.state.doc.toString(), 'uma linha')
  target.state = EditorState.create({
    doc: 'if (ok) { foo(); }', selection: { anchor: 10 },
    extensions: [history(), editorScopes, editorLineEndings(''), await editorLanguage('A.java')],
  })
  assert.ok(enabled('Comentar ou descomentar'))
  assert.ok(key('Alt-Shift-ArrowUp'))
  assert.ok(enabled('Duplicar seleção'))
  assert.ok(enabled('Reduzir escopo'))
  assert.ok(key('Alt-Shift-d'))
  assert.ok(enabled('Desfazer'))
  assert.ok(key('Ctrl-z'))
  assert.ok(enabled('Refazer'))
  target.state = EditorState.create({ doc: 'a', extensions: [EditorState.readOnly.of(true)] })
  assert.ok(commandBindings([{ key: 'Tab', run: () => assert.fail('Um editor bloqueado não deve executar o comando') }])[0].run(target))
})

test('O rodapé conta a coluna visual, a seleção invertida e uma posição por quebra e por par UTF-16', () => {
  const doc = 'a\r\n\t🐝z\nx'
  const state = EditorState.create({ doc, extensions: [editorLineEndings(doc)] })
  assert.deepEqual(editorPosition(state), { line: 1, column: 1, size: 0, cursors: 1, ending: 'Misto' })
  const selected = state.update({ selection: { anchor: 0, head: 5 } }).state
  assert.deepEqual(editorPosition(selected), { line: 2, column: 6, size: 4, cursors: 1, ending: 'Misto' })
  const backwards = selected.update({ selection: { anchor: 5, head: 1 } }).state
  assert.deepEqual(editorPosition(backwards), { line: 1, column: 2, size: 3, cursors: 1, ending: 'Misto' })
})
