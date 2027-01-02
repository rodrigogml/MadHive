import assert from 'node:assert/strict'
import test from 'node:test'

const column = (name, type, ordinal) => ({
  name, type, ordinal, binary: false, nullable: name === 'cliente_id',
  default: null, extra: '', comment: name === 'cliente_id' ? 'Referência ao cliente' : '',
})
const columns = [column('id', 'int', 1), column('cliente_id', 'int', 2), column('status', 'varchar(20)', 3), column('total', 'decimal(10,2)', 4)]
const structure = {
  type: 'table', engine: 'InnoDB', comment: 'Pedidos da loja', columns,
  indexes: [{ name: 'PRIMARY', primary: true, unique: true, type: 'BTREE', columns: ['id'] }],
  foreignKeys: [{ name: 'fk_cliente', columns: ['cliente_id'], schema: 'loja', table: 'clientes', references: ['id'], onUpdate: 'RESTRICT', onDelete: 'SET NULL' }],
  ddl: 'CREATE TABLE pedidos (id INT PRIMARY KEY, cliente_id INT, status VARCHAR(20), total DECIMAL(10,2))',
}
function profile(id, name, port, environment) {
  return {
    id, name, revision: 1, environment, host: '127.0.0.1', engine: 'mysql', user: 'leitor', port,
    tls: false, database: 'loja', projectIds: [], connected: true, hasPassword: false,
  }
}
async function mock(page, profiles) {
  const calls = []
  const errors = []
  page.on('pageerror', error => errors.push(error.message))
  await page.route('**/api/databases**', async route => {
    const req = route.request()
    const [, , , id, action] = new URL(req.url()).pathname.split('/')
    const params = req.postDataJSON() ?? {}
    const reply = json => route.fulfill({ json })
    const empty = () => route.fulfill({ status: 204 })
    const match = profiles.find(item => item.id === id)
    calls.push({ id, action, params, method: req.method() })
    if (!id && req.method() === 'GET') return reply({ profiles })
    if (id === 'test') return reply({ version: '9.7.2' })
    if (!id || req.method() === 'PUT') {
      const { password, savePassword, ...fields } = params
      const item = { ...fields, hasPassword: savePassword, connected: false, projectIds: [], revision: (match?.revision ?? 0) + 1, id: id ?? 'new' }
      if (match) Object.assign(match, item)
      else profiles.push(item)
      return reply({ profile: item })
    }
    if (req.method() === 'DELETE') {
      profiles.splice(profiles.indexOf(match), 1)
      return empty()
    }
    if (action === 'connect') {
      match.connected = true
      return reply({ version: '9.7.2' })
    }
    if (action === 'disconnect') {
      match.connected = false
      return empty()
    }
    if (['link', 'unlink'].includes(action)) {
      match.projectIds = action === 'link' ? [params.projectId] : []
      return reply({ profile: match })
    }
    if (action === 'schemas') return reply({ items: ['loja', 'loja_extra'], nextOffset: null })
    if (action === 'objects') {
      const items = ['clientes', 'itens_pedido', 'pedidos', 'pedidos_pagos', 'produtos']
        .filter(name => name.includes(params.search ?? ''))
        .map(name => ({ name, type: name === 'pedidos_pagos' ? 'view' : 'table' }))
      return reply({ items, nextOffset: null })
    }
    if (action === 'structure') return reply(structure)
    if (action === 'rows') {
      const status = id === 'dev' ? 'Pago' : 'Homologado'
      const rows = params.cursor ? [['1012', null, 'Pendente', '0.00']] : [
        ['1048', '21', status, '189.90'], ['1047', '38', 'Pendente', '75.00'], ['1046', '47', status, '320.00'],
        ['1045', '21', 'Enviado', '54.90'], ['1044', '62', status, '129.00'],
      ]
      return reply({ columns, rows, nextCursor: params.cursor ? null : 'next-' + id, stable: true, limited: false })
    }
    return route.abort()
  })
  return { calls, errors }
}
const profiles = () => [profile('dev', 'Loja local', 3306, 'development'), profile('hml', 'Loja de testes', 3307, 'staging')]
const button = (parent, name) => parent.getByRole('button', { name, exact: true })
const region = (page, name) => page.getByRole('region', { name, exact: true })
const window = page => page.locator('#window-databases')
const panel = page => page.locator('#tool-tab-databases').click()

export { mock, profiles, panel, button, region, window as dbWindow, structure, column }

