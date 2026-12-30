/** O compartilhamento de arquivos é oferecido somente na janela instalada do MadHive. */
export function supportsNativeFileShare() {
  const installed = matchMedia('(display-mode: standalone), (display-mode: window-controls-overlay)').matches
    || (navigator as Navigator & { standalone?: boolean }).standalone === true

  return installed && typeof navigator.share === 'function' && typeof navigator.canShare === 'function'
    && navigator.canShare({ files: [new File(['MadHive'], 'madhive.txt', { type: 'text/plain' })] })
}
