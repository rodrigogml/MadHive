<script setup lang="ts">
import { ref, watch } from 'vue'
import { documentFormat, type DocumentTarget } from './documentFormats'
import type { Heading } from './analysis/markdownStructure'
import { readDocumentImage } from './documentsApi'
import { markdownImage, markdownTarget } from './markdownReferences'

const props = defineProps<{
  projectId: string; path: string; name: string; html: string; active: boolean; revision?: number
}>()
const emit = defineEmits<{ openDocument: [target: DocumentTarget]; headings: [items: Heading[]] }>()
const reader = ref<HTMLElement>()
const content = ref<HTMLElement>()
const links = new WeakMap<HTMLAnchorElement, DocumentTarget>()

function follow(event: MouseEvent) {
  const link = event.target instanceof Element ? event.target.closest('a') : null
  if (!link) return
  event.preventDefault()
  const target = links.get(link)
  if (target) emit('openDocument', target)
}

/** A mesma âncora pode existir em vários documentos abertos. A busca fica nesta janela. */
function goToHeading(fragment: string) {
  const heading = content.value?.querySelector<HTMLElement>('[data-document-heading="' + CSS.escape(fragment) + '"]')
  if (!heading) return false
  content.value?.querySelector('[data-target]')?.removeAttribute('data-target')
  heading.setAttribute('data-target', '')
  heading.tabIndex = -1
  heading.focus({ preventScroll: true })
  heading.scrollIntoView({ block: 'start' })
  return true
}
function visibleHeading() {
  const bounds = reader.value!.getBoundingClientRect()
  const current = content.value!.querySelector<HTMLElement>('[data-target]')
  if (current) {
    const rect = current.getBoundingClientRect()
    if (rect.bottom > bounds.top && rect.top < bounds.bottom) return current.dataset.documentHeading
  }
  let previous: string | undefined
  for (const element of content.value!.querySelectorAll<HTMLElement>('[data-document-heading]')) {
    if (element.getBoundingClientRect().top > bounds.top + 32) break
    previous = element.dataset.documentHeading
  }
  return previous
}
defineExpose({ goToHeading, visibleHeading })

function unavailable(image: HTMLImageElement) {
  image.replaceWith(image.alt || 'Imagem indisponível')
}

/** Carrega imagens próximas à leitura. Ao minimizar, preserva as que já chegaram e cancela os pedidos pendentes. */
function observeImages(body: HTMLElement, urls: Set<string>) {
  const controller = new AbortController()
  const { signal } = controller
  const queue = new Set<HTMLImageElement>()
  let loading = 0
  const observer = new IntersectionObserver(entries => {
    for (const entry of entries) {
      const image = entry.target as HTMLImageElement
      if (entry.isIntersecting) queue.add(image)
      else queue.delete(image)
    }
    drain()
  }, { root: reader.value, rootMargin: '200px 0px' })

  function drain() {
    if (signal.aborted) return
    for (const image of queue) {
      if (loading >= 3) break
      queue.delete(image)
      observer.unobserve(image)
      const target = markdownImage(props, image.dataset.documentImage)
      if (!target) {
        unavailable(image)
        continue
      }
      loading++
      readDocumentImage(props.projectId, target.path, target.name, signal).then(blob => {
        if (signal.aborted) return
        const url = URL.createObjectURL(blob)
        urls.add(url)
        image.onerror = () => unavailable(image)
        image.src = url
      }).catch(() => {
        if (!signal.aborted) unavailable(image)
      }).finally(() => {
        loading--
        drain()
      })
    }
  }
  for (const image of body.querySelectorAll('img[data-document-image]:not([src])')) observer.observe(image)
  return () => {
    observer.disconnect()
    controller.abort()
  }
}

// O servidor escapa HTML do arquivo e entrega referências inertes, sem endereços para o navegador carregar.
watch([content, () => props.html], ([body], _, cleanup) => {
  if (!body) return
  emit('headings', Array.from(body.querySelectorAll<HTMLElement>('[data-document-heading]'), el => ({
    anchor: el.dataset.documentHeading!, label: el.textContent?.trim() ?? '', level: Number(el.tagName.slice(1)),
    line: Number(el.dataset.sourceLine), end: Number(el.dataset.sourceEnd),
  })))
  for (const link of body.querySelectorAll('a')) {
    const target = markdownTarget(props, link.dataset.documentLink)
    if (target && documentFormat(target.name)) links.set(link, target)
    else link.removeAttribute('href')
  }
  const urls = new Set<string>()
  const stop = watch(() => props.active, (active, _, pause) => {
    if (active) pause(observeImages(body, urls))
  }, { immediate: true })
  cleanup(() => {
    stop()
    for (const url of urls) URL.revokeObjectURL(url)
  })
}, { flush: 'post' })
</script>

