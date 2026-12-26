# Produtos internos da MadHive

A MadHive desenvolve sistemas para clientes e mantém produtos para uso da própria empresa. Uma demanda de cliente pode revelar uma capacidade útil em vários projetos. A equipe responsável pelo produto interno passa a manter o contrato, a implementação, os testes e a documentação dessa capacidade.

> [!NOTE]
> A estratégia de reúso foi definida para a empresa. O processo abaixo é uma proposta inicial. Os produtos citados nos exemplos ainda não integram um catálogo operacional.

## Da necessidade à adoção

Uma tela de pedidos precisa de uma tabela com seleção por teclado e leitura da direita para a esquerda (RTL). A regra que determina quais pedidos podem ser selecionados pertence ao sistema de pedidos. A navegação da tabela, a direção do texto e a indicação visual da seleção podem atender outros sistemas.

| Momento | Quem atua | Resultado esperado |
| --- | --- | --- |
| [Descoberta](discovery/README.md) | Especialista de descoberta | Registra usuários, canais, idiomas e necessidade de RTL. Sinaliza possível reúso sem escolher uma biblioteca. |
| Especificação | Especialista funcional | Define o comportamento e o aceite da seleção de pedidos. |
| Planejamento | Especialista de planejamento do consumidor | Consulta as versões disponíveis, exemplos e limitações. Distingue configuração existente, adaptação local, evolução compartilhada e novo produto. |
| Encaminhamento | [Favo](favo.md) | Encaminha a lacuna ao responsável pela biblioteca ou à equipe capaz de propor o produto. Mantém o vínculo com a demanda original. |
| Produto interno | Responsável pelo produto e especialistas de desenvolvimento e auditoria | Delimitam o contrato comum. Entregam versão, manual, exemplos e evidências, inclusive regressões dos consumidores afetados. |
| Adoção | Equipe do sistema de pedidos | Integra a versão escolhida e verifica a seleção no fluxo real. Registra as exceções e decisões locais. |

O mesmo fluxo vale para uma biblioteca de importação de arquivos, uma ferramenta de testes ou um gerador de projetos. Quando não há utilidade comprovada fora do consumidor, a equipe pode manter a solução local e registrar os motivos. Um novo produto pode nascer de uma única demanda se houver justificativa para a manutenção compartilhada.

## Três registros ligados

| Registro | Informação que precisa sobreviver à execução |
| --- | --- |
| Necessidade | Projeto, requisito, comportamento esperado, evidência de aceite e decisão de reúso com justificativa. |
| Produto interno | Identificador, equipe responsável, finalidade, versões disponíveis, capacidades e limites de cada versão, compatibilidade, exemplos e testes. |
| Adoção | Projeto consumidor, necessidade de origem, produto e versão utilizados, configuração, exceções, dependências e evidências da integração. |

Se a capacidade estiver apenas planejada, o projeto registra a dependência e o que falta para prosseguir. A publicação da biblioteca conclui uma entrega da equipe interna. A equipe consumidora ainda precisa comprovar a integração. O The Last Fool pode executar os dois processos em projetos e instâncias distintos.

## Onde reside o conhecimento

- **Especialista do MadHive.** Sabe consultar o catálogo, escolher a versão adequada ao projeto, ler o contrato, aplicar o padrão da empresa e encaminhar lacunas. As instruções comuns sobrevivem à troca de implementação.
- **Produto interno.** Mantém o contrato de uso de cada versão junto da implementação. Uma biblioteca visual inclui temas, componentes, exemplos, acessibilidade, estados e comportamento por idioma e direção de escrita.
- **Projeto consumidor.** Documenta a dependência efetivamente usada, sua versão, configuração e as adaptações do produto. Inclui as instruções necessárias à manutenção sem exigir acesso ao catálogo ou aos manuais internos da empresa.

O BigHeads atual já orienta a escolha entre configuração, especialização, evolução e criação em `catalog/TLF/tlf-sdd-interaction-standards/references/component-impact.md`. O arquivo `component-usage.md` da mesma pasta trata de manuais e exemplos. Durante a migração, essas orientações podem servir de base para os trabalhos de consumo. As fichas específicas das bibliotecas próprias devem acompanhar as versões dos produtos.
