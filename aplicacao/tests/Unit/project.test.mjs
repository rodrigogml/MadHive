import assert from 'node:assert/strict'
import test from 'node:test'
import { projectInitials } from '../../resources/js/workspace/project.ts'

test('exibe a indicação neutra se não houver nome identificável', () => {
  for (const name of [undefined, null, '', '    ', '---']) assert.equal(projectInitials(name), '?')
})

test('usa as iniciais da primeira e da última palavra', () => {
  assert.equal(projectInitials('  Calculadora  de descontos '), 'CD')
  assert.equal(projectInitials('área-de-serviços'), 'ÁS')
  assert.equal(projectInitials('Acervo 2'), 'A2')
})

test('preserva maiúsculas internas e siglas em nomes de uma palavra', () => {
  assert.equal(projectInitials('MadHive'), 'MH')
  assert.equal(projectInitials('rinosOne'), 'RO')
  assert.equal(projectInitials('ERP'), 'ER')
})

test('usa até duas letras para uma palavra simples, inclusive com acentos', () => {
  assert.equal(projectInitials('R'), 'R')
  assert.equal(projectInitials('Maria'), 'Ma')
  assert.equal(projectInitials('a\u0301gua'), 'Ág')
})
