import assert from 'node:assert/strict'
import test from 'node:test'
import { mock, profiles, panel, button, region, dbWindow, column } from './databases.mjs'

const table = (name, columns, primary = ['id']) => ({
  name, schema: 'loja', type: 'table', columns: columns.map((field, i) => column(field, 'int', i + 1)),
  indexes: [{ name: 'PRIMARY', primary: true, unique: true, columns: primary }],
  foreignKeys: [], referencedBy: [],
})

function relation(name, from, to, columns, references) {
  const key = { name, schema: to.schema, table: to.name, columns, references, onUpdate: 'CASCADE', onDelete: 'RESTRICT' }
  from.foreignKeys.push(key)
  to.referencedBy.push({ ...key, schema: from.schema, table: from.name, columns: references, references: columns })
}

function shop() {
  const clients = table('clientes', ['id', 'nome', 'perfil'])
  clients.indexes.push({ name: 'uq_perfil', columns: ['perfil'], unique: true })
  const orders = table('pedidos', ['empresa_id', 'id', 'cliente_id', 'total'], ['empresa_id', 'id'])
  const items = table('itens_pedido', ['empresa_id', 'pedido_id', 'produto_id'], ['empresa_id', 'pedido_id', 'produto_id'])
  const products = table('produtos', ['id', 'nome'])
  relation('fk_cliente', orders, clients, ['cliente_id'], ['id'])
  relation('fk_pedido', items, orders, ['empresa_id', 'pedido_id'], ['empresa_id', 'id'])
  relation('fk_produto', items, products, ['produto_id'], ['id'])
  return [orders, clients, items, products]
}

async function explore(page, tables) {
  const { calls, errors } = await mock(page, profiles())
  const queries = []
  await page.route('**/api/databases/*/diagram', route => {
    const { objects, offset, limit } = route.request().postDataJSON()
    queries.push(objects ?? offset)
    const items = objects ? tables.filter(t => objects.includes(t.name)) : tables.slice(offset, offset + limit)
    const nextOffset = objects || offset + limit >= tables.length ? null : offset + limit
    return route.fulfill({ json: { version: '9.7.2', warnings: [], items, nextOffset } })
  })
  await panel(page)
  await button(page, 'Expandir Loja local').click()
  await button(page, 'Tabela pedidos').dblclick()
  const db = dbWindow(page)
  await button(db, 'Abrir diagrama da tabela').click()
  const viewer = region(db, 'Diagrama de relacionamentos')
  await viewer.waitFor()
  return { viewer, queries, calls, errors }
}

