import { onMounted, onUnmounted, watch } from 'vue'

type NativeWatcher = EventTarget & { destroy(): void }
const Watcher = (window as Window & { CloseWatcher?: new () => NativeWatcher }).CloseWatcher

function openPopover() {
  return 'popover' in HTMLElement.prototype ? document.querySelector<HTMLElement>(':popover-open') : null
}

/** O Voltar deve respeitar as regras de cancelamento de cada diálogo, inclusive durante uma operação. */
function dismissOverlay() {
  const popover = openPopover()
  if (popover) {
    popover.hidePopover()
    return true
  }
  const dialog = document.querySelector<HTMLDialogElement>('dialog[open]:focus-within')
    ?? document.querySelector<HTMLDialogElement>('dialog[open]')
  if (!dialog) return false
  if (typeof dialog.requestClose === 'function') dialog.requestClose()
  else if (dialog.dispatchEvent(new Event('cancel', { cancelable: true }))) dialog.close()
  return true
}

export function useWorkspaceBack(goBack: () => void, toolHandlesBack: () => boolean) {
  const mobile = matchMedia('(max-width: 1023px), (pointer: coarse), (display-mode: standalone)')
  let watcher: NativeWatcher | undefined
  const enabled = () => mobile.matches || toolHandlesBack()

  // Diálogos e popovers automáticos já tratam o gesto nativamente. Evite avançar duas etapas.
  function watchClose() {
    const nativeOverlay = document.querySelector('dialog[open]') || openPopover()?.popover === 'auto'
    if (!enabled() || nativeOverlay) {
      watcher?.destroy()
      watcher = undefined
    } else if (Watcher && !watcher) {
      watcher = new Watcher()
      watcher.addEventListener('close', () => {
        watcher = undefined
        if (!dismissOverlay()) goBack()
        watchClose()
      }, { once: true })
    }
  }

  // Um único par de entradas para o Voltar do navegador. O estado das telas vive no Vue.
  function enable() {
    watchClose()
    if (!enabled() || history.state?.mhBack === 'workspace') return
    history.replaceState({ ...history.state, mhBack: 'base' }, '')
    history.pushState({ ...history.state, mhBack: 'workspace' }, '')
  }

  function pop(event: PopStateEvent) {
    if (event.state?.mhBack !== 'base') return
    if (!enabled()) {
      history.back()
      return
    }
    // Retorna à entrada que mantém a URL do projeto, sem empilhar uma entrada por toque.
    history.forward()
    if (!dismissOverlay()) goBack()
  }

  watch(toolHandlesBack, enable, { flush: 'post' })
  onMounted(() => {
    enable()
    mobile.addEventListener('change', enable)
    document.addEventListener('toggle', watchClose, true)
    window.addEventListener('popstate', pop)
  })
  onUnmounted(() => {
    watcher?.destroy()
    mobile.removeEventListener('change', enable)
    document.removeEventListener('toggle', watchClose, true)
    window.removeEventListener('popstate', pop)
  })
}
