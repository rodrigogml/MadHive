import { execFileSync } from 'node:child_process'

// Use a navegação da API, com as enumerações externas resolvidas pelo servidor.
export const knowledge = JSON.parse(execFileSync('php', ['-r', String.raw`
  require 'vendor/autoload.php';
  echo json_encode((new App\Knowledge\Service\NavigationCatalog())->read(), JSON_THROW_ON_ERROR);
`], { cwd: new URL('../../', import.meta.url), encoding: 'utf8' }))
