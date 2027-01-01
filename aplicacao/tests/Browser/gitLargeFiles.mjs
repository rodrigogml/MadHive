import assert from 'node:assert/strict'
import test from 'node:test'

async function setup(page, click, mobile = false) {
  const path = 'arte/Fundo do catálogo.psd'
  const endpoint = 'https://git.example.test/equipe/loja.git/info/lfs'
  const head = 'a'.repeat(40)
  const state = {
    version: '0'.repeat(64), root: '', roots: [''], branch: 'main', head, operation: null, changes: [],
    bare: false, shallow: false, remote: true, ahead: null, behind: null, truncated: false,
    refs: [{ name: 'main', type: 'local', hash: head }],
  }
  const pointer = { oid: 'a41d81335bcb7d084fa28b2ee916172fd0892d6140a0b757c2b46b5f83120258', size: 48234496 }
  const item = {
    path, bytes: mobile ? pointer.size : 133, lfs: true, pointer: mobile ? null : pointer,
    onDisk: mobile ? null : pointer, review: 'prévia', available: false, canStage: mobile,
  }
  const svn = mobile ? { enabled: true, tip: head, url: 'https://git.example.test/svn/loja' }
    : { enabled: false, message: 'Ponte Git SVN desativada no servidor.' }
  const requests = []
  const errors = []
  page.on('pageerror', error => errors.push(error.message))
  await page.route('**/api/projects/mh/git/**', async route => {
    const input = route.request().postDataJSON()
    const op = route.request().url().split('/').at(-1)
    const json = value => route.fulfill({ json: value })
    if (op === 'status') return json(state)
    if (op === 'large-list') return json({
      items: [item], checked: 10, more: false, threshold: 2097152, limit: 536870912,
      targets: [{ remote: 'origin', url: endpoint }], svn,
    })
    if (op === 'large-inspect') return json(item)
    requests.push({ op, input })
    if (op === 'lfs-locks') return json({ locks: [{ id: '42', owner: 'Ana' }] })
    if (op === 'lfs-fetch') Object.assign(item, { available: true, canCheckout: true, review: 'recebido' })
    if (op === 'large-stage') Object.assign(item, { pointer, available: true, canStage: false, canCollapse: true })
    return json({ message: 'Operação concluída.' })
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
  await click(panel, 'Arquivos grandes e SVN')
  const large = panel.locator('.git-large')
  await click(large, 'Inspecionar ' + path)
  return { large, path, endpoint, errors, requests, svn }
}

export function gitLargeFilesTests({ workspace, click }) {
  test('Git LFS confirma destino, separa recebimento da expansão e revalida a trava selecionada', async t => {
    const page = await workspace(t, 1440, 960)
    const { large, requests, endpoint, path, errors } = await setup(page, click)
    await click(large, 'Receber objeto')
    await large.getByText(endpoint, { exact: true }).waitFor()
    await click(large, 'Cancelar')
    assert.deepEqual(requests, [])
    await click(large, 'Receber objeto')
    await click(large, 'Confirmar operação')
    await large.getByText('Expandir no disco').waitFor()
    assert.equal(requests[0].input.target, endpoint)
    assert.equal(requests[0].input.path, path)
    assert.equal(requests[0].input.confirmed, true)
    await click(large, 'Consultar travas')
    await large.getByText('Ana', { exact: true }).waitFor()
    await click(large, 'Liberar trava')
    await click(large, 'Confirmar operação')
    await large.getByText('Expandir no disco').waitFor()
    assert.deepEqual(requests.map(item => item.op), ['lfs-fetch', 'lfs-locks', 'lfs-unlock'])
    assert.equal(requests[2].input.review, 'recebido')
    assert.equal(requests[2].input.id, '42')
    await click(large, 'Voltar à lista de arquivos')
    await large.getByText('Ponte Git SVN', { exact: true }).click()
    await large.getByText('Ponte Git SVN desativada no servidor.').waitFor()
    assert.deepEqual(errors, [])
  })

  test('Git LFS no celular prepara ponteiro e importa o espelho SVN sem atualizar pela rede', async t => {
    const page = await workspace(t, 375, 812, true)
    const { large, requests, errors, svn } = await setup(page, click, true)
    await click(large, 'Preparar ponteiro')
    await click(large, 'Confirmar operação')
    await large.getByText('Repor ponteiro').waitFor()
    assert.equal(requests[0].input.review, 'prévia')
    assert.equal(await large.evaluate(el => el.scrollWidth <= el.clientWidth), true)
    await click(large, 'Voltar à lista de arquivos')
    await large.getByText('Ponte Git SVN', { exact: true }).click()
    await click(large, 'Importar espelho')
    await click(large, 'Confirmar operação')
    await large.getByText('Operação concluída.').waitFor()
    assert.deepEqual(requests.map(item => item.op), ['large-stage', 'svn-fetch'])
    assert.equal(requests[1].input.refresh, false)
    assert.equal(requests[1].input.url, svn.url)
    assert.equal(requests[1].input.tip, svn.tip)
    assert.deepEqual(errors, [])
  })
}
