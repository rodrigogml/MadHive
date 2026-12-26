/** O carregamento da página recupera a sessão ou abre o login, sem repetir a operação original. */
export function checkSession(response: Response) {
  if (response.status === 401 || response.status === 419) {
    window.location.reload()
    throw new Error('A sessão expirou. Entre novamente.')
  }
}
