import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import test from 'node:test'

const path = 'src/cálculo.ts'
const header = 'diff --git a/' + path + ' b/' + path + '\n--- a/' + path + '\n+++ b/' + path + '\n'
const first = '@@ -1 +1 @@\n-antes\n+agora\n'
const second = '@@ -20 +20 @@\n-antigo\n+novo\n'
const hash = 'd'.repeat(40)

async function setup(page, click, mobile = false) {
  const commands = []
  const items = []
  const errors = []
  const status = {
    root: 'loja', roots: ['loja'], branch: 'main', head: hash, bare: false, shallow: false, remote: false,
    upstream: null, push: null, ahead: null, behind: null, truncated: false, operation: null, version: '1'.repeat(64),
    refs: [{ name: 'main', hash, type: 'local' }], changes: [{ path, x: '.', y: 'M', conflict: false }],
  }
  page.on('pageerror', e => errors.push(e.message))
  await page.route('**/api/projects/mh/git/**', async route => {
    const action = route.request().url().split('/').at(-1)
    const data = route.request().postDataJSON()
    const reply = json => route.fulfill({ json })
    if (action === 'status') return reply(status)
    if (action === 'shelf-list') return reply({ items })
    if (action === 'shelf-read') return reply(items.find(item => item.id === data.id))
    if (action === 'patch-export') return reply({ patch: header + first + second })
    if (action === 'patch-preview') return reply({
      paths: [path], files: [{ path, change: 'modify', added: 1, removed: 1 }], reverse: data.reverse, review: 'patch-ok',
    })
    if (action === 'version-preview') return reply({
      paths: [data.copy || path], exists: !data.copy, same: false, review: 'versao-ok',
      before: { label: 'Disco', size: 4, text: 'hoje' }, after: { label: 'Arquivo', size: 5, text: 'antes' },
    })
    if (action === 'stash-list') return reply({ entries: [{ hash, index: 0, date: '2026-12-10T12:00:00Z', subject: 'Em curso' }] })
    if (action === 'stash-files') return reply({
      staged: { files: [{ path, status: 'M' }] }, disk: { files: [] }, untracked: { files: [] },
    })
    commands.push({ action, data })
    if (action === 'shelf-save') items.unshift({
      id: String(commands.length), name: data.name, paths: data.paths || [path],
      kind: data.kind, body: data.patch, date: '2026-12-10T12:00:00Z',
    })
    if (action === 'shelf-delete') items.splice(items.findIndex(i => i.id === data.id), 1)
    status.version = String(commands.length + 1).repeat(64)
    return reply({ message: 'Concluído.' })
  })
  await click(page, 'Selecionar projeto')
  await page.locator('#project-selector .projects button').click()
  if (mobile) {
    await click(page, 'Ferramentas')
    await click(page, 'Git')
  } else {
    await page.locator('#tool-tab-git').click()
    await click(page, 'Fixar painel de ferramentas')
  }
  const panel = page.locator(mobile ? '#window-tool-git' : '#tool-section-git')
  await click(panel, 'Referências')
  return { panel, shelf: panel.locator('.git-shelves'), status, commands, errors }
}

