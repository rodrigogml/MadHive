if ('serviceWorker' in navigator) {
  navigator.serviceWorker.register('/service-worker.js').catch(error => {
    console.warn('Não foi possível ativar a página offline do MadHive.', error)
  })
}
