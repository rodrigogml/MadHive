# Revisão do Briefing pelo Discovery

O [pacote de Flora](../../specialists/sdd/mh-flora-sdd-discovery-briefing/specialist.toml) é a primeira adaptação de um trabalho SDD para o MadHive. O usuário conversa diretamente com a Entrevistadora de Requisitos. O Favo só precisará participar quando houver uma decisão de encaminhamento.

O piloto preserva o papel `discovery` no histórico. As respostas de Flora incluem `authorName` para distinguir a especialista local das conversas anteriores do pacote TLF. A simulação continua identificada como Discovery. O título do trabalho permanece **Discovery Briefing**.

> [!IMPORTANT]
> A entrega do especialista termina na proposta. O histórico da conversa registra o pedido, a resposta e a comparação. O documento do produto permanece na revisão original.

## Da referência ao recorte

O comando **Revisar** anexa uma referência à mensagem. Somente o envio inicia a chamada. A aplicação resolve a referência no [repertório do trabalho](../../definitions/repertoires/discovery-briefing.json), associa as perguntas às decisões atuais e separa os canais. O [contrato de entrada](../../specialists/sdd/mh-flora-sdd-discovery-briefing/input-schema.discovery-briefing.json) distingue o pedido, o projeto, o escopo, a revisão, o foco opcional, os cartões e as sugestões.

| Pedido na calculadora | Dados disponíveis para a entrevista |
| --- | --- |
| Revisar **Desktop → Idiomas e escrita** | Três decisões do desktop. A aplicação inclui a sugestão de tradução futura porque a estreia está definida como `["pt-BR"]`. |
| Revisar **Terminal Linux → Idiomas e escrita** | Outras três decisões, próprias do terminal, sem a sugestão do desktop. |
| Consultar **Acesso entre sistemas** no desktop | O motivo da dispensa. Nenhuma decisão técnica fica disponível para alteração. |
| Enviar um pedido sem anexo | As 19 decisões aplicáveis da calculadora. A conversa pode abranger vários grupos. |

O repertório expande `forEach` por contexto e avalia `when`. Uma condição falsa exclui o ramo. Uma condição desconhecida traz a pergunta de esclarecimento do grupo. A revisão desta versão não cria canais nem muda a aplicabilidade de grupos. Um pedido desse tipo precisa de outro recorte ou de ampliação do contrato.

O vínculo opcional `suggestions` liga o nome de uma [coleção de exemplos](../../definitions/templates/desktop-language.json) a uma decisão confirmada no recorte e ao valor que torna a sugestão pertinente. Apenas exemplos para cartões disponíveis no mesmo canal entram na chamada. As [instruções do curador](../../specialists/sdd/mh-flora-sdd-discovery-briefing/specialist.md) deixam a escolha de apresentar, adaptar ou omitir a sugestão a critério do especialista. O exemplo admite adiar RTL. No [ensaio com o Codex](../../aplicacao/docs/discovery-proposta.png), o usuário pediu RTL de imediato e a proposta seguiu o pedido.

## Do diálogo à proposta

O executor PHP do BigHeads carrega o pacote em `specialists/sdd/` e restringe o [schema de saída](../../specialists/sdd/mh-flora-sdd-discovery-briefing/output-schema.json) a `text` e `question`. O serviço usa execução em leitura e as instruções pedem que o especialista trabalhe exclusivamente com os dados recebidos.

| Resultado do BigHeads | Comportamento no MadHive |
| --- | --- |
| `needs_creator` | Exibe texto ou uma pergunta final com alternativas e resposta livre. A seleção altera o rascunho. O usuário pode complementar, substituir ou apagar antes de enviar. |
| `completed` com `revision_proposed` | Confere a proposta e apresenta valores anteriores e propostos, pendências e decisões mantidas no recorte. |
| `completed` com `no_change` | Apresenta a explicação ou o encerramento sem gerar comparação. |
| `failed` | Informa o impedimento relatado pelo especialista. |
| `continue` | Exibe o resumo da pausa técnica. O piloto não dispara chamadas adicionais automaticamente. |

Uma resposta usa `replyTo` para retomar a pergunta ativa. A pausa cifrada guarda a sessão, o pedido e os cartões originais. A aplicação confere a revisão e conserva as opções de execução do primeiro turno. Durante a pausa, outro cartão pode ser discutido em nova conversa. Após a conclusão, o próximo envio inicia outra entrevista, mesmo que o histórico seja o mesmo.

## O que a aplicação confere

O especialista envia em `outputs` a revisão de origem e apenas as mudanças, cada uma com `path` e `decision`. Uma decisão confirmada tem valor tipado e fonte. Uma pendência identifica a pergunta que ficou em aberto. O serviço obtém os valores anteriores do documento, rejeita caminhos repetidos ou externos ao recorte e valida uma cópia em memória pelo [JSON Schema do Briefing](descoberta.schema.json). Uma nova pendência torna parcial a cobertura dessa cópia. Alterar apenas a fonte de um valor confirmado não constitui mudança.

Na calculadora, a proposta para traduções e RTL troca dois booleanos do desktop. A lista de idiomas continua com `pt-BR`. O terminal não entra na comparação porque a referência aponta para o desktop. Nenhum identificador do especialista ou do template precisa ser salvo na documentação do produto.

> [!NOTE]
> A verificação estrutural não decide se a sugestão atende ao negócio. A interpretação das respostas cabe ao curador e o aceite caberá ao usuário. Consulte o [guia de execução e teste](../../aplicacao/docs/index.md#codex-e-discovery) e as [etapas seguintes](../piloto-briefing.md).
