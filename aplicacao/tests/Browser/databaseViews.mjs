import test from 'node:test'
import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import { mock, profiles, panel, button, region, dbWindow, column, structure } from './databases.mjs'

export function databaseViewTests({ workspace, click }) {
  test('Catálogo filtra por coluna e tipo, mantém favoritos, recentes e rotinas por esquema', async t => {
    const page = await workspace(t, 1360, 860)
    const servers = profiles()
    servers[0].metadata = { store: true, export: false }
    const { calls, errors } = await mock(page, servers)
    await page.route('**/api/databases/dev/favorite', route => {
      const { schema, object, type, enabled } = route.request().postDataJSON()
      servers[0].favorites = enabled ? [{ schema, object, type }] : []
      return route.fulfill({ json: { favorites: servers[0].favorites } })
    })
    await page.route('**/api/databases/dev/extras', route => route.fulfill({ json: {
      sections: [{ title: 'Rotinas', columns: ['Nome'], rows: [['total_pedido']], partial: false }], warnings: [],
    } }))
    await panel(page)
    await click(page, 'Fixar painel de ferramentas')
    const tree = region(page, 'Loja local')
    await click(tree, 'Expandir Loja local')
    await click(tree, 'Pesquisar tabelas e views')
    await tree.getByLabel('Coluna no esquema').fill('cliente_id')
    await tree.getByLabel('Tipo de objeto').selectOption('table')
    await click(tree, 'Favoritar pedidos')
    await button(tree, 'Desfavoritar pedidos').waitFor()
    const args = calls.filter(c => c.action === 'objects').at(-1).params
    assert.equal(args.column, 'cliente_id')
    assert.equal(args.type, 'table')
    await click(tree, 'Favoritos')
    await click(tree, 'pedidos')
    await dbWindow(page).getByRole('table', { name: 'Colunas' }).waitFor()
    await click(tree, 'Recentes')
    await button(tree, 'pedidos').waitFor()
    await click(tree, 'Rotinas e eventos')
    await dbWindow(page).getByText('total_pedido').waitFor()
    await click(tree, 'Diagrama do esquema')
    const db = dbWindow(page)
    await db.getByLabel('Objeto para o diagrama').waitFor()
    assert.ok(await button(db, 'Exportar Mermaid').isDisabled())
    await db.getByRole('checkbox', { name: 'pedidos', exact: true }).check()
    await button(db, 'Exibir seleção (1)').waitFor()
    assert.equal(calls.filter(c => c.action === 'rows').length, 0)
    assert.deepEqual(errors, [])
  })

  test('Vista do diagrama preserva a posição, compara a coluna nova e exporta Mermaid sem registros', async t => {
    const page = await workspace(t, 1480, 906)
    const servers = profiles()
    servers[0].metadata = { store: true, export: true }
    const { calls, errors } = await mock(page, servers)
    const pedidos = { ...structure, name: 'pedidos', schema: 'loja', referencedBy: [] }
    const clientes = {
      ...pedidos, name: 'clientes', columns: [column('id', 'int', 1), column('nome', 'varchar(60)', 2), column('cidade', 'varchar(40)', 3)],
      foreignKeys: [], referencedBy: [{ ...pedidos.foreignKeys[0], table: 'pedidos', references: ['cliente_id'], columns: ['id'] }],
    }
    const items = [pedidos, clientes]
    const data = { version: '9.7.2', warnings: [], items, nextOffset: null }
    let saved
    await page.route('**/api/databases/dev/diagram', route => {
      const { objects } = route.request().postDataJSON()
      return route.fulfill({ json: { ...data, items: items.filter(item => objects.includes(item.name)) } })
    })
    await page.route('**/api/databases/dev/snapshot', route => {
      const { selection, layout, scope, name } = route.request().postDataJSON()
      saved = { layout, snapshot: structuredClone({ ...data, origin: servers[0], selection, scope, name, observedAt: '2027-01-02T12:00:00Z' }) }
      return route.fulfill({ json: saved })
    })
    await page.route('**/api/databases/dev/views', route => route.fulfill({ json: { views: [{ id: 'one', name: 'Clientes e compras' }] } }))
    await page.route('**/api/databases/dev/restore', route => route.fulfill({ json: { ...saved, current: data } }))
    await page.route('**/api/databases/dev/export', route => route.fulfill({ json: data }))
    await panel(page)
    await click(page, 'Expandir Loja local')
    await button(page, 'Tabela pedidos').dblclick()
    const db = dbWindow(page)
    await click(db, 'Abrir diagrama da tabela')
    await click(db, 'Fixar loja.clientes')
    await click(db, 'Salvar vista')
    await db.getByLabel('Nome da vista').fill('Clientes e compras')
    await click(db, 'Salvar')
    await db.getByText(/Vista salva/).waitFor()
    assert.ok(saved.layout.positions.some(p => p.pinned && p.name === 'clientes'))
    assert.deepEqual(saved.snapshot.selection.map(t => t.name), ['pedidos', 'clientes'])
    await click(db, 'Desafixar loja.clientes')
    pedidos.columns = [...pedidos.columns, column('moeda', 'varchar(3)', 5)]
    await click(db, 'Vistas salvas')
    await click(db, 'Clientes e compras')
    await db.getByText('loja.pedidos · coluna nova · moeda').waitFor()
    await click(db, 'Ver diagrama atual')
    await button(db, 'Desafixar loja.clientes').waitFor()
    await click(db, 'Exportar Mermaid')
    const transfer = page.waitForEvent('download')
    await click(db, 'Baixar .mmd')
    const file = await transfer
    assert.equal(file.suggestedFilename(), 'loja.mmd')
    const text = await readFile(await file.path(), 'utf8')
    assert.match(text, /^erDiagram/)
    assert.match(text, /fk_cliente/)
    assert.match(text, /moeda/)
    assert.equal(calls.filter(c => c.action === 'rows').length, 0)
    assert.deepEqual(errors, [])
  })
}
