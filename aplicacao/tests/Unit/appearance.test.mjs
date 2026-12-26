import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import test from 'node:test'
import { runInNewContext } from 'node:vm'
import { readSetting, writeSetting } from '../../resources/js/preferences/browserSettings.ts'

const script = readFileSync(new URL('../../public/design-system/appearance.js', import.meta.url), 'utf8')
const key = 'madhive.appearance.v1'
const defaults = { theme: 'system', fontScale: 'default', spacingScale: 'default', componentScale: 'default' }

function browser(initial, blocked = false) {
  const storage = new Map([[key, initial]])
  const window = new EventTarget()
  const system = Object.assign(new EventTarget(), { matches: false })
  const dataset = {}
  const meta = { content: '#111317' }
  runInNewContext(script, {
    window, Event,
    document: { documentElement: { dataset }, querySelector: () => meta },
    getComputedStyle: () => ({ getPropertyValue: () => dataset.theme === 'dark' ? '#111317' : '#f0f2f5' }),
    matchMedia: () => system,
    localStorage: blocked ? undefined : {
      getItem: name => storage.get(name) ?? null,
      setItem: (name, value) => storage.set(name, value),
    },
  })
  return { appearance: window.madHiveAppearance, dataset, meta, system, storage, window }
}

test('acompanha o tema do sistema e a escolha explícita mantendo a faixa da PWA escura', () => {
  const { appearance, dataset, meta, system } = browser()
  assert.deepEqual({ ...appearance.read() }, defaults)
  assert.equal(dataset.theme, 'light')
  assert.equal(meta.content, '#111317')
  system.matches = true
  system.dispatchEvent(new Event('change'))
  assert.equal(dataset.theme, 'dark')
  assert.equal(meta.content, '#111317')
  appearance.save({ theme: 'dark' })
  system.matches = false
  system.dispatchEvent(new Event('change'))
  assert.equal(dataset.theme, 'dark')
  appearance.save({})
  assert.deepEqual(dataset, { ...defaults, theme: 'light' })
  assert.equal(meta.content, '#111317')
})

test('preserva as escalas independentes ao reabrir e descarta campos fora do contrato', () => {
  const { appearance, storage } = browser('{')
  assert.deepEqual({ ...appearance.read() }, defaults)
  const values = { ...defaults, theme: 'light', fontScale: 'compact', spacingScale: 'comfortable' }
  assert.equal(appearance.save({ ...values, componentScale: 4, accent: 'red' }), true)
  assert.deepEqual(JSON.parse(storage.get(key)), values)
  const reopened = browser(storage.get(key))
  assert.deepEqual(reopened.dataset, values)
  reopened.appearance.read().theme = 'dark'
  assert.equal(reopened.appearance.read().theme, 'light')
})

test('outras abas refletem a escolha e a limpeza das preferências', () => {
  const { window, storage, dataset } = browser()
  let changes = 0
  window.addEventListener('madhive:appearance', () => changes++)
  const notify = name => window.dispatchEvent(Object.assign(new Event('storage'), { key: name }))
  storage.set(key, JSON.stringify({ theme: 'dark', componentScale: 'comfortable' }))
  notify('madhive.width')
  assert.equal(changes, 0)
  notify(key)
  assert.equal(dataset.theme, 'dark')
  assert.equal(dataset.componentScale, 'comfortable')
  storage.clear()
  notify(null)
  assert.deepEqual(dataset, { ...defaults, theme: 'light' })
  assert.equal(changes, 2)
})

test('com armazenamento indisponível, aplica a preferência apenas à página atual', () => {
  const { appearance, dataset } = browser(null, true)
  assert.equal(appearance.save({ theme: 'dark', fontScale: 'compact' }), false)
  assert.deepEqual(dataset, { ...defaults, theme: 'dark', fontScale: 'compact' })
})

test('posição e conversa do painel toleram restrições de armazenamento', t => {
  const original = Object.getOwnPropertyDescriptor(globalThis, 'localStorage')
  t.after(() => {
    if (original) Object.defineProperty(globalThis, 'localStorage', original)
    else delete globalThis.localStorage
  })
  const data = new Map()
  Object.defineProperty(globalThis, 'localStorage', {
    configurable: true,
    value: {
      getItem: key => data.get(key) ?? null,
      setItem: (key, value) => data.set(key, value),
      removeItem: key => data.delete(key),
    },
  })
  writeSetting('madhive.side', 'left')
  assert.equal(readSetting('madhive.side'), 'left')
  writeSetting('madhive.side')
  assert.equal(readSetting('madhive.side'), null)
  delete globalThis.localStorage
  assert.doesNotThrow(() => writeSetting('madhive.side', 'right'))
  assert.equal(readSetting('madhive.side'), null)
})
