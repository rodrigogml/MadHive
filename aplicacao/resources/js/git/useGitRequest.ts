import { onBeforeUnmount, ref } from 'vue'

/** Cancela a leitura anterior e impede que uma resposta antiga altere o painel atual. */
export function useGitRequest() {
  const loading = ref(false)
  const error = ref('')
  let request: AbortController | undefined

  function cancel() {
    request?.abort()
    request = undefined
    loading.value = false
    error.value = ''
  }

  async function run<T>(read: (signal: AbortSignal) => Promise<T>, accept: (result: T) => void) {
    cancel()
    const controller = new AbortController()
    request = controller
    loading.value = true
    try {
      const result = await read(controller.signal)
      if (!controller.signal.aborted) accept(result)
    } catch (failure) {
      if (!controller.signal.aborted) {
        error.value = failure instanceof Error ? failure.message : 'Não foi possível consultar o Git.'
      }
    } finally {
      if (request === controller) {
        request = undefined
        loading.value = false
      }
    }
  }

  onBeforeUnmount(cancel)
  return { loading, error, cancel, run }
}
