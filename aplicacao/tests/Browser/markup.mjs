import assert from 'node:assert/strict'
import test from 'node:test'

const button = (root, name) => root.getByRole('button', { name, exact: true })
const click = (root, name) => button(root, name).click()
const source = page => page.getByRole('region', { name: /^Texto (original|formatado)$/ })
const text = page => source(page).locator('pre').textContent()
const highlight = (page, line) => source(page).locator(`.line-highlight[data-line="${line}"]`).waitFor()

async function select(page, name) {
  const toggle = button(page, 'Estrutura')
  if (await toggle.getAttribute('aria-expanded') !== 'true') await toggle.click()
  await page.getByRole('tree').getByRole('treeitem', { name, exact: true }).click()
}

export function markupTests({ workspace, openFileTool }) {
  async function open(t, name, content, mobile = false) {
    const page = await workspace(t, mobile ? 390 : 1440, mobile ? 844 : 900, mobile)
    const errors = []
    const requests = []
    page.on('pageerror', error => errors.push(error.message))
    page.on('request', request => {
      const url = new URL(request.url())
      if (url.hostname === 'externo.invalid' || url.pathname.startsWith('/bloqueado')) requests.push(url.href)
    })
    t.after(() => {
      assert.deepEqual(errors, [])
      assert.deepEqual(requests, [])
    })
    await page.route('**/api/projects/mh/files?**', route => route.fulfill({
      json: { entries: [{ name, type: 'file' }], nextOffset: null, totals: { files: 1, directories: 0 } },
    }))
    await page.route('**/api/projects/mh/files/preview', route => {
      assert.equal(route.request().postDataJSON().name, name)
      return route.fulfill({ json: { kind: 'text', text: content, encoding: 'utf-8' } })
    })
    await click(await openFileTool(page), 'Abrir arquivo ' + name)
    await source(page.getByRole('tabpanel', { name, exact: true })).waitFor()
    return page
  }

  test('Marcação HTML mantém o destino entre os modos e isola conteúdo ativo sem requisitar recursos', async t => {
    const destination = '<h2 id="destino">Seção final</h2>'
    const sample = '<meta http-equiv="refresh" content="0;url=https://externo.invalid/ir">'
      + '<link rel="stylesheet" href="/bloqueado.css"><style>p{background:url(/bloqueado.png)}</style>'
      + '<script>parent.executouHTML = true</script>'
      + '<section><p>Início 🌐</p>' + '<p>Introdução</p>'.repeat(42) + '</section>\n'
      + destination + '<section onclick="executar()"><a href="javascript:executar()">Leia aqui</a>'
      + '<img src="https://externo.invalid/teste.png" alt="Mapa" onerror="executar()">'
      + '<iframe src="/bloqueado.html"></iframe><form><input name="senha"></form></section>'
      + '<section>' + '<p>Detalhes</p>'.repeat(36) + '</section>'
    const page = await open(t, 'página.html', sample)
    assert.equal(await button(page, 'Formatado').getAttribute('aria-pressed'), 'true')
    const line = (await text(page)).split('\n').indexOf(destination) + 1
    assert.ok(line > 42)
    await select(page, '<h2 id="destino">')
    await highlight(page, line)
    assert.ok(await source(page).evaluate(el => el === document.activeElement))
    await click(page, 'Visualização')
    const frame = page.getByTitle('Visualização estática de HTML')
    const view = frame.contentFrame()
    const target = view.locator(`h2#source-${sample.indexOf(destination)}[data-target]`)
    await target.waitFor()
    assert.equal(await frame.getAttribute('sandbox'), 'allow-same-origin')
    assert.match(await view.locator('meta[http-equiv="Content-Security-Policy"]').getAttribute('content'), /default-src 'none'/)
    assert.ok(await target.evaluate(el => el === document.activeElement && scrollY > 0))
    assert.equal(await target.textContent(), 'Seção final')
    assert.equal(await button(page, 'Mostrar caracteres ocultos').count(), 0)
    assert.equal(await view.locator('body :is(script,style,link,meta,img,a,iframe,form,input,[src],[href],[onclick],[onerror])').count(), 0)
    assert.match(await view.locator('body').textContent(), /Leia aquiMapa/)
    assert.equal(await page.evaluate(() => window.executouHTML), undefined)
    await click(page, 'Raw')
    await highlight(page, 2)
    assert.equal(await text(page), sample)
  })

  test('Marcação XML preserva texto misto, CDATA e xml:space ao formatar no celular', async t => {
    const mixed = '<p>Um  <b>texto</b> intercalado.</p>'
    const retained = '<a xml:space="preserve">  <x/><y/>\t </a>'
    const data = '<v><![CDATA[<i>  A </i>]]></v>'
    const original = '<doc>' + mixed + retained + data + '</doc>'
    const page = await open(t, 'texto.xml', original, true)
    assert.equal(await text(page), '<doc>\n  ' + mixed + '\n  ' + retained + '\n  ' + data + '\n</doc>')
    assert.equal(await button(page, 'Visualização').count(), 0)
    await button(page, 'Raw').tap()
    assert.equal(await text(page), original)
  })

  test('Marcação XSD localiza a propriedade aninhada e seu tipo na estrutura', async t => {
    const schema = '<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema"><xs:complexType name="Cliente">'
      + '<xs:attribute name="código" type="xs:string"/></xs:complexType></xs:schema>'
    const page = await open(t, 'cliente.xsd', schema)
    await select(page, '<xs:complexType name="Cliente">')
    await highlight(page, 2)
    const type = page.getByRole('treeitem', { name: '<xs:complexType name="Cliente">' })
    const property = page.getByRole('treeitem', { name: '<xs:attribute name="código">' })
    await type.press('ArrowLeft')
    await property.waitFor({ state: 'hidden' })
    await type.press('ArrowRight')
    await property.waitFor()
    await property.press('Enter')
    await highlight(page, 3)
    await click(page, 'Raw')
    assert.equal(await text(page), schema)
  })

  test('Marcação com DTD e entidade externa fica em Raw com aviso e sem consulta de rede', async t => {
    const original = '<!DOCTYPE pedido [<!ENTITY ext SYSTEM "https://externo.invalid/x">]><pedido>&ext;</pedido>'
    const page = await open(t, 'pedido.xml', original)
    await page.getByText(/DTDs e entidades personalizadas/).waitFor()
    assert.equal(await text(page), original)
    for (const action of ['Formatado', 'Visualização', 'Estrutura']) assert.equal(await button(page, action).count(), 0)
  })
}
