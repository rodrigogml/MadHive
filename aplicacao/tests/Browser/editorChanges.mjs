import assert from 'node:assert/strict'
import test from 'node:test'

export function editorChangesTests({ workspace, openFileTool, click }) {
  test('Media Editor acompanha renomeação e movimento de pasta e mantém a leitura após exclusão', async t => {
    const page = await workspace(t, 1440, 900)
    const editor = page.locator('#window-media-editor')
    const tab = name => editor.getByRole('tab', { name, exact: true })
    const text = editor.getByRole('region', { name: 'Texto original' }).locator('pre')
    const reads = []
    const operations = []
    const errors = []
    page.on('pageerror', error => errors.push(error.message))
    let filename = 'ação.txt'
    let parent = ''
    let deleted = false

    await page.route('**/api/projects/mh/files?**', route => {
      const path = new URL(route.request().url()).searchParams.get('path')
      const entries = []
      if (!path) entries.push({ name: 'destino', path, type: 'directory' })
      if (!deleted && path === parent) entries.push({ name: 'docs', path, type: 'directory' })
      if (!deleted && path === (parent ? parent + '/docs' : 'docs')) entries.push({ name: filename, path, type: 'file' })
      const directories = entries.filter(item => item.type === 'directory').length
      return route.fulfill({ json: { entries, nextOffset: null, totals: { directories, files: entries.length - directories } } })
    })
    await page.route('**/api/projects/mh/files/preview', route => {
      const { path, name } = route.request().postDataJSON()
      reads.push(path + '/' + name)
      return route.fulfill({ json: { kind: 'text', text: parent ? 'Conteúdo atualizado' : 'Conteúdo inicial' } })
    })
    await page.route('**/api/projects/mh/files/rename', route => {
      const data = route.request().postDataJSON()
      operations.push(data)
      filename = data.newName
      return route.fulfill({ json: { name: filename } })
    })
    await page.route('**/api/projects/mh/files', route => {
      const { operation, path, items, destination } = route.request().postDataJSON()
      operations.push({ operation, path, items })
      if (operation === 'move') parent = destination
      if (operation === 'delete') deleted = true
      return route.fulfill({
        contentType: 'application/x-ndjson', body: JSON.stringify({ path, name: items[0], status: 'done' }) + '\n',
      })
    })

    const panel = await openFileTool(page)
    await click(page, 'Fixar painel de ferramentas')
    await click(panel, 'Abrir pasta docs')
    await click(panel, 'Abrir arquivo ação.txt')
    await text.filter({ hasText: 'Conteúdo inicial' }).waitFor()
    const id = await tab('docs/ação.txt').getAttribute('id')
    assert.ok(id)

    await click(panel, 'ação.txt')
    await click(panel, 'Renomear')
    const rename = page.getByRole('dialog', { name: 'Renomear' })
    await rename.getByRole('textbox', { name: 'Novo nome' }).fill('guia.txt')
    await click(rename, 'Renomear')
    assert.equal(await tab('docs/guia.txt').getAttribute('id'), id)
    await panel.getByRole('button', { name: 'Abrir arquivo guia.txt' }).waitFor()

    await click(panel, 'Subir um nível')
    await click(panel, 'docs')
    await click(panel, 'Mover')
    const move = page.getByRole('dialog', { name: /^Mover/ })
    await click(move, 'destino')
    await move.getByText('MadHive / destino', { exact: true }).waitFor()
    await click(move, 'Mover para esta pasta')
    assert.equal(await tab('destino/docs/guia.txt').getAttribute('id'), id)
    assert.equal(await editor.getByRole('tab').count(), 1)
    assert.match(await text.textContent(), /Conteúdo inicial/)
    assert.deepEqual(reads, ['docs/ação.txt'])

    await click(editor, 'Atualizar')
    await text.filter({ hasText: 'Conteúdo atualizado' }).waitFor()
    await click(panel, 'Abrir pasta destino')
    await click(panel, 'docs')
    await click(panel, 'Excluir')
    await click(page.getByRole('dialog', { name: /^Excluir/ }), 'Excluir permanentemente')
    await editor.getByRole('status').filter({ hasText: /não está mais disponível/ }).waitFor()
    assert.equal(await tab('destino/docs/guia.txt').getAttribute('id'), id)
    assert.match(await text.textContent(), /Conteúdo atualizado/)
    for (const name of ['Atualizar', 'Baixar']) {
      assert.equal(await editor.getByRole('button', { name, exact: true }).isDisabled(), true)
    }
    assert.deepEqual(reads, ['docs/ação.txt', 'destino/docs/guia.txt'])
    assert.deepEqual(operations, [
      { path: 'docs', name: 'ação.txt', newName: 'guia.txt' },
      { operation: 'move', path: '', items: ['docs'] },
      { operation: 'delete', path: 'destino', items: ['docs'] },
    ])
    assert.deepEqual(errors, [])
  })
}
