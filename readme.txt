=== Orações – Vatican News ===
Contributors: Grupo Perussi
Tags: orações, liturgia das horas, laudes, vésperas, completas, vatican news
Requires at least: 5.8
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Exibe as Orações das Horas com áudio e as demais orações com texto completo, direto do Vatican News em português — sem banners, sem barra de rádio e sem promoções.

== Description ==

O plugin reproduz o modelo da página de Orações do Vatican News (https://www.vaticannews.va/pt/oracoes.html), trazendo só o conteúdo das orações:

* **Orações das Horas** — Laudes, Vesperae e Completorium, em latim, com player de áudio, duração e horário de publicação convertido para Brasília. Fonte: o feed oficial Liturgia Horarum.
* **Todas as Orações** — as 26 orações da página de origem, em grade alfabética, com filtro por nome. Clicando numa oração, abre o texto completo, com navegação para a oração anterior e sucessiva.

**Importante:** as Orações das Horas não são publicadas de hora em hora. O Vaticano publica 3 por dia (Laudes pela manhã, Vesperae à tarde e Completorium à noite), e o feed oficial traz sempre só os 3 áudios mais recentes, sem arquivo de dias anteriores. O plugin verifica o feed a cada 30 minutos (ajustável em Configurações > Orações). As demais orações são só texto, sem áudio, na origem.

Desenvolvido por **Grupo Perussi — https://grupoperussi.cloud**

== Installation ==

1. No painel do WordPress, vá em Plugins > Adicionar novo > Enviar plugin.
2. Envie o arquivo ZIP e ative o plugin.
3. Crie ou edite uma página e cole o shortcode `[oracoes]`.
4. Opcional: ajuste as seções em Configurações > Orações.

== Frequently Asked Questions ==

= Como exibo em uma página? =
Cole `[oracoes]` no conteúdo da página.

= Como mostro uma oração direto? =
`[oracoes oracao="pai-nosso.html"]`

= Como mostro só as Horas ou só a lista? =
`[oracoes mostrar_oracoes="nao"]` ou `[oracoes mostrar_horas="nao"]`

= De onde vêm o áudio e os textos? =
Do Vatican News em português: o áudio das Horas vem do feed Liturgia Horarum, e os textos vêm das páginas de cada oração. Os banners de doação, a barra de rádio, a sidebar e os botões de compartilhar da origem não são exibidos.

== Changelog ==

= 1.0.2 =
* Removida da página a frase sobre a verificação do feed a cada 30 minutos.

= 1.0.1 =
* Correção no texto das orações: o plugin pegava todos os parágrafos da página, incluindo os títulos do rodapé ("Atividades do Papa", "A Nossa Fé", "Informações Úteis", "Outros sites", "Os nossos canais"). Agora só traz os parágrafos do conteúdo principal da oração.
* Cache dos textos renovado para aplicar a correção.

= 1.0.0 =
* Primeira versão: shortcode, widget, Orações das Horas com áudio (verificação a cada 30 min), lista das 26 orações com filtro, texto completo da oração, cache e página de configurações.
