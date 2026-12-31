import assert from 'node:assert/strict'
import test from 'node:test'
import { parseMedia } from '../../resources/js/documents/mediaPreview.ts'
import { staticSvg } from '../../resources/js/documents/staticSvg.ts'

test('a resposta binária mantém os bytes e confere o tipo esperado antes de criar a prévia', async () => {
  const data = new Uint8Array([0, 27, 255, 18])
  for (const [kind, mime] of [['image', 'image/png'], ['font', 'font/woff2'], ['media', 'video/mp4']]) {
    const headers = { 'Content-Type': mime + '; charset=binary' }
    const content = await parseMedia(new Response(data, { headers }), kind)
    assert.equal(content.kind, kind)
    assert.equal((await parseMedia(new Response(data, { headers }), 'auto')).kind, kind)
    assert.deepEqual(new Uint8Array(await content.blob.arrayBuffer()), data)
    await assert.rejects(parseMedia(new Response(null, { headers }), kind))
    await assert.rejects(parseMedia(new Response(data, { headers, status: 404 }), kind))
  }
  for (const type of [undefined, 'text/html', 'image/svg+xml', 'audio/wav']) {
    const headers = type ? { 'Content-Type': type } : {}
    await assert.rejects(parseMedia(new Response(data, { headers }), 'image'), /não corresponde/)
    if (type !== 'audio/wav') await assert.rejects(parseMedia(new Response(data, { headers }), 'auto'), /não corresponde/)
  }
})

test('a prévia gráfica restringe os elementos e valores e não encaminha CSS, scripts ou referências externas', () => {
  const image = staticSvg('<?xml-stylesheet href="x"?><svg viewBox="0 0 36 24" onload="executar()">'
    + '<defs><linearGradient id="tinta"><stop offset="20%" style="stop-color:#fed;stop-opacity:.5"/></linearGradient></defs>'
    + '<a href="/destino"><path d="M0 0 L12 12" style="stroke:red;fill:url(#tinta)" onclick="executar()"/></a>'
    + '<rect x="10" width="50%" style="stroke-width:2;stroke-linecap:round;background:blue" fill="url(https://externo.invalid/x)"/>'
    + '<polygon points="1,1 3,3 5,1" transform="translate(1, 1)" fill-rule="evenodd"/>'
    + '<image href="/arquivo"/><use href="#tinta"/><style>url(/arquivo)</style><script>executar()</script>'
    + '<foreignObject><svg><image href="/arquivo"/></svg></foreignObject><animate/><set/>'
    + '<text>Início &amp; fim<tspan>ação</tspan></text></svg>')
  assert.match(image, /width="36" height="24"/)
  assert.match(image, /stop-color="#fed" stop-opacity=".5"/)
  assert.match(image, /stroke="red" fill="url\(#tinta\)"/)
  assert.match(image, /stroke-width="2" stroke-linecap="round"/)
  assert.match(image, /points="1,1 3,3 5,1" transform="translate\(1, 1\)" fill-rule="evenodd"/)
  assert.match(image, /Início &amp; fim<tspan>ação/)
  assert.doesNotMatch(image, /<a |href|onload|onclick|executar|background|externo|arquivo|foreignObject|animate|<set|<use|<image|style|script/i)
})

test('o SVG respeita limites de tamanho, proporção e profundidade mesmo durante a reconstrução', () => {
  assert.match(staticSvg('<svg/>'), /width="300" height="150"/)
  assert.match(staticSvg('<svg width="100%" height="40px" viewBox="0 0 200 30"/>'), /width="200" height="40"/)
  assert.match(staticSvg('<svg width="6000" height="4000"/>'), /width="6000"/)
  for (const text of ['', '<html/>', '<svg width="0"/>', '<svg width="6000" height="4001"/>',
    '<svg height="16385"/>', '<!DOCTYPE svg><svg/>', ' '.repeat(524288) + '<svg/>']) {
    assert.equal(staticSvg(text), undefined)
  }
  const deep = '<svg>' + '<g>'.repeat(102) + '<path d="M1 2"/>' + '</g>'.repeat(102) + '</svg>'
  assert.doesNotMatch(staticSvg(deep), /<path/)
})
