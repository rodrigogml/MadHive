# Operações locais e recuperação

[Guia do painel Git](index.md) · [Investigar o histórico](investigacao.md) · [Prateleiras e patches](prateleiras.md)

Abra **Git → Referências → Operações e recuperação**. Para partir de um commit específico, abra os detalhes em **Histórico** e escolha **Operações neste commit**. A seleção aceita uma revisão disponível no repositório, inclusive por hash completo. Em cada operação, use **Revisar operação** para examinar os efeitos e os caminhos envolvidos. A confirmação só vale para a conta, a cópia de trabalho e a seleção revistas.

> [!IMPORTANT]
> Essas operações são locais. A publicação continua em [Remotos](index.md#remotos-e-sincronização). Os novos commits criados por este painel não executam hooks nem usam assinatura automática. Se o projeto exige essas etapas, conclua a operação no ambiente configurado para elas.

## Recuperar uma referência ou desfazer

Em **Recuperar pelo reflog**, escolha HEAD ou uma branch local e selecione uma das últimas 100 posições registradas. A nova branch aponta para a revisão escolhida. A operação preserva a branch ativa, o índice e o disco. Isso pode recuperar a ponta anterior a um reset, enquanto a posição e seus objetos ainda estiverem disponíveis no repositório.

**Desfazer** aparece quando a última operação admite inversão. A opção depende da conta atual, do estado da cópia de trabalho, das referências e do reflog. O registro expira em até 24 horas e pode desaparecer com o cache do servidor. Uma edição posterior exige conferir o histórico e as alterações novamente.

| Operação concluída | Quando o desfazer está disponível |
| --- | --- |
| Reset | Iniciado com índice e disco limpos. Retorna à posição anterior pelo mesmo modo. |
| Reverter, cherry-pick ou rebase interativo | Concluído sem conflito, sem stash temporário e com cópia limpa. Retorna à ponta anterior por reset rígido. |
| Fixup | O reset suave devolve as mudanças ao preparo. |

### Escolher o modo de reset

**Reposicionar a branch** move a ponta local para a revisão escolhida. O [resumo no celular](reset-celular.png) mostra os efeitos nas três camadas.

| Modo | Branch | Índice | Arquivos no disco |
| --- | --- | --- | --- |
| Suave · soft | Move | Preserva | Preserva |
| Misto · mixed | Move | Substitui | Preserva |
| Rígido · hard | Move | Substitui | Substitui os rastreados |

> [!CAUTION]
> O reset rígido descarta edições locais de arquivos rastreados. O reflog registra posições de referências, sem guardar texto que nunca entrou em um commit. Antes de confirmar, crie uma [prateleira](prateleiras.md) ou um [stash](index.md#stash). O reset rígido exige digitar a branch e recusa arquivos novos não rastreados ou colisões com itens ignorados.

## Reverter e aplicar commits

- **Reverter commit** registra uma nova revisão que inverte as mudanças do commit escolhido.
- **Aplicar commit · cherry-pick** traz uma mudança para a branch atual e mantém a autoria. Aplique um commit por vez. Para um merge, confira o número do pai usado como base.

Se o Git pausar, abra **Alterações** e use a [central de conflitos](index.md#resolver-conflitos). A retomada exige o estado da operação iniciada pelo MadHive. Se a aplicação ficar vazia, **Pular commit** permite abandoná-la.

Quando houver trabalho local, a opção **Usar stash temporário** está disponível na aplicação de commits, no rebase interativo e ao iniciar um fluxo Gitflow. Inclui alterações preparadas, mudanças salvas e arquivos novos não ignorados. O MadHive tenta restaurar o preparo e o disco ao concluir a operação. Uma pausa, falha ou conflito pode deixar a entrada em **Referências → Stash**. Confira a pilha antes de repetir a aplicação.

## Rebase interativo

Escolha como base o commit anterior ao primeiro que deseja modificar e use **Carregar sequência**. O painel trabalha com até 30 commits lineares até HEAD. As setas mudam a ordem de aplicação. Confira as dependências entre os commits ao mudar a sequência.

| Escolha | Resultado |
| --- | --- |
| Manter | Reaplica a mudança na posição escolhida. |
| Editar mensagem | Altera a mensagem da revisão. |
| Juntar ao anterior | Combina as mudanças e as mensagens dos dois commits. |
| Corrigir o anterior | Combina as mudanças mantendo a mensagem anterior. |
| Descartar | Retira o commit da sequência. |
| Dividir por arquivo | Cria duas revisões. Marque os arquivos da primeira, deixe ao menos um na segunda e escreva as duas mensagens. |

Para corrigir um commit existente, prepare os arquivos e use **Criar correção · fixup**. No rebase, **Organizar fixups** posiciona as mensagens `fixup!` e `squash!` junto ao destino quando o título ou o prefixo de hash identifica exatamente um commit anterior. Revise manualmente associações ambíguas.

![Rebase interativo com correção organizada no painel Git, usando dados de exemplo](rebase.png)

> [!WARNING]
> A reescrita altera identificadores e remove assinaturas dos commits recriados. Confira as referências publicadas e digite a branch para confirmar. A nova sequência é montada em [objetos Git](https://git-scm.com/docs/git-merge-tree) com índice temporário nas divisões. Se a combinação automática falhar, a ponta original é preservada. Reveja a sequência ou resolva a dependência antes de tentar novamente.

## Localizar uma regressão

Em **Buscar regressão · bisect**, parta de uma revisão atual que apresenta a falha e selecione uma revisão anterior conhecida como boa. Teste o projeto na revisão indicada pelo Git. Informe **Revisão boa**, **Revisão ruim** ou **Pular revisão**. Cada passo pode trocar HEAD e o conteúdo da cópia de trabalho. A classificação é manual.

O painel indica o primeiro commit ruim identificado ou informa quando as revisões puladas deixam vários candidatos. Escolha **Encerrar e voltar** para restaurar a branch inicial. Se o cache da busca for perdido ou a sequência mudar externamente, finalize o [bisect](https://git-scm.com/docs/git-bisect) no Git de origem.

## Gitflow local

Em **Iniciar Gitflow**, configure os nomes das branches de integração já existentes. O padrão usa `main` e `develop`. Informe o nome sem o prefixo do fluxo. Para terminar, entre na branch de trabalho e escolha **Concluir Gitflow**.

| Tipo | Origem | Conclusão |
| --- | --- | --- |
| Funcionalidade · `feature/` | Desenvolvimento | Integra em desenvolvimento. |
| Versão · `release/` | Desenvolvimento | Integra na principal, cria uma tag leve com o nome da versão e integra o resultado em desenvolvimento. |
| Correção · `hotfix/` | Principal | Segue a mesma conclusão de uma versão. |

Os destinos precisam estar livres em outras cópias. Os merges são montados antes da [transação das referências](https://git-scm.com/docs/git-update-ref). Uma falha na segunda integração preserva a primeira branch e impede a criação da tag. A branch de trabalho permanece ativa e disponível para conferência.
