<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue'
import { Moon, RotateCcw, Space, Sun, SunMoon, Type, X } from '@lucide/vue'
import { iconFor } from '../iconography/symbols'

type Scale = 'compact' | 'default' | 'comfortable'
type Preferences = {
  theme: 'system' | 'light' | 'dark'
  fontScale: Scale
  spacingScale: Scale
  componentScale: Scale
}

declare global {
  interface Window {
    madHiveAppearance: {
      read(): Preferences
      save(values: Partial<Preferences>): boolean
    }
  }
}

const appearance = window.madHiveAppearance
const preferences = ref(appearance.read())
const stored = ref<boolean>()
const SavedIcon = iconFor('save')
const themes = [
  { value: 'system', label: 'Sistema', icon: iconFor('system') },
  { value: 'light', label: 'Claro', icon: Sun },
  { value: 'dark', label: 'Escuro', icon: Moon },
] as const
const sizes = ['compact', 'default', 'comfortable'] as const
const groups = [
  { field: 'fontScale', title: 'Tamanho da fonte', icon: Type, labels: ['Menor', 'Padrão', 'Maior'] },
  { field: 'spacingScale', title: 'Espaçamento', icon: Space, labels: ['Compacto', 'Padrão', 'Amplo'] },
  { field: 'componentScale', title: 'Ícones e controles', icon: iconFor('interface'), labels: ['Menores', 'Padrão', 'Maiores'] },
] as const

function sync() {
  preferences.value = appearance.read()
  stored.value = undefined
}
function save(changes: Partial<Preferences>) {
  stored.value = appearance.save(changes)
  preferences.value = appearance.read()
}
onMounted(() => window.addEventListener('madhive:appearance', sync))
onUnmounted(() => window.removeEventListener('madhive:appearance', sync))
</script>

<template>
  <section id="appearance" popover="auto" aria-labelledby="appearance-title">
    <header>
      <SunMoon :size="18" class="highlight" />
      <h2 id="appearance-title">Aparência</h2>
      <button class="icon" aria-label="Fechar aparência" popovertarget="appearance" popovertargetaction="hide">
        <X :size="17" />
      </button>
    </header>
    <div class="options">
      <fieldset>
        <legend>Tema</legend>
        <div class="segment">
          <label v-for="option in themes" :key="option.value">
            <input type="radio" name="theme" :value="option.value" :checked="preferences.theme === option.value"
              @change="save({ ...preferences, theme: option.value })">
            <component :is="option.icon" :size="16" />{{ option.label }}
          </label>
        </div>
      </fieldset>
      <fieldset v-for="group in groups" :key="group.field">
        <legend><component :is="group.icon" :size="15" />{{ group.title }}</legend>
        <div class="segment">
          <label v-for="(size, index) in sizes" :key="size">
            <input type="radio" :name="group.field" :value="size" :checked="preferences[group.field] === size"
              @change="save({ ...preferences, [group.field]: size })">
            {{ group.labels[index] }}
          </label>
        </div>
      </fieldset>
    </div>
    <footer>
      <button type="button" class="reset" @click="save({})"><RotateCcw :size="14" />Restaurar padrão</button>
      <span role="status">
        <template v-if="stored === undefined">Preferências deste navegador</template>
        <template v-else-if="stored"><SavedIcon :size="14" />Salvo neste navegador</template>
        <template v-else>Válido só nesta página</template>
      </span>
    </footer>
  </section>
</template>

<style scoped>
#appearance {
  position: fixed;
  inset: calc(var(--topbar-height) + var(--space-2)) var(--space-3) auto auto;
  width: min(24rem, 96vw);
  max-height: calc(100dvh - var(--topbar-height) - var(--space-6));
  margin: 0;
  padding: 0;
  overflow-y: auto;
  overscroll-behavior: contain;
  background: var(--paper);
  color: var(--text);
  border: 1px solid var(--edge);
  border-radius: var(--radius-lg);
  box-shadow: var(--shadow-float);
}
header, footer, .reset, footer span, label { display: flex; align-items: center; gap: var(--space-1-5) }
header, footer { padding: var(--space-3) var(--space-4); background: var(--surface) }
header { border-bottom: 1px solid var(--line); gap: var(--space-2) }
header .icon { margin-left: auto }
.options { padding: var(--space-4); display: grid; gap: var(--space-4); grid-template-columns: minmax(0, 1fr) }
fieldset { padding: 0; margin: 0; border: none; min-width: 0 }
legend { padding: 0; font-weight: 550; margin-bottom: var(--space-2) }
legend svg { color: var(--muted); margin-right: var(--space-1-5); vertical-align: text-bottom }
.segment {
  display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: var(--space-half);
  background: var(--bg); border: 1px solid var(--line); padding: var(--space-half);
  border-radius: var(--radius-md);
}
label {
  position: relative; justify-content: center; min-height: var(--control-md);
  color: var(--sub); border: 1px solid transparent; font-size: var(--font-size-sm);
  cursor: pointer; border-radius: var(--radius-sm); font-weight: 500;
}
label:hover { background: var(--hover) }
label:has(input:checked) {
  background: var(--wash); border-color: var(--focus-border); color: var(--accent); font-weight: 650;
}
input { position: absolute; margin: 0; inset: 0; width: 100%; height: 100%; opacity: 0; cursor: pointer }
label:has(input:focus-visible) { outline: 2px solid var(--accent); outline-offset: 1px }
footer { flex-wrap: wrap; justify-content: space-between; border-top: 1px solid var(--line) }
footer span { font-size: var(--font-size-2xs); color: var(--muted) }
footer span svg { color: var(--green) }
.reset { font-weight: 550; font-size: var(--font-size-xs); min-height: var(--control-sm); color: var(--sub) }
.reset:hover { color: var(--accent) }
@media (pointer: coarse) {
  label, button.icon, .reset { min-height: 44px }
}
@media (max-width: 430px) {
  #appearance { inset-inline: 0; margin-inline: auto }
  .options { padding: var(--space-3) }
}
@media (max-width: 370px) {
  label { font-size: var(--font-size-xs); gap: var(--space-1); flex-direction: column; padding-block: var(--space-1) }
}
</style>
