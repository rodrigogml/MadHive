export interface Project {
  id: string
  name: string
  logo?: string | null
}

/** Usa as palavras das extremidades ou a próxima maiúscula de um nome composto sem espaços. */
export function projectInitials(name: string): string {
  const words = name?.normalize('NFC').match(/[\p{L}\p{N}][\p{L}\p{M}\p{N}]*/gu)
  if (!words) return '?'

  const [first, ...rest] = Array.from(words[0])
  const second = words.length > 1
    ? Array.from(words[words.length - 1])[0].toUpperCase()
    : rest.find(char => /\p{Lu}/u.test(char)) ?? rest[0]?.toLowerCase() ?? ''
  return first.toUpperCase() + second
}