<template>
  <article ref="reader" tabindex="0" class="markdown-viewer" :aria-label="'Visualização de ' + name" @click="follow">
    <div :key="revision" ref="content" class="markdown-body" v-html="html"></div>
  </article>
</template>

<style scoped>
.markdown-body :deep([data-target]) { background: var(--wash); box-shadow: inset 3px 0 var(--accent); padding-inline-start: .35em }
.markdown-viewer {
  flex: 1; min-height: 0; min-width: 0; overflow: auto; overscroll-behavior: contain;
  container-type: inline-size; outline-offset: -2px; color: var(--text); background: var(--paper);
}
.markdown-body {
  max-width: 76rem; margin-inline: auto; padding: clamp(var(--space-4), 4cqi, var(--space-10));
  font: var(--font-size-md)/1.7 var(--sans); overflow-wrap: anywhere;
}
.markdown-body :deep(:is(p, pre, blockquote, ul, ol, table, .markdown-alert)) { margin: 0 0 1em }
.markdown-body :deep(:is(h1, h2, h3, h4, h5, h6)) {
  margin: 1.6em 0 .65em; line-height: 1.3; font-weight: 650; letter-spacing: -.02em; scroll-margin-top: var(--space-4);
}
.markdown-body :deep(> :first-child) { margin-top: 0 }
.markdown-body :deep(h1) { font-size: 1.9em }
.markdown-body :deep(h2) { font-size: 1.5em }
.markdown-body :deep(h3) { font-size: 1.22em }
.markdown-body :deep(:is(h1, h2)) { padding-bottom: .3em; border-bottom: 1px solid var(--line) }
.markdown-body :deep(h4) { font-size: 1.1em }
.markdown-body :deep(:is(h5, h6)) { font-size: 1em }
.markdown-body :deep(h6) { color: var(--sub) }
.markdown-body :deep(hr) { margin-block: 1.5em; border: 0; border-top: 2px solid var(--line) }
.markdown-body :deep(a[href]) { color: var(--blue); text-underline-offset: .15em }
.markdown-body :deep(a[href]:hover) { text-decoration-thickness: 2px }
.markdown-body :deep(img) { max-width: 100%; height: auto; vertical-align: middle }
.markdown-body :deep(img:not([src])) { min-height: 1em; min-width: 1em; color: var(--muted) }
.markdown-body :deep(:is(ul, ol)) { padding-inline-start: 1.6em }
.markdown-body :deep(li + li) { margin-top: .2em }
.markdown-body :deep(li :is(ul, ol)) { margin-bottom: 0 }
.markdown-body :deep(li:has(> input[type="checkbox"])) { list-style: none; margin-inline-start: -1.3em }
.markdown-body :deep(input[type="checkbox"]) {
  display: inline-block; width: 1em; height: 1em; min-height: 0; margin: 0 .4em 0 0;
  padding: 0; font-size: inherit; vertical-align: -.1em; accent-color: var(--accent);
}
.markdown-body :deep(code) { font: .89em/1.55 var(--mono); tab-size: 4 }
.markdown-body :deep(:not(pre) > code) { padding: .1em .32em; border-radius: var(--radius-sm); background: var(--hover) }
.markdown-body :deep(pre) {
  max-width: 100%; overflow: auto; line-height: 1.5; padding: var(--space-4);
  background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-md);
}
.markdown-body :deep(table) { display: block; width: max-content; max-width: 100%; overflow: auto; border-collapse: collapse }
.markdown-body :deep(:is(th, td)) { border: 1px solid var(--edge); padding: .45em .8em; overflow-wrap: normal }
.markdown-body :deep(th) { font-weight: 650; background: var(--hover) }
.markdown-body :deep(tbody tr:nth-child(even)) { background: var(--surface) }
.markdown-body :deep(blockquote) { padding-inline-start: 1em; color: var(--sub); border-inline-start: 4px solid var(--edge) }
.markdown-body :deep(.markdown-alert) {
  --tone: var(--blue); border-inline-start: 4px solid var(--tone); padding: .75em 1em;
  background: color-mix(in srgb, var(--tone) 6%, transparent); color: var(--text);
}
.markdown-body :deep(.markdown-alert-tip) { --tone: var(--green) }
.markdown-body :deep(.markdown-alert-important) { --tone: var(--purple) }
.markdown-body :deep(.markdown-alert-warning) { --tone: var(--accent) }
.markdown-body :deep(.markdown-alert-caution) { --tone: var(--red) }
.markdown-body :deep(.markdown-alert-title) { color: var(--tone); font-weight: 650; margin-bottom: .35em }
.markdown-body :deep(:is(blockquote, .markdown-alert) > :last-child) { margin-bottom: 0 }
@container (max-width: 36rem) {
  .markdown-body { font-size: var(--font-size-15) }
  .markdown-body :deep(h1) { font-size: 1.65em }
  .markdown-body :deep(h2) { font-size: 1.35em }
}
</style>
