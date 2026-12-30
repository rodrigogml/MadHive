import assert from 'node:assert/strict'
import test from 'node:test'
import { useDrawerEdge } from '../../resources/js/workspace/useDrawerEdge.ts'

const touch = (clientX, clientY = 200, identifier = 1) => ({ clientX, clientY, identifier })

function gesture(t, width = 320) {
  t.mock.timers.enable({ apis: ['setTimeout'] })
  const target = new EventTarget()
  const openings = []
  const drawer = useDrawerEdge(distance => openings.push(distance))
  target.addEventListener('touchstart', event => drawer.start(event, width))
  function dispatch(type, ...points) {
    const event = new Event(type, { cancelable: true })
    event.touches = type === 'touchend' ? [] : points
    event.changedTouches = points
    target.dispatchEvent(event)
    return event.defaultPrevented
  }
  return { dispatch, openings, preview: drawer.preview, wait: ms => t.mock.timers.tick(ms) }
}

test('revela a borda após 300 ms e só abre ao soltar o arrasto de 72 px', t => {
  const { dispatch, openings, preview, wait } = gesture(t)
  assert.equal(dispatch('touchstart', touch(39)), false)
  wait(299)
  dispatch('touchmove', touch(44))
  assert.equal(preview.value, 0)
  wait(1)
  assert.equal(preview.value, 28)
  assert.equal(dispatch('contextmenu'), true)
  assert.equal(dispatch('selectstart'), true)
  assert.equal(dispatch('touchmove', touch(111)), true)
  assert.equal(preview.value, 100)
  assert.deepEqual(openings, [])
  assert.equal(dispatch('touchend', touch(111)), true)
  assert.deepEqual(openings, [100])
  assert.equal(preview.value, 0)
  assert.equal(dispatch('touchend', touch(111)), false)
  assert.equal(dispatch('contextmenu'), false)
})

test('limita a prévia e o limiar de abertura à largura do menu em telas estreitas', t => {
  const { dispatch, wait, preview, openings } = gesture(t, 180)
  dispatch('touchstart', touch(12))
  wait(300)
  dispatch('touchmove', touch(212))
  assert.equal(preview.value, 180)
  dispatch('touchmove', touch(72))
  dispatch('touchend', touch(72))
  assert.deepEqual(openings, [88])
})

test('preserva toques curtos, o gesto rápido de voltar e toques fora da borda', t => {
  const { dispatch, wait, preview, openings } = gesture(t)
  dispatch('touchstart', touch(8))
  assert.equal(dispatch('touchend', touch(8)), false)
  dispatch('touchstart', touch(8))
  assert.equal(dispatch('touchmove', touch(25)), false)
  wait(350)
  assert.equal(preview.value, 0)
  assert.equal(dispatch('touchend', touch(120)), false)
  dispatch('touchstart', touch(40))
  wait(350)
  assert.equal(preview.value, 0)
  assert.equal(dispatch('touchend', touch(120)), false)
  assert.deepEqual(openings, [])
})

for (const [reason, type, points] of [
  ['rolagem vertical', 'touchmove', [touch(32, 225)]],
  ['outro dedo', 'touchmove', [touch(120, 200, 2)]],
  ['toque múltiplo', 'touchstart', [touch(32), touch(40, 200, 2)]],
  ['cancelamento pelo sistema', 'touchcancel', []],
]) {
  test(reason + ' cancela a prévia sem bloquear o gesto', t => {
    const { dispatch, wait, preview, openings } = gesture(t)
    dispatch('touchstart', touch(32))
    wait(300)
    assert.equal(dispatch(type, ...points), false)
    assert.equal(preview.value, 0)
    assert.equal(dispatch('touchend', touch(120)), false)
    assert.deepEqual(openings, [])
  })
}

test('segurar e recuar antes de soltar fecha a prévia sem abrir nem clicar no conteúdo', t => {
  const { dispatch, wait, preview, openings } = gesture(t)
  dispatch('touchstart', touch(20))
  wait(300)
  dispatch('touchmove', touch(130))
  dispatch('touchmove', touch(10))
  assert.equal(preview.value, 28)
  assert.equal(dispatch('touchend', touch(10)), true)
  assert.equal(preview.value, 0)
  assert.deepEqual(openings, [])
})
