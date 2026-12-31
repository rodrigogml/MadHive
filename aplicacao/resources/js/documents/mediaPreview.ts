const types = {
  image: ['image/png', 'image/jpeg', 'image/webp', 'image/gif', 'image/bmp', 'image/x-icon', 'image/vnd.microsoft.icon'],
  font: ['font/woff', 'font/woff2', 'font/otf', 'font/ttf'],
  media: ['audio/wav', 'audio/ogg', 'audio/mpeg', 'video/ogg', 'video/webm', 'video/mp4'],
}
type MediaKind = keyof typeof types
export type MediaContent = { kind: MediaKind; blob: Blob }

/** O SVG só pode entrar pelo leitor XML. Nenhuma resposta binária admite HTML ou SVG. */
export async function parseMedia(response: Response, expected: MediaKind | 'auto'): Promise<MediaContent> {
  const type = response.headers.get('Content-Type')?.split(';')[0].trim().toLowerCase() ?? ''
  const kind = (Object.keys(types) as MediaKind[]).find(key => types[key].includes(type))
  if (response.ok && kind && (expected === 'auto' || expected === kind)) {
    const blob = await response.blob()
    if (blob.size) return { kind, blob }
  }
  throw new Error('O conteúdo recebido não corresponde ao formato do arquivo.')
}
