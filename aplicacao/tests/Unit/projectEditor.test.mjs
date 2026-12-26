import assert from 'node:assert/strict'
import test from 'node:test'
import { useProjectEditor } from '../../resources/js/settings/useProjectEditor.ts'

test('um projeto novo começa vazio e exige nome e pasta', () => {
  const editor = useProjectEditor()
  assert.deepEqual(editor.draft.value, { id: '', name: '', logo: null, path: '' })
  assert.equal(editor.dirty.value, false)
  editor.draft.value.name = '  '
  assert.throws(() => editor.input(), /nome/)
  editor.draft.value.name = '  MadHive  '
  editor.draft.value.path = '   '
  assert.throws(() => editor.input(), /pasta/)
  editor.draft.value.path = '  C:/x/MadHive  '
  assert.deepEqual(editor.input(), { name: 'MadHive', path: 'C:/x/MadHive', logo: null })
  assert.equal(editor.dirty.value, true)
})

test('o indicador acompanha apenas as diferenças entre o formulário e o registro recebido', () => {
  const editor = useProjectEditor()
  const original = Object.freeze({ id: 'mh', name: 'MadHive', path: 'C:/x/MadHive', logo: '/pwa/icon-192.png' })
  editor.reset(original)
  for (const [field, value] of [['name', 'Nova marca'], ['path', 'D:/MadHive'], ['logo', null]]) {
    editor.draft.value[field] = value
    assert.equal(editor.dirty.value, true)
    assert.deepEqual(editor.saved.value, original)
    editor.draft.value[field] = original[field]
    assert.equal(editor.dirty.value, false)
  }
  editor.draft.value.logo = null
  assert.equal(editor.input().logo, null)
  editor.reset()
  assert.equal(editor.dirty.value, false)
  assert.equal(editor.draft.value.id, '')
})

test('preparar um envio mantém o rascunho até a confirmação canônica do servidor', () => {
  const editor = useProjectEditor()
  editor.reset({ id: 'mh', name: 'MadHive', path: '/repo' })
  editor.draft.value.logo = null
  assert.equal(editor.dirty.value, false)
  editor.draft.value.logo = 'data:image/png;base64,AAAA'
  editor.draft.value.name = '  Nova marca '
  const input = editor.input()
  assert.equal(input.name, 'Nova marca')
  assert.equal(editor.dirty.value, true)
  assert.equal(editor.draft.value.name, '  Nova marca ')
  editor.reset({ ...input, id: 'mh', logo: '/api/projects/mh/logo?v=2' })
  assert.equal(editor.dirty.value, false)
  assert.equal(editor.draft.value.logo, '/api/projects/mh/logo?v=2')
  assert.equal(editor.input().logo, editor.draft.value.logo)
})
