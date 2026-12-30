import { ref } from 'vue'

const holdMs = 300
const previewWidth = 28

/** A pressão prolongada distingue o arrasto do menu de um toque ou gesto rápido de voltar. */
export function useDrawerEdge(open: (revealed: number) => void) {
  const preview = ref(0)
  let gesture: AbortController | undefined

  function cancel() {
    gesture?.abort()
    gesture = undefined
    preview.value = 0
  }

  function start(event: TouchEvent, drawerWidth: number) {
    cancel()
    const origin = event.touches[0]
    if (event.touches.length !== 1 || origin.clientX >= 40) return

    gesture = new AbortController()
    const { signal } = gesture
    const timer = setTimeout(() => { preview.value = previewWidth }, holdMs)
    signal.addEventListener('abort', () => clearTimeout(timer))

    function drag(event: TouchEvent) {
      const end = event.type === 'touchend'
      const touch = end ? event.changedTouches[0] : event.touches[0]
      if (event.touches.length !== (end ? 0 : 1) || touch?.identifier !== origin.identifier) return cancel()

      const dx = touch.clientX - origin.clientX
      const dy = Math.abs(touch.clientY - origin.clientY)
      if (!preview.value) {
        if (end || Math.hypot(dx, dy) > 10) cancel()
        return
      }
      if (dy > Math.max(18, Math.abs(dx) * 1.2)) return cancel()
      if (event.cancelable) event.preventDefault()
      if (!end) {
        preview.value = Math.min(drawerWidth, previewWidth + Math.max(0, dx))
        return
      }
      const revealed = preview.value
      cancel()
      if (dx >= Math.min(72, drawerWidth / 3)) open(revealed)
    }

    // Só a tentativa pela borda precisa de ouvintes capazes de interromper um toque.
    const target = event.currentTarget as Document
    const options = { capture: true, passive: false, signal }
    target.addEventListener('touchmove', drag, options)
    target.addEventListener('touchend', drag, options)
    target.addEventListener('touchcancel', cancel, options)
    target.addEventListener('contextmenu', event => event.preventDefault(), options)
    target.addEventListener('selectstart', event => event.preventDefault(), options)
  }

  return { preview, start, cancel }
}
