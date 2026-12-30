# Versionamento e envio ao remoto

- Após cada alteração concluída, entrega finalizada ou definição registrada no MadHive, faça um commit com mensagem descritiva e envie-o ao remoto da branch atual com `git push`. Isso inclui código, testes, configurações, cartões e documentação.
- Revise o conteúdo do commit e inclua apenas os arquivos e trechos da entrega. Preserve alterações alheias, credenciais e arquivos locais fora do commit.
- Antes de informar a conclusão, confirme que o commit chegou ao remoto. Se o envio falhar, preserve o commit local e informe o impedimento e o que ficou pendente.

# Evolução de especialistas

Ao alterar o comportamento de um especialista do MadHive, siga o [protocolo de evolução](docs/curadoria/evolucao-dos-especialistas.md).

- Antes da primeira tentativa, escreva o objetivo e testes de comportamento com cenários, evidências esperadas e condições de reprovação.
- Preserve os testes já aceitos no pacote do especialista. Mantenha gabaritos, avaliações e notas privadas fora das chamadas de produção.
- A cada nova hipótese, execute os testes do objetivo e a suíte acumulada completa. Uma regressão bloqueia a mudança. Uma execução ausente, inconclusiva ou com erro técnico não comprova aprovação.
- Após aceitação, incorpore as novas expectativas à suíte permanente junto com a evolução. Não ajuste os critérios para aprovar uma tentativa. Registre mudanças de requisito explicitamente.
