# Aparência do MadHive

O [painel de aparência](index.md#aparência) fica na barra superior após o login. A primeira visita segue o tema do sistema operacional. A escolha explícita de **Claro** ou **Escuro** permanece ao trocar de projeto, sair ou voltar. A tela de login acompanha a preferência sem exibir seletores.

As alterações aparecem na hora e se propagam às abas abertas no mesmo endereço. O [script de aparência](../public/design-system/appearance.js) aplica as preferências antes da primeira pintura da página. O [cabeçalho HTML compartilhado](../resources/views/partials/pwa-head.blade.php) versiona o CSS e o script pelo conteúdo. Assim, a próxima visita com conexão busca os arquivos alterados mesmo que a versão antiga ainda esteja no cache. O [service worker](../public/service-worker.js) atualiza a cópia da página sem conexão por caminho, sem acumular uma entrada para cada versão.

> [!NOTE]
> As preferências ficam no navegador, em `madhive.appearance.v1`. Cada origem tem seu próprio armazenamento. Se o navegador bloquear a gravação, as mudanças valem apenas para a página atual.

## Barra superior

A barra superior mantém o fundo grafite para preservar o contraste do logotipo horizontal no [tema claro](barra-celular-claro.png) e no [tema escuro](barra-celular-escuro.png). A [área de trabalho](../resources/js/Workspace.vue) aplica os tokens escuros ao cabeçalho. Os painéis abertos a partir dele ficam fora do cabeçalho para acompanhar o tema da página.

> [!IMPORTANT]
> O token `--topbar-bg` controla a barra com o logo. O [manifesto](../public/manifest.webmanifest) e a meta `theme-color` das páginas indicam a mesma cor à PWA, `#111317`. A barra superior permanece escura nos dois temas. O sistema operacional controla a apresentação final da barra de status.

Use o [logo TopBar v2](../../etc/IDVisual/TopBar/web/MadHive-TopBar-v2.webp) com as variantes WebP de 1×, 2× e 3× já disponíveis. O navegador seleciona um arquivo pela densidade da tela. Na escala padrão, o logo ocupa 125 px de largura no desktop e até 110 px no celular. Abaixo de 1024 px, o logo também abre o [menu lateral](navegacao.md).

## Títulos de janela

Nos [títulos de Projetos e Executor](configuracoes.md), o SVG usa a cor primária da marca. No tema claro, a moldura tem fundo grafite e cantos arredondados, sem borda. No tema escuro, o fundo é transparente e a borda de 1 px acompanha a cor do desenho.

Os [tokens de tema](../public/design-system/themes.css) `--window-icon-bg` e `--window-icon-border` controlam a apresentação sem deslocar o título na troca de tema. Na escala padrão, o SVG de 24 px fica centralizado em uma área de 44 × 44 px, ou 36 × 36 px no cabeçalho estreito.

![Títulos de Projetos e Executor nos temas claro e escuro](configuracoes/titulos.png)

Em **Aparência → Ícones e controles**, a moldura, o raio dos cantos e o desenho variam juntos. A classe `.icon-frame` usa `--icon-unit` para preservar a proporção. Veja o [Executor com ícones menores](configuracoes/executor-icones-menores.png). O ajuste de espaçamento é independente. Reserve o tamanho mínimo de toque para elementos interativos.

![Escalas dos ícones no celular, tablet e desktop](configuracoes/escalas-icones.png)

## Barras inferiores

As duas barras inferiores acompanham o tema da página. No celular, a barra usa o fundo da área de trabalho (`--bg`) e o mesmo tom dos ícones em repouso na barra de tarefas (`--sub`). O [SVG Troca direta](../resources/js/workspace/WindowSwitcherIcon.vue) usa `currentColor` para acompanhar a paleta. Compare o [tema claro](configuracoes/alternar.png) e o [escuro](configuracoes/projetos-escuro.png).

No tablet e no desktop, os [ícones da barra de tarefas](configuracoes/detalhe-taskbar.png) medem 22 px na escala padrão. A seleção amplia o símbolo em 10% e exibe uma pílula abaixo dele. O botão mantém o fundo transparente e uma área de toque de pelo menos 44 × 44 px. A animação se aplica apenas ao símbolo para preservar a posição do botão e da marca de seleção.

## Seleção com pesquisa

Use [ComboBox](../resources/js/workspace/ComboBox.vue) para escolher um valor da lista ou digitar um valor livre. O campo recebe `v-model`, `label` e `options`. A lista acompanha a largura do campo, abre acima ou abaixo conforme o espaço e fecha ao selecionar. Setas percorrem as opções, Enter confirma a escolha e Esc fecha a lista antes de fechar o diálogo. A confirmação do formulário continua sob responsabilidade da tela.

## Carregamento, avisos e ações

Use [ContentLoading](../resources/js/workspace/ContentLoading.vue) com um rótulo que identifique o conteúdo. Na primeira abertura, o ícone e o texto ficam juntos no centro horizontal e vertical de toda a área disponível. Cabeçalho e barras de navegação ficam fora dessa área. O ícone respeita a preferência por movimento reduzido.

Para recarregar apenas um painel, mantenha o conteúdo montado e use `overlay` no painel com `position: relative`. A sobreposição preserva dimensões, rolagem e edições pendentes. Evite iniciar outra ação enquanto a operação estiver em andamento. Consultas automáticas em segundo plano preservam o conteúdo visível.

```vue
<ContentLoading v-if="abrindo" label="Carregando configurações do Codex CLI…" />
<section v-else class="settings-card">
  <ContentLoading v-if="consultando" overlay label="Verificando o Codex CLI…" />
  <!-- Conteúdo do painel -->
</section>
```

Use [FloatingNotice](../resources/js/workspace/FloatingNotice.vue) para comunicar resultados sem deslocar o conteúdo. Sucessos e avisos (`warning`, com triângulo âmbar) ficam centralizados no alto da tela, inclusive em diálogos. O usuário pode fechá-los ou aguardar 4,5 segundos. Erros permanecem até o usuário fechar a notificação ou corrigir o problema. Se a abertura falhar sem conteúdo disponível, a área vazia oferece uma nova tentativa.

Alinhe grupos de ações à direita. Nas configurações, use `.action-row` para as ações do painel. Os rodapés das janelas e dos diálogos seguem o mesmo [padrão de alinhamento](../resources/css/settings.css).

## Como criar uma tela

Os [tokens](../public/design-system/tokens.css) concentram a paleta, as medidas de referência e os fatores de escala do RinosOne. Os [temas](../public/design-system/themes.css) associam as cores à função de cada elemento. No tema claro, a superfície branca e o fundo cinza vêm dos protótipos do MadHive. O amarelo da marca é fixo. Para texto sobre fundos claros, `--accent` usa um tom mais escuro, enquanto `--primary` mantém o botão amarelo e `--on-primary` define o texto do botão.

Use os papéis de cor e as medidas compartilhadas no CSS do componente. Por exemplo, um cartão que respeita os três ajustes pode usar estas regras.

```css
.card {
  color: var(--text);
  background: var(--paper);
  border: 1px solid var(--line);
  border-radius: var(--radius-md);
  padding: var(--space-4);
  font-size: var(--font-size-base);
}
```

| Ajuste | Menor | Padrão | Maior | Uso |
| --- | ---: | ---: | ---: | --- |
| Fonte | 87,5% | 100% | 112,5% | Texto e títulos |
| Espaçamento | 80% | 100% | 125% | Margens, intervalos e preenchimento |
| Ícones e controles | 90% | 100% | 112,5% | Dimensões de controles e elementos gráficos |

O terceiro ajuste também escala o desenho dos ícones em 76%, 100% ou 128%. O CSS global já aplica esse fator aos ícones Lucide. Para SVGs próprios, use `--icon-size`. Preserve a área de toque mesmo ao reduzir o desenho.

Para verificar uma nova tela, combine fonte maior, espaçamento amplo e controles maiores em uma janela estreita. Confira a navegação por teclado, o contraste nos dois temas e o retorno ao padrão. Os [testes de preferências](../tests/Unit/appearance.test.mjs) cobrem restauração, troca de tema pelo sistema, sincronização e armazenamento indisponível.
