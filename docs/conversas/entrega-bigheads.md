# Tarefa para o BigHeads · Mensagens ao criador por blocos

> [!NOTE]
> Este documento registra o pedido original para o fork. A [verificação da biblioteca no MadHive](executor.md) descreve a API entregue em `bd849b0` e distingue os testes do executor da publicação de blocos nos pacotes.

## Objetivo

Evolua a estrutura dos especialistas para que o próprio schema de saída ensine o agente a compor uma mensagem ao criador. Uma aplicação deve conseguir restringir os tipos oferecidos ao agente em cada chamada, inclusive permitindo somente texto livre. O contrato publicado deve ser reutilizável por consumidores com capacidades diferentes.

> [!IMPORTANT]
> Preserve a raiz `result` e `summary`, os estados `continue`, `failed`, `completed` e `needs_creator` e as regras de cada trabalho. A única alteração de formato em uma resposta de trabalho está em `result.message_to_creator`, quando o estado é `needs_creator`. Mantenha o resumo em linguagem natural.

## 1. Contrato de mensagem

Defina no BigHeads uma mensagem versionada com uma sequência não vazia de blocos. A pergunta inteira corresponde a uma solicitação em espera. Um único bloco `text` basta para escrever livremente e permitir resposta. O exemplo abaixo é uma saída completa.

```json
{
  "result": {
    "status": "needs_creator",
    "message_to_creator": {
      "version": 1,
      "blocks": [
        { "type": "text", "text": "O texto da calculadora seguirá a configuração do sistema." },
        {
          "type": "question",
          "question": "Qual espaçamento deve vir selecionado na primeira abertura?",
          "multiple": false,
          "free_text": true,
          "options": [
            { "id": "compacto", "label": "Compacto" },
            { "id": "confortavel", "label": "Confortável" }
          ]
        }
      ]
    }
  },
  "summary": "A entrevista aguarda a escolha do espaçamento inicial."
}
```

Para uma chamada limitada a texto, o mesmo especialista pode formular o pedido assim.

```json
{
  "result": {
    "status": "needs_creator",
    "message_to_creator": {
      "version": 1,
      "blocks": [
        { "type": "text", "text": "Na primeira abertura, o espaçamento deve ser compacto ou confortável?" }
      ]
    }
  },
  "summary": "A entrevista aguarda a escolha do espaçamento inicial."
}
```

Use um único `output-schema.json` autocontido por pacote, conforme a estrutura do BigHeads. Mantenha uma definição comum que permita produzir os schemas dos pacotes sem divergência. Em `blocks.items.anyOf`, cada alternativa deve identificar exatamente um `type` estável, com objeto fechado, campos obrigatórios, limites e instruções de uso em `description`. O especialista recebe o objeto tipado diretamente. Evite JSON dentro de strings, marcação especial em Markdown ou um segundo envelope de resultado.

O catálogo de referência inclui `text`, `markdown`, `html`, `svg`, `mermaid`, `table`, `grid`, `chart`, `question`, `sticker`, `miniapp`, `file`, `image`, `image_edit`, `audio` e `voice`. Comece a comprovação com `text`, `question` e `html`. Especifique as demais variantes e dependências antes de habilitá-las. Trate um futuro formulário dinâmico como capacidade distinta do HTML de leitura. O suporte a um tipo não concede autorização para publicar arquivos ou executar conteúdo.

## 2. Restrição por aplicação e por chamada

**Regra acordada.** A aplicação restringe o schema de saída antes da geração. A entrada do trabalho continua aceitando o contrato completo de retomada da versão aplicável. Uma integração só passa a oferecer um novo tipo quando declarar suporte a ele.

**Parâmetros propostos.** O executor recebe estes dados como opções de integração, fora de `inputs`. São nomes de referência para a implementação. Uma aplicação REST pode calcular sua lista no servidor conforme o canal e as permissões da sessão.

```json
{
  "supported_block_types": ["text", "markdown", "question", "table"],
  "allowed_block_types": ["text"]
}
```

| Parâmetro | Quem decide | Semântica proposta |
| --- | --- | --- |
| `supported_block_types` | Aplicação, já considerando canal, permissões e política local | Lista positiva e explícita. Na ausência de configuração de uma integração, começar com `["text"]`. |
| `allowed_block_types` | Chamador naquela execução ou turno | Restrição opcional adicional. Se omitida, manter todos os tipos compatíveis declarados pela aplicação. |

Uma opção enviada pelo cliente só pode reduzir o conjunto autorizado pelo servidor. A lista de suporte é uma decisão do integrador. Uma aplicação pode omitir `html` mesmo possuindo um visualizador HTML.

### Algoritmo a implementar e documentar

