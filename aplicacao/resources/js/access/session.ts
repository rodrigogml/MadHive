/** O carregamento da página recupera a sessão ou abre o login, sem repetir a operação original. */
export function checkSession(response: Response) {
  if (response.status === 401 || response.status === 419) {
    window.location.reload()
    throw new Error('A sessão expirou. Entre novamente.')
  }
}

/** Na volta pelo histórico, mantenha o documento vivo se a sessão ainda for a mesma. */
export async function revalidateSession() {
  const token = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? ''
  const response = await fetch('/api/session', {
    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token },
    cache: 'no-store',
  }).catch(() => undefined)
  // Uma falha de rede ao retomar o aplicativo não significa que houve logout.
  if (response?.status === 401 || response?.status === 419) window.location.reload()
}
