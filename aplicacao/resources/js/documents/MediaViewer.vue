<script setup lang="ts">
import { onBeforeUnmount, ref, useId, watch } from 'vue'
import ImagePreview from './ImagePreview.vue'
import type { MediaContent } from './mediaPreview'

const props = defineProps<{ content: MediaContent; active: boolean; name: string }>()
const player = ref<HTMLMediaElement>()
const url = ref('')
const family = 'MadHivePreview-' + useId()
const loaded = ref(false)
const error = ref('')
const size = ref(36)
const sample = ref('As abelhas dançam no jardim.\nABCDEFGHIJKLMNOPQRSTUVWXYZ\nabcdefghijklmnopqrstuvwxyz\n0123456789  ÁÉÍÓÚ  ãõ  ç')

watch(() => props.content, async ({ kind, blob }, _, release) => {
  error.value = ''
  if (kind === 'image') return
  if (kind === 'font') {
    let cancelled = false
    let font: FontFace | undefined
    loaded.value = false
    release(() => {
      cancelled = true
      if (font) document.fonts.delete(font)
    })
    try {
      const data = await blob.arrayBuffer()
      if (cancelled) return
      font = new FontFace(family, data)
      await font.load()
      if (cancelled) return
      document.fonts.add(font)
      loaded.value = true
    } catch {
      if (!cancelled) error.value = 'O navegador não conseguiu carregar a fonte.'
    }
    return
  }
  const next = URL.createObjectURL(blob)
  url.value = next
  release(() => {
    player.value?.pause()
    URL.revokeObjectURL(next)
  })
}, { immediate: true })

function pauseIfHidden() {
  if (!props.active) player.value?.pause()
}

watch(() => props.active, pauseIfHidden)
onBeforeUnmount(() => player.value?.pause())
</script>

<template>
  <ImagePreview v-if="content.kind === 'image'" :blob="content.blob" :name="name" :active="active" />
  <p v-else-if="error" role="alert">{{ error }}</p>
  <div v-else-if="content.kind === 'font'" class="font-reader">
    <label>Tamanho
      <input v-model.number="size" type="range" min="12" max="96" aria-label="Tamanho da fonte">
      <span>{{ size }} px</span>
    </label>
    <textarea v-if="loaded" v-model="sample" aria-label="Amostra da fonte" spellcheck="false" maxlength="4096"
      :style="{ fontFamily: family, fontSize: size + 'px' }" />
    <p v-else role="status">Carregando a fonte…</p>
  </div>
  <div v-else class="media-reader">
    <component :is="content.blob.type.startsWith('video/') ? 'video' : 'audio'" :key="url" ref="player"
      :src="url" :aria-label="name" controls playsinline preload="metadata" @play="pauseIfHidden"
      @error="error = 'O navegador não conseguiu reproduzir o arquivo. Confira o formato e o codec.'" />
  </div>
</template>

<style scoped>
.font-reader, .media-reader { display: flex; flex: 1; min-height: 0; min-width: 0 }
.media-reader { justify-content: center; align-items: center; padding: var(--space-3) }
video { width: 100%; height: 100%; object-fit: contain }
audio { width: min(100%, 38rem) }
.font-reader { flex-direction: column; background: var(--paper) }
label { display: flex; align-items: center; gap: var(--space-3); padding: var(--space-2) var(--space-4); color: var(--sub); border-bottom: 1px solid var(--line) }
input { min-width: 0; accent-color: var(--accent) }
textarea { flex: 1; resize: none; min-height: 0; padding: var(--space-4); background: transparent; border: 0; line-height: 1.45; outline-offset: -2px }
p { padding: var(--space-4); color: var(--sub) }
[role="alert"] { color: var(--red) }
</style>
