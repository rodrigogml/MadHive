# Arquivos grandes, Git LFS e ponte SVN

[Git no MadHive](index.md) · [Planejamento](plano.md)

Em **Git → Referências → Arquivos grandes e SVN**, filtre por parte do caminho. Cada página examina até mil caminhos do índice e dos arquivos novos visíveis ao Git. A lista reúne arquivos a partir do limite de prévia de texto, caminhos com `filter=lfs` e [ponteiros Git LFS v1](https://github.com/git-lfs/git-lfs/blob/main/docs/spec.md) reconhecidos no índice. A busca é local e percorre inclusive caminhos fora da página atual.

Selecione um arquivo para distinguir o tamanho no disco, o ponteiro preparado e o estado do objeto no cache. A inspeção individual confere o conteúdo por SHA-256 e evita recalcular o resumo de todos os arquivos a cada consulta.

![Detalhes de um ponteiro com o objeto verificado em cache e a trava consultada no servidor de teste](lfs.png)

## Preparar e publicar

1. Para novos tipos, adicione a regra adequada ao `.gitattributes` e prepare esse arquivo em **Alterações**. Um exemplo para imagens do Photoshop é `*.psd filter=lfs diff=lfs merge=lfs -text`.
2. Salve o arquivo no MadEditor. Selecione **Preparar ponteiro** e confirme. O conteúdo completo fica no disco e no cache em `lfs/objects` do diretório Git comum às cópias de trabalho. O índice recebe o pequeno ponteiro de texto.
3. Confira os preparados e faça o commit. Selecione o remoto HTTPS em **Transferências e travas** e use **Enviar objeto** para cada versão que pretende publicar, antes de substituir o ponteiro no índice. Ao concluir, envie os commits em **Remotos**.

> [!IMPORTANT]
> O MadHive implementa o protocolo básico sem executar os filtros externos do projeto. O preparo comum e o preparo parcial de conteúdo com filtro LFS são bloqueados. Uma cópia expandida pode aparecer como alterada. **Repor ponteiro** permite voltar ao estado compacto quando o conteúdo do disco corresponde ao objeto verificado em cache. A operação preserva o objeto para a próxima expansão.

## Receber e trabalhar em equipe

**Receber objeto** usa a [API de lotes do Git LFS](https://github.com/git-lfs/git-lfs/blob/main/docs/api/batch.md) para obter o objeto do índice. O serviço verifica o tamanho e o resumo antes de publicá-lo no cache. **Expandir no disco** substitui somente uma cópia que ainda contenha o ponteiro esperado. O MadEditor protege alterações abertas antes da substituição.

Se o servidor não disponibilizar o objeto, confirme o remoto, o acesso da conta e se o autor enviou o objeto. Em caso de conteúdo divergente ou cache corrompido, o sistema preserva o arquivo existente para conferência. Uma nova consulta é necessária após alterações concorrentes.

**Consultar travas** procura o caminho selecionado no servidor. Use **Travar** antes de editar um binário compartilhado. **Liberar trava** consulta novamente o identificador escolhido e solicita a liberação sem forçar permissões. A [API de travas](https://github.com/git-lfs/git-lfs/blob/main/docs/api/locking.md) depende do serviço remoto. A trava descreve o estado no servidor e não impede uma edição local.

### Configuração de transferências

| Variável | Uso |
| --- | --- |
| `MH_PREVIEW_TEXT_BYTES` | Tamanho a partir do qual um arquivo comum aparece na lista, 2 MiB por padrão. |
| `MH_GIT_LFS_BYTES` | Limite por objeto, 512 MiB por padrão. O envio acima de 1 MiB requer a extensão cURL do PHP. |
| `MH_GIT_HOSTS` | Hosts autorizados, separados por vírgulas. Inclua o host de armazenamento de objetos se for diferente do remoto. Portas fora do padrão precisam constar na lista. |
| `MH_GIT_PROFILES` | Perfis HTTPS da conta, conforme a [configuração de remotos](index.md). A credencial da conta só acompanha chamadas para a mesma origem. |

O destino LFS deriva do remoto HTTPS autorizado, com sufixo `.git/info/lfs`. A aplicação ignora instruções de `.lfsconfig` e adaptadores de transferência do repositório. Cada confirmação trata um único objeto não vazio, em formato canônico SHA-256 com quebras LF. Redirecionamentos ficam desativados. O navegador recebe apenas o destino autorizado e mensagens de estado. URLs assinadas e cabeçalhos de transferência ficam no servidor.

A paginação limita a inspeção de arquivos por consulta. A enumeração inicial de caminhos ainda respeita o limite de 8 MiB por comando Git. Se a saída do índice ultrapassar esse limite, a consulta informa a restrição.

## Ponte Git SVN

A seção **Ponte Git SVN** informa se há um espelho autorizado para a conta, projeto e raiz atuais. **Importar espelho** traz os objetos já presentes no espelho. **Atualizar do SVN e importar** solicita primeiro a atualização desse espelho pela rede. A importação avança `svn/trunk` sem trocar de branch nem mudar o índice ou o disco. Para consultar um commit importado, digite o número da revisão SVN e clique em **Localizar**.

O administrador prepara um repositório [git svn](https://git-scm.com/docs/git-svn) dedicado, com uma única origem `svn-remote.svn.url` HTTPS autorizada e `svn-remote.svn.fetch` igual a `:refs/remotes/git-svn`. O servidor precisa dispor de `git svn` e das permissões necessárias para ler essa origem. A atualização usa a configuração SVN do espelho em `.git/subversion` e desativa a gravação de credenciais. A ponte é de leitura do SVN, sem envio de commits ao Subversion.

`MH_GIT_SVN_MIRRORS` aponta para um arquivo JSON administrativo fora dos projetos e da raiz pública. Mantenha o arquivo e os espelhos em caminhos absolutos canônicos, protegidos contra escrita pelos usuários dos projetos. As chaves representam a conta, o projeto e a raiz relativa do repositório. No exemplo, a conta 42 tem acesso à raiz de `loja` e ao repositório aninhado em `catalogo`.

```json
{
  "42": {
    "loja": {
      "": "C:\\espelhos\\loja",
      "catalogo": "C:\\espelhos\\catalogo"
    }
  }
}
```

> [!NOTE]
> O comando do SVN roda apenas no espelho administrado. A importação recusa colisões com um remoto chamado `svn` e mantém a referência anterior quando os históricos divergem. Sem autorização, o restante da consulta de arquivos e Git LFS continua disponível.

## Verificação

`tests/Feature/ProjectGitLargeFilesTest.php` usa repositórios descartáveis, respostas HTTPS simuladas e um espelho local quando há Git SVN. Os casos em `tests/Browser/gitLargeFiles.mjs` cobrem confirmações, identificadores de trava, preparo, expansão disponível e importação em painel móvel.
