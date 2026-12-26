/** A área de trabalho continua utilizável em navegadores que restringem o armazenamento local. */
export function readSetting(key: string): string | null {
  try {
    return localStorage.getItem(key)
  } catch {
    return null
  }
}

export function writeSetting(key: string, value?: string) {
  try {
    if (value === undefined) localStorage.removeItem(key)
    else localStorage.setItem(key, value)
  } catch {
    // A posição do painel e a conversa atual já estão em memória.
  }
}
