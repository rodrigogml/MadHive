# Auditoria de cobertura da Constituição

> [!IMPORTANT]
> **Os nove cartões da Constituição, combinados com o Briefing, cobrem os assuntos de produto identificados na segunda skill.** A revisão das exceções do cartão 28 foi concluída. Resta analisar as interfaces sem entrada do usuário no 32. A produção e a revisão do documento ainda precisam de um contrato próprio.

## O que foi verificado

- **Sapient** na revisão `a0fe9c4fde09a7283f84a62d618bf4cae503e180`, diretório `skills/dev-pipeline/2-discovery-constitution/`. A comparação abrange o fluxo, os 17 exemplos de princípios e as advertências de `SKILL.md`, além dos 19 campos de `templates/constitution.md`. As linhas citadas abaixo correspondem a essa revisão.
- **MadHive** na revisão `2a0f842af07da26953eb89e95f4cbe87f356f595`. Examinei a [navegação](../../definitions/navigation/), os [cartões](../../definitions/cards/), as enumerações e as [decisões de escopo](analise-constituicao.md). A numeração identifica os assuntos na discussão. A ordem da investigação continua livre entre os cartões liberados.
- **Método.** Para cada assunto declarado ou inferido, conferi em que circunstâncias a árvore chega ao cartão, o que a suficiência exige e o que cabe na resposta. Em seguida, parti de cada campo do documento e procurei a fonte da informação. A existência de um campo de texto livre, por si só, não demonstra cobertura.
- **Limite.** A auditoria verificou definições, exemplos e o comportamento do catálogo e dos schemas. A Flora ainda utiliza o repertório anterior. O percurso da entrevista até a emissão e a revisão de uma Constituição pelo novo modelo continua por demonstrar.

### Resultado das verificações

Em `aplicacao/`, `php artisan knowledge:validate --json` retornou 8 dimensões, 35 cartões e nenhuma ocorrência. Os recortes do [catálogo](../../aplicacao/app/Knowledge/Service/NavigationCatalog.php) deram os resultados abaixo. Para cada exemplo, o valor de `answer` foi conferido pelo Opis contra o schema gerado por [CardAnswerSchema::forValue](../../aplicacao/app/Knowledge/Service/CardAnswerSchema.php), com as enumerações resolvidas.

| Fase | Dimensões com posições | Cartões v1 | Exemplos suficientes | Insuficientes | Fora do formato |
| --- | ---: | ---: | ---: | ---: | ---: |
| Briefing | 8 | 26 | 164 | 116 | 0 |
| Constituição | 5 | 9 | 39 | 30 | 0 |

Os **349 exemplos** têm formato válido. A classificação de suficiência vem dos próprios cartões. Por exemplo, o formato do 35 admite uma linha para permitir e outra para negar no mesmo contexto. O critério de suficiência rejeita essa ambiguidade. O teste estrutural não comprova que a Flora identificará o conflito.

## Conhecimento do produto

