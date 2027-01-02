import assert from 'node:assert/strict'
import test from 'node:test'
import { mock, profiles, panel, button, region, dbWindow, structure, column } from './databases.mjs'

const client = { ...structure.foreignKeys[0], schema: 'cadastro' }
const items = { ...client, name: 'fk_itens', schema: 'loja', table: 'itens_pedido',
  columns: ['empresa', 'id'], references: ['empresa_id', 'pedido_id'] }

const descriptions = {
  pedidos: {
    ...structure, columns: [column('empresa', 'int', 1), ...structure.columns, {
      ...column('saldo', 'decimal(10,2)', 6), extra: 'STORED GENERATED', generation: 'total - 5',
    }], foreignKeys: [client], referencedBy: [items], warnings: ['Uma relação não está disponível.'],
    indexes: [...structure.indexes, {
      name: 'ix_saldo', type: 'BTREE', visible: false, columns: ['status', '(total + 1)'],
      parts: [{ name: 'status', prefix: 8, dir: 'asc' }, { expression: '(total + 1)', dir: 'desc' }],
    }],
  },
  clientes: {
    ...structure, columns: [column('id', 'int', 1), column('nome', 'varchar(128)', 2)], foreignKeys: [],
    referencedBy: [{ ...client, schema: 'loja', table: 'pedidos', columns: ['id'], references: ['cliente_id'] }],
  },
  itens_pedido: {
    ...structure, columns: [column('empresa_id', 'int', 1), column('pedido_id', 'bigint', 2), column('produto', 'varchar(40)', 3)],
    foreignKeys: [{ ...items, table: 'pedidos', columns: items.references, references: items.columns }],
  },
}
const records = {
  pedidos: [
    ['7', '9007199254740993', '21', 'Pago', '189.90', '184.90'],
    ['7', '1047', null, 'Pendente', '38.00', '33.00'],
    ['7', '1046', { truncated: true, bytes: 4100, binary: false, value: '2' }, 'Pago', '19.90', '14.90'],
  ],
  clientes: [['21', 'Elisa']],
  itens_pedido: [['7', '9007199254740993', 'Café']],
}

