# Bancos de dados · múltiplas conexões MySQL

A ferramenta permite manter **vários servidores e usuários conectados ao mesmo tempo**. A lista pertence à conta do MadHive e funciona mesmo sem projeto aberto. A leitura inclui [filtros combinados, relações e diagramas](relacoes.md). As capturas mostram a interface implementada com dados de demonstração.

## Cadastrar desenvolvimento e homologação

1. No desktop ou tablet, use o cilindro **Bancos de dados** abaixo de Git. No celular, abra **Ferramentas → Bancos de dados**.
2. Em **Nova conexão**, informe um nome reconhecível, o ambiente, o IPv4 do servidor ou `localhost`, a porta e o usuário do MySQL. O banco inicial é opcional. Quando informado, ele é conferido ao conectar e expandido ao aparecer na árvore.
3. Informe a senha e use **Testar conexão** para confirmar versão e visibilidade do catálogo. **Salvar** registra o perfil. Por padrão a senha usada no teste é descartada. **Guardar senha protegida na minha conta** permite reutilizá-la.
4. Selecione o perfil, informe a senha caso solicitada e use **Conectar**. O estado da conexão é independente do painel. Recolher a árvore mantém a autorização ativa.
5. Repita em **Nova conexão** ou use **… → Duplicar sem senha**. Um exemplo é cadastrar `Loja local` como desenvolvimento e `Loja de testes` como homologação, com portas ou endereços distintos. A cópia pede sua própria credencial e começa sem vínculos.

![Cadastro do segundo perfil MySQL com o servidor e o ambiente separados](cadastro-atual.png)

> [!IMPORTANT]
> `localhost` se refere ao servidor do MadHive. Os endereços e as portas da demonstração são exemplos. Conectar exige uma conta do banco de destino, de preferência com leitura somente nos objetos necessários. O MadHive não cria um servidor de homologação, copia bases ou importa suas próprias credenciais.

## Navegar entre servidores

No menu **…**, use **Vincular a** com o projeto aberto. É possível vincular vários perfis ao mesmo projeto ou reutilizar um perfil em mais de um projeto. Os vinculados aparecem primeiro, identificados pelo elo. Desvincular preserva o perfil pessoal. O vínculo organiza a lista da conta e não concede acesso a outros usuários nem a agentes.

- Expanda um servidor e escolha um esquema. A lupa de **Esquemas** pesquisa apenas nessa conexão e permite incluir os esquemas internos. A lupa de **Tabelas e views** procura no esquema selecionado. A seta circular recarrega o nível correspondente.
- Use a seta ao lado do objeto para ver colunas, índices e chaves. Duplo clique, Enter ou **Abrir** mostra a estrutura na janela de banco. No celular, toque no nome. **Objetos** recupera o painel.
- Abra `loja.pedidos` em cada servidor. A mesma janela mostra duas abas. O apelido e o esquema identificam a origem. A faixa abaixo das abas confirma ambiente, endereço, porta e modo de leitura. Nomes iguais entre conexões exibem também usuário e destino na aba. Abrir novamente a mesma tabela naquele perfil reativa a aba.
- **Estrutura** mostra tipos, nulidade, padrão, comentários, índices, chaves estrangeiras e a definição SQL quando acessível. A IDE só pede registros depois de selecionar **Dados**.

![Dois servidores com esquemas e tabelas homônimos na janela do MadHive](estrutura-atual.png)

## Conferir registros

Clique no título de uma coluna para ordenar e no mesmo título para inverter a direção. A lupa permite filtrar por coluna, valor, comparação, ocorrência de texto ou nulidade. A ficha de registro abre pela linha ou pelo olho. O valor SQL `NULL` é diferente de texto vazio. Minimize e retome a janela pela barra de tarefas. A página, o filtro e a seleção pertencem à aba.

![Tabela da homologação e ficha do pedido, com o desenvolvimento disponível na outra aba](dados-atuais.png)

No celular, consulte a [árvore com dois servidores](conexoes-celular.png) e a [grade de leitura](celular-atual.png). O seletor inferior de janelas reúne todas as abas de banco em uma única entrada.

A página começa com 100 registros. O leitor limita cada resposta a 500 linhas, 20.000 células e 2 MiB, aplicando o primeiro limite atingido. Uma prévia textual traz até 4 KiB. O inspetor informa se o valor foi cortado e o tamanho do conteúdo. Binários exibem somente o tamanho. Com uma chave única não nula e colunas comparáveis, a próxima página começa após a última chave recebida. Nos demais casos o limite é de 10.000 registros por posição, com aviso de possível variação da ordem. A listagem não inicia uma contagem global.

## Sessão e manutenção

