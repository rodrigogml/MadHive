import assert from 'node:assert/strict'
import test from 'node:test'

const button = (root, name) => root.getByRole('button', { name, exact: true })
const click = (root, name) => button(root, name).click()

function wave() {
  const pcm = Buffer.alloc(80000, 128)
  const header = Buffer.alloc(44)
  header.write('RIFF')
  header.writeUInt32LE(36 + pcm.length, 4)
  header.write('WAVEfmt ', 8)
  header.writeUInt32LE(16, 16)
  header.writeUInt16LE(1, 20)
  header.writeUInt16LE(1, 22)
  header.writeUInt32LE(8000, 24)
  header.writeUInt32LE(8000, 28)
  header.writeUInt16LE(1, 32)
  header.writeUInt16LE(8, 34)
  header.write('data', 36)
  header.writeUInt32LE(pcm.length, 40)
  return Buffer.concat([header, pcm])
}

export function mediaTests({ workspace, openFileTool }) {
  async function open(t, name, response, mobile = false) {
    const page = await workspace(t, mobile ? 390 : 1440, mobile ? 844 : 900, mobile)
    const errors = []
    page.on('pageerror', error => errors.push(error.message))
    page.on('request', request => {
      const url = new URL(request.url())
      if (url.hostname === 'externo.invalid' || url.pathname.startsWith('/bloqueado')) errors.push(url.href)
    })
    t.after(() => assert.deepEqual(errors, []))
    await page.evaluate(() => {
      const revoke = URL.revokeObjectURL.bind(URL)
      window.released = []
      URL.revokeObjectURL = url => {
        window.released.push(url)
        revoke(url)
      }
    })
    await page.route('**/api/projects/mh/files?**', route => route.fulfill({
      json: { entries: [{ name, type: 'file' }], nextOffset: null, totals: { files: 1, directories: 0 } },
    }))
    await page.route('**/api/projects/mh/files/preview', route => {
      assert.equal(route.request().postDataJSON().name, name)
      return route.fulfill(response)
    })
    await click(await openFileTool(page), 'Abrir arquivo ' + name)
    await page.getByRole('tabpanel', { name, exact: true }).waitFor()
    return page
  }

  test('Mídia mostra dimensões, ajusta a imagem no celular e libera a URL ao fechar', async t => {
    const page = await open(t, 'menu.png', { path: 'docs/conhecimento/menu.png', contentType: 'image/png' }, true)
    const image = page.locator('.image-reader img')
    await button(page, 'Ajustar').waitFor()
    const [width, height, url] = await image.evaluate(img => [img.naturalWidth, img.naturalHeight, img.src])
    assert.ok(width > 0 && height > 0)
    await page.getByText(width + ' × ' + height + ' px', { exact: true }).waitFor()
    const before = await image.boundingBox()
    await button(page, 'Aumentar zoom').tap()
    assert.ok((await image.boundingBox()).width > before.width)
    await click(page, 'Tamanho original')
    assert.equal((await image.boundingBox()).width, width)
    await click(page, 'Ajustar')
    assert.equal((await image.boundingBox()).width, before.width)
    await click(page, 'Fechar menu.png')
    await page.waitForFunction(src => window.released.includes(src), url)
  })

  test('Mídia reconstrói o SVG sem scripts, links, eventos, CSS ativo ou recursos e mantém os modos de fonte', async t => {
    const text = '<svg xmlns="http://www.w3.org/2000/svg" width="320" height="180" onload="window.executouSVG=1">'
      + '<script>parent.executouSVG=1</script><style>@import "https://externo.invalid/a.css"</style>'
      + '<a href="javascript:alert(1)"><rect width="320" height="180" fill="#fec340" onclick="alert(1)"/></a>'
      + '<image href="/bloqueado.png"/><foreignObject><p>HTML</p></foreignObject>'
      + '<circle cx="60" cy="60" r="20" style="fill:url(https://externo.invalid/imagem);stroke:red"/></svg>'
    const page = await open(t, 'mapa.svg', { json: { kind: 'text', text, encoding: 'utf-8' } })
    await click(page, 'Visualização')
    await page.getByText('320 × 180 px', { exact: true }).waitFor()
    const svg = await page.locator('.image-reader img').evaluate(async img => (await fetch(img.src)).text())
    assert.match(svg, /<rect .*fill="#fec340"/)
    assert.match(svg, /stroke="red"/)
    assert.doesNotMatch(svg, /script|<a |onload|onclick|style|image|href|url\(|foreignObject|externo|bloqueado/i)
    assert.equal(await page.evaluate(() => window.executouSVG), undefined)
    await click(page, 'Formatado')
    await page.locator('.text-viewer pre:visible').waitFor()
    await click(page, 'Raw')
    assert.equal(await page.locator('.text-viewer pre:visible').textContent(), text)
  })

  test('Mídia permite experimentar uma fonte sem alterar o arquivo e remove a fonte da janela', async t => {
    const page = await open(t, 'fonte.woff2', { path: '../prototipos/assets/inter.woff2', contentType: 'font/woff2' })
    const sample = page.getByRole('textbox', { name: 'Amostra da fonte' })
    await sample.fill('Ação e revisão')
    const family = await sample.evaluate(el => el.style.fontFamily)
    assert.ok(await page.evaluate(name => [...document.fonts].some(font => font.family === name && font.status === 'loaded'), family))
    await page.getByRole('slider', { name: 'Tamanho da fonte' }).press('End')
    assert.equal(await sample.evaluate(el => el.style.fontSize), '96px')
    assert.equal(await sample.inputValue(), 'Ação e revisão')
    await click(page, 'Fechar fonte.woff2')
    await page.waitForFunction(name => ![...document.fonts].some(font => font.family === name), family)
  })

  test('Mídia usa os controles nativos, pausa ao minimizar e não reinicia o áudio ao restaurar', async t => {
    const page = await open(t, 'faixa.wav', { body: wave(), contentType: 'audio/wav' })
    const audio = page.locator('.media-reader audio[controls]')
    const src = await audio.evaluate(async el => {
      await el.play()
      return el.src
    })
    await page.waitForFunction(() => document.querySelector('audio').currentTime > 0)
    await click(page, 'Minimizar Media Editor')
    await page.waitForFunction(() => document.querySelector('audio').paused)
    const position = await audio.evaluate(el => el.currentTime)
    await click(page, 'Ativar Media Editor')
    await page.getByRole('tabpanel', { name: 'faixa.wav', exact: true }).waitFor()
    assert.deepEqual(await audio.evaluate(el => [el.currentTime, el.paused]), [position, true])
    await click(page, 'Fechar faixa.wav')
    await page.waitForFunction(url => window.released.includes(url), src)
  })

  test('Mídia apresenta os controles do vídeo sem iniciar a reprodução automaticamente', async t => {
    // Um quadro preto de 64 × 48 gravado com MediaRecorder no Chromium, em VP8.
    const body = Buffer.from('GkXfo59ChoEBQveBAULygQRC84EIQoKEd2VibUKHgQRChYECGFOAZwEAAAAAAAFREU2bdLlNu4tTq4QVSalmU6yBbk27i1OrhBZUrmtTrIGTTbuLU6uEH0O2dVOsgdRNu4xTq4QcU7trU6yCAT/srgAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAVSalmoCrXsYMPQkBEiYQ/gAAATYCGQ2hyb21lV0GGQ2hyb21lFlSua7yuuteBAXPFhwIJ1ZWgfGGDgQFV7oEBhoVWX1ZQOOCdsIFAuoEwU8CBAVWwkFWxgQFVuYECVbqBDVW7gQEfQ7Z1AQAAAAAAAF/ngQCg2qGpgQAAANACAJ0BKkAAMAAABwiFhYiZhIgBJBAANHJ+ZjzfisAA/v+6/0B1oaymqu6BAaWl0AIAnQEqQAAwAAAHCIWFiJmEiAEkEAA0cn5mPN+KwAD+/7qDABxTu2uNu4uzgQC3hveBAfGB1A==', 'base64')
    const page = await open(t, 'vídeo.webm', { body, contentType: 'video/webm' })
    await page.waitForFunction(() => document.querySelector('.media-reader video[controls]')?.videoWidth === 64)
    assert.deepEqual(await page.locator('.media-reader video').evaluate(el => [el.videoHeight, el.paused]), [48, true])
  })

  test('Mídia mantém o leitor disponível quando o vídeo contém um codec inválido', async t => {
    const page = await open(t, 'video.mp4', { body: Buffer.from('0000ftypisom0000'), contentType: 'video/mp4' })
    await page.getByText(/não conseguiu reproduzir o arquivo/).waitFor()
    await button(page, 'Hexadecimal').waitFor()
  })
}
