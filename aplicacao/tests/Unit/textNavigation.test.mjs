import assert from 'node:assert/strict'
import test from 'node:test'
import { findInSections, findLine, moveSection, textMatches } from '../../resources/js/documents/textNavigation.ts'

function book(...texts) {
  const size = texts.reduce((n, text) => n + Buffer.byteLength(text), 0)
  let end = 0
  const pages = texts.map(text => {
    const start = end
    end += Buffer.byteLength(text)
    return { kind: 'text', text, page: { start, end, size, version: 'v1' } }
  })
  const read = async ({ offset, before, version }) => {
    assert.equal(version, 'v1')
    const part = pages.find(({ page }) => offset === page.start || before === page.end)
    assert.ok(part, 'O pedido deve usar uma fronteira de bytes recebida do servidor.')
    return { ...part }
  }
  return { first: { ...pages[0], firstLine: 1 }, last: pages.at(-1), read }
}

test('a busca é literal e ignora caixa, mantendo índices originais com acentos, CRLF e emoji', () => {
  assert.deepEqual(textMatches('Texto', ''), [])
  assert.deepEqual(textMatches('', 'maior'), [])
  assert.deepEqual(textMatches('Só 😀\r\nAÇÃO\nAção', 'ação'), [7, 12])
  assert.deepEqual(textMatches('+(x).{4}$* [a]\\', '+(x).{4}$* [a]\\'), [0])
  assert.deepEqual(textMatches('x', 'y'), [])
})

test('as páginas preservam o número absoluto de linhas partidas e tratam CRLF como um terminador', async () => {
  const { first, last, read } = book('ação\r\ncon', 'tinua\nfim\r', 'última')
  const middle = await moveSection(first, 'next', read)
  assert.equal(middle.firstLine, 2)
  const final = await moveSection(middle, 'next', read)
  assert.equal(final.firstLine, 4)
  assert.deepEqual(await findLine(middle, 2, read), { part: first, local: 2 })
  assert.deepEqual(await findLine(middle, 3, read), { part: middle, local: 2 })
  assert.deepEqual(await moveSection(final, 'previous', read), middle)
  assert.deepEqual(await moveSection(middle, 'previous', read), first)
  assert.deepEqual(await moveSection(first, 'end', read), last)
  assert.deepEqual(await moveSection(last, 'start', read), first)
  const local = await moveSection(last, 'previous', read)
  assert.equal(local.firstLine, undefined)
  assert.equal((await moveSection(local, 'next', read)).firstLine, undefined)
})

test('navegar até a linha usa o início do arquivo quando o número do trecho é desconhecido', async () => {
  const { first, last, read } = book('a\nb\n', 'c\n\nd', 'e\rf')
  const middle = await moveSection(first, 'next', read)
  assert.deepEqual(await findLine(first, 4, read), { part: middle, local: 2 })
  assert.deepEqual(await findLine(middle, 2, read), { part: first, local: 2 })
  assert.equal((await findLine(last, 6, read)).local, 2)
  assert.equal(await findLine(first, 7, read), undefined)
})

test('a busca atravessa trechos e só combina vizinhos para uma ocorrência na fronteira', async () => {
  const { first, last, read } = book('Alfa a', 'ção, teste', 'beta\nBeta')
  const seam = await findInSections(first, 'AÇÃO', false, read)
  assert.equal(seam.part.text, 'Alfa ação, teste')
  assert.equal(seam.index, 0)
  assert.equal((await findInSections(seam.part, 'beta', false, read)).part.text, last.text)
  assert.equal(await findInSections(seam.part, 'Alfa', true, read), undefined)
  const back = await findInSections(last, 'ação', true, read)
  assert.equal(back.part.page.start, 0)
  assert.equal(back.index, 0)
  assert.equal((await findInSections(last, 'e', true, read)).index, 1)
  assert.equal((await findInSections(first, 'beta', false, read)).index, 0)
  assert.equal(await findInSections(first, 'ausente', false, read), undefined)
  assert.equal(await findInSections(last, 'ausente', true, read), undefined)
  assert.equal(await findInSections(first, '', false, read), undefined)
})

test('não aceita trechos de outra versão, tamanhos divergentes, lacunas ou sobreposições', async () => {
  const { first, last } = book('abc', 'def')
  for (const change of [{ version: 'v2' }, { size: 90 }, { start: 1 }, { start: 4 }]) {
    await assert.rejects(moveSection(first, 'next', async () => ({ ...last, page: { ...last.page, ...change } })), /mudou/)
  }
  await assert.rejects(moveSection(last, 'previous', async () => last), /mudou/)
})