Os cartões 11 e 27 são obrigatórios para todo produto. Os demais sete têm `requiredWhen: true` e condições de aplicabilidade. Os números da terceira coluna são pré-requisitos diretos. Um pré-requisito comprovadamente inaplicável em todos os caminhos fica dispensado. Uma condição desconhecida permanece em aberto. Ver [dependências diretas](../repertorios/navegador-corporativo.md#dependências-diretas).

| Cartão | Quando investigar e o que levar para a Constituição | Depende de |
| --- | --- | --- |
| [11 · Restrições técnicas](../../definitions/cards/constraints.technical.json) | Sempre. Exigências, proibições ou condições duradouras, seu alcance e exceções. Verificar se a tecnologia mencionada no 12 é obrigatória ou apenas preferida. | 1, 3, 8, 10, 12, 13 |
| [27 · Princípios fundamentais](../../definitions/cards/vision.product-principles.json) | Sempre. Nome, compromisso verificável, obrigatoriedade, alcance, motivo e exceções. A ausência confirmada de princípios próprios é válida. | 1, 26, 8 |
| [28 · Responsabilidades e limites](../../definitions/cards/technology.architectural-boundaries.json) | Quando importar quem controla uma decisão ou houver necessidade de independência. Identificar responsável, capacidade, limite, motivo e exceções. | 8, 11, 27 |
| [29 · Garantias de diagnóstico](../../definitions/cards/operation.diagnostic-guarantees.json) | Quando um resultado incerto puder prejudicar a retomada ou for preciso distinguir ocorrências. Preservar evidências mínimas, relações, justificativa e limites de exposição. | 8, 15, 19 |
| [30 · Funcionamento essencial](../../definitions/cards/interaction.essential-capabilities.json) | Quando a falta de um recurso de interação afetar a atividade. Determinar por interface o mínimo garantido, a interrupção admissível ou obrigatória e seu motivo. | 7, 8, 11, 21 |
| [31 · Consistência entre interfaces](../../definitions/cards/interaction.cross-interface-consistency.json) | Quando interfaces compartilharem um conceito ou efeito. Preservar regra comum, condições de comparação, representações e variações autorizadas. | 7, 8, 27 |
| [32 · Interação adaptativa](../../definitions/cards/interaction.adaptive-interaction.json) | Quando houver interface de uso humano, inclusive fixa. Descrever contexto, entradas, comportamento e continuidade nas transições relevantes. | 7, 5, 8 |
| [34 · Garantias de segurança](../../definitions/cards/security.product-guarantees.json) | Quando houver risco de validade, isolamento ou exigência específica. Delimitar risco, proteção verificável, referência adotada e exceções justificadas. | 8, 15, 16, 18 |
| [35 · Política padrão de autorização](../../definitions/cards/access.default-policy.json) | Quando for preciso decidir o acesso sem regra aplicável ou houver exigência de conformidade. Resolver cada contexto com uma única política. | 16, 18 |

São **31 vínculos diretos**, dos quais 27 apontam para 14 cartões distintos do Briefing. Na própria Constituição, o 28 depende do 11 e do 27, o 30 depende do 11 e o 31 depende do 27. O recorte de fase preserva esses identificadores. A futura leitura das instâncias precisa recuperar as respostas pertinentes do Briefing aceito.

### Destino dos 17 exemplos da skill

O Sapient apresenta exemplos a adaptar ao domínio (`SKILL.md`, linhas 168–202). Um princípio fornecido pelo cliente ou deduzido com fundamento deve ter o mesmo lugar na base. O exemplo isolado da skill não constitui uma decisão do projeto.

| Fonte | Tratamento no MadHive |
| --- | --- |
| 174–176 · Biblioteca independente, modularidade e simplicidade | O 28 registra capacidades independentes e responsabilidades. O 11 recebe uma imposição técnica duradoura. A escolha entre biblioteca, serviço ou módulo fica no Planejamento quando aberta. Evitar abstrações prematuras é prática da equipe. |
| 180–182 · Testes primeiro, testes de integração e observabilidade | A metodologia de testes fica com a software house. Os cartões 17 e 19 preservam comprovação e acompanhamento. O 29 estabelece o que deve ser possível diagnosticar mesmo quando o cliente dispensa alertas. |
| 186–187 · Componentes e acessibilidade | A biblioteca de componentes é matéria de produção. Os cartões 21 e 18 preservam barreiras, resultados exigidos e referências obrigatórias. Uma exigência transversal deve chegar à síntese mesmo quando já foi resolvida no Briefing. |
| 188–190 · Funcionamento essencial, consistência e adaptação | Os cartões 30, 31 e 32 usam o nome de cada interface do 7 e sua cobertura do 5. Uma regra compartilhada preserva as diferenças de função e acesso. O 6 trata conectividade. |
| 191 · Autoridade dos padrões de interface | O [33](../../definitions/cards/interaction.visual-identity.json) pertence ao **Briefing**. Identifica marca, cores, regras e arquivos disponíveis ou prometidos. A escolha de componentes, tokens e padrões visuais ficou para o trabalho de interface. Se o cliente impuser uma referência, preservar a exigência conforme o seu alcance, inclusive no 11 quando técnica. |
| 195–196 · Referências de segurança e negação por padrão | O 18 informa a obrigação conhecida, o 34 descreve a garantia e o 35 resolve a ausência de regra. Negar é uma recomendação. Uma política compatível já definida pode permitir ou negar. |
| 197 · Minimização de dados | Os cartões 14, 15 e 18 preservam dados, limites e exigências gerais. A finalidade de cada coleta e o destino de cada original voltam na [Especificação por funcionalidade](../especificacao/minimizacao-de-dados.md). |
| 201–202 · Documentação de código e alterações revisáveis | São práticas de implementação e revisão da equipe. O 23 identifica a documentação que integra a entrega do produto. |

Os padrões corporativos de testes e de interface ainda precisam de definição própria. Ao produzir a Constituição, distinguir as práticas da equipe das exigências que o produto assumiu. Por exemplo, se um parceiro exigir uma referência de acessibilidade para o portal, a síntese precisa conservar a referência e a interface afetada mesmo que a equipe já siga um padrão interno.

## Do template às fontes de cada campo

| Campo de `templates/constitution.md` | Fonte e critério de conferência |
| --- | --- |
| Linha 1 · `PROJECT_NAME` | Identificação do projeto. Usar a denominação correspondente ao produto em revisão. |
| Linhas 3–23 · cinco pares `PRINCIPLE_n_NAME` e `PRINCIPLE_n_DESCRIPTION` | O 27 fornece nome, regra, força, alcance, justificativa e exceções. A skill sugere três a cinco princípios e admite outra quantidade (§3.2). Se `hasPrinciples: false` estiver confirmado, explicitar a ausência de princípios próprios e conservar os compromissos específicos nas seções pertinentes. Evitar inventar regras para completar o modelo. |
| Linhas 25–31 · `SECTION_2_NAME`, `SECTION_2_CONTENT`, `SECTION_3_NAME`, `SECTION_3_CONTENT` | Seções opcionais, organizadas conforme o produto. Arquitetura pode reunir 11 e 28. Qualidade pode reunir 29–32, 34 e 35, junto aos compromissos aplicáveis do Briefing. Preservar uma redação de referência por regra, sem duplicar a mesma decisão. |
| Linhas 33–35 · `GOVERNANCE_RULES` | As exceções previstas acompanham suas regras. O procedimento de proposta, aprovação e revisão de mudanças é parte do fluxo de gestão do artefato e continua por definir. |
| Linha 37 · `CONSTITUTION_VERSION`, `RATIFICATION_DATE`, `LAST_AMENDED_DATE` | Metadados da revisão. Conservar a data de adoção original e atualizar a de alteração quando o documento mudar. A versão inteira dos cartões é independente da versão do documento. |

> [!NOTE]
> Uma regra técnica ou de segurança pode ser essencial para o produto mesmo com `hasPrinciples: false`. Por exemplo, uma calculadora pode exigir compatibilidade com um terminal específico e ter uma regra de comparação de resultados entre interfaces. O documento deve preservar esses compromissos sem exigir que o usuário os repita no 27.

## O que falta demonstrar no fluxo de produção

| Passo de `SKILL.md` | Critério proposto para o MadHive |
| --- | --- |
| Contexto e coleta, linhas 14–22 e 40–83 | Partir do Briefing aceito e da revisão vigente. Confrontar instruções, documentação, funcionalidades e tecnologias observadas com as definições do produto. Conservar a fundamentação das inferências e perguntar apenas sobre lacunas relevantes. Decisões técnicas pontuais podem seguir para o plano ou para um registro de decisão. |
| Origem e pendências, linhas 70–83 e 218–224 | Manter [uma origem por resposta](rascunhos-de-respostas.md#origem-única-da-resposta). Preservar o alcance de decisões delegadas e sua justificativa. Uma inferência em conflito com resposta explícita exige decisão do usuário. Documentar lacunas com motivo e efeito. Uma obrigação pendente impede concluir a fase. |
| Versão e datas, linhas 86–94 e 210–216 | A referência usa SemVer para a Constituição, com mudança incompatível, acréscimo material e esclarecimento editorial em níveis distintos. Exige datas ISO e justificativa da alteração. Se houver ambiguidade, submeter o motivo à decisão do usuário. A adoção desse formato no MadHive ainda depende do contrato de revisões. |
| Geração, linhas 97–115 e 204–224 | Conferir que os princípios são declarativos e verificáveis. Distinguir obrigação de recomendação e justificar a força da regra. Preservar a hierarquia de títulos, retirar comentários de orientação e resolver lacunas ou marcá-las com motivo no rascunho. Tratar contradições antes do fechamento. |
| Propagação, linhas 117–143 e 226–228 | Em uma revisão, confrontar a mudança com instruções do projeto, especificações, planos, arquitetura dos canais, especificações de interface e tarefas. O relatório de impacto deve identificar versões, princípios alterados, seções incluídas ou removidas, documentos afetados com situação e pendências. O Sapient usa um comentário HTML no topo. O formato no MadHive permanece aberto. |
| Salvamento e retorno, linhas 145–166 | Conferir versão, datas, consistência com o relatório e limpeza do texto. O Sapient usa `docs/constitution.md` e sugere uma mensagem de commit. Aqui o [artefato autônomo](../artefatos.md#autonomia-da-documentação-do-produto) deve ficar em subpasta de `mh-docs/`, sem referências à base corporativa. Informar a revisão, o motivo, as mudanças e as sincronizações pendentes. |

## Achados e ordem sugerida de revisão

### 1. Exceções no cartão 28 — concluído

O [cartão 28](../../definitions/cards/technology.architectural-boundaries.json) e suas [instruções](../../definitions/navigation/technical-context.json) agora seguem os critérios dos cartões 11, 27 e 34. O campo `boundaries[].exceptions` continua opcional. O [teste dos exemplos](../../aplicacao/tests/Feature/ArchitecturalBoundariesTest.php) compara a mesma regra de pagamentos com duas exceções. A permissão para registrar pagamentos manuais autorizados preserva a confirmação com a área de Pagamentos. Permitir à administração intervir “em casos especiais” deixa as duas responsabilidades em aberto.

Após a auditoria original, o novo exemplo insuficiente elevou o total para 70 exemplos na Constituição e 350 nas duas fases. A tabela acima preserva a contagem da revisão auditada.

### 2. Distinguir ausência de entrada de entrada desconhecida no cartão 32

Considere um painel web de chamada de senhas que gira entre retrato e paisagem, sem comandos do público. Se essa exibição for considerada uma interface de uso humano, a adaptação importa mesmo sem entrada. O teste com o schema atual rejeitou a omissão de `inputs`, a lista vazia e o código `none`. Aceitou `[{"other":"Sem entrada do público"}]`. A [enumeração](../../definitions/enumerations/interaction.input-methods.json) ainda deixa esse caso sem uma representação padronizada.

Recomendo decidir se esse painel entra no 32 e, em caso positivo, distinguir ausência confirmada de informação pendente. Uma opção é um valor exclusivo para “Sem entrada do usuário”, acompanhado de um exemplo que rejeite a combinação com toque ou teclado. Preservar os dispositivos de quem administra o painel na interface administrativa correspondente.

### 3. Reavaliar condições antes de concluir a Constituição

As instruções fazem 11 referências distintas entre cartões da Constituição sem uma dependência direta correspondente. Elas ajudam na interpretação. Transformá-las todas em pré-requisitos restringiria a ordem da entrevista.

**Caso de prova.** A primeira leitura do 34 não encontra garantia adicional. Mais tarde, o 11 registra uma obrigação de isolamento entre ambientes. Reavaliar a aplicabilidade do 34 e conferir se a proteção muda o alcance da decisão do 35. Se a política explícita continuar compatível, preservá-la. Se houver conflito, expor o efeito e pedir a decisão do cliente. Essa conferência pertence à [conclusão da fase](../repertorios/fases-da-navegacao.md#critérios-para-o-futuro-fluxo-de-projetos).

### 4. Validar a síntese com criação e emenda

Retomar o [item 3 da auditoria do Briefing](auditoria-cobertura-briefing.md#ordem-sugerida-de-revisão) com as duas fases de Discovery. Provar primeiro que uma criação com poucos princípios preserva todas as obrigações aplicáveis. Depois, simular uma emenda que retire uma exceção.

**Caso de prova.** O cliente retira a dispensa para corrigir a observação interna de um pagamento aprovado. A nova redação do 34 passa a exigir nova aprovação também para essa edição. O relatório deve apontar as especificações e os testes que preservavam a aprovação. A política de autorização do 35 permanece válida se a mudança afetar apenas o efeito da edição. Conferir que o histórico distingue as duas revisões e que o documento pode ser lido sem acesso à base da empresa.
