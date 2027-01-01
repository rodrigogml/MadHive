import assert from 'node:assert/strict'
import test from 'node:test'
import { arrangeFixups, sequencePayload } from '../../resources/js/git/gitSequence.ts'

const row = (letter, subject, step = 'pick') => ({
  hash: letter.repeat(40), subject, step, message: subject, paths: ['a.txt'], second: 'Outra metade',
})

test('Rebase organiza correções inequívocas por título ou hash uma única vez e preserva a ordem', () => {
  const original = [row('a', 'Preço'), row('b', 'Frete'), row('c', 'fixup! Preço'), row('d', 'squash! aaaaaaa')]
  const { items, moved } = arrangeFixups(original)
  assert.equal(moved, 2)
  assert.deepEqual(items.map(x => [x.hash[0], x.step]), [['a', 'pick'], ['c', 'fixup'], ['d', 'squash'], ['b', 'pick']])
  assert.equal(arrangeFixups(items).moved, 0)
  assert.equal(original[2].step, 'pick')
})

test('Rebase preserva correções ambíguas, descartes e ações manuais', () => {
  const original = [row('a', 'Teste'), row('b', 'Teste'), row('c', 'fixup! Teste'), row('d', 'Fora', 'drop'),
    row('e', 'fixup! Fora'), row('f', 'fixup! aaaaaaa', 'edit')]
  assert.deepEqual(arrangeFixups(original), { items: original, moved: 0 })
  assert.deepEqual(arrangeFixups([]), { items: [], moved: 0 })
})

test('Rebase envia apenas os campos próprios da ação selecionada', () => {
  const original = [row('a', 'Primeiro'), row('b', 'Novo', 'edit'), row('c', 'Parte', 'split')]
  assert.deepEqual(sequencePayload(original), [
    { hash: 'a'.repeat(40), step: 'pick' },
    { hash: 'b'.repeat(40), step: 'edit', message: 'Novo' },
    { hash: 'c'.repeat(40), step: 'split', message: 'Parte', paths: ['a.txt'], second: 'Outra metade' },
  ])
})
