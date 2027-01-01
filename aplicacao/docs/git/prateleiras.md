# Listas, prateleiras e recuperação de arquivos

[Git no MadHive](index.md) · [Planejamento](plano.md)

Em **Git → Referências → Prateleiras e patches**, guarde conjuntos de arquivos ou partes de uma alteração sem mexer no índice. O menu **Opções** de um arquivo em Alterações já o seleciona em **Listas e prateleiras…**.

| Recurso | O que fica guardado | Como retomar |
| --- | --- | --- |
| Lista | Os caminhos da tarefa | Abra a lista em **Trabalho** para selecionar os caminhos e consultar as diferenças atuais. |
| Prateleira | Os trechos de um patch unificado | Abra a entrada em **Trabalho**, marque os trechos e confira a aplicação em **Patches**. |
| Instantâneo | O arquivo inteiro como está no disco | Selecione a entrada na **Linha do tempo local**, em **Versões**. |
| Stash | A entrada compartilhada da pilha Git do repositório | Abra **Referências → Stash** para inspecionar ou reaplicar. |

## Separar uma alteração

1. Em **Trabalho**, marque os arquivos. Dê um nome à seleção e use **Guardar lista** se quiser reencontrá-la depois.
2. Escolha a origem. **Preparado → disco e novos** mostra o que ainda não foi preparado. **HEAD → preparado** mostra o conteúdo do próximo commit. **HEAD → disco e novos** reúne as alterações em relação ao último commit.
3. Em **Escolher trechos**, use o botão ao lado das linhas para comparar o trecho original com o proposto no MadEditor. Cada trecho contém o contexto fornecido pelo patch.
4. Desmarque os trechos que deseja deixar de fora. Dê um nome à prateleira e selecione **Guardar na prateleira**. **Exportar patch** baixa somente a seleção.

Para retirar do disco o que acabou de guardar, abra a prateleira, selecione **Conferir reversão** e confirme os arquivos afetados. Para retomar, use **Conferir aplicação**. Ambas as operações preservam o índice. Ao reverter um patch de criação, o Git pode excluir do disco o arquivo criado por ele.

![Prévia de reversão de uma prateleira no painel Git](prateleira.png)

## Importar e conferir um patch

Em **Patches → Importar patch**, abra o arquivo local e examine os trechos antes de aplicar. A prévia mostra caminhos e contagens no sentido escolhido. A confirmação verifica de novo a seleção, os bytes dos destinos e a aplicabilidade. Se algum deles mudar, gere uma nova prévia. Em caso de recusa, a prateleira permanece disponível.

> [!IMPORTANT]
> Use patches unificados em UTF-8 de até 1 MiB, com prefixos `a/` e `b/`, terminados em quebra de linha. Cada seleção aceita até 50 arquivos e 2.000 trechos no painel. A criação e a exclusão usam cabeçalhos Git de arquivos regulares de modo `100644`. Binários, links, trocas de modo, nomes que exijam escape, cópias e renomeações diretas ficam fora desse fluxo. Para uma renomeação, escolha o nome antigo e o novo para gerar exclusão e criação separadas.

## Recuperar uma versão

Em **Versões**, informe o caminho relativo ao repositório e escolha **Guardar instantâneo**. A linha do tempo local mostra as capturas manuais e os conteúdos preservados antes das restaurações feitas por esse fluxo. Salve os rascunhos antes de capturar. É possível guardar arquivos regulares, inclusive binários, de até 2 MiB.

Para abrir uma versão anterior, selecione o instantâneo ou informe o hash completo do commit. Também é possível usar **Opções → Recuperar versão…** no histórico. Para um arquivo excluído, a seleção parte do pai comparado.

- **Recuperar em nova cópia** exige um nome livre em uma pasta existente. Preserva o original.
- **Restaurar no caminho original** permite substituir após **Conferir recuperação**. Confira tamanhos e abra **Revisar no MadEditor** antes de confirmar. A substituição guarda o conteúdo anterior na linha do tempo local. O índice é preservado.

A recuperação grava os bytes da versão escolhida. Não aplica filtros de checkout nem muda a branch. A comparação de um binário identifica o formato e o tamanho quando não há texto disponível.

## Retomar um stash

Abra **Referências → Stash**, expanda a entrada e escolha **Criar branch do stash…**. Com a cópia de trabalho limpa, informe o nome da nova branch e confirme. O Git abre a branch no primeiro pai da entrada, reaplica o trabalho e restaura também a preparação. A entrada permanece na pilha.

Se uma reaplicação produzir conflitos, abra **Alterações** e [resolva os arquivos no MadEditor](index.md#resolver-conflitos). A pilha conserva a entrada mesmo quando a ação escolhida foi **Aplicar e remover**.

> [!NOTE]
> O acervo das listas, prateleiras e capturas é privado por conta, projeto e cópia de trabalho. Fica no disco local privado do servidor, cifrado pela aplicação. A chave da aplicação deve acompanhar os backups. O limite de 50 entradas é compartilhado entre as três categorias. Ao atingir o limite, remova uma entrada antes de guardar outra ou substituir um arquivo por esse fluxo. Nenhuma entrada é descartada automaticamente.
