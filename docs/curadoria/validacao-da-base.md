# Validação da Base de Conhecimento

## Disponível no MadHive

O [catálogo da navegação](../../aplicacao/app/Knowledge/Service/NavigationCatalog.php) verifica as dimensões, os cartões apontados por elas, as enumerações usadas nas respostas e as [dependências diretas](../repertorios/navegador-corporativo.md#dependências-diretas). A leitura é local ao servidor e independe de projeto aberto ou chamada de IA. Arquivos sem vínculo na árvore ficam fora dessa verificação.

A consulta do navegador mostra os problemas encontrados e conserva o conteúdo legível. Para verificar as edições da base pelo terminal, execute na pasta `aplicacao` uma das formas abaixo.

```sh
php artisan knowledge:validate
php artisan knowledge:validate --json
```

O relatório em JSON contém `valid`, contagens de `dimensions` e `cards` únicos e a lista `issues`. Cada item informa `severity`, `code` e `message`. O comando retorna 1 se encontrar erros e 0 se a base estiver válida, inclusive quando houver apenas avisos.

| Diagnóstico | Interpretação |
| --- | --- |
| `definition.invalid` | A navegação está ausente ou falhou a leitura ou validação de uma definição referenciada. |
| `dependency.missing` | O pré-requisito precisa de uma posição na árvore e de um cartão válido. |
| `dependency.self` | A posição exige a própria resposta como pré-requisito. |
| `dependency.cycle` | O encadeamento indicado não tem saída estrutural. Corrija ao menos um dos vínculos envolvidos e valide novamente. |
| `dependency.alternative` | Há uma rota alternativa na base. Confira se ela também é viável no projeto. Esse caso gera aviso. |

Em `A → B → A`, uma segunda posição de A sem pré-requisitos permite começar por ela. Se um ancestral dessa segunda posição declarar `applicableWhen: false`, a alternativa está excluída. Se todas as posições de B estiverem explicitamente excluídas, B fica dispensado. O [validador](../../aplicacao/app/Knowledge/Service/NavigationDependencies.php) considera as condições textuais em aberto. Referências em frases como `{{card:id}}` permanecem atalhos de consulta. Só os IDs de `dependsOn` participam da análise de ciclos.

> [!IMPORTANT]
> A validação estrutural não comprova a suficiência das perguntas, a compatibilidade semântica de duas posições nem que uma alternativa condicional será aplicável a um projeto. Se todas as saídas forem descartadas durante a entrevista, o especialista deverá registrar o impedimento para curadoria.

## Integração proposta para a Hexa

> [!NOTE]
> O servidor MCP e a publicação dos cartões individuais são propostas. A [Hexa](../hexa.md) atual trabalha em leitura e suas instruções vedam ferramentas. O publicador existente trata a [pergunta de um cartão do modelo anterior](../../aplicacao/app/Knowledge/Service/CardQuestionPublication.php).

A biblioteca PHP do BigHeads usada pelo MadHive recebe `ExecutorConfig::mcpServers`. O construtor de comandos `CodexCommand::build` monta opções `-c mcp_servers.<servidor>.<chave>=<valor>` para a execução, inclusive na retomada. A montagem foi conferida em memória. O [ponto único de execução](../../aplicacao/app/Execution/Service/SpecialistExecutor.php) ainda não fornece a configuração de um servidor de curadoria.

Para a primeira integração, usar um [servidor MCP por STDIO](https://developers.openai.com/codex/mcp/) iniciado pelo Codex na máquina do servidor MadHive. O navegador do usuário continua remoto. O MadHive fornece o executável PHP e os argumentos por [configuração da chamada](https://developers.openai.com/codex/cli/reference/), com a [lista de ferramentas habilitadas](https://developers.openai.com/codex/config-reference/) específica do trabalho. Esse modelo dispensa uma porta adicional e configuração permanente no perfil do usuário. Um serviço central compartilhado entre instâncias pode justificar o transporte HTTP mais tarde.

O servidor MCP deve ser um adaptador pequeno para os mesmos serviços PHP que atendem a interface e o terminal. Publicar uma ferramenta significa disponibilizá-la ao especialista naquela execução. Publicar uma alteração na base é uma decisão separada do usuário.

| Ferramenta proposta | Limite de atuação |
| --- | --- |
| `knowledge_read` | Consultar por ID, obter recortes, posições, dependentes e revisão da base. |
| `knowledge_validate` | Simular o conjunto de operações sobre uma revisão e devolver diagnósticos, sem alterar a base. |
| `knowledge_propose` | Registrar uma proposta isolada com operações tipadas, justificativa, revisão e comparação para análise. |

O MadHive deve resolver os arquivos pelos IDs. Uma operação como adicionar um cartão e vinculá-lo a uma dimensão deve ser validada como um lote sobre a base completa. A ferramenta não deve aceitar caminhos livres, comandos, autorização de publicação ou alterações de schema. A identidade, o trabalho permitido e o escopo vêm da execução autenticada. O serviço deve conferir essas permissões em cada operação, limitar o volume e rejeitar o uso fora da chamada ou após a expiração.

### Quando validar

1. **Durante a elaboração**, a Hexa pode pedir diagnósticos e ajustar o lote quantas vezes precisar.
2. **Ao receber uma proposta**, o MadHive valida automaticamente o estado resultante, mesmo se a Hexa pular a ferramenta de simulação. Exibe as alterações e os impactos. Erros impedem o avanço para aprovação.
3. **Ao publicar**, após aprovação humana da comparação exata, o MadHive obtém exclusividade, compara a revisão de origem e revalida todo o lote. Uma revisão diferente exige nova comparação e aprovação. A publicação deve trocar o conjunto por inteiro, preservar a versão anterior em caso de falha e registrar autor, aprovação e resultado.
4. **Após edições fora do fluxo**, o mesmo comando pode integrar a verificação do repositório. O navegador continua diagnosticando problemas independentemente de como os arquivos chegaram ao servidor.

Começar pela consulta e simulação em uma cópia isolada. Restringir as ferramentas de ambiente e manter a base real protegida contra gravação direta, inclusive pelo processo MCP. Um processo de leitura com acesso a ferramentas externas ainda pode causar efeitos por meio delas. Reservar a gravação definitiva ao serviço publicador. Só depois de comprovar o isolamento, habilitar propostas. Seguir o [protocolo de evolução](evolucao-dos-especialistas.md) antes de mudar as instruções da Hexa. O treinamento continua sem acesso ao servidor de produção.

O primeiro ensaio deve comprovar que uma consulta comum não recebe ferramentas de curadoria, que uma retomada conserva os limites, que uma proposta obsoleta exige nova revisão e que um erro no último arquivo preserva a base inteira. Também deve tentar enviar um ciclo diretamente à proposta, omitindo a simulação. O resultado esperado é a recusa pelo MadHive.
