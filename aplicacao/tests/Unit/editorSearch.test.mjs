import assert from 'node:assert/strict'
import test from 'node:test'
import { scanMatches, searchDocument } from '../../resources/js/documents/editorSearch.ts'

const literal = term => ({ term, caseSensitive: false, wholeWord: false, regex: false })
const regex = term => ({ ...literal(term), regex: true })

test('Busca literal ignora caixa por padrão, preserva pontuação e usa posições do editor', () => {
  assert.deepEqual(scanMatches('texto', literal('')), { matches: [] })
  const source = '🐝\r\nAÇÃO\ração\nAção'
  assert.deepEqual(scanMatches(source, literal('ação')).matches,
    [{ from: 3, to: 7 }, { from: 8, to: 12 }, { from: 13, to: 17 }])
  assert.deepEqual(scanMatches(source, { ...literal('ação'), caseSensitive: true }).matches, [{ from: 8, to: 12 }])
  const special = '+(x).{4}$* [a]\\^?|'
  assert.deepEqual(scanMatches(special, literal(special), undefined, '$&\\n').matches,
    [{ from: 0, to: special.length, insert: '$&\\n' }])
  assert.deepEqual(scanMatches('', literal('x')), { matches: [] })
})

test('Cada seleção limita as substituições e o início e fim das expressões sem somar posições da fonte bruta', () => {
  const source = 'A\r\nB\rC\nD'
  const ranges = [{ from: 0, to: 2 }, { from: 4, to: 7 }]
  for (const term of ['\n', '\r', '\r\n']) {
    assert.deepEqual(scanMatches(source, literal(term), ranges, '').matches,
      [{ from: 1, to: 2, insert: '' }, { from: 5, to: 6, insert: '' }])
  }
  assert.deepEqual(scanMatches('aaa', literal('aa'), [{ from: 1, to: 3 }]).matches, [{ from: 1, to: 3 }])
  assert.deepEqual(scanMatches('!foo?bar!', regex('^(.+)$'), [{ from: 1, to: 4 }, { from: 5, to: 8 }], '($1)').matches,
    [{ from: 1, to: 4, insert: '(foo)' }, { from: 5, to: 8, insert: '(bar)' }])
  assert.deepEqual(scanMatches(source, literal('A'), []), { matches: [] })
})

test('Palavra inteira reconhece acentos, marcas, números, conectores e letras fora do plano básico', () => {
  const term = { ...literal('ar'), wholeWord: true }
  const source = 'ar (AR) éar aré ar_ 2ar ar\u0301 𐐀ar ar𐐀'
  assert.deepEqual(scanMatches(source, term).matches, [{ from: 0, to: 2 }, { from: 4, to: 6 }])
  for (const text of ['bar.', 'ara', '𐐀ar!', '!ar𐐀']) {
    const from = text.indexOf('ar')
    assert.deepEqual(scanMatches(text, term, [{ from, to: from + 2 }]).matches, [])
  }
  assert.deepEqual(scanMatches('arma', { ...regex('ar|arma'), wholeWord: true }).matches, [{ from: 0, to: 4 }])
})

test('Capturas reordenadas conservam seus próprios CRLF, CR e LF, inclusive em trechos selecionados', () => {
  const source = '🐝\r\na\r\nb\rc\nd'
  const groups = regex('(.\\n)(.\\n)(?<final>.\\n)')
  assert.deepEqual(scanMatches(source, groups, [{ from: 3, to: 9 }], '$<final>$2$1 $$ $&').matches,
    [{ from: 3, to: 9, insert: 'c\nb\ra\r\n $ a\r\nb\rc\n' }])
  assert.deepEqual(scanMatches('a', regex('(?<x>a)(b)?'), undefined, '$2-$<x>-$11-$01-$9-$<outro>').matches,
    [{ from: 0, to: 1, insert: '-a-a1-a-$9-$<outro>' }])
  assert.equal(scanMatches('a', regex('a'), undefined, '$<nome>').matches[0].insert, '$<nome>')
})

test('Novas quebras seguem a linha e os escapes só são interpretados em substituição por expressão', () => {
  const source = 'a\r\nb\rc\nd'
  const changes = scanMatches(source, regex('[a-d]'), undefined, '\\n\\t\\\\n')
  assert.deepEqual(changes.matches.map(match => match.insert), ['\r\n\t\\n', '\r\t\\n', '\n\t\\n', '\n\t\\n'])
  assert.equal(scanMatches('x', regex('x'), undefined, '\\n').matches[0].insert, '\n')
  assert.equal(scanMatches('a\rb', literal('b'), undefined, 'x\ny').matches[0].insert, 'x\ry')
  assert.equal(scanMatches('a\r\nb', literal('a'), undefined, '\n\n').matches[0].insert, '\r\n\r\n')
})