export function databaseTests({ workspace, click }) {
  test('Bancos de dados mantém duas conexões, abas homônimas e páginas independentes', async t => {
    const page = await workspace(t, 1440, 880)
    const { calls, errors } = await mock(page, profiles())
    await panel(page)
    await click(page, 'Fixar painel de ferramentas')
    const local = region(page, 'Loja local')
    const hml = region(page, 'Loja de testes')
    await click(local, 'Expandir Loja local')
    await click(hml, 'Expandir Loja de testes')
    await click(local, 'Detalhes de pedidos')
    await local.getByText('FK cliente_id → loja.clientes').waitFor()
    await click(local, 'Detalhes de pedidos')
    const localTable = button(local, 'Tabela pedidos')
    await localTable.dblclick()
    const db = window(page)
    await db.getByRole('table', { name: 'Colunas' }).waitFor()
    assert.equal(calls.filter(c => c.action === 'rows').length, 0)
    await click(db, 'Dados')
    await db.getByText('Pago', { exact: true }).first().waitFor()
    await click(db, 'Próxima página')
    await db.getByText('1012', { exact: true }).waitFor()
    await button(hml, 'Tabela pedidos').press('Enter')
    await db.getByRole('table', { name: 'Colunas' }).waitFor()
    await click(db, 'Dados')
    await db.getByText('Homologado', { exact: true }).first().waitFor()
    assert.equal(await db.getByRole('tab').count(), 2)
    assert.equal(await page.locator('#task-databases').count(), 1)
    await db.getByRole('tab').first().click()
    await db.getByText('1012', { exact: true }).waitFor()
    assert.equal(await local.locator('.picked').count(), 1)
    assert.equal(await hml.locator('.picked').count(), 0)
    await localTable.dblclick()
    assert.equal(await db.getByRole('tab').count(), 2)
    assert.deepEqual(calls.filter(c => c.action === 'rows').map(c => [c.id, c.params.cursor]),
      [['dev', undefined], ['dev', 'next-dev'], ['hml', undefined]])
    await click(db, 'Página anterior')
    await click(db, 'Filtrar registros')
    await db.getByLabel('Coluna do filtro').selectOption('status')
    await db.getByLabel('Valor do filtro').fill('Pago')
    await click(db, 'Aplicar')
    await click(db, 'Inspecionar registro 1')
    assert.deepEqual(calls.filter(c => c.action === 'rows').at(-1).params.filter, { column: 'status', operator: 'eq', value: 'Pago' })
    await click(db, 'Fechar registro')
    await click(local, 'Opções de Loja local')
    await click(local, 'Desconectar')
    await db.getByText('Homologado', { exact: true }).first().waitFor()
    assert.equal(await db.getByRole('tab').count(), 1)
    await click(hml, 'loja_extra')
    await button(hml, 'Tabela pedidos').nth(1).dblclick()
    await db.getByRole('table', { name: 'Colunas' }).waitFor()
    assert.equal(await db.getByRole('tab').count(), 2)
    assert.equal(calls.filter(c => c.action === 'structure').at(-1).params.schema, 'loja_extra')
    assert.deepEqual(errors, [])
  })

  test('Bancos de dados pesquisa no esquema e limpa apenas os resultados da conexão expirada', async t => {
    const page = await workspace(t, 1366, 825)
    const servers = profiles()
    const { calls, errors } = await mock(page, servers)
    await panel(page)
    await click(page, 'Fixar painel de ferramentas')
    const local = region(page, 'Loja local')
    const other = region(page, 'Loja de testes')
    const db = window(page)
    await click(local, 'Expandir Loja local')
    await click(local, 'Pesquisar tabelas e views')
    await local.getByLabel('Nome em Tabelas e views').fill('pedidos')
    await click(local, 'Buscar por nome')
    await button(local, 'View pedidos_pagos').waitFor()
    assert.equal(await button(local, 'Tabela clientes').count(), 0)
    assert.equal(calls.filter(c => c.action === 'objects').at(-1).params.search, 'pedidos')
    await button(local, 'Tabela pedidos').dblclick()
    await click(db, 'Dados')
    await db.getByText('Pago', { exact: true }).first().waitFor()
    await click(other, 'Expandir Loja de testes')
    await button(other, 'Tabela pedidos').dblclick()
    await click(db, 'Dados')
    await db.getByText('Homologado', { exact: true }).first().waitFor()
    servers[1].connected = false
    await page.route('**/api/databases/hml/rows', route => route.fulfill({ status: 409, json: { message: 'Conexão expirada.' } }))
    await click(db, 'Atualizar dados')
    await db.getByText('Pago', { exact: true }).first().waitFor()
    await button(other, 'Conectar a Loja de testes').waitFor()
    assert.equal(await db.getByRole('tab').count(), 1)
    assert.equal(await db.getByText('Homologado', { exact: true }).count(), 0)
    assert.deepEqual(errors, [])
  })

  test('Bancos de dados cadastra, testa, vincula e exclui perfil sem copiar a senha', async t => {
    const page = await workspace(t, 1152, 810)
    const { calls, errors } = await mock(page, [])
    await panel(page)
    await click(page, 'Nova conexão')
    const modal = page.getByRole('dialog')
    await modal.getByLabel('Nome da conexão').fill('Loja local')
    await modal.getByLabel('Servidor', { exact: true }).fill('localhost')
    await modal.getByLabel('Porta').fill('3307')
    await modal.getByLabel('Usuário do banco').fill('leitor')
    await modal.getByLabel('Senha', { exact: true }).fill('exemplo fictício')
    await modal.getByLabel('Guardar senha protegida na minha conta').check()
    await click(modal, 'Testar conexão')
    await modal.getByText(/MySQL v9.7.2/).waitFor()
    await click(modal, 'Salvar')
    await click(page, 'Conectar a Loja local')
    assert.equal(await modal.locator('[type=password]').count(), 0)
    await click(modal, 'Conectar')
    await click(page, 'loja')
    await button(page, 'Tabela pedidos').dblclick()
    await window(page).getByRole('table', { name: 'Colunas' }).waitFor()
    assert.equal(calls.filter(c => c.action === 'structure').at(-1).params.projectId, null)
    await click(page, 'Selecionar projeto')
    await page.locator('#project-selector .projects button').click()
    await window(page).waitFor({ state: 'detached' })
    await panel(page)
    await click(page, 'Opções de Loja local')
    await click(page, 'Vincular a MadHive')
    await click(page, 'Opções de Loja local')
    await click(page, 'Desvincular de MadHive')
    await click(page, 'Opções de Loja local')
    await click(page, 'Duplicar sem senha')
    assert.equal(await modal.getByLabel('Senha', { exact: true }).inputValue(), '')
    assert.equal(await modal.getByLabel('Guardar senha protegida na minha conta').isChecked(), false)
    await click(modal, 'Cancelar')
    await click(page, 'Editar conexão')
    await modal.getByLabel('Nome da conexão').fill('Local atualizada')
    await click(modal, 'Salvar')
    await click(page, 'Opções de Local atualizada')
    await click(page, 'Excluir conexão')
    await click(modal, 'Excluir conexão')
    await page.getByText('Nenhuma conexão cadastrada').waitFor()
    assert.equal(calls.filter(c => c.action === 'link').at(-1).params.projectId, 'mh')
    assert.equal(calls.filter(c => c.params.password).length, 2)
    assert.deepEqual(errors, [])
  })

  test('Bancos de dados no celular preserva modal, árvore e resultado ao mudar de largura', async t => {
    const page = await workspace(t, 390, 850, true)
    const { errors } = await mock(page, profiles())
    await click(page, 'Ferramentas')
    await click(page, 'Bancos de dados')
    await click(page, 'Nova conexão')
    await page.setViewportSize({ width: 1024, height: 760 })
    await page.locator('.db-dialog:modal').waitFor()
    await page.setViewportSize({ width: 320, height: 730 })
    await click(page.getByRole('dialog'), 'Cancelar')
    await click(page, 'Ferramentas')
    await click(page, 'Bancos de dados')
    await click(page, 'Expandir Loja local')
    await button(page, 'Tabela pedidos').tap()
    const db = window(page)
    await click(db, 'Dados')
    await db.getByText('Pago', { exact: true }).first().waitFor()
    await click(db, 'Objetos')
    await button(page, 'Tabela pedidos').waitFor()
    await click(page.locator('#window-tool-databases'), 'Fechar Bancos de dados')
    await db.getByText('Pago', { exact: true }).first().waitFor()
    await page.setViewportSize({ width: 1280, height: 800 })
    await click(db, 'Objetos')
    await button(page, 'Tabela pedidos').waitFor()
    await db.getByText('Pago', { exact: true }).first().waitFor()
    assert.equal(await db.getByRole('tab').count(), 1)
    assert.deepEqual(errors, [])
  })
}
