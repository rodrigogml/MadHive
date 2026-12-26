# Mensagens por blocos em `needs_creator`

> [!IMPORTANT]
> **Direção definida pelo fundador.** O BigHeads continua responsável pelo contrato dos trabalhos. Permanecem os quatro estados de execução. A mensagem de `needs_creator` evolui no próprio BigHeads para admitir blocos tipados, inclusive uma mensagem composta apenas de texto livre. O MadHive, o Onmyōji e o The Last Fool devem consumir esse contrato comum e podem restringir os blocos de saída por integração e por chamada.

> [!NOTE]
> O [ensaio com o pacote TLF](executor.md) usa texto livre. O [Discovery MH](../discovery/revisao.md) já usa os blocos `text` e `question` no executor PHP. Os demais blocos descritos nesta página permanecem propostas.

## O que muda

A raiz da resposta continua exigindo `result` e `summary`. O resumo registra em linguagem natural o ponto alcançado pelo trabalho. O estado determina o que o coordenador deve fazer.

| Estado | Comportamento |
| --- | --- |
| `continue` | O trabalho pode prosseguir sem intervenção do criador. |
| `needs_creator` | O trabalho aguarda informação, decisão, material ou autorização do criador. A mensagem pode combinar vários blocos. |
| `completed` | O trabalho devolve o `outcome` e os `outputs` previstos na variante correspondente. |
| `failed` | O trabalho descreve o impedimento em `reason`. |

A mudança se concentra em `result.message_to_creator`. Proponho usar o formato de mensagem que o Onmyōji já oferece no canal Web. `version` identifica a versão da mensagem. `blocks` contém um ou mais blocos em ordem de leitura. A versão do pacote do especialista tem ciclo próprio.

### Pergunta inteiramente livre

```json
{
  "result": {
    "status": "needs_creator",
    "message_to_creator": {
      "version": 1,
      "blocks": [
        { "type": "text", "text": "Como os vendedores usam a calculadora no balcão?" }
      ]
    }
  },
  "summary": "A entrevista aguarda uma descrição do uso no balcão."
}
```

Um único bloco de texto basta. A ação **Responder** decorre da solicitação em espera, inclusive quando a mensagem pede um documento ou uma explicação sem apresentar controles.

### Pergunta com recursos visuais

No [exemplo completo da calculadora](discovery.needs-creator.json), o Discovery contextualiza o tamanho de texto em um bloco `text` e oferece os espaçamentos em um bloco `question`. A responsável pode selecionar **Compacto** e explicar a limitação dos monitores ou responder com suas próprias palavras. Os dois blocos integram uma pergunta e uma pausa do mesmo trabalho.

O Discovery TLF atual faz uma pergunta por vez. Uma tabela, uma ilustração e uma prévia podem ajudar a responder a mesma pergunta. A possibilidade de reunir perguntas independentes depende das instruções de cada trabalho.

## Como o especialista conhece os blocos

A definição comum de mensagem deve ser mantida no BigHeads e incorporada à variante `needs_creator` do `output-schema.json` de cada pacote aplicável. A proposta é reutilizar uma definição no momento de preparar os pacotes e entregar ao executor um schema autocontido. Assim, o especialista recebe diretamente a estrutura e as instruções dos tipos permitidos. Cada objeto continua fechado, com os campos específicos da sua variante.

