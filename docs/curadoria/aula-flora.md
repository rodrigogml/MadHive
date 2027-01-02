# Aula individual da Flora com Abel

O objetivo é verificar se a Flora identifica decisões independentes, aprofunda o que muda a entrega e preserva as respostas ao longo da entrevista. A [primeira aula de responsabilidades](abel.md) verificou somente o primeiro plano. A aula de Restrições acrescenta o percurso até a proposta e a leitura do documento por outra sessão.

> [!IMPORTANT]
> A edição de Abel fica numa cópia privada. As três provas diretas e a [suíte da Flora](homologacao-flora.md) são condições cumulativas. Um ganho em uma prova não compensa a perda de uma garantia anterior. O laboratório não publica versões nem aciona a Hexa.

## Como executar

Na raiz do projeto, com a aplicação configurada e o Codex autenticado, iniciar um exercício com Abel. Substituir os identificadores de exemplo abaixo pelos IDs devolvidos em cada passo. Os comandos que executam os especialistas consomem tokens.

```powershell
php tools/knowledge-lab/tutor/abel.php flora-restricoes
php tools/knowledge-lab/tutor/aula.php iniciar <id-exercicio>
php tools/knowledge-lab/tutor/aula.php continuar <id-aula>
php tools/knowledge-lab/tutor/aula.php mostrar <id-aula>
php tools/knowledge-lab/tutor/aula.php mostrar <id-aula> cobranca.2
```

1. **Exercício direto.** Abel desenha um caso positivo, um controle e uma transferência a partir do [objetivo](../../tools/knowledge-lab/tutor/exercises/restricoes.json) e do contrato de planejamento da cópia. O MadHive entrega a fala e o cartão à Flora. Abel examina a resposta, inclusive a evidência que fundamentou cada registro.
2. **Suíte.** A reserva congela versões e critérios. `continuar` executa as repetições pendentes e pede a Abel um parecer por expectativa. É possível informar um caso ao fim do comando, como `calculadora.1`. Repetições diferentes são independentes. Em uma mesma repetição, cada chamada depende do passo anterior.
3. **Interação.** O MadHive recupera o histórico público em sessões efêmeras, sem retomar a sessão do projeto. Melvin usa a ficha quando precisa responder a uma pergunta. O controle de encerramento na abertura exige uma síntese imediata.
4. **Julgamento.** Em uma entrevista com prova de entrega, uma chamada independente de Abel recebe só a tarefa de leitura e o documento. Os julgamentos posteriores conferem as evidências. Uma resposta sem citação válida fica preservada e bloqueia o aceite. Uma falha técnica sem resposta permite retomar o passo. O controlador confere também estado, fila e divergências entre a proposta original e a recomposta.
5. **Observação.** `mostrar` consulta o registro sem executar modelos. O campo `executed` conta repetições com execução encerrada, `passed` conta repetições integralmente aprovadas e `ratings` conta os pareceres efetivamente registrados. `waiting` mostra o próximo trabalho. Em `observations` ficam os sinais de cobertura da Flora, sem abrir uma atividade externa de curadoria. O código de saída 2 indica que a aula ainda não atingiu todas as metas.

## Testar uma edição

Depois de uma tentativa completa reprovada, selecionar a expectativa de treinamento. O exemplo usa `constraints`. Só uma falha de condução comprovada nessa expectativa habilita uma edição.

```powershell
php tools/knowledge-lab/tutor/aula.php diagnosticar <id-aula> constraints
php tools/knowledge-lab/tutor/aula.php revisar <id-diagnostico>
php tools/knowledge-lab/tutor/aula.php preparar <id-candidata>
php tools/knowledge-lab/tutor/aula.php continuar <id-nova-aula>
```

Abel generaliza o diagnóstico. A chamada de edição recebe as instruções da aluna, a revisão de origem e o diagnóstico. O MadHive exige uma substituição literal única em `specialist.md`. A preparação reaplica as três entradas de Abel com os critérios originais e reserva toda a suíte para a nova cópia. Preserva também a versão de Melvin e as preferências do exercício. O observador acompanha o resultado e a decisão de iniciar outra hipótese conforme o [protocolo de evolução](evolucao-dos-especialistas.md).

As execuções e as justificativas ficam cifradas em `aplicacao/storage/app/private/knowledge-lab/tutor/`. As cópias em `catalogs` contêm os pacotes públicos, sem os testes. As referências privadas abaixo servem para inspeção na instalação de origem.
