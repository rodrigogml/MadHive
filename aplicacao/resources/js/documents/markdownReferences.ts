import type { DocumentTarget } from './documentFormats'

/** Resolve uma referência de URL uma única vez, sem aceitar separadores ocultos nem subir além da raiz. */
export function markdownTarget(source: DocumentTarget, reference?: string | null): DocumentTarget | undefined {
  if (!reference) return
  const separator = reference.indexOf('#')
  const relative = separator < 0 ? reference : reference.slice(0, separator)
  try {
    const fragment = separator < 0 ? '' : decodeURIComponent(reference.slice(separator + 1))
    if (/\p{Cc}/u.test(fragment)) return
    if (!relative) return fragment ? { path: source.path, name: source.name, fragment } : undefined

    const parts = relative.split('/').map(decodeURIComponent)
    if (parts.some(part => !part || /[/:?\\\p{Cc}]/u.test(part))) return
    const name = parts.pop()!
    if (name === '.' || name === '..') return

    const folders = source.path ? source.path.split('/') : []
    for (const part of parts) {
      if (part === '..') {
        if (!folders.length) return
        folders.pop()
      } else if (part !== '.') folders.push(part)
    }
    const path = folders.join('/')
    return fragment ? { path, name, fragment } : { path, name }
  } catch {
    return
  }
}

export function markdownImage(source: DocumentTarget, reference?: string | null) {
  const target = markdownTarget(source, reference)
  if (target && !target.fragment && /\.(png|jpe?g|webp|gif)$/i.test(target.name)) return target
}