O repertório inicial de referência é o do Onmyōji Web. Inclui texto, Markdown, HTML, SVG, Mermaid, tabelas, grades, gráficos, perguntas, arquivos, imagens, edição de imagem, áudio, voz, figurinhas e miniaplicativos. O primeiro ensaio usa `text` e `question`. O [formulário com lógica local](../blocos-de-conversa.md#lógica-local-do-bloco) é uma extensão a especificar. O HTML de leitura do Onmyōji atual tem outro comportamento.

Os consumidores podem reaproveitar componentes próprios. No MadHive, por exemplo, `question` com seleção simples pode usar o componente interno `choice`. O serviço atribui autoria, IDs de publicação e vínculo com a solicitação. Um canal que não consiga exibir um recurso deve preservar a informação e a possibilidade de responder, usando uma apresentação alternativa ou explicitando a indisponibilidade. Uma ação que exige autorização continua vinculada ao pedido e à versão apresentados.

## Seleção dos blocos antes da geração

O BigHeads define o catálogo. A aplicação identifica os tipos que suporta em `ExecutorConfig.supported_block_types`. Uma chamada pode reduzir ainda mais esse conjunto com `ExecutionRequest.allowed_block_types`. O executor prepara em memória uma cópia do schema de saída com apenas os tipos em comum. O mesmo schema orienta a geração e valida a resposta. A [tarefa original para o BigHeads](entrega-bigheads.md) registra os critérios de aceite.

Por exemplo, uma integração do Onmyōji pode oferecer `text`, `markdown`, `table` e `question` e deixar `html` de fora. A mesma integração pode permitir apenas `text` em uma conversa livre. Um tipo novo no catálogo só passa a ser oferecido quando a aplicação o habilitar. A seleção positiva também evita que o agente produza um bloco cuja remoção posterior comprometeria o sentido da pergunta.

O filtro pertence à saída da chamada. O schema de entrada da versão do trabalho conserva o repertório completo para receber uma solicitação anterior, mesmo se o canal atual for mais restrito. A passagem inicial da string para a mensagem estruturada continua exigindo atualização dos leitores antigos.

O Onmyōji já seleciona os tipos do canal em `execution_gateway/response.py`. Na evolução do BigHeads, a validação final precisa aplicar a mesma seleção feita para a geração. Um validador limitado ao catálogo global aceitaria, por exemplo, uma resposta com texto e HTML em uma chamada que liberou somente texto.

## Retomada da calculadora

A solicitação inteira fica vinculada à execução, ao trabalho e à revisão do pacote. A interface pode guardar os campos escolhidos, o comentário e os anexos. Uma resposta sobre espaçamento não autoriza a gravação do Briefing.

Para isolar a mudança de saída, proponho inicialmente manter `creator_response` textual. A opção e o comentário do exemplo podem seguir como “Compacto. Os monitores do balcão são pequenos.” A decisão sobre um formato estruturado para a resposta do criador permanece aberta.

| Momento | Tratamento proposto |
| --- | --- |
| Chamada inicial | Omitir `message_to_creator` e `creator_response`. |
| Mesma sessão | Enviar apenas o conteúdo da resposta do criador ao trabalho em espera. |
| Nova sessão da mesma execução | Reenviar as entradas originais, a mensagem original estruturada e a resposta correspondente. Disponibilizar o histórico e os anexos necessários. |
| Solicitação aberta por uma versão antiga | Preservar a string original para a retomada pela versão correspondente. A interface pode exibi-la como um bloco de texto. |

## Adoção no MadHive

O piloto usa o pacote textual publicado e testa a conversão de `text` e `question` em memória. Quando o BigHeads publicar a mensagem estruturada, conferir os schemas de emissão e de retomada, adaptar a apresentação aos campos efetivos e repetir os testes antes de habilitar a versão. As execuções antigas conservam o contrato com que começaram. As equipes do Onmyōji e do TLF conduzem as integrações de seus próprios projetos.

## Ensaio anterior à biblioteca

Em memória, o ensaio substituiu exclusivamente o campo `message_to_creator` da variante `needs_creator` do Discovery pela definição Web de mensagem do Onmyōji. As duas mensagens acima passaram na validação experimental e na leitura dos blocos pelo Onmyōji. Os três outros estados mantiveram suas variantes. A retomada estruturada em nova sessão passou após adaptar também o campo de entrada. Os validadores instalados do trabalho ainda exigem texto.

O ensaio de restrição usou o mesmo modelo em memória e os sete cenários da [tarefa para o fork](entrega-bigheads.md#5-critérios-de-aceite). A seleção de texto rejeitou uma resposta que misturava texto e HTML. A entrada preservou a pergunta com opções numa retomada limitada a texto. Cem seleções concorrentes conservaram a separação entre as chamadas e deixaram a definição original intacta. A [verificação com a biblioteca publicada](executor.md) repetiu esses cenários com o executor do BigHeads.

### Referências nos repositórios de origem

- BigHeads · `docs/executor.md`, `docs/specialist-structure.md`, `executor/src/bigheads/` e os schemas do pacote `catalog/TLF/tlf-sdd-1-discovery-briefing/`.
- Onmyōji · `onmyoji-daemon/src/onmyoji_daemon/execution_gateway/response.py`, `specialists/contracts.py` e `specialists/delegation.py` no mesmo módulo.
- The Last Fool · `core/specialists/schemas.py`, `core/specialists/responses.py`, `core/codex_turn.py` e `docs/contracts.md`.
