import assert from 'node:assert/strict'
import test from 'node:test'

const path = 'src/pedido.ts'
const head = 'a'.repeat(40)
const review = 'd'.repeat(64)
const tag = 'Atual · aaaaaaaa'
const side = (label, text) => ({ label, text, mode: '100644' })
const block = (ours, theirs) => '<<<<<<< HEAD\r\n' + ours + '\r\n=======\r\n' + theirs + '\r\n>>>>>>> tema\r\n'
const detail = {
  path, kind: 'Conteúdo', review, operation: 'Merge', editable: true, canUseDisk: false,
  base: side('Base comum', 'antigo'), ours: side(tag, 'local'), theirs: side('Entrada · bbbbbbbb', 'outra'),
  result: side('Resultado no disco', 'início\r\n' + block('local', 'outra') + 'meio\r\n' + block('a\r\nb', 'c') + 'fim'),
}

async function open(page, click, data = detail) {
  const errors = [], changes = []
  const status = {
    version: '1'.repeat(64), roots: ['loja'], root: 'loja', branch: 'main', head,
    bare: false, shallow: false, remote: false, operation: data.operation, refs: [],
    upstream: null, push: null, ahead: null, behind: null, truncated: false,
    changes: [{ path, x: 'U', y: 'U', conflict: true }],
  }
  page.on('pageerror', reason => errors.push(reason.message))
  await page.route('**/api/projects/mh/git/**', route => {
    const action = route.request().url().split('/').at(-1)
    if (action === 'status') return route.fulfill({ json: status })
    if (action === 'conflict-detail') return route.fulfill({ json: data })
    if (!action.startsWith('operation-') && action !== 'conflict-resolve') return route.abort()
    changes.push({ action, ...route.request().postDataJSON() })
    status.changes = []
    status.version = '2'.repeat(64)
    if (action.startsWith('operation-')) status.operation = null
    return route.fulfill({ json: { message: 'Resolução preparada' } })
  })
  await click(page, 'Selecionar projeto')
  await page.locator('#project-selector .projects button').click()
  const mobile = page.viewportSize().width < 640
  if (mobile) {
    await click(page, 'Ferramentas')
    await click(page, 'Git')
  } else {
    await page.locator('#tool-tab-git').click()
    await click(page, 'Fixar painel de ferramentas')
  }
  const panel = page.locator(mobile ? '#window-tool-git' : '#tool-section-git')
  const center = panel.getByRole('region', { name: 'Central de conflitos' })
  const editor = page.locator('#window-mad-editor .conflict-editor:visible')
  await center.waitFor()
  return { center, editor, changes, errors }
}

