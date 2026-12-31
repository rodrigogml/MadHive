<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'

const props = defineProps<{ blob: Blob; active: boolean; name: string }>()
const viewport = ref<HTMLElement>()
const url = ref('')
const error = ref(false)
const size = ref<{ width: number; height: number }>()
const fit = ref(true)
const scale = ref(1)
const percent = computed(() => Math.round(scale.value * 100))
const maximum = computed(() => size.value ? Math.min(16, 32768 / Math.max(size.value.width, size.value.height)) : 16)

function resize() {
  const area = viewport.value
  if (!props.active || !fit.value || !area?.clientHeight || !area.clientWidth || !size.value) return
  scale.value = Math.min(1, area.clientWidth / size.value.width, area.clientHeight / size.value.height)
}

function loaded(event: Event) {
  const image = event.target as HTMLImageElement
  if (image.src !== url.value) return
  const { naturalWidth: width, naturalHeight: height } = image
  if (!width || !height || width * height > 24_000_000 || Math.max(width, height) > 16384) {
    error.value = true
    return
  }
  size.value = { width, height }
  resize()
}

function zoom(value?: number) {
  fit.value = value === undefined
  if (value === undefined) resize()
  else scale.value = Math.min(maximum.value, Math.max(.01, value))
}

watch(() => props.blob, (blob, _, release) => {
  const next = URL.createObjectURL(blob)
  release(() => URL.revokeObjectURL(next))
  error.value = false
  size.value = undefined
  url.value = next
}, { immediate: true })
watch(() => props.active, resize, { flush: 'post' })
const observer = new ResizeObserver(resize)
onMounted(() => observer.observe(viewport.value!))
onBeforeUnmount(() => observer.disconnect())
</script>

<template>
  <div class="image-reader">
    <div v-if="size" class="image-tools" role="group" aria-label="Controles da imagem">
      <div>
        <button type="button" aria-label="Diminuir zoom" title="Diminuir zoom" :disabled="scale <= .01" @click="zoom(scale / 1.25)">−</button>
        <button type="button" aria-label="Tamanho original" title="Tamanho original" @click="zoom(1)">{{ percent }}%</button>
        <button type="button" aria-label="Aumentar zoom" title="Aumentar zoom" :disabled="scale >= maximum" @click="zoom(scale * 1.25)">+</button>
        <button type="button" :aria-pressed="fit" @click="zoom()">Ajustar</button>
      </div>
      <span>{{ size.width }} × {{ size.height }} px</span>
    </div>
    <div ref="viewport" class="image-viewport" tabindex="0" role="region" aria-label="Imagem">
      <p v-if="error" role="alert">O navegador não conseguiu exibir a imagem.</p>
      <div v-else class="canvas">
        <img :key="url" :src="url" :alt="name" draggable="false"
          :style="{ width: size ? size.width * scale + 'px' : '0' }" @load="loaded" @error="error = true">
      </div>
    </div>
  </div>
</template>

<style scoped>
.image-reader { display: flex; flex-direction: column; flex: 1; min-width: 0; min-height: 0 }
.image-tools, .image-tools div { display: flex; align-items: center; flex-wrap: wrap; gap: var(--space-1) }
.image-tools {
  justify-content: space-between; padding: var(--space-1) var(--space-3); background: var(--paper);
  color: var(--sub); border-bottom: 1px solid var(--line); font-variant-numeric: tabular-nums;
}
.image-tools button { padding: var(--space-1) var(--space-2); min-width: var(--control-sm); min-height: var(--control-sm) }
.image-tools button:hover { background: var(--hover); color: var(--text) }
.image-tools button[aria-pressed="true"] { background: var(--wash); color: var(--accent) }
.image-tools span { font-size: var(--font-size-xs) }
.image-viewport { overflow: auto; flex: 1; min-height: 0; overscroll-behavior: contain; outline-offset: -2px }
.canvas { display: grid; place-items: center; width: max-content; min-width: 100%; min-height: 100% }
img { display: block; max-width: none; background: repeating-conic-gradient(var(--hover) 0 25%, var(--paper) 0 50%) 0 0 / 20px 20px }
p { padding: var(--space-4); color: var(--red) }
</style>