1. Carregue o contrato publicado do pacote e identifique o trabalho selecionado. Se ele não admitir solicitações ao criador, preserve esse comportamento. Não crie uma variante nova por causa das opções de integração.
2. Identifique os tipos declarados pelo pacote. Calcule a interseção entre esses tipos, o suporte da aplicação e, se fornecida, a lista da chamada. Preserve a ordem do catálogo. Desconsidere tipos desconhecidos na interseção e diagnostique configurações inválidas. Trate lista vazia ou interseção vazia como erro de configuração antes de chamar o modelo. Não amplie permissões silenciosamente.
3. Em uma cópia exclusiva da chamada, mantenha apenas as alternativas resultantes de `blocks.items.anyOf` em `needs_creator`. Localize as variantes por discriminador, independentemente da posição. Resolva referências locais sem modificar definições compartilhadas com outros campos. Preserve os demais estados, campos, regras e limites. Remova das orientações oferecidas ao agente referências a recursos indisponíveis.
4. Forneça essa cópia ao mecanismo de saída estruturada. Valide a resposta com **o mesmo schema efetivo** e com as regras do trabalho. Uma resposta com bloco proibido deve ser rejeitada integralmente antes de publicar. Remover o bloco depois da geração poderia mudar a pergunta.
5. Mantenha intactos o pacote, o schema de entrada, a mensagem original e as demais chamadas. Se o executor precisar de um arquivo, materialize a cópia temporariamente por chamada. Uma repetição da mesma tentativa preserva a restrição usada na geração.

## 3. Retomada e compatibilidade

A mudança de geração do contrato exige atualizar o campo opcional `message_to_creator` nos schemas de entrada dos trabalhos que admitem retomada. Ele deve aceitar a mensagem completa da versão correspondente. **Essa atualização ocorre na evolução do pacote. O filtro dinâmico nunca é aplicado à entrada.**

- Na primeira chamada, omita `message_to_creator` e `creator_response`.
- Na mesma sessão, retome com a resposta do criador.
- Em nova sessão da mesma execução, reapresente os insumos, a solicitação integral e a resposta vinculada, com o histórico e os anexos necessários. Uma pergunta com opções continua válida na entrada mesmo se a próxima saída só puder usar texto.
- Para `creator_response`, proponho conservar o texto, com as escolhas e o comentário do criador. Decidir uma eventual evolução desse campo separadamente.
- Preserve versões antigas e pendências abertas com a representação original. Um leitor que exige uma string precisa ser atualizado para compreender o objeto `{version, blocks}`. A restrição a `text` resolve diferenças de tipos entre leitores que já conhecem o envelope. Blocos novos devem ter identificadores próprios. Alterações incompatíveis da estrutura exigem uma estratégia de versões.

## 4. Escopo da entrega no repositório BigHeads

1. Leia as instruções do repositório e confronte `docs/specialist-structure.md`, `scripts/call-specialist.py`, os manifestos, os schemas e as referências dos trabalhos. Faça o inventário por trabalho, pois um pacote pode reunir trabalhos com regras de retomada diferentes.
2. Atualize a norma, a definição comum, exemplos, instruções de criação e auditoria em `catalog/BH/bh-architect-specialist/` e a documentação do chamador. Inclua exemplos reproduzíveis de seleção por aplicação e chamada.
3. Prepare a seleção reutilizável e a validação da saída efetiva. Preserve chamadas legadas conforme a versão do pacote. Implemente e verifique o primeiro caso em `catalog/TLF/tlf-sdd-1-discovery-briefing/`, trabalho `discovery-briefing`. Preserve a regra de uma pergunta por vez, a liberdade da resposta e a aprovação explícita antes da gravação.
4. Verifique a coerência das entradas dos trabalhos `implementation-execute-task` e `implementation-review-task`. Suas instruções preveem `needs_creator` e na revisão examinada faltam os campos de retomada. Planeje a migração dos demais pacotes por versão e consumidor. Não ative uma versão incompatível em consumidores antigos.
5. Apresente os resultados dos testes, o inventário, os exemplos e as pendências de integração. A manutenção do projeto conduz a evolução da norma e do executor. O trabalho `audit-specialist` pode conferir o pacote piloto após a atualização das regras. Preserve a autonomia do BigHeads e deixe a adaptação das aplicações externas para as respectivas entregas.

## 5. Critérios de aceite

Use nos exemplos um pacote com `text`, `markdown`, `question`, `table` e `html`. Cada linha abaixo descreve uma chamada independente.

| Cenário | Suporte da aplicação | Restrição da chamada | Resultado esperado |
| --- | --- | --- | --- |
| Canal com perguntas, sem HTML | `text, markdown, question, table` | omitida | Apenas esses quatro tipos. A primeira mensagem de exemplo passa. |
| Conversa livre | Mesmo canal | `text` | Apenas texto. A primeira mensagem falha e a segunda passa. |
| Tentativa de ampliar o suporte | `text, question` | `text, html` | Apenas texto. |
| Nenhum tipo comum | `text, question` | `html` | Erro antes da geração. |
| Política explicitamente vazia | `text, question` | `[]` | Erro antes da geração. |
| Integração sem configuração | omitido | omitida | Somente texto, conforme o padrão conservador proposto. |
| Recurso novo no pacote | `text, question` | omitida | Um novo tipo adicionado ao catálogo continua ausente até a aplicação adotá-lo. |

Verifique ainda duas chamadas simultâneas com conjuntos diferentes, um pacote sem `needs_creator`, os estados `continue`, `failed` e `completed`, uma lista de blocos vazia, um bloco proibido misturado com um permitido, uma retomada com mudança de canal e um registro legado. Compare o pacote e os schemas de entrada antes e depois. Registre separadamente validações locais e testes reais de execução.
