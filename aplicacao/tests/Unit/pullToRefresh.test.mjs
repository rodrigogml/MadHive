import assert from 'node:assert/strict'
import test from 'node:test'
import { usePullToRefresh } from '../../resources/js/workspace/usePullToRefresh.ts'

const touch = (clientX, clientY, identifier = 1) => ({ clientX, clientY, identifier })
const origin = touch(120, 20)

function event(touches, changedTouches = touches) {
  return { touches, changedTouches, cancelable: true, preventDefault() { this.defaultPrevented = true } }
}

test('recarrega uma única vez ao soltar após puxar 80 px ou mais', () => {
  let reloads = 0
  const pull = usePullToRefresh(() => reloads++)
  assert.equal(pull.progress.value, 0)
  pull.start(event([origin]))
  pull.move(event([touch(120, 60)]))
  assert.ok(pull.progress.value > 0 && pull.progress.value < 1)
  pull.move(event([touch(120, 100)]))
  assert.equal(pull.progress.value, 1)
  pull.move(event([touch(120, 170)]))
  assert.equal(pull.progress.value, 1)
  assert.equal(reloads, 0)
  pull.end(event([], [touch(120, 170)]))
  assert.equal(reloads, 1)
  assert.equal(pull.progress.value, 0)
})

test('recuar antes de soltar desarma a recarga', () => {
  const pull = usePullToRefresh(assert.fail)
  pull.start(event([origin]))
  pull.move(event([touch(120, 140)]))
  assert.equal(pull.progress.value, 1)
  pull.move(event([touch(120, 60)]))
  assert.ok(pull.progress.value < 1)
  pull.end(event([], [touch(120, 60)]))
  assert.equal(pull.progress.value, 0)
})

for (const [gesture, point] of [
  ['toque sem arrastar', origin],
  ['pequena oscilação durante o toque', touch(121, 21)],
  ['movimento de 79 px', touch(120, 99)],
  ['arrasto lateral', touch(310, 115)],
  ['arrasto para cima', touch(120, -80)],
]) {
  test(gesture + ' não recarrega', () => {
    const pull = usePullToRefresh(assert.fail)
    pull.start(event([origin]))
    if (point !== origin) pull.move(event([point]))
    pull.end(event([], [point]))
    assert.equal(pull.progress.value, 0)
  })
}

test('cancelar o gesto impede a recarga mesmo após atingir o limite', () => {
  const pull = usePullToRefresh(assert.fail)
  pull.start(event([origin]))
  pull.move(event([touch(120, 140)]))
  pull.cancel()
  assert.equal(pull.progress.value, 0)
  pull.move(event([touch(120, 140)]))
  pull.end(event([], [touch(120, 140)]))
})

test('o gesto só pode continuar com o dedo que o iniciou', () => {
  const pull = usePullToRefresh(assert.fail)
  const other = touch(120, 140, 2)
  pull.start(event([origin]))
  pull.move(event([other]))
  assert.equal(pull.progress.value, 0)
  pull.end(event([], [other]))
})

test('um segundo dedo interrompe o gesto em curso', () => {
  const pull = usePullToRefresh(assert.fail)
  const first = touch(120, 140)
  const second = touch(160, 120, 2)
  pull.start(event([origin]))
  pull.move(event([first]))
  pull.start(event([first, second], [second]))
  assert.equal(pull.progress.value, 0)
  pull.end(event([first], [second]))
  pull.end(event([], [first]))
})
