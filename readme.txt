=== Login com Google para WooCommerce ===
Contributors: Marcelo Andrade
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 1.2.3
License: GPLv2 or later

Login e cadastro com a conta Google para WordPress e WooCommerce, sem dependências externas. O ID token é validado no servidor.

== Recursos ==

* Botão "Continuar com o Google" (Google Identity Services) no login do WordPress, na página Minha Conta (login e cadastro) e no topo do checkout.
* Shortcode [lgw_google_login] para qualquer página, modal ou construtor (Elementor e outros).
* One Tap opcional: sugestão de login no canto da tela.
* Validação do ID token no servidor: assinatura RS256 com as chaves públicas do Google (em cache), emissor, público (ID do cliente), expiração e e-mail verificado.
* Proteção CSRF de dupla submissão (g_csrf_token) do Google.
* Clientes existentes são vinculados pelo e-mail; novos cadastros viram clientes (função "customer") com nome e e-mail preenchidos.
* Contas da equipe (administradores, editores, gerentes de loja) bloqueadas no login com Google por padrão.
* Funciona com a tela de login renomeada (WPS Hide Login e similares).
* Volta para a página onde o cliente estava após o login.
* Menu próprio no painel e opção de desvincular a conta Google no perfil do usuário.

== Instalação ==

1. Envie o .zip em Plugins > Adicionar novo > Enviar plugin e ative.
2. No Google Cloud, crie um ID do cliente OAuth do tipo "Aplicativo da Web" e cadastre a origem e o URI de redirecionamento mostrados na tela do plugin.
3. Login com Google: cole o ID do cliente, marque "Ativar" e salve.
4. Exclua do cache a página de login (wp-login.php ou o endereço renomeado).

Logs (com WP_DEBUG_LOG ativo): wp-content/debug.log, prefixo [Login Google WooCommerce].

== Changelog ==

= 1.2.3 =
* Botão não é mais cortado na lateral direita (ex.: Firefox) nem fica alinhado à esquerda em sites com Elementor, que aplica largura 100% a todos os iframes.

= 1.2.2 =
* One Tap no Firefox (e outros navegadores sem FedCM): a sugestão de login não fica mais escondida atrás do cabeçalho fixo do tema. O plugin cria o próprio contêiner, acima de tudo na página.
* Nova opção "Distância do topo do One Tap" (padrão 100 px).

= 1.2.1 =
* Botão do Google se ajusta à largura do cartão onde aparece (antes tinha 320 px fixos e podia vazar ou ser cortado nas bordas).
* Nova opção "Largura máxima" do botão (200 a 400 px, padrão 360).

= 1.2.0 =
* Menu próprio no painel com ícone de pessoa e chave.
* Código organizado em classes (includes/) e testes da validação do token.

= 1.1.0 =
* Botão no topo dos cartões de login e cadastro do WooCommerce, com separador "ou entre com seu e-mail".
* No checkout, o botão não se repete dentro do login recolhível.

= 1.0.0 =
* Versão inicial.
