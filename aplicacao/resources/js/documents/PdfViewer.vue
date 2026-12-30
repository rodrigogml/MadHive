<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import type { PDFDocumentLoadingTask } from 'pdfjs-dist'
import type { PDFViewer } from 'pdfjs-dist/web/pdf_viewer.mjs'
import ContentLoading from '../workspace/ContentLoading.vue'

const props = defineProps<{ data: Uint8Array; active: boolean }>()
const scroller = ref<HTMLDivElement>()
const current = ref(1)
const total = ref(0)
const zoom = ref(100)
const fit = ref(true)
const busy = ref(true)
const error = ref('')
const lifetime = new AbortController()
let viewer: PDFViewer | undefined
let displayed: PDFDocumentLoadingTask | undefined
let pending: PDFDocumentLoadingTask | undefined
let width = 0
let initialPage: number | undefined

function resize() {
  const available = scroller.value?.clientWidth
  if (!props.active || !available || !viewer?.pagesCount) return
  if (fit.value && width !== available) viewer.currentScaleValue = 'page-width'
  if (initialPage) {
    if (!fit.value) viewer.currentScale = zoom.value / 100
    viewer.currentPageNumber = initialPage
    initialPage = undefined
  }
  width = available
  viewer.update()
}

function setUp(reader: typeof import('./pdfReader')) {
  const { viewer: instance, eventBus } = reader.createPdfViewer(scroller.value!, lifetime.signal)
  eventBus.on('pagesinit', () => {
    total.value = instance.pagesCount
    // Uma atualização pode terminar enquanto a janela estiver minimizada.
    initialPage = Math.min(current.value, total.value)
    // Cada leitor tem seu próprio elemento de cópia, inclusive em janelas minimizadas.
    scroller.value?.querySelector('#hiddenCopyElement')?.removeAttribute('id')
    scroller.value?.querySelectorAll<HTMLElement>('.page[data-page-number]').forEach(page => {
      page.removeAttribute('data-l10n-id')
      page.setAttribute('aria-label', 'Página ' + page.dataset.pageNumber)
    })
    width = 0
    resize()
  })
  eventBus.on('pagechanging', ({ pageNumber }: { pageNumber: number }) => { current.value = pageNumber })
  eventBus.on('scalechanging', ({ scale }: { scale: number }) => { zoom.value = Math.round(scale * 100) })
  eventBus.on('pagerendered', (event: { pageNumber: number; error?: Error }) => {
    if (event.error) error.value = 'Não foi possível exibir a página ' + event.pageNumber + ' deste PDF.'
  })
  return instance
}

async function load(data: Uint8Array) {
  busy.value = true
  error.value = ''
  void pending?.destroy()
  pending = undefined
  const stale = () => lifetime.signal.aborted || props.data !== data
  let task: PDFDocumentLoadingTask | undefined
  try {
    const reader = await import('./pdfReader')
    if (stale()) return
    pending = task = reader.openPdf(data)
    const pdf = await task.promise
    if (stale()) return
    // Valide a primeira página antes de substituir uma leitura válida na atualização.
    await pdf.getPage(1)
    if (stale()) return
    viewer ??= setUp(reader)
    viewer.setDocument(pdf)
    void displayed?.destroy()
    displayed = task
  } catch (reason) {
    if (stale()) return
    void task?.destroy()
    const message = reason instanceof Error && reason.name === 'PasswordException'
      ? 'Este PDF é protegido por senha.'
      : 'Não foi possível abrir o PDF.'
    error.value = message + (displayed ? ' A versão anterior continua aberta.' : ' Tente atualizar ou baixar o arquivo.')
  } finally {
    if (!stale()) {
      pending = undefined
      busy.value = false
    }
  }
}

function goTo(page: number) {
  if (viewer && Number.isInteger(page)) viewer.currentPageNumber = Math.min(total.value, Math.max(1, page))
}

function jump(event: Event) {
  const input = event.target as HTMLInputElement
  goTo(input.valueAsNumber)
  input.value = String(current.value)
}

function changeZoom(steps: number) {
  if (!viewer) return
  fit.value = steps === 0
  if (fit.value) {
    viewer.currentScaleValue = 'page-width'
    scroller.value!.scrollLeft = 0
  } else {
    viewer.updateScale({ steps, drawingDelay: 150 })
  }
}

const observer = new ResizeObserver(resize)
onMounted(() => {
  observer.observe(scroller.value!)
  void load(props.data)
})
watch(() => props.data, load)
watch(() => props.active, resize, { flush: 'post' })
onBeforeUnmount(() => {
  observer.disconnect()
  lifetime.abort()
  void pending?.destroy()
  void displayed?.destroy()
})
</script>

