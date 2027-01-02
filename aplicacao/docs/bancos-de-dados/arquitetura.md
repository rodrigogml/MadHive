# Contratos da ferramenta de bancos de dados

[Plano de entrega](index.md) · [Interface](interface.md) · [Pesquisa e versões candidatas](pesquisa.md)

> [!NOTE]
> Para o comportamento disponível nas fases 1 e 2, consulte [Múltiplas conexões MySQL](conexoes.md) e [Relações e diagramas](relacoes.md). O cadastro fica no menu do painel. A relação entre perfil e projeto é de muitos para muitos e organiza a lista pessoal. As configurações por vínculo, a atribuição de operações distintas e as seções sobre console e agentes abaixo descrevem o desenho de evolução.

O cliente roda no navegador e o processo PHP do MadHive abre a conexão no ambiente do servidor. Portanto, `127.0.0.1` designa a máquina ou contêiner desse processo, inclusive quando o usuário está no celular. O cadastro deve explicar esse detalhe e mostrar o destino efetivo. A conexão de aplicação do Laravel e as conexões que o usuário explora têm ciclos de vida e permissões diferentes.

## Cadastro em duas etapas

**Conta → Conexões.** O perfil pertence ao usuário. Ele pode criar, testar, duplicar sem senha, editar, desativar, reconectar e remover. A ausência de projeto selecionado permite usar os perfis pessoais autorizados. A configuração é persistente. A conexão física abre somente quando uma operação exigir.

**Projeto → Vincular conexão.** Guardar o identificador do perfil, o apelido nesse projeto, o banco ou esquema inicial e a seleção de escopos. Exigir compatibilidade com as permissões do perfil e do projeto. Desvincular não exclui o perfil. Outro participante precisa de autorização e credencial próprias. Um projeto importado, arquivo SQL ou conteúdo gerado por agente não pode criar um destino de conexão automaticamente.

