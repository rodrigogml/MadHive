# MySQL 9 local no Windows

O [Briefing](../mh-docs/discovery/madhive.json) define MySQL 9 para a persistência do MadHive. Esta instalação usa o serviço `mysql9`, com o servidor MySQL 9.7.2 em `127.0.0.1:3307`. A porta `3306` e o cliente `mysql` do PATH pertencem à instalação MySQL 8. A porta `33061` atende ao protocolo X.

## Preparar a instância

Execute na raiz do projeto com o mesmo usuário Windows que executará o piloto. É preciso ter o PHP CLI com `pdo_mysql`. O [preparador PowerShell](../tools/mysql/preparar.ps1) usa o [cliente PDO](../tools/mysql/preparar.php) com o destino fixo para a máquina de desenvolvimento.

| Operação | PowerShell |
| --- | --- |
| Verificar o driver e conferir as contas já configuradas | `.\tools\mysql\preparar.ps1` |
| Criar o schema e as contas na primeira instalação | `.\tools\mysql\preparar.ps1 -Criar` |

Sem os arquivos de acesso locais, a verificação confirma o driver e informa o destino configurado. Para criar, o terminal solicita o usuário administrativo e lê a senha com a entrada oculta. A conta precisa consultar a existência das contas em `mysql.user`, criar o banco e os usuários e conceder os privilégios indicados abaixo. A credencial administrativa segue pela entrada padrão do PHP e termina com o processo. Ela não é gravada no projeto.

O preparador confere o servidor, cria `madhive` com `utf8mb4` e usa [senhas geradas pelo MySQL](https://dev.mysql.com/doc/refman/9.7/en/password-management.html). As contas só aceitam conexões de `127.0.0.1`. Os [privilégios](https://dev.mysql.com/doc/refman/9.7/en/grant.html) são concedidos no escopo de `madhive.*`.

| Conta | Uso | Permissões |
| --- | --- | --- |
| `madhive_app` | Aplicação web e processo PHP CLI que executa os turnos | `SELECT`, `INSERT`, `UPDATE`, `DELETE` |
| `madhive_migrate` | Execução das migrações | As mesmas operações de dados e `CREATE`, `ALTER`, `INDEX`, `DROP`, `REFERENCES` |

> [!IMPORTANT]
> As senhas geradas ficam em texto simples nos arquivos `madhive_app.json` e `madhive_migrate.json` em `%LOCALAPPDATA%\MadHive\mysql`, fora do repositório. Restrinja o acesso à pasta ao usuário que executa o piloto. Cada processo deve carregar apenas o acesso de sua função. Evite incluir esse diretório nos arquivos disponibilizados aos especialistas, no servidor web ou em diagnósticos.

O preparo inicial não cria tabelas. As migrações versionadas serão responsáveis pelas estruturas da aplicação. Uma nova execução com os dois arquivos presentes testa as duas conexões. O preparador interrompe a criação se encontrar o banco ou as contas existentes sem a correspondente configuração local. Em caso de instalação parcial, preserve os arquivos e confira o estado do servidor antes de prosseguir. A criação do banco, a criação das contas e as concessões são operações separadas.

## Verificação do piloto

Na instalação local em `127.0.0.1:3307`, o preparo criou o schema `madhive` e as duas contas. Uma nova execução confirmou a conexão de ambas. As consultas ao servidor confirmaram a collation `utf8mb4_0900_ai_ci` e os privilégios da tabela acima. As [migrações da aplicação](../aplicacao/database/migrations/) criaram as estruturas de conversas, turnos e filas. O [guia de execução](../aplicacao/docs/index.md) explica como instalar, testar e reiniciar os processos.

Em uma instância temporária do MySQL 9.7.2 com outra porta local, foram verificados criação, reconexão, repetição do preparo, escrita e leitura de texto Unicode, reversão de transação InnoDB e restrição de privilégios. O teste também verificou que a aplicação não cria tabelas e que a conta de migração não lê `mysql.user`.