| Ação | Consequência |
| --- | --- |
| Recolher o painel, minimizar ou alternar abas | Preserva a navegação na sessão atual |
| Trocar o projeto | Limpa a janela e a árvore do contexto anterior. Os perfis pessoais continuam cadastrados |
| Editar um perfil ou alterar o vínculo com o projeto atual | Invalida as abas daquele contexto. Salvar o cadastro incrementa a revisão e exige reconexão. Mudar host, porta ou usuário exige confirmar a remoção de eventuais vistas e favoritos |
| Desconectar | Fecha somente as abas do perfil escolhido. Os outros servidores continuam disponíveis |
| Excluir conexão | Remove perfil, vínculos, favoritos, vistas e eventual senha guardada. Os bancos do servidor permanecem intactos |
| Sair do MadHive ou expirar a autorização | Encerra o acesso temporário. Ao receber a recusa de uma leitura desatualizada, a janela descarta os dados do perfil afetado |

## Configurar a instalação

Aplique as [migrações da aplicação](../index.md#instalação-inicial) com `php artisan migrate` e compile com `npm run build`. A [política de acesso](../../config/database_explorer.php) aceita por padrão `127.0.0.1:3306` e `127.0.0.1:3307`. Para autorizar mais servidores, configure a lista completa de destinos na instalação. O exemplo a seguir usa um endereço reservado para documentação.

```dotenv
MADHIVE_DATABASE_TARGETS=127.0.0.1:3306,127.0.0.1:3307,192.0.2.40:3306
MADHIVE_DATABASE_CA=C:/certificados/mysql-ca.pem
```

Substitua o IP de exemplo e o caminho pelos valores da instalação. A lista usa IPv4 e porta exatos. Para servidores fora de `127.0.0.1`, o TLS é obrigatório, com uma CA legível pelo servidor PHP e certificado válido para o IP. O piloto não resolve nomes DNS externos. Use HTTPS entre navegador e MadHive para acesso pela rede. Aplique as mudanças de configuração segundo o [procedimento do servidor](../index.md#executar-no-windows).

O [controlador](../../app/Http/Controllers/DatabaseExplorerController.php) valida a conta, a revisão do perfil e o vínculo quando informado. As operações são predefinidas. O [leitor MySQL](../../app/DatabaseExplorer/MySqlReader.php) usa uma conexão PDO independente com `pdo_mysql`, transações de leitura, parâmetros e limites. O perfil usa uma credencial de leitura do banco. Conceda `SELECT` no escopo necessário e `SHOW VIEW` para a definição das views. A conta pode ter acesso parcial ao catálogo.

A senha opcional fica cifrada em registro separado com a chave da aplicação. A autorização temporária usa o cache do servidor, com cifra e escopo de conta, sessão, perfil e revisão. Sua validade é de `SESSION_LIFETIME` minutos a partir da conexão. O estado “Conectado” indica autorização vigente para abrir conexões curtas. Cada operação ainda depende da disponibilidade do servidor e das permissões do MySQL.

## Verificação

Os [testes de perfis](../../tests/Feature/DatabaseExplorerTest.php), os [testes do leitor](../../tests/Unit/MySqlReaderTest.php) e os [testes de navegador](../../tests/Browser/databases.mjs) cobrem os fluxos comuns com serviços simulados. O piloto foi exercitado com MySQL Community v9.7.2 e com a instalação legada v8.0.11 em instâncias isoladas. O leitor trata a ausência da coluna de expressões no catálogo de índices legado. A validação das demais versões e motores segue o [plano de entregas](index.md).

> [!CAUTION]
> Use duas instâncias **descartáveis e vazias** em portas distintas de `127.0.0.1`. A [massa de teste](../../tests/Fixtures/mysql-explorer.sql) cria `loja` e `loja_extra` e insere um milhão de registros em `loja.movimentos`. Nunca a execute na base do MadHive ou nos bancos do usuário.

Carregue a massa nas duas instâncias. Na segunda, altere o status do pedido 1048 para `Homologado`. Na primeira, conserve `Pago`. Disponibilize a mesma conta de leitura com `SELECT` e `SHOW VIEW` nos dois esquemas de cada instância e uma conta restrita a `loja` na primeira. Configure as variáveis no processo de teste, com segredos fora do repositório.

- `MYSQL_EXPLORER_TEST_PORT`, `MYSQL_EXPLORER_SECOND_PORT`, `MYSQL_EXPLORER_TEST_USER` e `MYSQL_EXPLORER_TEST_PASSWORD` selecionam os dois destinos e a conta de leitura.
- `MYSQL_EXPLORER_RESTRICTED_USER` e `MYSQL_EXPLORER_RESTRICTED_PASSWORD` verificam a recusa do segundo esquema.
- `MYSQL_EXPLORER_MISMATCH_CA` aponta para a CA do primeiro servidor com certificado sem identidade para o IP. `MYSQL_EXPLORER_VERIFIED_CA` aponta para a CA do segundo com certificado válido para `127.0.0.1`.

Execute `php vendor/bin/phpunit tests/Integration/MySqlReaderTest.php tests/Integration/DatabaseExplorerApiTest.php`. Os casos que dependem de configuração ausente são ignorados. Confira a contagem de testes executados antes de considerar o laboratório validado.
