# Proposta para o BigHeads · Executor nativo em PHP

> [!NOTE]
> Este documento preserva o escopo original da entrega. O BigHeads publicou `bigheads/executor` no diretório `executor-php/` e verificou a retomada entre as duas linguagens. Consulte o [guia de instalação e uso](https://github.com/rodrigogml/BigHeads/blob/main/docs/executor-php.md) e a [regra de evolução conjunta](https://github.com/rodrigogml/BigHeads/blob/main/docs/evolucao-executores.md).

## Objetivo

Oferecer a aplicações PHP uma biblioteca instalável pelo Composer que execute diretamente um turno de um especialista. Instalação e execução devem funcionar em um ambiente sem Python. A biblioteca deve poder usar o Codex CLI ou um transporte fornecido pelo consumidor. O catálogo continua externo ao pacote Composer.

Manter no repositório BigHeads o executor Python atual em `executor/`, a implementação PHP em diretório irmão e os casos de compatibilidade em uma pasta compartilhada. Preservar uma única definição de cada especialista, de suas instruções, dos trabalhos e dos schemas. Uma mudança na norma precisa de exemplos de aceitação e rejeição aplicáveis às duas implementações.

## Fronteira da biblioteca

| Operação sugerida | Resultado esperado |
| --- | --- |
| `getSpecialist` e `getWork` | Resolver o pacote e o trabalho no catálogo escolhido. Detectar IDs ambíguos, pacotes inválidos e diretórios incompatíveis. |
| `prepare` | Validar a solicitação, fixar instruções e schemas, gerar IDs e devolver uma chamada inspecionável, sem iniciar o transporte. |
| `validate` na chamada preparada | Validar uma resposta bruta externa com o mesmo schema enviado para geração e conferir o trabalho selecionado. |
| `execute` | Executar um turno com transporte substituível e devolver resultado, metadados e eventual continuação. |
| `prepareResume` e `resume` | Preparar ou executar a resposta a uma pausa, preservando a identidade da execução. |
| Exportar e restaurar a continuação | Usar o formato privado versionado e validar a identidade do pacote. A aplicação decide onde armazenar o registro e quando consumi-lo. |

A chamada deve identificar a configuração de confiança do consumidor. O texto recebido do usuário permanece separado das instruções, do executável e das permissões. A biblioteca entrega dados ao consumidor, que controla persistência, fila, renderização, política de acesso, aprovação e orquestração.

## Sequência de entrega

### 1. Catálogo, preparação e validação

- Ler `specialist.toml`, `specialist.md`, os schemas de entrada por trabalho e o schema de saída do pacote. Verificar o TOML com textos multilinha e tabelas aninhadas. Cobrir diretórios externos configurados, IDs repetidos e as regras de arquivos e vínculos do executor de referência.
- Validar JSON Schema Draft 2020-12 com referências locais. Diferenciar objetos de listas, inclusive `{}`, `[]` e objetos com chaves numéricas. Usar o JSON bruto nos testes de codificação e duplicação de chaves.
- Preservar `result`, `summary`, os quatro estados e as regras de `outcome` e `outputs` do trabalho. Uma resposta válida com `status=failed` é um resultado do especialista. Uma saída incompatível é erro do executor.
- Oferecer `inputs` ou `prompt` como entradas mutuamente exclusivas. No modo livre, devolver o conteúdo textual sem inferir um estado a partir de JSON aparentemente válido. O primeiro recorte do Discovery usa `inputs` e saída estruturada.

### 2. Blocos e retomada com transporte de teste

- Conservar a mensagem textual quando declarada pelo pacote. Para mensagens por blocos, calcular a interseção na ordem do schema entre tipos publicados, suporte da aplicação e restrição da chamada. O suporte padrão é `text`. Uma lista explicitamente vazia deve falhar na seleção de blocos. Omitir a restrição preserva o conjunto aplicável.
- Aplicar a seleção apenas à cópia de saída do turno. Conferir `type.const`, `type.enum` unitário e referências locais compartilhadas. Não sugerir em descrições e exemplos do trecho filtrado os tipos removidos. Rejeitar toda a resposta se houver um bloco proibido. Manter intactos a entrada, o catálogo e chamadas simultâneas.
- Em `needs_creator`, retomar na mesma sessão com a resposta textual e novos anexos. Na reconstrução explícita, enviar entradas, pergunta original e resposta, com histórico e anexos aplicáveis. Conferir se o trabalho aceita essa reconstrução. Em `continue`, prosseguir sem resposta humana. Encerrar em `completed` ou `failed`.
- Preservar `execution_id`, gerar outro `call_id` e conferir `session_id`, ID, versão e diretório do pacote. Repetir os testes com uma saída restrita a `text` depois de uma pergunta contendo `question`.
- Testar o registro privado de continuação `version=1` em ambas as direções, sob o mesmo catálogo e caminhos equivalentes. A possibilidade de mover sessões entre máquinas depende do transporte.

### 3. Transporte Codex CLI e distribuição

Invocar o binário diretamente com argumentos separados e enviar o prompt pela entrada padrão. No Windows, usar `codex.exe`. Tratar eventos JSONL e resposta final separadamente. Conferir identidade da sessão, código de saída, limites de tempo, cancelamento da árvore de processos, anexos e limpeza dos temporários por chamada. Falta de sessão deve permitir uma decisão explícita de reconstrução. Evitar expor dados do projeto em diagnósticos comuns.

Executar testes com processo simulado antes de uma entrevista real. Validar a instalação do pacote em um consumidor PHP limpo, sem Python no ambiente. Publicar requisitos de PHP e extensões com base na matriz testada. Documentar diferenças que ainda existam em relação à biblioteca Python.

## Primeiro conjunto de casos compartilhados

O [arquivo com 12 casos](executor-php.casos.json) fixa o Discovery versão 1 e entradas de preparação. Para cada caso, enviar `raw_response` diretamente ao validador da chamada preparada. Comparar o estado ou a categoria de erro em `expected`. Cada implementação pode mapear a categoria comum para sua própria exceção. A saída de conclusão é fictícia e o ensaio dispensa gravação de arquivos do projeto.

> [!IMPORTANT]
> O arquivo contém respostas brutas como strings para preservar chaves repetidas, sequências Unicode e números fora da faixa. No PHP 8.5.11 local, `json_decode` com `JSON_THROW_ON_ERROR` conservou a última chave repetida, transformou `1e400` em infinito e recusou o BOM inicial. O executor de referência rejeitou os dois primeiros casos e aceitou o BOM inicial. A validação precisa preservar essa distinção antes que a decodificação perca os dados.

Os 12 resultados esperados foram conferidos com `PreparedCall.validate` do executor Python. O teste `test_referencia_para_executor_php` integra a [verificação reproduzível](executor.md#verificação-reproduzível). A revisão de referência do Discovery só publica texto. Usar uma definição de teste estruturada independente para a [matriz de seleção de blocos](entrega-bigheads.md#5-critérios-de-aceite). A suíte compartilhada deve comparar o comportamento observável, permitindo diferenças em caminhos de teste, UUIDs, horários, ordem de propriedades de objetos e mensagens locais de erro.

## Critério de aceite do primeiro consumidor

Uma aplicação PHP, sem Python instalado, carrega o catálogo, prepara o Discovery, recebe `needs_creator`, exporta a continuação, encerra o processo, restaura o registro em outro processo e retoma o mesmo trabalho. A primeira execução usa transporte de teste. A segunda usa o Codex CLI. A equipe do BigHeads documenta o procedimento genérico e mantém os testes das duas linguagens independentes.
