import assert from 'node:assert/strict'
import test from 'node:test'

const first = 'src/a.txt'
const second = 'tests/b.txt'
const both = 'src/ambos.txt'
const version = 'c'.repeat(64)
const head = 'b'.repeat(40)
const button = (panel, name) => panel.getByRole('button', { name, exact: true })

export function gitIndexTests({ workspace, click }) {
  test('Git prepara e retira por arquivo e seleção, e pede confirmação antes de substituir uma versão', async t => {
    const page = await workspace(t, 1440, 900)
    const errors = []
    const calls = []
    page.on('pageerror', error => errors.push(error.message))
    const status = {
      roots: [''], root: '', branch: 'main', head, bare: false, shallow: false, remote: false, operation: null,
      upstream: null, push: null, ahead: null, behind: null, truncated: false, version,
      refs: [{ name: 'main', type: 'local', hash: head }],
      changes: [
        { path: first, x: '.', y: 'M', conflict: false },
        { path: second, x: '.', y: 'M', conflict: false },
        { path: both, x: 'M', y: 'M', conflict: false },
      ],
    }
    await page.route('**/api/projects/mh/git/**', route => {
      const action = route.request().url().split('/').at(-1)
      if (action === 'status') return route.fulfill({ json: status })
      if (action === 'disk-review') return route.fulfill({ json: { diskVersion: 'conferida' } })
      if (!['stage', 'unstage', 'restore'].includes(action)) return route.abort()
      const input = route.request().postDataJSON()
      calls.push({ action, ...input })
      for (const file of status.changes) {
        if (!input.paths.includes(file.path)) continue
        file.x = action === 'stage' ? 'M' : '.'
        file.y = action === 'unstage' ? 'M' : '.'
      }
      status.changes = status.changes.filter(file => file.x !== '.' || file.y !== '.')
      return route.fulfill({ json: {} })
    })
    await click(page, 'Selecionar projeto')
    await page.locator('#project-selector .projects button').click()
    await page.locator('#tool-tab-git').click()
    const panel = page.locator('#tool-section-git')
    await button(panel, 'Preparar · ' + first).waitFor()
    await click(page, 'Fixar painel de ferramentas')

    await click(panel, 'Preparar · ' + first)
    await click(panel, 'Retirar do preparo · ' + first)
    await button(panel, 'Preparar · ' + first).waitFor()
    await click(panel, 'Selecionar alterações')
    for (const name of [first, second]) {
      await panel.getByRole('checkbox', { name: 'Selecionar para preparar · ' + name }).check()
    }
    await click(panel, 'Preparar seleção (2)')
    await panel.getByRole('checkbox', { name: 'Selecionar para retirar do preparo · ' + second }).waitFor()
    await click(panel, 'Selecionar alterações')
    await click(panel, 'Retirar do preparo · ' + first)
    await button(panel, 'Preparar · ' + first).waitFor()
    await click(panel, 'Opções de ' + first)
    const dialog = page.locator('dialog.index-action[open]')
    const restore = 'Restaurar no disco a partir do índice…'
    await click(panel, restore)
    await click(dialog, 'Cancelar')
    assert.equal(calls.length, 4)
    await click(panel, restore)
    await click(dialog, 'Restaurar no disco')
    await button(panel, 'Opções de ' + first).waitFor({ state: 'detached' })

    await click(panel, 'Mostrar como árvore')
    await click(panel, 'Preparar · pasta src')
    await dialog.getByText(/parcialmente preparadas/).waitFor()
    await click(dialog, 'Preparar')
    await button(panel, 'Preparar · ' + both).waitFor({ state: 'detached' })
    assert.deepEqual(calls, [
      { action: 'stage', paths: [first], root: '', version },
      { action: 'unstage', paths: [first], root: '', version },
      { action: 'stage', paths: [first, second], root: '', version },
      { action: 'unstage', paths: [first], root: '', version },
      { action: 'restore', paths: [first], confirmed: true, diskVersion: 'conferida', root: '', version },
      { action: 'stage', paths: [both], root: '', version },
    ])
    assert.deepEqual(errors, [])
  })
}