test('Duas quebras capturadas não viram um único CRLF ao remover o conteúdo entre elas', () => {
  const source = 'x\ry\n'
  const pair = regex('x(\\n)y(\\n)(z)?')
  assert.equal(scanMatches(source, pair, undefined, '$1$2').matches[0].insert, '\r\r\n')
  assert.equal(scanMatches(source, pair, undefined, '$1$3$2').matches[0].insert, '\r\r\n')
  assert.equal(scanMatches(source, pair, undefined, '$1Z$2').matches[0].insert, '\rZ\n')
})

test('Uma correspondência vazia avança por ponto de código e não duplica fronteiras contíguas', () => {
  assert.deepEqual(scanMatches('🐝a', regex('(?:)')).matches,
    [{ from: 0, to: 0 }, { from: 2, to: 2 }, { from: 3, to: 3 }])
  assert.deepEqual(scanMatches('ab', regex('^|$'), [{ from: 0, to: 1 }, { from: 1, to: 2 }], '+').matches,
    [{ from: 0, to: 0, insert: '+' }, { from: 1, to: 1, insert: '+' }, { from: 2, to: 2, insert: '+' }])
  assert.deepEqual(scanMatches('', regex('^'), undefined, 'início').matches, [{ from: 0, to: 0, insert: 'início' }])
})

test('Erros, seleções sobrepostas e limites de ocorrências e bytes descartam todo o lote', () => {
  for (const result of [
    scanMatches('a', regex('(')),
    ...[[-1, 0], [0, 2], [1, 0], [0, 0.5], [NaN, 1]].map(([from, to]) => scanMatches('a', literal('a'), [{ from, to }])),
    scanMatches('abc', literal('a'), [{ from: 0, to: 2 }, { from: 1, to: 3 }]),
    scanMatches('a'.repeat(50_001), literal('a')),
    scanMatches('ab', regex('[ab]'), undefined, 'é'.repeat(1024 * 1024 + 1)),
    scanMatches('a'.repeat(8192), regex('(.+)'), undefined, '$1'.repeat(513)),
  ]) {
    assert.ok(result.error)
    assert.deepEqual(result.matches, [])
  }
})

test('Busca literal, termo vazio e cancelamento prévio dispensam o worker', async () => {
  assert.deepEqual(await searchDocument('A', literal('a')), { matches: [{ from: 0, to: 1 }] })
  assert.deepEqual(await searchDocument('A', regex('')), { matches: [] })
  assert.deepEqual(await searchDocument('A', regex('.'), undefined, undefined, AbortSignal.abort()), { matches: [] })
  assert.match((await searchDocument('A', regex('.'))).error, /indisponível/)
})

test('Worker recebe dados clonáveis, devolve grupos e encerra também em erro, cancelamento ou demora', async t => {
  const controller = new AbortController()
  let terminated = 0
  t.mock.timers.enable({ apis: ['setTimeout'] })
  t.after(() => { delete globalThis.Worker; delete globalThis.self })
  globalThis.self = {}
  await import('../../resources/js/documents/editorSearch.worker.ts')
  globalThis.Worker = class {
    terminate() { terminated++ }
    postMessage(message) {
      const data = structuredClone(message)
      if (data[0] === 'falha') return this.onerror({ preventDefault() {} })
      if (data[0] === 'demora') return
      self.postMessage = data => this.onmessage({ data })
      self.onmessage({ data })
    }
  }
  const options = new Proxy(regex('(olá)'), {})
  const ranges = new Proxy([new Proxy({ from: 1, to: 4 }, {})], {})
  const result = await searchDocument('!Olá?', options, ranges, '$1!', controller.signal)
  assert.deepEqual(result, { matches: [{ from: 1, to: 4, insert: 'Olá!' }] })
  assert.match((await searchDocument('falha', options)).error, /indisponível/)
  const canceled = searchDocument('demora', options, undefined, '', controller.signal)
  controller.abort()
  assert.deepEqual(await canceled, { matches: [] })
  const slow = searchDocument('demora', options)
  t.mock.timers.tick(2000)
  assert.match((await slow).error, /demorada/)
  assert.equal(terminated, 4)
})