export function gitShelvesTests({ workspace, click }) {
  test('Git guarda só o trecho escolhido, exporta os mesmos bytes e separa a reversão do patch', async t => {
    const page = await workspace(t, 1440, 900)
    const { panel, shelf, commands, errors } = await setup(page, click)
    await click(panel, 'Prateleiras e patches')
    await shelf.getByRole('checkbox', { name: path }).check()
    await shelf.getByLabel('Nome da lista').fill('Entrega')
    await click(shelf, 'Guardar lista')
    await shelf.getByRole('button', { name: /Entrega Lista/ }).waitFor()
    await click(shelf, 'Escolher trechos')
    await shelf.getByRole('checkbox', { name: /L1 →/ }).uncheck()
    await shelf.getByLabel('Nome da prateleira').fill('Cálculos')
    await click(shelf, 'Guardar na prateleira')
    await shelf.getByRole('button', { name: /Cálculos Prateleira/ }).click()
    assert.deepEqual(commands.map(c => c.action), ['shelf-save', 'shelf-save'])
    assert.deepEqual(commands[0].data.paths, [path])
    assert.equal(commands[1].data.patch, header + second)
    const downloading = page.waitForEvent('download')
    await click(shelf, 'Exportar patch')
    const download = await downloading
    assert.equal(await readFile(await download.path(), 'utf8'), header + second)
    await click(shelf, 'Conferir reversão')
    const confirm = shelf.getByRole('button', { name: 'Confirmar reversão' })
    await confirm.waitFor()
    await click(shelf, 'Limpar seleção')
    assert.equal(await confirm.count(), 0)
    await click(shelf, 'Selecionar tudo')
    await click(shelf, 'Conferir reversão')
    await click(shelf, 'Confirmar reversão')
    await shelf.getByRole('button', { name: 'Conferir aplicação' }).waitFor()
    assert.equal(commands[2].action, 'patch-apply')
    assert.equal(commands[2].data.reverse, true)
    assert.equal(commands[2].data.review, 'patch-ok')
    assert.deepEqual(errors, [])
  })

  test('Git importa um patch no celular e invalida a recuperação quando o nome da cópia muda', async t => {
    const page = await workspace(t, 390, 844, true)
    const { panel, shelf, commands, errors } = await setup(page, click, true)
    await click(panel, 'Prateleiras e patches')
    await click(shelf, 'Patches')
    const file = shelf.locator('input[type=file]')
    await file.setInputFiles({ name: 'externo.patch', mimeType: 'text/plain', buffer: Buffer.from(header + first) })
    await click(shelf, 'Conferir aplicação')
    await page.setViewportSize({ width: 320, height: 720 })
    assert.ok(await shelf.evaluate(el => el.scrollWidth <= el.clientWidth + 1))
    await click(shelf, 'Confirmar aplicação')
    await shelf.getByRole('button', { name: 'Conferir aplicação' }).waitFor()
    assert.equal(commands[0].data.reverse, false)
    await click(shelf, 'Versões')
    await shelf.getByLabel('Caminho do arquivo').fill(path)
    await shelf.locator('summary').click()
    await shelf.getByLabel('Nome do instantâneo').fill('Antes do cálculo')
    await click(shelf, 'Guardar versão atual')
    await shelf.getByRole('button', { name: /Antes do cálculo Instantâneo/ }).click()
    await click(shelf, 'Conferir recuperação')
    const confirm = shelf.getByRole('button', { name: 'Confirmar criação' })
    await confirm.waitFor()
    await shelf.getByLabel('Caminho da cópia').fill('outro.ts')
    assert.equal(await confirm.count(), 0)
    await click(shelf, 'Conferir recuperação')
    await confirm.click()
    await shelf.getByRole('button', { name: 'Conferir recuperação' }).waitFor()
    assert.deepEqual(commands.map(c => c.action), ['patch-apply', 'shelf-save', 'version-recover'])
    assert.deepEqual(commands[2].data.paths, ['outro.ts'])
    assert.equal(commands[2].data.id, '2')
    assert.equal(commands[2].data.review, 'versao-ok')
    assert.deepEqual(errors, [])
  })

  test('Git confirma a criação de branch a partir do stash selecionado', async t => {
    const page = await workspace(t, 1440, 900)
    const { panel, status, commands, errors } = await setup(page, click)
    status.changes = []
    await click(panel, 'Atualizar estado local')
    await click(panel, 'Stash')
    await panel.getByRole('button', { name: /stash@\{0\}/ }).click()
    await click(panel, 'Criar branch do stash…')
    assert.equal(await panel.getByRole('button', { name: 'Criar branch do stash' }).isDisabled(), true)
    await panel.getByLabel('Nome da nova branch').fill('retomar')
    await click(panel, 'Criar branch do stash')
    await panel.getByRole('button', { name: /stash@\{0\}/ }).waitFor()
    assert.deepEqual(commands, [{
      action: 'stash-branch',
      data: { index: 0, hash, name: 'retomar', confirmed: true, root: 'loja', version: '1'.repeat(64) },
    }])
    assert.deepEqual(errors, [])
  })
}
