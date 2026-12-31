<script setup lang="ts">
import { computed } from 'vue'
import ImagePreview from './ImagePreview.vue'
import { staticSvg } from './staticSvg'

const props = defineProps<{ text: string; active: boolean; name: string }>()
const image = computed(() => {
  const svg = staticSvg(props.text)
  return svg ? new Blob([svg], { type: 'image/svg+xml' }) : undefined
})
</script>

<template>
  <ImagePreview v-if="image" :blob="image" :active="active" :name="name" />
  <p v-else role="alert">Não foi possível exibir a imagem SVG. Consulte o Raw.</p>
</template>

<style scoped>
p { padding: var(--space-4); color: var(--sub) }
</style>