export function gitConflictsTests({ workspace, click }) {
  test('Git resolve no MadEditor por trecho, ambos ou linhas e protege a edição antes de continuar o merge', async t => {
    const page = await workspace(t, 1440, 900)
    const { center, editor, changes, errors } = await open(page, click)
    assert.equal(await center.getByRole('button', { name: 'Continuar' }).isDisabled(), true)
    await click(center, 'Resolver · ' + path)
    const dialog = editor.getByRole('dialog')
    const draft = editor.getByRole('textbox', { name: 'Editar texto' })
    await draft.waitFor()
    await click(editor, 'Marcar resolução')
    assert.equal(await dialog.getByRole('button', { name: 'Confirmar resolução' }).isDisabled(), true)
    await click(dialog, 'Cancelar')
    await click(editor, 'Próximo conflito')
    assert.equal(await editor.getByLabel(tag, { exact: true }).inputValue(), 'a\nb\n')
    await click(editor, 'Conflito anterior')
    await click(editor, 'Usar trecho de ' + tag)
    await editor.getByText(/Resultado · não salvo/).waitFor()
    await click(page, 'Fechar Resolver conflito · loja/' + path)
    await click(page.getByRole('dialog', { name: 'Alterações não salvas' }), 'Cancelar')
    await click(center, 'Resolver · ' + path)
    await editor.getByText('Trecho 1 de 1').waitFor()
    assert.equal(await page.locator('#window-mad-editor [role=tab]').count(), 1)
    await click(editor, 'Usar ambos')
    assert.doesNotMatch(await draft.innerText(), /<<<<<<</)
    await click(editor, 'Desfazer')
    const first = editor.getByLabel(tag, { exact: true })
    await first.evaluate(input => { input.focus(); input.setSelectionRange(2, 3) })
    await click(editor, 'Usar linhas selecionadas')
    await click(editor, 'Marcar resolução')
    await dialog.getByLabel('Modo').selectOption('100755')
    assert.equal(changes.length, 0)
    await click(dialog, 'Confirmar resolução')
    await editor.getByText('Resolução preparada').waitFor()
    const prepared = editor.getByRole('textbox', { name: 'Resultado preparado' })
    assert.equal(await prepared.inputValue(), 'início\nlocal\nmeio\nb\nfim')
    assert.equal(await prepared.isEditable(), false)
    assert.equal(await page.getByRole('tab', { name: 'Resolver conflito · loja/' + path }).getAttribute('aria-description'), null)
    assert.deepEqual(changes, [{ action: 'conflict-resolve', path, review, root: 'loja', version: '1'.repeat(64),
      text: 'início\r\nlocal\r\nmeio\r\nb\r\nfim', mode: '100755', choice: 'text', confirmed: true }])
    await click(center, 'Continuar')
    await click(center.getByRole('dialog'), 'Continuar')
    await center.waitFor({ state: 'hidden' })
    assert.deepEqual(changes[1], { action: 'operation-continue', root: 'loja', version: '2'.repeat(64), confirmed: true })
    assert.deepEqual(errors, [])
  })

  test('Git salva uma cópia do resultado parcial em uma aba limpa sem marcar o conflito resolvido', async t => {
    const page = await workspace(t, 1440, 900)
    const { center, editor, changes, errors } = await open(page, click)
    let saved = ''
    await page.route('**/api/projects/mh/files?**', route => route.fulfill({
      json: { entries: [], nextOffset: null, totals: { directories: 0, files: 0 } },
    }))
    for (const action of ['create', 'preview']) {
      await page.route('**/api/projects/mh/files/' + action, route => {
        if (action === 'create') saved = route.request().postDataJSON().text
        return route.fulfill({ status: action === 'create' ? 201 : 200, json: { kind: 'text', text: saved, encoding: 'utf-8' },
          headers: { 'X-Edit-Version': 'c'.repeat(64) } })
      })
    }
    await click(center, 'Resolver · ' + path)
    await editor.getByRole('textbox', { name: 'Editar texto' }).waitFor()
    await click(editor, 'Usar ambos')
    await editor.getByText('Resultado · não salvo').waitFor()
    await click(editor, 'Salvar como')
    const dialog = page.locator('#document-destination')
    await dialog.getByRole('textbox', { name: 'Nome do arquivo' }).fill('copia.ts')
    await click(dialog, 'Salvar como')
    const copy = page.getByRole('tab', { name: 'copia.ts' })
    assert.equal(await copy.getAttribute('aria-description'), null)
    assert.equal(await page.locator('#window-mad-editor [role=tab]').count(), 1)
    assert.match(saved, /local\r\noutra\r\nmeio\r\n<<<<<<< HEAD/)
    await click(page, 'Fechar copia.ts')
    await copy.waitFor({ state: 'hidden' })
    assert.equal(await page.getByRole('dialog', { name: 'Alterações não salvas' }).count(), 0)
    await click(center, 'Resolver · ' + path)
    await editor.getByRole('textbox', { name: 'Editar texto' }).waitFor()
    await click(editor, 'Usar ambos')
    const pending = page.getByRole('dialog', { name: 'Alterações não salvas' })
    await click(page, 'Fechar Resolver conflito · loja/' + path)
    await click(pending, 'Salvar')
    await click(dialog, 'Cancelar')
    await pending.waitFor({ state: 'hidden' })
    await editor.getByText('Resultado · não salvo').waitFor()
    await click(page, 'Fechar Resolver conflito · loja/' + path)
    await click(pending, 'Descartar')
    await editor.waitFor({ state: 'hidden' })
    assert.deepEqual(changes, [])
    assert.deepEqual(errors, [])
  })

  test('Git no celular resolve um binário com um lado completo e confirma antes de abortar o rebase', async t => {
    const page = await workspace(t, 390, 844, true)
    const { center, editor, changes, errors } = await open(page, click, {
      ...detail, operation: 'Rebase', editable: false, kind: 'Binário ou não textual',
      ours: { ...side('Destino do rebase', null), notice: 'Arquivo binário' },
      theirs: { ...side('Commit reaplicado', null), notice: 'Arquivo binário' },
      result: side('Resultado no disco', null),
    })
    await click(center, 'Pular commit')
    await click(center.getByRole('dialog'), 'Cancelar')
    await click(center, 'Resolver · ' + path)
    await click(editor, 'Commit reaplicado')
    assert.equal(await editor.getByRole('textbox').count(), 0)
    assert.equal(await editor.evaluate(el => el.scrollWidth <= el.clientWidth + 1), true)
    await click(editor, 'Marcar resolução')
    await editor.getByLabel('Versão final').selectOption('theirs')
    await click(editor, 'Confirmar resolução')
    await editor.getByText('Resolução preparada').waitFor()
    assert.deepEqual(changes, [{ action: 'conflict-resolve', path, review, root: 'loja', version: '1'.repeat(64),
      choice: 'theirs', confirmed: true }])
    await click(page, 'Ferramentas')
    await click(page, 'Git')
    await click(center, 'Abortar')
    await click(center.getByRole('dialog'), 'Cancelar')
    assert.equal(changes.length, 1)
    await click(center, 'Abortar')
    await click(center.getByRole('dialog'), 'Abortar')
    await center.waitFor({ state: 'hidden' })
    assert.equal(changes[1].action, 'operation-abort')
    assert.deepEqual(errors, [])
  })
}
