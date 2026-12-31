<script setup lang="ts">
import { computed, ref, watch } from 'vue'

const props = defineProps<{ html: string; active: boolean }>()
const frame = ref<HTMLIFrameElement>()
const nonce = crypto.getRandomValues(new Uint32Array(4)).join('')
// A única folha admitida é a do leitor. O HTML vem exclusivamente da lista permitida em staticHtml.
const page = computed(() => `<!doctype html><html><head>
  <meta http-equiv="Content-Security-Policy" content="default-src 'none'; base-uri 'none'; form-action 'none'; style-src 'nonce-${nonce}'">
  <style nonce="${nonce}">
    :root { color-scheme: light dark }
    body { margin: 0 auto; padding: clamp(1rem, 4vw, 3rem); max-width: 72ch; font: 1rem/1.6 system-ui, sans-serif; overflow-wrap: anywhere }
    h1,h2,h3,h4,h5,h6 { line-height: 1.25 }
    pre { white-space: pre-wrap; background: #8882; padding: .75rem }
    blockquote { border-inline-start: .25rem solid #8886; margin-inline: 0; padding-inline-start: 1rem }
    table { border-collapse: collapse; max-width: 100% }
    th,td { padding: .25rem .5rem; border: 1px solid #8888 }
    [data-target] { outline: 2px solid Highlight; outline-offset: .2rem; background-color: #7eaff42b }
  </style></head><body>${props.html}</body></html>`)

let elements: HTMLElement[] = []
let selected: HTMLElement | undefined
let pending: number | undefined
const offsetOf = (element: HTMLElement) => Number(element.id.slice('source-'.length))

/** A janela pode receber o destino antes do carregamento do srcdoc ou enquanto minimizada. */
function goTo(offset: number) {
  pending = offset
  if (!props.active || !elements.length) return
  let target = elements[0]
  for (const element of elements) {
    if (offsetOf(element) > offset) break
    target = element
  }
  pending = undefined
  selected?.removeAttribute('data-target')
  selected = target
  target.setAttribute('data-target', '')
  target.focus({ preventScroll: true })
  frame.value?.contentWindow?.scrollBy(0, target.getBoundingClientRect().top - 24)
}

function visibleOffset() {
  if (pending !== undefined) return pending
  if (selected) {
    const { top, bottom } = selected.getBoundingClientRect()
    if (bottom > 0 && top >= 0 && top < (frame.value?.clientHeight ?? 0)) return offsetOf(selected)
  }
  let visible: HTMLElement | undefined
  for (const element of elements) {
    const { top, bottom } = element.getBoundingClientRect()
    if (bottom <= 0) continue
    if (top > 25) return offsetOf(visible ?? element)
    visible = element
  }
  return visible && offsetOf(visible)
}

function loaded() {
  const doc = frame.value?.contentDocument
  if (!doc) return
  elements = [...doc.querySelectorAll<HTMLElement>('[id^="source-"]')].sort((a, b) => offsetOf(a) - offsetOf(b))
  if (pending !== undefined) goTo(pending)
}
watch(() => props.html, () => {
  elements = []
  selected = undefined
  pending = undefined
})
watch(() => props.active, active => {
  if (active && pending !== undefined) goTo(pending)
}, { flush: 'post' })
defineExpose({ goTo, visibleOffset })
</script>

<template>
  <iframe ref="frame" title="Visualização estática de HTML" sandbox="allow-same-origin"
    referrerpolicy="no-referrer" :srcdoc="page" @load="loaded" />
</template>

<style scoped>
iframe { display: block; border: 0; width: 100%; flex: 1; min-width: 0; min-height: 0 }
</style>
