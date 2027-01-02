# Catálogo, relações e diagrama do MySQL

A fase 2 de **Bancos de dados** permite entender como as tabelas se relacionam, conferir os registros envolvidos e reconhecer mudanças de estrutura. Comece com uma das [conexões pessoais](conexoes.md). Tabelas, rotinas e diagramas usam abas da mesma janela. As imagens deste guia são capturas da aplicação com dados de demonstração.

## Localizar um campo ou uma rotina

Na árvore, expanda o esquema e abra a lupa de **Tabelas e views**. É possível combinar um trecho do nome, parte do nome de uma coluna e o tipo do objeto. Por exemplo, procure `cliente_id` no campo **Coluna no esquema** e escolha **Tabelas** para descobrir onde a coluna é usada, inclusive fora dos objetos já carregados.

- A estrela marca até 50 favoritos pessoais por conexão, se a instalação permitir guardar metadados desse servidor. A estrela no cabeçalho revela os favoritos do esquema.
- O relógio mostra os objetos desse esquema entre os 24 abertos mais recentemente na sessão. A lista fica em memória e é limpa ao mudar de contexto. Desconectar remove os itens daquele perfil.
- **Rotinas e eventos** abre uma aba do esquema. Em **Estrutura**, expanda **Propriedades, restrições, gatilhos e partições** ou **Propriedades e dependências da view** para consultar o catálogo adicional. A estrutura também mostra expressões geradas, comparação de texto, índices compostos, expressões, prefixos, ordem e visibilidade.

> [!NOTE]
> O catálogo depende da versão e das permissões da conta MySQL. Cada seção adicional traz até 100 entradas, com até 2 KiB por campo. Verifique os avisos de corte e indisponibilidade. Uma lista vazia não prova a inexistência de objetos. O leitor omite relações incompletas e a definição SQL quando há risco de expor o destino oculto de uma chave.

## Do pedido ao cliente e aos itens

1. Abra `loja.pedidos` e escolha **Dados**. Clique no valor de `cliente_id` para abrir o cliente correspondente. O olho na linha abre a ficha vertical com as ligações disponíveis nos dois sentidos.
2. Use a seta **Voltar** para retornar à mesma página, seleção e posição da grade. Abra a ficha do pedido e escolha a relação de entrada de `itens_pedido`. A consulta exige todos os pares da chave, na ordem declarada.
3. Use **Mostrar registro de origem** para manter a ficha à vista quando houver largura para a divisão. O histórico da aba conserva a origem e até onze passos intermediários. Voltar à origem também funciona em ciclos.

![Pedido de uma empresa e os itens encontrados pelas duas partes da chave](relacao.png)

Os filtros de uma relação ficam visíveis no cabeçalho. Combinar novos filtros restringe o resultado sem remover o vínculo. É possível aplicar até 32 condições simultâneas, incluindo as partes da chave, sempre com **E**. Use o alfinete para fixar colunas. Clique no cabeçalho para ordenar, use **Shift + clique** para acrescentar níveis ou abra **Ordenar registros** para escolher até oito campos e suas direções pelo teclado ou toque.

O vínculo fica indisponível quando uma das partes é `NULL`, binária, truncada ou desconhecida. Se o registro não for localizado ou o acesso falhar, o retorno permanece disponível. Referências a outro esquema conservam a conexão original.

## Construir o diagrama

- **A partir de uma tabela**, use **Abrir diagrama da tabela** na barra de **Estrutura** ou **Dados**. A janela abre uma aba com a tabela e até 24 vizinhas. Use a expansão no cartão para acrescentar as próximas vizinhas, inclusive em outros esquemas visíveis.
- **A partir da árvore**, use **Diagrama do esquema**. Pesquise, marque os objetos e escolha **Exibir seleção**. A opção **Esquema inteiro** percorre lotes de até 100 objetos, com teto de 1.000 por desenho. Para bases maiores, procure objetos pelo nome e trabalhe com recortes.
- **No desenho**, clique no nome da tabela para abrir a estrutura. Arraste pela alça ou use as setas do teclado com a alça em foco. O alfinete protege a posição ao reorganizar. O olho oculta um objeto. **Escolher objetos** modifica a seleção. Há zoom, ajuste à janela, minimapa para mais de seis tabelas e busca por tabela, coluna ou restrição.
- **Na lista**, confira as ligações por texto. Alterne entre todos os campos, somente chaves e cartões sem campos no modo gráfico. No [celular](diagrama-celular.png), ajuste o mapa à tela ou use a lista para ler os pares sem reduzir o texto.

![Diagrama com quatro tabelas, uma única ligação de chave composta e dois pares de colunas em destaque](diagrama-atual.png)