| Campo | Regra inicial | Evolução |
| --- | --- | --- |
| Nome e ambiente | Obrigatórios. Desenvolvimento, teste, homologação, produção ou outro. O nome identifica a conexão, não autentica. | Pastas, favoritos, cor, descrição e política por ambiente |
| Motor e driver | MySQL no piloto. Exibir versão real e resultado do teste. Detectar família incorreta e versões não homologadas. | Outros adaptadores conforme o [quadro de motores](pesquisa.md#quais-motores-priorizar) |
| Endereço | Host e porta TCP separados, porta sugerida 3306, editável. Destinos autorizados no servidor. | Socket, arquivo, instância ou serviço, de acordo com o motor |
| Banco inicial e esquemas | Opcionais no MySQL. Descobrir somente o que a conta consegue consultar. Escolher um padrão e reduzir a árvore visível. | Banco obrigatório quando o driver exigir, esquemas selecionados e caminho de pesquisa |
| Usuário e autenticação | Usuário do banco, senha ao conectar ou referência privativa armazenada no servidor. Nunca preencher de volta a senha salva. | Cofre institucional, rotação, autenticação integrada quando suportada |
| Transporte | TLS com verificação de identidade para destino remoto. CA confiável administrada no servidor. Exceção de desenvolvimento local só por política explícita. | Certificados de cliente, túnel e bastião administrados |
| Operações e limites | Leitura do catálogo, leitura de linhas e exportação são permissões diferentes. Começar sem escrita. | Execução SQL, edição, DDL, administração e delegação por ação |
| Preferências | Tamanho da página, esquema inicial, favoritos e esquemas internos ocultos. | Fuso de apresentação, formatos, layout, histórico e política de retenção |

**Testar conexão** verifica política, driver disponível, rota, TLS, autenticação, família, versão e uma consulta mínima de catálogo. Separar uma falha de rede de um catálogo vazio. Não fazer escrita experimental para provar capacidade. **Salvar** guarda o perfil. Não iniciar varredura de todas as bases ou carregar linhas. Ao editar host, porta, usuário ou credencial, incrementar a revisão do perfil, invalidar sessões e exigir nova confirmação do destino antes de executar uma aba existente. Nunca encaminhar automaticamente uma senha antiga ao novo host.

## Separação de responsabilidades

Manter o acesso aos bancos explorados em um contexto próprio do backend, independente de `App\Project\Git` e da conexão padrão de persistência. Usar os padrões da [aplicação PHP](../../composer.json). Evitar expor ao navegador DSN livre, opções arbitrárias do driver, credenciais técnicas ou objetos PDO.

| Componente proposto | Contrato | Primeira implementação |
| --- | --- | --- |
| Perfis e autorização | Resolver conta, contexto pessoal ou projeto, vínculo, revisão e operações permitidas antes de cada chamada | Persistência privada no MadHive, segredo separado do perfil e referência opaca |
| Registro de adaptadores | Informar famílias disponíveis, versão do driver e capacidades comprovadas | MySQL sobre PDO. Um adaptador de testes simula níveis opcionais de catálogo e recursos ausentes |
| Fábrica de conexões | Abrir uma conexão isolada com as opções aprovadas para o destino | Conexão curta, sem persistência entre usuários ou abas. A conta do banco da IDE não é reutilizada |
| Leitor do catálogo | Listar níveis disponíveis, pesquisar e descrever por chave qualificada | Tabelas do `INFORMATION_SCHEMA` e DDL obtido sob demanda |
| Dialeto e leitor de dados | Qualificar identificadores, tipar parâmetros, paginar, ler valores e declarar limitações | Consultas geradas no servidor e parâmetros preparados |
| Serviço de execução | Planejar, executar, interromper e registrar somente o necessário | Surge na fase 3, com operação vinculada à conta, à sessão e à aba |
| Modelo e vistas | Fornecer estrutura normalizada, relações e recortes ao componente visual | Retrato do catálogo com origem, visibilidade e data. Posições ficam em documento separado |
| Alterações | Gerar prévia, detectar divergência e aplicar um conjunto aprovado | Só nas fases de escrita. Expor confirmação transacional apenas onde há suporte |

O [PDO](https://www.php.net/manual/en/book.pdo.php) uniformiza chamadas de acesso. Cada adaptador controla nomes, hierarquia, tipos, citação de identificadores, limites, plano, introspecção e transações. Evitar espalhar testes do tipo de banco pelas telas. Declarar por recurso **disponível**, **indisponível**, **sem permissão** ou **não verificado**. O servidor continua responsável por autorizar a operação.

### Identidade dos objetos e contrato de leitura

- A identidade de uma aba de objeto inclui contexto da conta e do projeto, perfil e revisão, catálogo ou banco se aplicável, esquema se aplicável, tipo de objeto e nome nativo. Não concatenar os nomes com ponto para identificar objetos. Pontos, acentos, caixa e palavras reservadas são casos de teste. Guardar a assinatura de uma rotina quando houver sobrecarga.
- **MySQL** mostra `conexão → loja → tabelas → pedidos`. **PostgreSQL** mostra `conexão → vendas → comercial → tabelas → pedidos`. O identificador do projeto e o nome do perfil não entram no SQL. O servidor resolve os nomes sob a autorização atual.
- A árvore pede filhos por nível com cursor e filtro. A resposta informa continuação, tipo de total, avisos e geração. Cancelar a leitura anterior no navegador e descartar respostas de outra geração. Invalidar cache na troca de identidade, escopo, permissão ou conexão. Não reutilizar metadados entre contas.
- A grade pede objeto, colunas visíveis, filtros tipados, ordenação e cursor. A resposta devolve colunas com identidade posicional, tipos, linhas ordenadas, próxima página, valores truncados e motivo do limite. Manter nomes duplicados em resultados de joins. Transmitir inteiros grandes e decimais sem perda de precisão e preservar a distinção entre NULL, vazio, zero, binário e valor não carregado.
- Para o piloto, sugerir 100 linhas por página, máximo de 500, 2 MiB por resposta e 4 KiB por prévia de valor longo. Converter números apenas para exibição. Binários começam com tipo e tamanho. Buscar o valor completo separadamente, com teto próprio e autorização. Os valores são parâmetros de produto a medir no laboratório.
- Preferir paginação por chave com desempate estável, incluindo índices compostos e direção. Na ausência de chave única, limitar deslocamento, exibir aviso de possível variação entre páginas e não permitir edição. Separar totais estimados, totais exatos solicitados e número de linhas carregadas.

### Introspecção do piloto

| Origem MySQL | Dados relevantes e cuidados |
| --- | --- |
| [SCHEMATA](https://dev.mysql.com/doc/refman/9.7/en/information-schema-schemata-table.html) e [visibilidade do catálogo](https://dev.mysql.com/doc/refman/9.7/en/information-schema-introduction.html) | Nomes, conjuntos de caracteres e comparação. A conta pode ter visibilidade parcial. Omitir um objeto por falta de acesso não equivale a provar que foi removido. |
| [TABLES](https://dev.mysql.com/doc/refman/9.7/en/information-schema-tables-table.html) e [COLUMNS](https://dev.mysql.com/doc/refman/9.7/en/information-schema-columns-table.html) | Tipo de objeto, mecanismo, comentário, ordem, tipo nativo completo, nulidade, precisão, padrão, expressão gerada e collation. `TABLE_ROWS` de InnoDB é estimativa. Conferir DDL se houver ambiguidade entre ausência de padrão e `DEFAULT NULL`. |
| [STATISTICS](https://dev.mysql.com/doc/refman/9.7/en/information-schema-statistics-table.html) e [restrições](https://dev.mysql.com/doc/refman/9.7/en/information-schema-table-constraints-table.html) | Nome, ordem, expressão, prefixo, unicidade e visibilidade. Não deduzir um índice composto a partir do marcador de uma coluna isolada. |
| [KEY_COLUMN_USAGE](https://dev.mysql.com/doc/refman/9.7/en/information-schema-key-column-usage-table.html) e [REFERENTIAL_CONSTRAINTS](https://dev.mysql.com/doc/refman/9.7/en/information-schema-referential-constraints-table.html) | Agrupar por esquema, tabela e restrição. Ordenar por `ORDINAL_POSITION`, preservar cada par origem e destino e as regras `ON UPDATE` e `ON DELETE`. Consultar também o sentido inverso. |
| [Demais tabelas de metadados](https://dev.mysql.com/doc/refman/9.7/en/information-schema.html) | Carregar views, checks, gatilhos, rotinas, eventos e partições conforme a seção aberta. Definições e comentários podem conter informação sensível. |

## Console e sessões

O principal limite arquitetural é a continuidade da conexão física. O usuário pode manter uma aba aberta durante horas enquanto o servidor PHP atende cada requisição em processos diferentes.

1. **Leitura da grade.** O backend constrói o comando com colunas e objetos revalidados. Os [parâmetros do PDO](https://www.php.net/manual/en/pdo.prepare.php) representam valores. Identificadores e operadores vêm do catálogo e das opções reconhecidas pelo dialeto. Oferecer uma prévia do SQL gerado.
2. **Consulta escrita pela pessoa.** Iniciar com uma instrução completa de uma gramática de leitura suportada. Rejeitar ambiguidade, scripts, instruções embutidas em comentários executáveis, funções com efeitos não comprovados, rotinas, acesso a arquivos e consultas que bloqueiam registros. Não classificar somente pela primeira palavra. Exigir credencial do próprio SGBD limitada ao conjunto permitido, inclusive views acessíveis. Se o perfil tiver mais acesso do que o escopo do projeto e não houver isolamento verificável, manter apenas a grade gerada. Filtros de árvore são preferências visuais.
3. **Defesa adicional.** Quando suportado, usar transação [somente leitura](https://dev.mysql.com/doc/refman/9.7/en/commit.html) e bloqueio de comandos múltiplos e importação local no driver. O MySQL permite exceções para tabelas temporárias. Complementar com privilégios mínimos. [EXPLAIN](https://dev.mysql.com/doc/refman/9.7/en/explain.html) fica sujeito à mesma política de autorização. `EXPLAIN ANALYZE` executa a consulta e requer ação distinta.
4. **Recursos.** Separar tempo de conexão, execução e espera da interface. Começar com limites de 5 s para conexão e 15 s para consulta interativa, ajustáveis após ensaios. Usar [limites do motor](https://dev.mysql.com/doc/refman/9.7/en/optimizer-hints.html) onde aplicáveis, controle de concorrência e [leitura em fluxo](https://www.php.net/manual/en/mysqlinfo.concepts.buffering.php) com limite de bytes no servidor. Interromper uma resposta HTTP não comprova que o SGBD parou.
5. **Cancelamento.** Um identificador opaco associa conta, execução, aba e conexão ativa. Validar a propriedade no servidor antes de cancelar. Um canal de controle independente pode usar [KILL QUERY](https://dev.mysql.com/doc/refman/9.7/en/kill.html) na conexão ainda pertencente à operação. Não aceitar um número de sessão fornecido pelo navegador. Se faltar garantia, mostrar “Interrupção solicitada” e conferir o estado final. O servidor precisa atender o cancelamento mesmo com uma consulta em curso.
6. **Transação manual.** Reservar um processo ou serviço com sessão exclusiva por aba, expiração, limpeza, verificação de propriedade e reversão em abandono. Escopo por execução enquanto esse serviço não existir. Evitar conexões persistentes aleatórias entre requisições. Não repetir automaticamente uma escrita sem confirmação do resultado.
7. **Edição e DDL.** Exigir chave inequívoca, versão ou valores originais e contagem afetada esperada. Em divergência, comparar base, linha atual e rascunho. Restringir lote atômico a mecanismos transacionais. Alterações de esquema podem provocar [confirmação implícita no MySQL](https://dev.mysql.com/doc/refman/9.7/en/implicit-commit.html). Gerar plano de recuperação específico antes de disponibilizar aplicação de DDL.

## Modelo relacional reutilizável

A unidade compartilhada entre inspeção e planejamento deve ser uma **estrutura versionada de metadados**. O componente visual não precisa conhecer PDO, ter acesso a senha ou emitir SQL para desenhar uma tabela.

| Camada | Conteúdo | Uma mudança nessa camada representa |
| --- | --- | --- |
| Observado | Conta e escopo autorizados, origem, dialeto, instante, objetos, colunas, índices, restrições e lacunas. Retrato imutável, sem linhas. | Uma nova leitura gera outra versão |
| Proposto | Cópia de trabalho ou modelo vazio, identificadores lógicos, objetos esperados, relações propostas, decisões e autoria | Uma intenção revisável, ainda sem efeito no SGBD |
| Vista | Objetos incluídos, agrupamentos, cores, colunas ocultas, posição, zoom e seleção | Uma preferência de apresentação |
| Comparação | Correspondências confirmadas, adições, alterações, remoções e diferenças inconclusivas | Uma base para revisão e geração de migração |

**Exemplo de FK composta.** `itens_pedido(empresa_id, pedido_id)` referencia `pedidos(empresa_id, id)`. O modelo representa uma relação com dois pares de campos, identificada pela restrição. Selecionar a ligação realça os quatro campos e mostra as ações de atualização e exclusão. A consulta inversa usa os dois valores do pedido, impedindo que um pedido de mesmo número de outra empresa apareça no detalhe.

- Mostrar cardinalidade com base em nulidade, semântica da FK e unicidade do conjunto completo de colunas. A existência de uma FK não exige que todo pai tenha filhos. Em caso ambíguo, mostrar a informação conhecida e marcar a parte não determinada. Conservar tabelas associativas no modelo físico.
- Usar linha contínua e rótulo para FK lida do servidor. Relações propostas ou inferidas aparecem em camada opcional, tracejadas e identificadas pela origem. Não deduzir uma FK somente pelo sufixo `_id`. Um destino fora do recorte pode aparecer como referência externa, sem revelar nomes aos quais a pessoa não tem acesso.
- Em uma atualização, reconciliar posições pelos identificadores. Se houver dúvida entre remoção e renomeação, pedir mapeamento antes de gerar DDL. Uma leitura parcial, filtro ou permissão menor nunca autoriza concluir que uma tabela foi excluída.
- Oferecer navegação equivalente por lista textual e teclado, com “Ir à tabela”, “Ver pares de colunas” e “Abrir dados relacionados”. Limitar desenho inicial ao recorte visível, com expansão, busca, minimapa e ajuste à janela. Calcular disposição em segundo plano quando a escala exigir.

### Escolha do renderizador

| Opção | Onde ajuda | Limite ou prova necessária |
| --- | --- | --- |
| [Mermaid ER](https://mermaid.js.org/syntax/entityRelationshipDiagram.html) | Diagramas em texto, atributos, chaves e cardinalidades, úteis para documentação e revisão no Git | Não adotar o texto Mermaid como representação completa dos tipos de cada motor, vínculos compostos, disposições pessoais ou histórico de decisões. Sinalizar perdas ao exportar. |
| [Vue Flow](https://vueflow.dev/) com [ELK Layered](https://eclipse.dev/elk/reference/algorithms/org-eclipse-elk-layered.html) | Candidato para cartões Vue, interação com campos e ligações por portas. O ELK oferece disposição em camadas e traçado ortogonal. | Medir peso, acessibilidade, desempenho em celular, ciclos, auto-relações, múltiplas arestas e conservação de posições manuais. Carregar sob demanda. |
| SVG próprio com lista HTML | Controle preciso, saída estática e alternativa para visualização simples | A equipe assume seleção, foco, gesto de zoom, roteamento e colisões. Usar como alternativa se o ensaio com bibliotecas não atender. |

**Decisão da fase 2.** O [componente Vue](../../resources/js/databases/diagram/RelationDiagram.vue) combina cartões HTML, linhas SVG, minimapa e lista textual. O [modelo](../../resources/js/databases/diagram/model.ts) mantém a identidade por esquema e nome. A disposição calcula as posições do recorte e monta cartões próximos à área visível. A [exportação Mermaid](../../resources/js/databases/diagram/mermaid.ts) usa o mesmo cálculo de relações e cardinalidades. A aba é carregada sob demanda, sem dependências novas.

Em Chromium local, o componente foi comparado a Vue Flow e ELK Layered com uma cadeia simulada de 10, 100 e 1.000 tabelas de até cinco campos. Em cinco execuções por tamanho, a mediana até o segundo quadro foi de 32, 33 e 32 ms para o componente adotado e de 30, 63 e 1.401 ms para a alternativa com disposição automática. A 100% em 910 × 525 px, o componente manteve nove cartões montados. A medição isolou a interface, sem rede ou consultas. A comparação orienta esta decisão local. Grafos densos podem apresentar sobreposição de linhas e exigir reorganização ou seleção menor.

No laboratório MySQL 9.7.2, a API carregou o entorno de uma tabela central com duas vizinhas em duas requisições. O teste da cadeia completa reuniu 1.000 tabelas e 999 FKs em dez lotes. Após uma mudança externa na base descartável, a reabertura da vista preservou o alfinete e separou a nova coluna do retrato salvo. Os [limites e permissões](relacoes.md#operação-e-limites) protegem o tamanho da captura. A comparação não produz comandos de alteração.

## Identidade, segurança e agentes

- Exigir sessão autenticada, autorização em cada ação e limites por usuário e perfil. O backend valida hosts, portas e endereços resolvidos em cada conexão. Usar destinos ou redes autorizados da instalação e política de saída. Negar endereços de metadados de infraestrutura e redirecionamentos fora do escopo. Referência de [controle de destinos](https://cheatsheetseries.owasp.org/cheatsheets/Server_Side_Request_Forgery_Prevention_Cheat_Sheet.html).
- Aplicar [privilégio mínimo e transporte protegido](https://cheatsheetseries.owasp.org/cheatsheets/Database_Security_Cheat_Sheet.html). Usar credencial de leitura dedicada. Configurar [TLS na criação da conexão](https://www.php.net/manual/en/ref.pdo-mysql.php) e confirmar cadeia e identidade. Recusar degradação silenciosa. Emitir erros úteis sem DSN, senha ou pilha interna.
- Solicitar senha ao conectar como opção inicial. Se houver retenção, usar [gestão de segredos](https://cheatsheetseries.owasp.org/cheatsheets/Secrets_Management_Cheat_Sheet.html) com proteção por conta, chave externa aos registros, rotação e revogação. Sem persistência de senha em arquivo do projeto, URL, navegador, telemetria, histórico de SQL ou mensagens de agentes.
- SQL, DDL, comentários, nomes e dados podem conter informação privada. Renderizar como dados inertes. Não armazenar linhas ou consultas no cache da PWA. Na auditoria registrar ator, origem humana ou agente, contexto, tipo de ação, duração, volume e resultado. Guardar texto integral apenas mediante política explícita. Proteger exportações de células interpretáveis como fórmulas.
- Permitir futuramente uma entrega mínima ao agente, por exemplo nomes e tipos de três tabelas e relações escolhidas, com origem, data e lacunas. Prévia antes de compartilhar. Excluir registros, comentários e credenciais por padrão. Um agente pode propor uma relação ou consulta sem receber autorização para executá-la. Não transformar textos encontrados no banco em instruções.
- Testar revogação durante uma consulta e entre prévia e confirmação. Encerrar ou invalidar sessões ao sair, expirar, trocar de conta ou alterar o destino. Limpar dados em memória e não recuperar resultados de outra autorização. Uma falha de conexão pessoal não pode interromper a persistência ou o login da própria IDE.
