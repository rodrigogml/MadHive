import { ref } from 'vue'
import { readSetting, writeSetting } from '../preferences/browserSettings.ts'

export const palette = { label: 'Comandos de edição', key: 'F1' }
export type KeyProfile = 'classic' | 'blocks'

const setting = 'madhive.editor.keyboard'
export function readKeyProfile(): KeyProfile {
  return readSetting(setting) === 'blocks' ? 'blocks' : 'classic'
}

export const keyProfile = ref(readKeyProfile())

export function chooseProfile(profile: KeyProfile) {
  keyProfile.value = profile
  writeSetting(setting, profile)
}
