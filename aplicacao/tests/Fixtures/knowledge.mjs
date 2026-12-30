import { execFileSync } from 'node:child_process'

// O leitor resolve cartões individuais e módulos legados da mesma forma que a API.
export const knowledge = JSON.parse(execFileSync('php', ['-r', String.raw`
  require 'vendor/autoload.php';
  echo json_encode((new App\Knowledge\Service\KnowledgeCatalog())->read(), JSON_THROW_ON_ERROR);
`], { cwd: new URL('../../', import.meta.url), encoding: 'utf8' }))
