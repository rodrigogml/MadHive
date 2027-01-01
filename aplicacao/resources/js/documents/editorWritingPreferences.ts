import { shallowRef } from 'vue'
import { readSetting, writeSetting } from '../preferences/browserSettings.ts'

const key = 'madhive.editor.writing'
export const writingDefaults = {
  parentheses: true, brackets: true, braces: true, quotes: true, surround: true, indent: true,
  automatic: true, threshold: 3, words: true, language: true, snippets: true, otherTabs: false,
}
export type WritingPreferences = typeof writingDefaults

/** Abas compartilham só as preferências. Sugestões e identificadores nunca são gravados no navegador. */
export function readWritingPreferences(): WritingPreferences {
  const prefs = { ...writingDefaults }
  try {
    const saved = JSON.parse(readSetting(key) ?? '{}')
    for (const name of Object.keys(prefs) as (keyof WritingPreferences)[]) {
      const value = saved[name]
      if (name === 'threshold') {
        if (Number.isInteger(value) && value >= 1 && value <= 8) prefs.threshold = value
      } else if (typeof value === 'boolean') prefs[name] = value
    }
  } catch {
    // Valor antigo ou incompleto. A próxima confirmação substitui a preferência inválida.
  }
  return prefs
}

export const writingPreferences = shallowRef(readWritingPreferences())

export function chooseWritingPreferences(prefs: WritingPreferences) {
  writingPreferences.value = { ...prefs }
  writeSetting(key, JSON.stringify(prefs))
}
