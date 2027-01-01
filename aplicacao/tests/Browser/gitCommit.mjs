import assert from 'node:assert/strict'
import test from 'node:test'

const head = 'a'.repeat(40)
const version = 'b'.repeat(64)
const review = 'c'.repeat(64)
const path = 'src/frete.ts'

export function gitCommitTests({ workspace, click }) {
  test('Git compõe e revisa o commit, mantém a mensagem após falha e limpa só depois do sucesso', async t => {
    const page = await workspace(t, 1440, 900)
    const repo = {
      root: 'loja', roots: ['loja'], branch: 'main', head, bare: false, shallow: false, remote: false,
      upstream: null, push: null, ahead: null, behind: null, truncated: false, operation: null, version,
      refs: [{ type: 'local', name: 'main', hash: head }], changes: [{ path, x: 'M', y: 'M', conflict: false }],
    }
    const commits = []
    const errors = []
    page.on('pageerror', error => errors.push(error.message))
    await page.route('**/api/projects/mh/git/status', route => route.fulfill({ json: repo }))
    await page.route('**/api/projects/mh/git/local/commit-preview', route => route.fulfill({ json: {
      base: head, review, files: [{ path, status: 'M' }], warnings: ['Há uma marcação TODO.'],
      name: 'Ana', email: 'ana@example.test', signing: false, signByDefault: false,
      lastAuthor: 'Ana <ana@example.test>', hooks: [], hooksAllowed: false, recent: ['Último commit'],
    } }))
    await page.route('**/api/projects/mh/git/local/commit', route => {
      commits.push(route.request().postDataJSON())
      if (commits.length === 1) return route.fulfill({ status: 422, json: { message: 'Falha simulada na verificação.' } })
      repo.head = 'd'.repeat(40)
      repo.version = 'e'.repeat(64)
      repo.changes[0].x = '.'
      return route.fulfill({ json: { message: 'Commit criado.', hash: repo.head } })
    })
    await click(page, 'Selecionar projeto')
    await page.locator('#project-selector .projects button').click()
    await page.locator('#tool-tab-git').click()
    await click(page, 'Fixar painel de ferramentas')
    const composer = page.locator('#tool-section-git .git-composer')
    const summary = composer.locator(':scope > summary')
    const input = composer.getByLabel('Mensagem de commit', { exact: true })
    const message = 'fix(entrega): Corrigir a taxa'
    await summary.click()
    await composer.getByText('Mensagem guiada e modelos', { exact: true }).click()
    await composer.getByRole('combobox', { name: 'Tipo' }).selectOption('fix')
    await composer.getByLabel('Escopo', { exact: true }).fill('entrega')
    await composer.getByLabel('Descrição', { exact: true }).fill('Corrigir a taxa')
    await click(composer, 'Usar mensagem guiada')
    assert.equal(await input.inputValue(), message)
    await composer.getByLabel('Corrigir último commit').check()
    await page.waitForFunction(() => document.querySelector('.git-composer textarea')?.value === 'Último commit')
    await composer.getByLabel('Corrigir último commit').uncheck()
    await page.waitForFunction(value => document.querySelector('.git-composer textarea')?.value === value, message)
    await click(composer, 'Revisar commit')
    await composer.getByRole('button', { name: 'Revisar ' + path }).waitFor()
    const confirm = composer.getByRole('button', { name: 'Confirmar commit' })
    const acknowledge = composer.getByLabel('Conferi os avisos e quero continuar')
    assert.equal(await confirm.isDisabled(), true)
    assert.equal(commits.length, 0)
    await acknowledge.check()
    await confirm.click()
    await composer.getByText('Falha simulada na verificação.').waitFor()
    assert.equal(await input.inputValue(), message)
    await click(composer, 'Revisar commit')
    await acknowledge.check()
    await confirm.click()
    await page.waitForFunction(() => document.querySelector('.git-composer')?.open === false)
    await summary.click()
    await input.waitFor()
    assert.equal(await input.inputValue(), '')
    assert.equal(commits.length, 2)
    assert.deepEqual(commits[0], commits[1])
    assert.equal(commits[1].review, review)
    assert.equal(commits[1].version, version)
    assert.equal(commits[1].root, 'loja')
    assert.equal(commits[1].message, message)
    assert.equal(commits[1].amend, false)
    assert.deepEqual(errors, [])
  })
}
