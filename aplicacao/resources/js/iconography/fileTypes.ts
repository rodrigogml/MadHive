import icons from '../../../../definitions/iconography/icons.json' with { type: 'json' }

const names = new Map<string, string>()
const suffixes = new Map<string, string>()
const wildcards: { before: string; after: string; id: string }[] = []

for (const { id, patterns } of icons) {
  for (const pattern of patterns ?? []) {
    const key = pattern.toLowerCase()
    if (key.includes('*')) {
      const [before, after] = key.split('*')
      wildcards.push({ before, after, id })
    } else if (key.startsWith('.')) suffixes.set(key, id)
    else names.set(key, id)
  }
}

/**
 * Identifica o nome de um arquivo sem consultar o conteúdo nem habilitar a leitura.
 * Nomes completos e máscaras precedem os sufixos, do mais específico ao mais curto.
 */
export function fileIconId(name?: string | null) {
  if (!name) return 'unknown-file'
  const key = name.toLowerCase()
  const exact = names.get(key)
  if (exact) return exact

  for (const { before, after, id } of wildcards) {
    if (!key.endsWith(after)) continue
    if (!before) {
      // Em *Test.php e *Test.java, o sufixo inicia uma palavra (PedidoTest, mas também pedido_test).
      const start = name.length - after.length
      if (start === 0 || /[A-Z]/.test(name[start]) || /[._-]/.test(name[start - 1])) return id
    } else if (before.startsWith('.') ? key.includes(before) : key.startsWith(before)) return id
  }

  for (let dot = key.indexOf('.'); dot !== -1; dot = key.indexOf('.', dot + 1)) {
    const id = suffixes.get(key.slice(dot))
    if (id) return id
  }
  return 'unknown-file'
}
