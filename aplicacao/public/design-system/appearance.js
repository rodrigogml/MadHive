// Executado no head antes da primeira pintura, inclusive na entrada e na página offline.
(() => {
  const key = 'madhive.appearance.v1'
  const modes = ['system', 'light', 'dark']
  const levels = ['compact', 'default', 'comfortable']
  const system = matchMedia('(prefers-color-scheme: dark)')
  const root = document.documentElement
  const scale = value => levels.includes(value) ? value : 'default'
  const normalize = input => ({
    theme: modes.includes(input?.theme) ? input.theme : 'system',
    fontScale: scale(input?.fontScale),
    spacingScale: scale(input?.spacingScale),
    componentScale: scale(input?.componentScale),
  })

  function load() {
    try {
      return normalize(JSON.parse(localStorage.getItem(key)))
    } catch {
      return normalize()
    }
  }

  let settings = load()

  function apply() {
    const theme = settings.theme === 'system' ? (system.matches ? 'dark' : 'light') : settings.theme
    Object.assign(root.dataset, settings, { theme })
  }

  function save(input) {
    settings = normalize(input)
    apply()
    try {
      localStorage.setItem(key, JSON.stringify(settings))
      return true
    } catch {
      return false
    }
  }

  apply()
  system.addEventListener('change', () => {
    if (settings.theme === 'system') apply()
  })
  window.addEventListener('storage', event => {
    if (event.key !== key && event.key !== null) return
    settings = load()
    apply()
    window.dispatchEvent(new Event('madhive:appearance'))
  })
  window.madHiveAppearance = { read: () => ({ ...settings }), save }
})()
