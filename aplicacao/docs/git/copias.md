# Cópias de trabalho, seleção de pastas e clones

[Git no MadHive](index.md) · [Repositórios do projeto](repositorios.md) · [Tarefas e pilhas](tarefas.md)

Em **Git → Referências → Cópias de trabalho**, abra duas branches do mesmo repositório em pastas diferentes. Cada [worktree](https://git-scm.com/docs/git-worktree) tem arquivos, HEAD e índice próprios. Objetos, branches, tags, remotos e configuração local do repositório são compartilhados. Para comparar as pastas no MadEditor, use **Referências → Localizar outras pastas de trabalho**.

![Lista com a cópia atual, uma reserva para revisão de preços e outra cópia disponível](copias.png)

## Separar uma tarefa

1. Em **Pastas → Nova cópia**, indique o caminho relativo ao projeto. Por exemplo, com o repositório em `loja` e a pasta `tarefas` existente, use `tarefas/precos`. O destino ainda não pode existir. Prefira pastas irmãs. Uma cópia dentro da outra pode aparecer como caminho novo no repositório externo.
2. Crie uma branch a partir de uma referência, escolha uma branch livre ou abra uma revisão sem branch. A cópia nasce do commit indicado. Alterações pendentes e trechos das tarefas permanecem na pasta de origem.
3. Se desejar, reserve a cópia para a tarefa ou para um agente e informe o motivo. **Criar cópia** mantém a pasta atual selecionada. Use **Abrir** na lista para mudar o repositório no painel Git.
4. Para um agente, use **Copiar instrução para o agente**. Confira o caminho relativo e cole a orientação na solicitação ao agente. A reserva não inicia uma execução nem troca o diretório das conversas existentes.

> [!IMPORTANT]
> A reserva usa a trava do Git contra remoção. Ela permite que outras pessoas e processos continuem editando os arquivos. Coordene o uso de cada pasta. O motivo da reserva fica nos metadados do repositório compartilhado.

O painel mostra até 33 cópias acessíveis dentro do projeto, incluindo a principal quando cadastrada. Para liberar uma pasta vinculada, mude para outra, desbloqueie a reserva e clique no ícone de lixeira. Confira a revisão e a quantidade de arquivos. Digite o caminho exato para **Remover pasta**. A branch é preservada.

> [!WARNING]
> A remoção é recursiva. O painel recusa a pasta principal, a ativa e a reservada. Também recusa mudanças pendentes, operações em curso, revisões sem proteção de branch local ou tag, arquivos ignorados ou ocultos do índice, submódulos, redirecionamentos e pastas vazias fora do índice. Preserve o trabalho e confira novamente. Não há remoção forçada.

## Escolher o conteúdo da cópia

**Seleção** controla o [checkout esparso](https://git-scm.com/docs/git-sparse-checkout) da pasta ativa. Em uma cópia limpa, informe até 80 diretórios existentes na revisão, um por linha, por exemplo `src/loja` e `testes/loja`. O Git conserva os arquivos soltos da raiz e dos diretórios superiores. A lista não aceita curingas.

**Conferir seleção** calcula quantos caminhos sairão do disco ou serão restaurados e mostra até 20 exemplos. **Aplicar seleção** revalida a prévia. Para recuperar a árvore completa, esvazie o campo, confira e use **Restaurar todas as pastas**. O histórico e a seleção das outras cópias permanecem intactos.

Use outra cópia limpa se houver arquivos locais, inclusive ignorados. Submódulos, padrões livres e marcações manuais de índice podem impedir a operação. O MadEditor protege as abas com alterações pendentes antes da troca.

## Reduzir a transferência inicial

Em **Clonar repositório**, escolha uma pasta existente e vazia. As opções de [clone](https://git-scm.com/docs/git-clone) são independentes.

| Escolha | O que o servidor solicita | Como ampliar em **Diagnóstico** |
| --- | --- | --- |
| Profundidade do histórico | Entre 1 e 100.000 níveis de histórico. Em branco, a profundidade é ilimitada. | Aprofundar por mais níveis ou completar o histórico. |
| Clone parcial | Adia o conteúdo dos arquivos antigos e materializa a revisão atual. A origem pode enviar todos os objetos. | Baixar objetos ausentes a partir de um remoto que os fornece. |

A leitura local mantém a busca automática de objetos desativada. Se faltar conteúdo para uma comparação ou troca de branch, selecione a operação e o remoto em **Diagnóstico**. Confirme **Buscar em** e tente a leitura novamente. A [busca](https://git-scm.com/docs/git-fetch) pode transferir um grande volume de dados. Ela atualiza referências remotas compartilhadas, preservando os arquivos no disco. A conclusão do clone parcial exige que todos os objetos referenciados estejam disponíveis localmente.

O diagnóstico informa versão do Git, quantidade e tamanho aproximado de objetos, profundidade, seleção de pastas e configuração de hooks e do comparador. **Comandos do diagnóstico** mostra até 48 verbos conhecidos com duração, sem argumentos, ambiente ou saída. O administrador pode definir `MH_GIT_EXECUTABLE` com o caminho absoluto do Git do servidor. Sem essa opção, o serviço procura o programa no PATH. Os [demais controles do servidor](index.md#escopo-técnico) continuam valendo.
