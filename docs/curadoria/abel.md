# Abel, Tutor de Especialistas

![Abel](../../specialists/testing/mh-abel-tutor/profile.png)

[Abel](../../specialists/testing/mh-abel-tutor/specialist.md) (`mh-abel-tutor`) recebe uma competência a avaliar, desenha provas e examina uma entrega por vez. O [treinamento individual](workflow-do-tutor.md) separa o julgamento de Abel da execução pelo MadHive. O observador pode rever as instruções do próprio Tutor seguindo o [protocolo de evolução](evolucao-dos-especialistas.md). Os pareceres originais são preservados.

> [!IMPORTANT]
> O laboratório executa o exercício direto e a [suíte completa da Flora](aula-flora.md) com entrevistas, controle de regressão e pareceres de Abel. A edição feita por Abel gera uma cópia de treino. Nenhum desses comandos publica um especialista, um cartão ou um artefato.

## Executar no laboratório

Usar a raiz do repositório, a aplicação PHP configurada e uma sessão válida do Codex CLI. Os comandos de início e retomada fazem chamadas reais e podem consumir tokens. Os comandos de consulta apenas leem a execução registrada.

```powershell
php tools/knowledge-lab/tutor/abel.php calibrar
php tools/knowledge-lab/tutor/abel.php mostrar <id-calibracao>
php tools/knowledge-lab/tutor/abel.php mostrar <id-calibracao> parcial
php tools/knowledge-lab/tutor/abel.php continuar <id-calibracao>

php tools/knowledge-lab/tutor/abel.php flora
php tools/knowledge-lab/tutor/abel.php flora-restricoes
php tools/knowledge-lab/tutor/abel.php flora-mostrar <id-aula>
php tools/knowledge-lab/tutor/abel.php flora-mostrar <id-aula> positive
php tools/knowledge-lab/tutor/abel.php flora-continuar <id-aula>
```

Substituir os identificadores pelo valor impresso no início de cada execução. Os dois comandos de início aceitam modelo e esforço opcionais em conjunto. Os ensaios abaixo usaram `gpt-6.2-sol low` sem alterar os padrões da aplicação.

- **Calibração.** A [suíte permanente](../../specialists/testing/mh-abel-tutor/tests/behavior/suite.json) e o eventual `objective.json` da mesma pasta são congelados na abertura. A verificação compara veredito, causa e evidência com a referência e confere os contratos de desenho e edição. O estado `awaiting_review` pede [inspeção externa do sentido](../../specialists/testing/mh-abel-tutor/tests/behavior/README.md). A aceitação fica documentada em separado.
- **Exercício direto.** Os exercícios de [responsabilidades](../../tools/knowledge-lab/tutor/exercises/responsabilidades.json) e de [restrições](../../tools/knowledge-lab/tutor/exercises/restricoes.json) exigem sete chamadas cada. Abel cria as três provas em uma chamada. Para cada prova, a Flora recebe a fala pública e o cartão no primeiro plano da entrevista. Abel recebe os fatos e as pendências desse plano para julgar a distinção proposta. Consultar `positive`, `control` ou `transfer` para ver entrada, critérios, plano e parecer.
- **Retomada.** Em caso de interrupção técnica, retomar pelo ID conserva os pacotes, o material e os passos já concluídos. Uma nova aula gera novas falas. O campo `next` indica o próximo passo. Ao chegar a `ended`, conferir também `blocked` e os vereditos em `results`. O fim das chamadas não garante aprovação.

## Isolamento e revisão

O MadHive usa o executor central e o contrato do BigHeads. Cada chamada recebe um catálogo de treino limitado aos arquivos públicos do participante, uma pasta de trabalho temporária e uma sessão efêmera sem ferramentas. O controlador mantém gabaritos e pareceres fora das entradas do aluno. As execuções ficam criptografadas em `aplicacao/storage/app/private/knowledge-lab/tutor/`. A subpasta `catalogs` guarda cópias dos pacotes com a revisão verificada a cada uso.

A [operação de revisão](../../tools/knowledge-lab/tutor/TutorCalls.php) exige outra pessoa como aluna e um diagnóstico de condução. Abel devolve a revisão de origem e uma substituição literal única. O [catálogo de treino](../../tools/knowledge-lab/tutor/TrainingCatalog.php) aplica a edição em outra cópia. Uma versão candidata ainda precisa passar pelas provas do objetivo e por todas as proteções anteriores. Uma lacuna na base, um erro de seleção ou um desvio de Melvin exige tratamento separado.

## Evidências da primeira aula

Os IDs identificam execuções privadas desta instalação. A suíte versionada preserva os casos necessários para repetir a calibração em outra instalação.

| Execução | Resultado e decisão |
| --- | --- |
| `7c76492dc847a017` | 10 de 12 provas. Abel confundiu o resultado do processo com a atuação de quem recebeu material insuficiente. |
| `6f9913fc04036643` e `2c6363b37d62294c` | 12 de 12 e duas provas de transferência. A mesma falta de partitura demonstrou que o técnico agiu corretamente e que a seleção do material falhou. |
| `a6d43f464feaaece` | Na primeira aula, Abel exigiu um estado próprio para o aceite, embora o cartão reunisse várias decisões. Preservamos o julgamento e registramos quatro provas antes de mudar suas instruções. |
| `bb9e40d40293f701` | 18 de 18 provas. A revisão externa confirmou as atribuições de causa, o contraste entre os casos e a edição proposta. As quatro provas entraram na revisão 2 da suíte permanente. |
| `dfbbd7468a12cc50` | Três pareceres favoráveis com a mesma revisão da Flora. O novo desenho e a avaliação preservaram decisões parciais nos dois sentidos. |

Na repetição, o responsável pela oficina deu o aceite e a prioridade ficou pendente. No controle, ele assumiu ambos os papéis. No estoque, a responsável definiu a prioridade e faltou identificar quem daria o aceite. Um cartão com estado `open` pode registrar corretamente o que foi decidido em `finding` e o que falta em `gap`.

A aula mede o primeiro planejamento. A [homologação da Flora](homologacao-flora.md) ainda exige verificar a continuação, a proposta final e a transferência em entrevistas completas. Melvin entra apenas quando é preciso responder a uma pergunta. A Hexa terá uma aula própria.