<template>
  <div class="pdf-reader" :aria-busy="busy">
    <div v-if="total" class="pdf-tools" role="group" aria-label="Controles do PDF">
      <div>
        <button type="button" aria-label="Página anterior" :disabled="current <= 1" @click="goTo(current - 1)">Anterior</button>
        <input aria-label="Página atual" type="number" inputmode="numeric" min="1" :max="total" :value="current"
          @change="jump" @keydown.enter.prevent="jump">
        <span>de {{ total }}</span>
        <button type="button" aria-label="Próxima página" :disabled="current >= total" @click="goTo(current + 1)">Próxima</button>
      </div>
      <div>
        <button type="button" aria-label="Diminuir zoom" title="Diminuir zoom" @click="changeZoom(-1)">−</button>
        <span>{{ zoom }}%</span>
        <button type="button" aria-label="Aumentar zoom" title="Aumentar zoom" @click="changeZoom(1)">+</button>
        <button type="button" :aria-pressed="fit" @click="changeZoom(0)">Ajustar à largura</button>
      </div>
    </div>
    <ContentLoading v-if="busy" overlay label="Carregando PDF…" />
    <p v-if="error" role="alert">{{ error }}</p>
    <div class="pdf-body">
      <div ref="scroller" class="pdf-scroll" role="region" aria-label="Páginas do PDF" tabindex="0">
        <div class="pdfViewer"></div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.pdf-reader { position: relative; display: flex; flex-direction: column; flex: 1; min-height: 0; min-width: 0 }
.pdf-reader p { padding: var(--space-2) var(--space-3); color: var(--sub) }
.pdf-reader [role="alert"] { color: var(--red) }
.pdf-tools, .pdf-tools > div {
  display: flex; align-items: center; justify-content: center; flex-wrap: wrap;
  gap: var(--space-1); font-size: var(--font-size-sm); font-variant-numeric: tabular-nums;
}
.pdf-tools { border-bottom: 1px solid var(--line); padding: var(--space-1); column-gap: var(--space-4) }
.pdf-tools button {
  min-height: var(--control-md); min-width: var(--control-md); padding-inline: var(--space-2); font-weight: 550;
}
.pdf-tools button[title] { font-size: var(--font-size-xl) }
.pdf-tools button:hover:not(:disabled) { background: var(--hover) }
.pdf-tools button[aria-pressed="true"] { color: var(--accent); background: var(--wash) }
.pdf-tools input {
  width: 6ch; min-height: var(--control-md); text-align: center; appearance: textfield;
  padding: var(--space-1) var(--space-half);
  background: var(--raised); border: 1px solid var(--edge); border-radius: var(--radius-sm);
}
.pdf-tools input::-webkit-inner-spin-button { appearance: none }
.pdf-tools span { color: var(--sub); text-align: center; white-space: nowrap }
@media (pointer: coarse) {
  .pdf-tools button { min-width: var(--control-lg); min-height: var(--control-lg) }
  .pdf-tools input { font-size: max(1rem, var(--font-size-md)) }
}
.pdf-body { position: relative; flex: 1; min-height: 0; background: var(--pdf-bg) }
.pdf-scroll { position: absolute; inset: 0; overflow: auto; overscroll-behavior: contain; scrollbar-gutter: stable }
.pdf-scroll:focus-visible { outline-offset: -2px }

/* Limite à janela as regras das camadas do PDF.js, sem aplicar o tema do leitor ao MadHive. */
.pdfViewer { --scale-factor: 1; padding-block: var(--space-2); direction: ltr }
.pdfViewer :deep(.page) {
  --total-scale-factor: calc(var(--scale-factor) * var(--user-unit, 1));
  --scale-round-x: 1px; --scale-round-y: 1px;
  position: relative; margin: 0 auto var(--space-3); background: var(--white); box-shadow: var(--pdf-page-shadow);
}
.pdfViewer :deep(.canvasWrapper) { width: 100%; height: 100%; overflow: hidden }
.pdfViewer :deep(canvas) { display: block; position: absolute; inset: 0; width: 100%; height: 100% }
.pdfViewer :deep([data-main-rotation="90"]) { transform: rotate(90deg) translateY(-100%) }
.pdfViewer :deep([data-main-rotation="180"]) { transform: rotate(180deg) translate(-100%, -100%) }
.pdfViewer :deep([data-main-rotation="270"]) { transform: rotate(270deg) translateX(-100%) }
.pdfViewer :deep(.textLayer) {
  --min-font-size: 1;
  position: absolute; inset: 0; overflow: clip; line-height: 1; transform-origin: top left;
  -webkit-text-size-adjust: none; text-size-adjust: none; forced-color-adjust: none;
}
.pdfViewer :deep(.textLayer .markedContent) { display: contents }
.pdfViewer :deep(.textLayer :is(span, br):not(.markedContent)) {
  position: absolute; white-space: pre; cursor: text; color: transparent;
  user-select: text; -webkit-user-select: text; transform-origin: top left; z-index: 1;
  font-size: calc(var(--total-scale-factor) * var(--min-font-size) * var(--font-height, 0px));
  transform: rotate(var(--rotate, 0deg)) scaleX(var(--scale-x, 1)) scale(calc(1 / var(--min-font-size)));
}
.pdfViewer :deep(.textLayer span::selection) { background: rgb(40 110 255 / 30%); color: transparent }
.pdfViewer :deep(.textLayer .endOfContent) { position: absolute; inset: 100% 0 0; user-select: none }
.pdfViewer :deep(.textLayer.selecting .endOfContent) { top: 0 }
</style>
