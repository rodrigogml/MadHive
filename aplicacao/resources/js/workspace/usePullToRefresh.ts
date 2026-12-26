import { ref } from 'vue'

const threshold = 80
const dragStart = 8

/** Mede o deslocamento vertical desde o primeiro toque. O usuário pode recuar antes de soltar. */
export function usePullToRefresh(reload: () => void) {
  const progress = ref(0)
  let origin: Touch | undefined

  function cancel() {
    origin = undefined
    progress.value = 0
  }

  function start(event: TouchEvent) {
    cancel()
    if (event.touches.length === 1) origin = event.touches[0]
  }

  function move(event: TouchEvent) {
    if (!origin) return
    const touch = event.touches[0]
    if (event.touches.length !== 1 || touch.identifier !== origin.identifier) return cancel()

    const dx = Math.abs(touch.clientX - origin.clientX)
    const dy = touch.clientY - origin.clientY
    if (Math.max(dx, Math.abs(dy)) < dragStart) {
      progress.value = 0
      return
    }
    if (dy <= dx) return cancel()

    // Um arrasto que começa sobre uma ação da barra não deve disparar o clique.
    if (event.cancelable) event.preventDefault()
    progress.value = Math.min(dy / threshold, 1)
  }

  function end(event: TouchEvent) {
    const touch = event.changedTouches[0]
    const ready = origin && progress.value === 1 && event.touches.length === 0
      && touch?.identifier === origin.identifier && touch.clientY - origin.clientY >= threshold
    if (progress.value > 0 && event.cancelable) event.preventDefault()
    cancel()
    if (ready) reload()
  }

  return { progress, start, move, end, cancel }
}