Cada linha corresponde a uma chave estrangeira declarada. Selecioná-la exibe os pares, as regras de atualização e exclusão e as cardinalidades conhecidas. Uma ligação de duas colunas continua sendo uma única restrição. Os marcadores PK, FK e UK indicam participação nas chaves primária, estrangeira e única. O símbolo `?` assinala uma cardinalidade que o catálogo não permite comprovar.

## Guardar e comparar

**Salvar vista** registra uma nova versão privada sob o nome escolhido. A aplicação relê os metadados da seleção, registra a origem, o motor, a versão, a data, o recorte e avisos. Guarda o arranjo separadamente, incluindo posições, alfinetes, zoom e exibição dos campos. Os registros das tabelas e as credenciais ficam fora da vista.

**Vistas salvas** reabre o arranjo e compara o retrato com uma leitura atual. **Atualizar diagrama** repete a conferência. Observe colunas novas ou alteradas, índices, chaves e referências recebidas. Ao reabrir uma vista do esquema inteiro, também aparecem os novos objetos visíveis dentro do limite. Uma seleção ou entorno salvo preserva o conjunto escolhido. Uma ausência pode indicar mudança de permissão ou de recorte. A comparação não executa DDL e não deduz renomeações. Para manter a nova versão use **Salvar vista** outra vez. A exclusão exige confirmação.

**Exportar Mermaid** gera um arquivo `.mmd` a partir de uma nova leitura da seleção. Inclui campos ocultos na exibição. Simplifica tipos e nomes para o formato, omite o arranjo e as ações das chaves e deixa relações de cardinalidade incerta em comentários. Confira o conteúdo antes de compartilhar.

> [!IMPORTANT]
> Guardar ou exportar pode revelar nomes, comentários, valores padrão e expressões do modelo. A instalação autoriza as operações separadamente. Os favoritos e as vistas pertencem à conta, inclusive quando a conexão foi vinculada a um projeto. Desconectar preserva as vistas. Excluir o perfil as remove. A alteração de usuário, host ou porta com metadados guardados exige confirmar a remoção ou duplicar o perfil para conservar o anterior.

## Operação e limites

Aplique a [migração](../../database/migrations/2027_01_02_000002_create_database_diagrams.php) pelo procedimento de [instalação](../index.md#instalação-inicial) e compile a interface. A [configuração](../../config/database_explorer.php) usa três listas de destinos IPv4 e porta. Cada uma aceita endereços separados por vírgula. Os valores padrão são locais.

```dotenv
MADHIVE_DATABASE_TARGETS=127.0.0.1:3306,127.0.0.1:3307
MADHIVE_DATABASE_STORE_TARGETS=127.0.0.1:3306,127.0.0.1:3307
MADHIVE_DATABASE_EXPORT_TARGETS=127.0.0.1:3306,127.0.0.1:3307
```

A primeira lista permite conectar. A segunda autoriza favoritos e vistas. A terceira autoriza o comando de exportação. Configure uma lista vazia para desabilitar a operação e mantenha as demais políticas de [transporte e acesso](conexoes.md#configurar-a-instalação). Permitir um destino na segunda ou terceira lista não substitui a autorização da primeira nem os privilégios no MySQL.

O [serviço de metadados](../../app/DatabaseExplorer/Service/DatabaseMetadata.php) guarda até 30 vistas por perfil. Cada uma aceita até dez esquemas e 4 MiB de catálogo, com teto de 2 MiB por lote. A estrutura observada, o arranjo e os favoritos ficam cifrados na persistência da IDE. Título, esquema, identificador e data permitem listar as vistas sem decifrar os retratos. A captura por lotes não garante um instante transacional único em um servidor que esteja recebendo mudanças simultâneas.

## Verificação

A [massa do laboratório](../../tests/Fixtures/mysql-explorer.sql) inclui uma relação circular, outra entre esquemas, chaves compostas, índice com prefixo, coluna gerada, partições e, em versões compatíveis, expressão e CHECK. Siga o [guia de instâncias descartáveis](conexoes.md#verificação). Os [testes de API](../../tests/Integration/DatabaseExplorerApiTest.php) reabrem o retrato de uma FK composta e os [testes de autorização](../../tests/Feature/DatabaseMetadataTest.php) cobrem separação das operações, mudança de destino e permissões. Os testes de navegador exercitam [retorno à linha](../../tests/Browser/databaseRelations.mjs), [vistas e exportação](../../tests/Browser/databaseViews.mjs) e [diagrama de mil tabelas](../../tests/Browser/databaseDiagram.mjs).
