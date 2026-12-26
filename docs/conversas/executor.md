# Ensaio do Discovery com o executor Python do BigHeads

> [!NOTE]
> Esta página descreve o protótipo com o pacote TLF. A aplicação atual usa o [Discovery MH com o executor PHP](../discovery/revisao.md).

A [integração local](../../prototipos/discovery.py) usa `bigheads-executor` 0.1.0, verificado no commit `bd849b0` do BigHeads. O MadHive escolhe o projeto, o trabalho, o transporte e os blocos suportados. O executor carrega o pacote, prepara a chamada e valida o JSON com o schema efetivo. O Favo pode encaminhar a conversa ao Discovery e sair do caminho das respostas seguintes.

> [!IMPORTANT]
> O Discovery publicado exige uma **string** em `result.message_to_creator`. A biblioteca já consegue filtrar blocos quando o schema do pacote os declara. Selecionar `question` por configuração não muda o formato publicado pelo especialista.

## Experimente a mesma decisão da calculadora

| Cenário | O que conferir |
| --- | --- |
| [Espaçamento · Texto](../../prototipos/index.html#mensagem-executor) | O Discovery pergunta sobre o espaçamento inicial. Escreva a preferência no chat. Este é o formato do pacote atual. |
| [Espaçamento · Blocos](../../prototipos/index.html#mensagem-blocos) | Escolha **Compacto** e acrescente “Monitores pequenos.” no mesmo envio. Também é possível responder só por texto. O formato vem da [proposta experimental](discovery.needs-creator.json). |

O navegador exibe [amostras estáticas](../../prototipos/discovery-exemplos.js) conferidas pelos testes contra a apresentação produzida pelo adaptador. O servidor PHP serve a demonstração por GET e HEAD. As respostas ficam na aba. O navegador não recebe credenciais, o registro de continuação ou acesso ao executor.

## Como o MadHive conduz um turno

1. O processo local cria uma `Entrevista` por projeto e conversa. `iniciar` prepara `tlf-sdd-1-discovery-briefing`, trabalho `discovery-briefing`, com `project_root` relativo ao projeto e o pedido em `request`. O executor usa saída estruturada e acesso de leitura. O transporte é explícito.
2. Ao receber `needs_creator`, o MadHive mantém a continuação em memória e devolve `callId`, `status` e os blocos de apresentação. A mensagem original permanece privada. O texto vira `text` e uma pergunta com opções vira `choice`. O piloto acompanha a regra do Discovery de uma pergunta por vez.
3. `retomar` exige o identificador da pausa ativa. O adaptador recupera os rótulos pelos IDs originais, confere a seleção e conserva o comentário. Para a escolha `compacto` e o comentário do exemplo, `creator_response` contém `Compacto`, uma linha em branco e `Monitores pequenos.`. O agente recebe a resposta sem precisar interpretar os campos da tela.
4. Na mesma sessão segue a resposta textual. Com `reconstruir=True`, o executor recompõe a entrada incluindo a solicitação anterior inteira. Uma nova seleção de blocos limita apenas as saídas seguintes. Na ausência de nova seleção, a restrição anterior continua valendo.
5. `continue` aguarda um próximo turno técnico, sem resposta humana. `completed` e `failed` encerram a execução. O ensaio verifica o contrato desses estados com respostas predefinidas. Nenhum arquivo de Briefing é gravado.

> [!NOTE]
> O piloto conserva a pausa se a preparação falhar ou se o transporte indicar sessão ausente. Neste último caso, o chamador pode solicitar a reconstrução. Após o envio, uma saída inválida ou uma falha de transporte de resultado incerto encerra a tentativa. Repetir a mesma resposta poderia duplicar um turno já recebido pelo agente.

### Seleção dos tipos

O pacote experimental oferece `text`, `question` e `html`. O piloto declara `supported_block_types=("text", "question")`. Uma chamada com `tipos=("text",)` reduz a próxima saída a texto. Uma chamada que só pede HTML falha antes de acionar o transporte. Uma resposta com HTML misturado a texto é rejeitada por inteiro. Para um pacote textual, `allowed_block_types == ()` indica que não há variantes de bloco a selecionar.

A [apresentação do chat](contrato.md#saída-do-trabalho-e-apresentação) é interna ao MadHive. No schema do pacote, restringir uma mensagem estruturada a `text` ainda produz um objeto com `version` e `blocks`. Um leitor que só aceita string precisa continuar usando o contrato textual ou receber uma adaptação.

## Verificação reproduzível

Use Python 3.11 ou superior com as dependências do executor instaladas. Os comandos abaixo usam o checkout vizinho do BigHeads. Em outro layout, ajuste `PYTHONPATH` e `BIGHEADS_CATALOG`. Execute na raiz do MadHive.

```powershell
$env:PYTHONPATH = (Resolve-Path '..\bigheads\executor\src').Path
$env:BIGHEADS_CATALOG = (Resolve-Path '..\bigheads\catalog').Path
python -B -m unittest discover -s prototipos/tests -p "test_*.py" -v
python -B -m unittest discover -s ..\bigheads\executor\tests
```

Os [testes da integração](../../prototipos/tests/test_discovery.py) usam o transporte `TransporteLocal`. Exercitam o catálogo real e uma variante de teste que substitui somente `message_to_creator` na saída e na entrada em memória. A variante também serve para provar que uma seleção mais restrita preserva a pergunta anterior. Os [testes do navegador](../../prototipos/tests/anatomia.test.cjs) exercitam os dois endereços e conferem que o Briefing continua intacto.

## Resultado e limites da verificação

- A biblioteca passou nos 64 testes próprios. O ensaio adicional dos [sete cenários de seleção](entrega-bigheads.md#5-critérios-de-aceite) passou com uma definição ampliada em memória. Cem preparações concorrentes conservaram a seleção de cada chamada e os schemas de origem.
- O catálogo verificado contém 17 pacotes e 24 trabalhos. Dezesseis pacotes declaram mensagem textual. `bh-profile-designer` não oferece `needs_creator`. Nenhum pacote dessa revisão publica a mensagem por blocos.
- O Discovery suporta a retomada por sessão e por reconstrução. Em chamadas com `inputs`, `implementation-analyze`, `implementation-execute-task`, `implementation-review-task` e `audit-specialist` não declaram a dupla de entrada para reconstruir uma eventual pergunta. Nesses casos, uma pausa para o criador depende da sessão original.
- O controle de uso único da pausa vale dentro de uma instância do piloto. Para sobreviver a uma reinicialização, o serviço precisará guardar a continuação em armazenamento privado, associada ao projeto, à conversa e à execução, com consumo atômico da pausa. O conteúdo inclui caminhos e histórico.

O [backend em PHP proposto](../backend-php.md) usa este ensaio como referência para a [biblioteca nativa do BigHeads](executor-php.md). O primeiro marco do [piloto funcional](../piloto-briefing.md) pode usar o contrato textual. A adoção de blocos reais depende da publicação de um pacote compatível e de nova verificação dos campos e regras da pergunta.
