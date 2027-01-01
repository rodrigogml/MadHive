import assert from 'node:assert/strict'
import test from 'node:test'
import { matchesRoot, pendingBatch, planRoots, rootName } from '../../resources/js/git/gitPortfolio.ts'

const link = (folder, recorded = 'abc') => ({ folder, recorded })

test('A ordem de publicação respeita dependências aninhadas sem incluir raízes não selecionadas', () => {
  const rows = [
    { root: '', item: { modules: [link('loja'), link('terceiros'), link('painel', null)] } },
    { root: 'loja', item: { modules: [link('loja/preço')] } },
    { root: 'loja/preço' }, { root: 'painel' },
  ]
  assert.deepEqual(planRoots(rows), ['loja/preço', 'loja', '', 'painel'])
  assert.deepEqual(planRoots([]), [])
  rows[2].item = { modules: [link('')] }
  assert.throws(() => planRoots(rows), /circular/)
})

test('O filtro encontra raiz, revisão, branch, autoria ou caminho alterado, inclusive durante o carregamento', () => {
  const row = { root: '', item: { branch: 'Entrega', head: 'abcdef', identity: { name: 'José' }, files: ['Lib/Preço.ts'] } }
  assert.equal(rootName(row.root), 'Raiz do projeto')
  for (const query of ['', 'raiZ', 'entrega', 'ABC', 'JOSÉ', 'preço']) assert.ok(matchesRoot(row, query))
  assert.ok(matchesRoot({ root: 'Loja' }, 'loj'))
  assert.equal(matchesRoot({ root: 'Loja' }, 'abc'), false)
  assert.equal(matchesRoot({ root: 'Loja', item: { branch: null, identity: {} } }, 'José'), false)
})

test('A retomada valida a seleção da sessão e ignora qualquer prévia ou confirmação antiga', () => {
  const row = { root: 'loja', remote: 'origin' }
  const queue = { mode: 'publish', rows: [row] }
  assert.deepEqual(pendingBatch({ ...queue, confirmed: true, rows: [{ ...row, review: 'antiga' }] }), queue)
  for (const invalid of [null, {}, { mode: 'checkout', rows: [row] }, { mode: 'identity' }]) {
    assert.equal(pendingBatch(invalid), undefined)
  }
  for (const rows of [[], [null], [row, row], Array(2049), [{}], [{ ...row, root: 'A'.repeat(4097) }],
    [{ root: '' }], [{ ...row, remote: 'A'.repeat(121) }]]) {
    assert.equal(pendingBatch({ ...queue, rows }), undefined)
  }
})
