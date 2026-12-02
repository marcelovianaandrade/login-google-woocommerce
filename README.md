# Login com Google para WooCommerce

Plugin para WordPress/WooCommerce que adiciona **login e cadastro com a conta Google** usando o Google Identity Services. O ID token é validado no próprio servidor, sem bibliotecas externas, e o cliente entra com um clique, sem criar senha.

**Autor:** Marcelo Andrade
**Licença:** GPL-2.0-or-later
**Requisitos:** WordPress 6.0+, PHP 7.4+ (com OpenSSL), site em HTTPS. WooCommerce 7.0+ é opcional.

## Recursos

### Onde o botão aparece

| Local | Como |
|---|---|
| Login do WordPress | `wp-login.php` ou o endereço renomeado (WPS Hide Login e similares) |
| Minha Conta (WooCommerce) | Topo dos cartões de login e cadastro, com o separador "ou entre com seu e-mail" |
| Checkout (WooCommerce) | Topo da página, para visitantes |
| Qualquer lugar | Shortcode `[lgw_google_login]` (Elementor, modais, páginas) |
| Todas as páginas | One Tap opcional (sugestão de login no canto da tela) |

O botão se ajusta à largura do cartão em que aparece, com folga nas laterais, até a **largura máxima** definida na tela do plugin (200 a 400 px, padrão 360).

### Contas

- **Cliente já cadastrado:** vinculado pelo e-mail (só e-mails verificados pelo Google). Depois do primeiro login, o vínculo usa o identificador fixo da conta Google (`sub`).
- **Cliente novo:** conta criada com a função `customer` (ou a função padrão do WordPress), nome, sobrenome e dados de cobrança preenchidos. Pode ser desligado.
- **Equipe:** administradores, editores e gerentes de loja não entram pelo Google (padrão ligado), por segurança.
- **Perfil do usuário:** mostra se a conta está vinculada e permite desvincular.
- Depois do login, o cliente volta para a página onde estava. Se não houver página registrada, vai para Minha Conta.

### Segurança

- Assinatura **RS256** conferida com as chaves públicas do Google (`googleapis.com/oauth2/v3/certs`), em cache conforme o `Cache-Control` e baixadas de novo quando o Google troca as chaves.
- Conferência de emissor (`iss`), público (`aud` = ID do cliente), expiração (`exp`) e `email_verified`.
- Proteção CSRF de dupla submissão do Google (`g_csrf_token`).
- O redirecionamento pós-login passa por `wp_validate_redirect` (só destinos do próprio site).
- Só o **ID do cliente** é usado. A chave secreta não é necessária e não deve ser guardada no site.

## Instalação

1. Baixe o `.zip` da [última release](../../releases/latest) e envie em **Plugins → Adicionar novo → Enviar plugin**.
2. Ative o plugin. O menu **Login com Google** aparece no painel.
3. No [Google Cloud](https://console.cloud.google.com/):
   1. Crie um projeto e configure a **tela de consentimento** (público **Externo**, nome do app, e-mail de suporte, links de política de privacidade e termos).
   2. Em **Clientes**, crie um **ID do cliente OAuth** do tipo **Aplicativo da Web**.
   3. Cadastre a **origem JavaScript** e o **URI de redirecionamento** exatamente como aparecem no quadro azul da tela do plugin.
   4. Em **Público-alvo**, adicione usuários de teste ou clique em **Publicar app**.
4. Na tela do plugin, cole o **ID do cliente**, marque **Ativar** e salve.
5. Exclua do cache (WP Rocket, servidor, Cloudflare) a página de login. As páginas com o botão podem ficar em cache normalmente.

> **Tela de login renomeada:** o URI de redirecionamento muda (ex.: `https://site.com/entrar/?action=lgw_google_login`). Use sempre o valor mostrado pelo plugin.

## Shortcode

```
[lgw_google_login]
```

Mostra o botão para visitantes. Para usuários logados, não mostra nada.

## Filtros e ações

| Hook | Tipo | Uso |
|---|---|---|
| `lgw_login_uri` | filtro | Alterar o endereço que recebe o retorno do Google |
| `lgw_redirect` | filtro | Destino após o login (`$url`, `$user`) |
| `lgw_new_user_role` | filtro | Função dos usuários criados pelo Google |
| `lgw_is_privileged` | filtro | Definir quais contas não podem entrar pelo Google (`$bloquear`, `$user`) |
| `lgw_user_created` | ação | Executada após criar uma conta (`$user_id`, `$claims`) |

```php
// Exemplo: mandar novos clientes para a loja após o login.
add_filter( 'lgw_redirect', function ( $url, $user ) {
	return wc_get_page_permalink( 'shop' );
}, 10, 2 );
```

## Estrutura

```
login-google-woocommerce/
├── login-google-woocommerce.php                 # cabeçalho do plugin e carregamento
├── assets/icon.svg                       # ícone do menu
├── includes/
│   ├── admin/class-lgw-admin.php      # tela de configurações, menu e perfil
│   ├── class-lgw-settings.php         # opções
│   ├── class-lgw-frontend.php         # botão, One Tap, shortcode e estilos
│   ├── class-lgw-login.php            # retorno do Google, contas e redirecionamento
│   └── class-lgw-token.php            # validação do ID token (RS256 + JWKS)
└── tests/test-token.php                  # testes da validação (não vai no .zip)
```

## Testes

```bash
php tests/test-token.php
```

Cobre token válido, público de outro cliente, token expirado, emissor inválido, chave desconhecida, `alg: none`, payload adulterado, JWT malformado e a conversão JWK → PEM.

## Observações

- **Login em duas etapas (2FA):** quem entra pelo Google não passa pelo 2FA de plugins de segurança.
- **Content Security Policy:** se o site usar CSP, libere `accounts.google.com`.
- **Servidor:** se o `wp-config.php` usar `WP_HTTP_BLOCK_EXTERNAL`, libere `www.googleapis.com` em `WP_ACCESSIBLE_HOSTS`.
- **Checkout:** CPF, telefone e endereço continuam sendo pedidos normalmente. O Google fornece apenas nome, e-mail e foto.

## Changelog

Veja a seção Changelog em [readme.txt](readme.txt).
