<script setup lang="ts">
import { ref } from 'vue'
import type { ComparisonSide } from './useDocumentWindows'

defineProps<{ sides: ComparisonSide[]; unified: boolean }>()
const position = ref(50)
const failed = ref(false)
</script>

<template>
  <div class="images">
    <p v-if="failed" role="alert">O navegador não conseguiu decodificar esta imagem.</p>
    <div v-else class="canvas" :class="{ overlay: unified }" :style="{ '--position': position + '%' }">
      <div v-for="(side, i) in sides" :key="i" class="version">
        <img v-if="side.image" :src="side.image" :alt="side.label + ' · ' + side.name" @error="failed = true" />
        <span v-else>{{ side.label }} · {{ side.notice || (side.text === null ? 'Ausente' : 'Texto') }}</span>
      </div>
      <div v-if="unified" class="divider" aria-hidden="true"></div>
    </div>
    <label v-if="unified && !failed">Antes
      <input v-model.number="position" type="range" min="0" max="100" aria-label="Divisor das imagens" />
      Depois
    </label>
  </div>
</template>

<style scoped>
.images { display: flex; flex-direction: column; min-height: 0; flex: 1; padding: var(--space-2) }
.canvas { flex: 1; min-height: 0; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); grid-template-rows: 1fr; position: relative; gap: 1px }
.canvas.overlay { grid-template-columns: minmax(0, 1fr) }
.version {
  min-height: 0; display: grid; place-items: center; overflow: hidden; overflow-wrap: anywhere;
  background: repeating-conic-gradient(var(--surface) 0% 25%, var(--hover) 0% 50%) 0 0 / 20px 20px;
}
img { width: 100%; height: 100%; min-height: 0; object-fit: contain }
.overlay .version { grid-area: 1 / 1 }
.overlay .version + .version { clip-path: inset(0 0 0 var(--position)) }
.divider { position: absolute; top: 0; bottom: 0; width: 2px; left: var(--position); background: var(--accent) }
label { display: flex; align-items: center; gap: var(--space-3); margin-top: var(--space-2) }
input { flex: 1; min-width: 0; accent-color: var(--primary); min-height: var(--control-md) }
</style>
