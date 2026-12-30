export type Enumeration = {
  enum?: string[] | Record<string, string>
  openEnum?: Record<string, string>
}

/** Em uma lista fechada, só os códigos têm título. Um exemplo inválido conserva o valor original. */
export function answerLabel(value: unknown, format?: Enumeration) {
  if (format?.openEnum) return enumLabel(value, format.openEnum)
  if (typeof value === 'string' && format?.enum && !Array.isArray(format.enum)) {
    return enumLabel(value, format.enum)
  }
}

/** Os eixos registram seus próprios títulos para que a resposta possa ser lida fora do catálogo. */
export function enumLabel(value: unknown, labels?: Record<string, string>) {
  if (!labels) return undefined
  if (typeof value === 'string' && Object.hasOwn(labels, value)) {
    const title = labels[value]
    if (typeof title === 'string' && title.trim()) return title
  }
  if (value && typeof value === 'object' && 'other' in value && Object.keys(value).length === 1
    && typeof value.other === 'string' && value.other.trim()) return value.other
}
