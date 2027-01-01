import assert from 'node:assert/strict'
import test from 'node:test'
import { history, undoDepth } from '@codemirror/commands'
import { EditorSelection, EditorState } from '@codemirror/state'
import { editorLanguage } from '../../resources/js/documents/editorLanguage.ts'
import {
  canExpandScope, canShrinkScope, editorScopes, expandScope, shrinkScope,
} from '../../resources/js/documents/editorScopes.ts'

async function editor(name, doc, at) {
  const anchor = doc.indexOf(at)
  assert.notEqual(anchor, -1)
  const grammar = await editorLanguage(name)
  const target = {
    state: EditorState.create({ doc, selection: { anchor }, extensions: [grammar ?? [], history(), editorScopes] }),
    dispatch(tr) { target.state = tr.state },
    selected() {
      const { from, to } = target.state.selection.main
      return target.state.sliceDoc(from, to)
    },
  }
  return target
}

function expand(target, expected) {
  assert.ok(canExpandScope(target.state))
  assert.ok(expandScope(target))
  assert.equal(target.selected(), expected)
  assert.ok(canShrinkScope(target.state))
}

test('Java seleciona do ramo à classe e restaura a seleção original invertida sem mexer no texto', async () => {
  const first = 'if (valido()) { fila.adicionar(pedido); }'
  const condition = first + ' else { registrarErro(); }'
  const method = 'void enviar() { ' + condition + ' }'
  const doc = 'class Servico { ' + method + ' }'
  const target = await editor('Servico.java', doc, 'pedido')
  const pos = target.state.selection.main.head
  const original = EditorSelection.single(pos + 3, pos)
  target.dispatch(target.state.update({ selection: original }))
  for (const scope of [first, condition, method, doc]) expand(target, scope)
  assert.equal(canExpandScope(target.state), false)
  assert.equal(expandScope(target), false)
  for (const scope of [method, condition, first, 'ped']) {
    assert.ok(shrinkScope(target))
    assert.equal(target.selected(), scope)
  }
  assert.ok(target.state.selection.eq(original))
  assert.equal(shrinkScope(target), false)
  assert.equal(target.state.doc.toString(), doc)
  assert.equal(undoDepth(target.state), 0)
})

test('Java trata else if como um ramo só e ignora chaves em textos e comentários', async () => {
  const middle = 'else if (b) { /* } */ informar("{"); }'
  const last = 'else { sair(); }'
  const doc = 'if (a) { iniciar(); } ' + middle + ' ' + last
  for (const at of ['else if', '(b)', '/*', '"{"', 'sair']) {
    const target = await editor('Exemplo.java', doc, at)
    expand(target, at === 'sair' ? last : middle)
    expand(target, doc)
  }
})

test('PHP distingue elseif e else, inclui o laço externo e não expande duas vezes o mesmo ramo', async () => {
  const middle = 'elseif ($b) { enviar($item); }'
  const last = 'else { cancelar(); }'
  const condition = 'if ($a) { continuar(); } ' + middle + ' ' + last
  const loop = 'foreach ($lista as $item) { ' + condition + ' }'
  const method = 'public function executar() { ' + loop + ' }'
  const type = 'class Fila { ' + method + ' }'
  for (const at of ['enviar', 'cancelar']) {
    const target = await editor('Fila.php', '<?php ' + type, at)
    for (const scope of [at === 'enviar' ? middle : last, condition, loop, method, type]) expand(target, scope)
    assert.equal(expandScope(target), false)
  }
})

test('Python respeita o recuo de elif, argumentos em várias linhas, linhas vazias e o fim da classe', async () => {
  const branch = 'elif outro:\n            mostrar(\n                valor,\n\n                extra\n            )'
  const condition = 'if ok:\n            agir()\n        ' + branch + '\n        else:\n            sair()'
  const method = 'def testar(self):\n        ' + condition + '\n        return'
  const type = 'class Exemplo:\n    ' + method
  const target = await editor('teste.py', type + '\n\nchamar()\n', 'valor')
  for (const scope of [branch, condition, method, type]) expand(target, scope)
  assert.equal(expandScope(target), false)
})

test('A seleção não toma expressões avulsas, objetos, documentos sem gramática ou blocos incompletos', async () => {
  for (const [name, doc, at] of [
    ['arquivo.txt', 'if (ok) { agir(); }', 'agir'],
    ['arquivo.java', 'agir(valor);', 'valor'],
    ['arquivo.js', 'const dados = { nome: "a" }', 'nome'],
    ['arquivo.java', 'if (ok) { agir();', 'agir'],
    ['arquivo.java', 'if (ok { agir(); }', 'agir'],
    ['arquivo.java', 'if (ok) { agir(); } else', 'else'],
    ['arquivo.py', 'if ok:\n    agir(', 'agir'],
    ['arquivo.py', 'if ok:\n    ', 'ok'],
    ['arquivo.php', '<?php if ($ok) { agir(); } else {', 'else'],
  ]) {
    const target = await editor(name, doc, at)
    const original = target.state
    assert.equal(canExpandScope(target.state), false, doc)
    assert.equal(expandScope(target), false, doc)
    assert.equal(canShrinkScope(target.state), false)
    assert.equal(target.state, original)
  }
})

test('Um bloco local sem cabeçalho é selecionado antes do catch e do try completo', async () => {
  const local = '{ tratar(erro); }'
  const clause = 'catch (Exception erro) { ' + local + ' }'
  const doc = 'try { iniciar(); } ' + clause + ' finally { sair(); }'
  const target = await editor('teste.java', doc, 'tratar')
  expand(target, local)
  expand(target, clause)
  expand(target, doc)
})

test('Uma edição ou novo cursor limpa só o histórico da aba afetada e a próxima seleção usa a nova árvore', async () => {
  const doc = 'while (ok) { agir(); }'
  const target = await editor('um.java', doc, 'agir')
  const other = await editor('dois.java', doc, 'agir')
  expand(target, doc)
  expand(other, doc)
  target.dispatch(target.state.update({ selection: { anchor: 7 } }))
  assert.equal(shrinkScope(target), false)
  expand(target, doc)
  target.dispatch(target.state.update({ changes: { from: 7, to: 9, insert: 'ativo' }, selection: { anchor: 8 } }))
  assert.equal(shrinkScope(target), false)
  expand(target, 'while (ativo) { agir(); }')
  other.dispatch(other.state.update({ scrollIntoView: true }))
  assert.ok(shrinkScope(other))
  assert.equal(other.state.selection.main.head, doc.indexOf('agir'))
})

test('A seleção que já cruza dois ramos passa ao conjunto sem reduzir o trecho marcado', async () => {
  const doc = 'if (ok) { iniciar(); } else { sair(); }'
  const target = await editor('teste.js', doc, 'iniciar')
  target.dispatch(target.state.update({ selection: { anchor: doc.indexOf('iniciar'), head: doc.indexOf('sair') } }))
  expand(target, doc)
})