export function databaseDiagramTests({ workspace, click }) {
  test('Diagrama agrupa uma FK composta, expande o entorno e abre a estrutura sem ler registros', async t => {
    const page = await workspace(t, 1440, 860)
    const { viewer, queries, calls, errors } = await explore(page, shop())
    assert.deepEqual(queries, [['pedidos'], ['clientes', 'itens_pedido']])
    assert.equal(await viewer.getByRole('button', { name: /^Ver relacionamento / }).count(), 2)
    const edge = button(viewer, 'Ver relacionamento fk_pedido de loja.itens_pedido para loja.pedidos')
    await edge.click()
    const details = region(viewer, 'Relacionamento fk_pedido')
    assert.deepEqual(await details.locator('code').allTextContents(), ['empresa_id', 'empresa_id', 'pedido_id', 'id'])
    assert.deepEqual(await details.locator('b').allTextContents(), ['0..N', '1'])
    assert.equal(await viewer.locator('article .lit').count(), 4)
    await details.getByText('ON UPDATE CASCADE').waitFor()
    await details.getByText('ON DELETE RESTRICT').waitFor()
    await click(viewer, 'Fechar relacionamento')
    await click(viewer, 'Expandir entorno de loja.itens_pedido')
    await button(viewer, 'Abrir loja.produtos').waitFor()
    assert.deepEqual(queries.at(-1), ['produtos'])
    await click(viewer, 'Ocultar loja.produtos')
    await button(viewer, 'Expandir entorno de loja.itens_pedido').waitFor()
    await click(viewer, 'Abrir loja.clientes')
    await dbWindow(page).getByRole('table', { name: 'Colunas' }).waitFor()
    assert.equal(calls.filter(c => c.action === 'structure').at(-1).params.object, 'clientes')
    assert.ok(calls.every(c => c.action !== 'rows'))
    assert.deepEqual(errors, [])
  })

  test('Diagrama mantém tabela fixada e oferece lista, pesquisa e relações pelo teclado em tela estreita', async t => {
    const page = await workspace(t, 1300, 820, true)
    const tables = shop()
    relation('fk_origem', tables[0], tables[0], ['empresa_id', 'id'], ['empresa_id', 'id'])
    const { viewer, errors } = await explore(page, tables)
    const client = viewer.getByRole('article', { name: 'loja.clientes' })
    const left = () => client.evaluate(element => parseInt(element.style.left))
    const original = await left()
    await button(viewer, 'Mover loja.clientes').press('ArrowRight')
    assert.ok(await left() > original)
    await click(viewer, 'Fixar loja.clientes')
    const pinned = await left()
    await click(viewer, 'Reorganizar tabelas não fixadas')
    assert.equal(await left(), pinned)
    await click(viewer, 'Restaurar zoom do diagrama')
    await click(viewer, 'Ampliar diagrama')
    await viewer.getByText('110%').waitFor()
    await click(viewer, 'Ajustar diagrama à janela')
    await click(viewer, 'Mostrar apenas chaves')
    assert.equal(await client.getByText('nome').count(), 0)
    await client.getByText('UK').waitFor()
    await click(viewer, 'Ocultar campos')
    assert.equal(await client.getByText('UK').count(), 0)
    await click(viewer, 'Mostrar todos os campos')
    await button(viewer, 'Ver relacionamento fk_origem de loja.pedidos para loja.pedidos').press('Enter')
    assert.deepEqual(await region(viewer, 'Relacionamento fk_origem').locator('b').allTextContents(), ['0..1', '1'])
    await page.setViewportSize({ width: 360, height: 730 })
    await button(viewer, 'Lista de relacionamentos').tap()
    const relationInfo = region(viewer, 'Relacionamento fk_cliente')
    assert.deepEqual(await relationInfo.locator('b').allTextContents(), ['0..N', '0..1'])
    await click(viewer, 'Pesquisar no diagrama')
    await viewer.getByLabel('Tabela, coluna ou relação').fill('perfil')
    await button(viewer, 'Abrir loja.clientes').waitFor()
    assert.equal(await button(viewer, 'Abrir loja.pedidos').count(), 0)
    await click(viewer, 'Localizar loja.clientes no diagrama')
    await client.getByText('perfil').waitFor()
    assert.equal(await viewer.evaluate(el => el.scrollWidth <= el.clientWidth), true)
    assert.deepEqual(errors, [])
  })

  test('Diagrama de mil tabelas começa pelo entorno e monta somente cartões próximos da área visível', async t => {
    const page = await workspace(t, 1280, 820)
    const tables = shop()
    for (let i = tables.length; i < 1000; i++) {
      const current = table('tabela_' + i, ['id', 'pai'])
      relation('fk_pai_' + i, current, tables[i - 1], ['pai'], ['id'])
      tables.push(current)
    }
    const { viewer, queries, errors } = await explore(page, tables)
    assert.equal(queries.length, 2)
    await click(dbWindow(page), 'Escolher objetos')
    await click(dbWindow(page), 'Esquema inteiro')
    await viewer.getByText('1000 objetos · 999 relações').waitFor()
    assert.ok(await viewer.getByRole('article').count() < 100)
    await click(viewer, 'Pesquisar no diagrama')
    await viewer.getByLabel('Tabela, coluna ou relação').fill('tabela_999')
    await button(viewer, 'Abrir loja.tabela_999').waitFor()
    assert.deepEqual(errors, [])
  })
}