export function databaseRelationTests({ workspace, click }) {
  async function start(t, phone = false) {
    const page = phone ? await workspace(t, 390, 825, true) : await workspace(t, 1440, 900)
    const { errors } = await mock(page, profiles())
    const calls = []
    await page.route('**/api/databases/dev/{rows,structure,extras}', async route => {
      const action = route.request().url().split('/').at(-1)
      const input = route.request().postDataJSON()
      const meta = descriptions[input.object]
      calls.push({ action, ...input })
      if (action === 'structure') return route.fulfill({ json: meta })
      if (action === 'extras') return route.fulfill({ json: {
        warnings: ['Parte do catálogo está indisponível.'],
        sections: [{ title: 'Restrições CHECK', partial: true, columns: ['Nome', 'Condição'], rows: [['ck_total', 'total >= 0']] }],
      } })
      return route.fulfill({ json: { columns: meta.columns, rows: records[input.object], stable: true, limited: false, nextCursor: null } })
    })
    if (phone) {
      await click(page, 'Ferramentas')
      await click(page, 'Bancos de dados')
    } else await panel(page)
    const local = region(page, 'Loja local')
    await click(local, 'Expandir Loja local')
    const table = button(local, 'Tabela pedidos')
    if (phone) await table.tap()
    else await table.dblclick()
    const db = dbWindow(page)
    await db.getByText('total - 5', { exact: true }).waitFor()
    return { page, db, errors, calls }
  }

  test('Relações inspecionam catálogo adicional sob demanda sem carregar registros', async t => {
    const { db, calls, errors } = await start(t)
    await db.getByText('status(8) ASC, (total + 1) DESC').waitFor()
    await db.getByText('Uma relação não está disponível.').waitFor()
    assert.deepEqual(calls.map(call => call.action), ['structure'])
    await db.getByText('Propriedades, restrições, gatilhos e partições').click()
    await db.getByText('total >= 0').waitFor()
    await db.getByText(/Leitura parcial/).waitFor()
    await click(db, 'Abrir estrutura de cadastro.clientes por fk_cliente')
    await db.getByText('nome', { exact: true }).last().waitFor()
    assert.deepEqual(calls.map(call => [call.action, call.schema]), [['structure', 'loja'], ['extras', 'loja'], ['structure', 'cadastro']])
    assert.equal(await db.getByRole('tab').count(), 2)
    assert.deepEqual(errors, [])
  })

  test('Relações preservam o pedido ao visitar um cliente, o ciclo inverso e os itens por chave composta', async t => {
    const { db, calls, errors } = await start(t)
    await click(db, 'Dados')
    await click(db, 'Seguir cliente_id do registro 1')
    await db.getByText('Elisa').waitFor()
    assert.deepEqual(calls.at(-1).filters, [{ column: 'id', operator: 'eq', value: '21' }])
    assert.equal(calls.at(-1).schema, 'cadastro')
    const origin = db.getByLabel('Origem da relação')
    await origin.waitFor()
    await click(db, 'Mostrar registro de origem')
    await origin.waitFor({ state: 'hidden' })
    await click(db, 'Inspecionar registro 1')
    await db.getByRole('button', { name: /← loja.pedidos/ }).click()
    await button(db, 'Inspecionar registro 1').waitFor()
    assert.deepEqual(calls.at(-1).filters, [{ column: 'cliente_id', operator: 'eq', value: '21' }])
    await click(db, 'Voltar ao registro inicial')
    const inspector = db.getByLabel('Ficha do registro')
    await inspector.getByText('9007199254740993').waitFor()
    await inspector.getByRole('button', { name: /← loja.itens_pedido/ }).click()
    await db.getByText('Café').waitFor()
    const key = [{ column: 'empresa_id', operator: 'eq', value: '7' }, { column: 'pedido_id', operator: 'eq', value: '9007199254740993' }]
    assert.deepEqual(calls.at(-1).filters, key)
    await click(db, 'Filtrar registros')
    await db.getByLabel('Coluna do filtro').selectOption('produto')
    await db.getByLabel('Valor do filtro').fill('Café')
    await click(db, 'Aplicar')
    await button(db, 'Inspecionar registro 1').waitFor()
    assert.deepEqual(calls.at(-1).filters, [...key, { column: 'produto', operator: 'eq', value: 'Café' }])
    await click(db, 'Limpar')
    await button(db, 'Inspecionar registro 1').waitFor()
    assert.deepEqual(calls.at(-1).filters, key)
    await click(db, 'Voltar a loja.pedidos')
    await inspector.getByText('9007199254740993').waitFor()
    assert.equal(calls.filter(call => call.action === 'rows' && call.object === 'pedidos' && !call.filters).length, 1)
    assert.deepEqual(errors, [])
  })

  test('Relações deixam explícitos NULL, valores parciais, destino sem acesso e alvo ausente no celular', async t => {
    const { db, page, calls, errors } = await start(t, true)
    await click(db, 'Dados')
    for (const [row, reason] of [[2, 'cliente_id é NULL.'], [3, 'Valor de cliente_id incompleto, binário ou indisponível.']]) {
      await click(db, 'Inspecionar registro ' + row)
      await db.getByText(reason).waitFor()
      assert.ok(await db.getByRole('button', { name: /→ cadastro.clientes/ }).isDisabled())
      await click(db, 'Fechar registro')
    }
    assert.equal(calls.length, 2)
    await page.route('**/api/databases/dev/structure', route =>
      route.fulfill({ status: 403, json: { message: 'Acesso ao cliente negado.' } }), { times: 1 })
    await click(db, 'Seguir cliente_id do registro 1')
    await db.getByText('Acesso ao cliente negado.').waitFor()
    await click(db, 'Voltar a loja.pedidos')
    await page.route('**/api/databases/dev/rows', route => route.fulfill({ json: {
      columns: descriptions.clientes.columns, rows: [], nextCursor: null, stable: true, limited: false,
    } }), { times: 1 })
    await db.getByRole('button', { name: /→ cadastro.clientes/ }).click()
    await db.getByText('Nenhum registro relacionado visível.').waitFor()
    await click(db, 'Voltar a loja.pedidos')
    await db.getByLabel('Ficha do registro').getByText('9007199254740993').waitFor()
    await page.setViewportSize({ width: 1280, height: 800 })
    assert.equal(await button(db, 'Inspecionar registro 1').getAttribute('aria-pressed'), 'true')
    assert.deepEqual(errors, [])
  })

  test('Relações mantêm foco, rolagem e coluna fixa ao voltar pelo teclado numa tela estreita', async t => {
    const { db, page, calls, errors } = await start(t, true)
    await page.route('**/api/databases/dev/rows', route => route.fulfill({ json: {
      columns: descriptions.pedidos.columns,
      rows: Array.from({ length: 100 }, (_, i) => ['7', String(10000 + i), '21', 'Pago', '189.90', '184.90']),
      nextCursor: null, stable: true, limited: false,
    } }), { times: 1 })
    await click(db, 'Dados')
    await click(db, 'Fixar total')
    const unpin = button(db, 'Desafixar total')
    const grid = db.locator('.grid')
    await page.waitForFunction(() => document.querySelector('#window-databases .grid')?.style.getPropertyValue('--pin-0').endsWith('px'))
    const initial = await unpin.boundingBox()
    await grid.evaluate(el => el.scrollTo(120, 1600))
    await unpin.waitFor()
    const pinned = await unpin.boundingBox()
    assert.equal(pinned.x, initial.x)
    const row = button(db, 'Inspecionar registro 40')
    await row.press('Enter')
    await db.getByLabel('Ficha do registro').getByText('10039').waitFor()
    await db.getByRole('button', { name: /→ cadastro.clientes/ }).press('Enter')
    await db.getByText('Elisa').waitFor()
    await button(db, 'Voltar a loja.pedidos').press('Enter')
    await db.getByLabel('Ficha do registro').getByText('10039').waitFor()
    await button(db, 'Fechar registro').press('Escape')
    await row.waitFor()
    assert.equal(await row.evaluate(el => el === document.activeElement), true)
    const scroll = await grid.evaluate(el => [el.scrollLeft, el.scrollTop])
    assert.deepEqual(scroll, [120, 1600])
    assert.equal(calls.filter(call => call.action === 'rows').length, 1)
    assert.deepEqual(errors, [])
  })

  test('Relações mantêm colunas fixas, filtros e ordenação múltipla ao retornar à grade', async t => {
    const { db, calls, errors } = await start(t)
    await click(db, 'Dados')
    await click(db, 'Fixar total')
    await click(db, 'Filtrar registros')
    await db.getByLabel('Coluna do filtro', { exact: true }).selectOption('status')
    await db.getByLabel('Valor do filtro', { exact: true }).fill('Pago')
    await click(db, 'Adicionar filtro')
    await db.getByLabel('Coluna do filtro 2').selectOption('cliente_id')
    await db.getByLabel('Condição do filtro 2').selectOption('notNull')
    await click(db, 'Aplicar')
    await click(db, 'Ordenar por status')
    await button(db, 'Ordenar por id').click({ modifiers: ['Shift'] })
    await click(db, 'Ordenar registros')
    await db.getByLabel('Sentido da ordenação 2').selectOption('desc')
    await click(db, 'Aplicar')
    await button(db, 'Desafixar total').waitFor()
    const request = calls.at(-1)
    assert.deepEqual(request.orders, [{ sort: 'status', dir: 'asc' }, { sort: 'id', dir: 'desc' }])
    assert.deepEqual(request.filters, [{ column: 'status', operator: 'eq', value: 'Pago' }, { column: 'cliente_id', operator: 'notNull' }])
    await click(db, 'Seguir cliente_id do registro 1')
    await db.getByText('Elisa').waitFor()
    await click(db, 'Voltar a loja.pedidos')
    await button(db, 'Desafixar total').waitFor()
    assert.ok(await button(db.locator('table[aria-label="Registros"] thead th:nth-child(2)'), 'Desafixar total').isVisible())
    assert.ok(await button(db.locator('th[aria-sort="ascending"]'), 'Ordenar por status').isVisible())
    assert.deepEqual(errors, [])
  })
}
