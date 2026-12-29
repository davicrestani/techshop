# O que mudou na TechShop

Este arquivo lista as correções e as novidades em relação à versão anterior. Ele pode servir de apoio para o capítulo de desenvolvimento e para a apresentação.

## Versão final (o que vale hoje)

> **O Mercado Pago foi removido.** A loja não usa nenhuma API de pagamento: o Pix é **simulado** e aprovado na hora
> (`PAGAMENTO_SIMULADO = true` em `config/loja.php`; regras em `config/pagamento.php`). Cartão aparece como
> "Em desenvolvimento" e o boleto não é oferecido. Saíram os arquivos da integração (`config/mercadopago.php`,
> `mp-webhook.php`, `dados-pagamento.php`, `js/pedido.js`, os testes do Mercado Pago) e as 7 colunas dela na
> tabela `finalizar_pedido`. Tudo o que este arquivo fala de Mercado Pago, mais abaixo, é histórico.

| Parte | O que mudou |
|---|---|
| Login e cadastro | Tela nova em duas colunas, abas Entrar/Criar conta, mostrar senha, aviso de Caps Lock, medidor de força da senha. **Verificação em duas etapas:** depois da senha, o login pede um código de 6 dígitos enviado por e-mail, com a opção "Confiar neste navegador por 30 dias". |
| Pagamento | Pix simulado aprovado na hora: o pedido já chega ao admin como "Pago" (Pedidos > "A enviar"). |
| Painel admin | Visual novo (menu com ícones e contadores), "Precisa da sua atenção", comparação com o mês passado, estoque rápido (− / +), ficha do cliente, linha do tempo e impressão do pedido, envio de várias fotos de uma vez. |
| Minha conta | Visual novo com abas, pedido em andamento com previsão de entrega, fotos nos pedidos, "Comprar novamente", aba Avaliações, endereço salvo, troca de senha com medidor de força. |
| Monte seu PC | As peças entram no carrinho agrupadas num "PC montado" (abre e fecha). "Copiar resumo" copia um texto com as peças, os preços e o total. |
| Fotos | 41 produtos com foto real (800×800, fundo branco, `img/catalogo/*.jpg`); o Ryzen 5 5600 mantém a ilustração (não há foto oficial do modelo exato). Fontes na seção "Fotos dos produtos". |
| Chat de atendimento | Botão flutuante arrastável que gruda nas bordas, em todas as páginas; o admin responde em "Atendimento". **Assistente de IA (Google Gemini):** com a chave configurada, a IA atende primeiro com os dados reais da loja e passa para o atendente humano quando precisa. |
| Banco | Um arquivo só (`sql/projeto_tcc.sql`) cria tudo. |
| Confirmações | As perguntas "Tem certeza?" (sair do painel, excluir produto/cupom/fornecedor, tirar da oferta, confirmar pagamento, cancelar pedido, remover montagem do carrinho) usam uma janela própria no visual da loja (`js/confirmar.js` + estilos em `styles/common.css`), no lugar da caixa "localhost diz" do navegador. Vermelha para ações que apagam ou cancelam, azul para confirmar e laranja para avisos; o foco começa em "Voltar", e Esc ou clique fora cancelam. |

## Testes automatizados: só em PHP

- Os testes em JavaScript que dependiam do **Node.js** e do **Playwright** (`tests/pc-builder.test.js`, `tests/paginas.test.js` e `tests/e2e.test.js`) foram removidos, junto com a linha `module.exports` de `js/pc-builder.js`, que só existia para eles. Os testes automatizados agora são só em PHP: `php tests/testes.php` (30 testes de regras de negócio, usa o PHP do XAMPP). As menções a esses testes mais abaixo neste arquivo são históricas.

## Fotos dos produtos

- As ilustrações foram trocadas por **fotos reais** de 41 produtos, padronizadas em 800×800 px com fundo branco (`img/catalogo/NN-*.jpg`). O produto 1 (Ryzen 5 5600) mantém a ilustração, porque não há foto oficial do modelo exato (só do 5600X). As ilustrações originais estão guardadas fora do projeto.
- Itens que eram genéricos ganharam um modelo real, com as mesmas regras do Monte seu PC (soquete, memória e formato): por exemplo, "Gabinete Compacto mATX" virou **Redragon Wideload Mini Lite mATX** e "Cooler para CPU 120mm" virou **DeepCool AK400**. A placa "MSI B660 Tomahawk" virou **ASUS Prime B660-Plus D4** (ATX, DDR4, LGA1700), porque o site da MSI não libera as imagens. Pedidos antigos mantêm os nomes da época (RN28).
- As imagens pertencem aos fabricantes; são usadas só para fins acadêmicos nesta loja de demonstração. Fonte de cada uma:

| Produto | Site | Página de origem |
|---|---|---|
| 2 | kabum.com.br | https://www.kabum.com.br/produto/523516 |
| 3 | amd.com | https://www.amd.com/en/products/processors/desktops/ryzen/5000-series/amd-ryzen-7-5800x.html |
| 4 | kabum.com.br | https://www.kabum.com.br/produto/422164 |
| 5 | kabum.com.br | https://www.kabum.com.br/produto/1087934 |
| 6 | kabum.com.br | https://www.kabum.com.br/produto/270886 |
| 7 | asus.com | https://www.asus.com/motherboards-components/motherboards/prime/prime-b450m-a-ii/ |
| 8 | kabum.com.br | https://www.kabum.com.br/produto/1063634 |
| 9 | asrock.com | https://www.asrock.com/mb/AMD/B550M-ITXac/index.asp |
| 10 | kabum.com.br | https://www.kabum.com.br/produto/1055329 |
| 11 | asus.com | https://www.asus.com/motherboards-components/motherboards/prime/prime-b660-plus-d4/ |
| 12 | kabum.com.br | https://www.kabum.com.br/produto/442399 |
| 13 | kabum.com.br | https://www.kabum.com.br/produto/313833 |
| 14 | kabum.com.br | https://www.kabum.com.br/produto/1085728 |
| 15 | kabum.com.br | https://www.kabum.com.br/produto/1055131 |
| 16 | kabum.com.br | https://www.kabum.com.br/produto/349654 |
| 17 | kabum.com.br | https://www.kabum.com.br/produto/616568 |
| 18 | amd.com | https://www.amd.com/en/products/graphics/desktops/radeon/6000-series/amd-radeon-rx-6600.html |
| 19 | asus.com | https://www.asus.com/motherboards-components/graphics-cards/dual/dual-rtx4060-o8g/ |
| 20 | kabum.com.br | https://www.kabum.com.br/produto/217261 |
| 21 | asus.com | https://www.asus.com/motherboards-components/graphics-cards/dual/dual-rtx4070-12g/ |
| 22 | amd.com | https://www.amd.com/en/products/graphics/desktops/radeon/7000-series/amd-radeon-rx-7800-xt.html |
| 23 | kingston.com | https://www.kingston.com/en/ssd/nv2-nvme-pcie-ssd |
| 24 | kingston.com | https://www.kingston.com/en/ssd/nv2-nvme-pcie-ssd |
| 25 | kingston.com | https://www.kingston.com/en/ssd/nv2-nvme-pcie-ssd |
| 26 | kabum.com.br | https://www.kabum.com.br/produto/780574 |
| 27 | kabum.com.br | https://www.kabum.com.br/produto/543513 |
| 28 | kabum.com.br | https://www.kabum.com.br/produto/543512 |
| 29 | kabum.com.br | https://www.kabum.com.br/produto/691266 |
| 30 | kabum.com.br | https://www.kabum.com.br/produto/708318 |
| 31 | kabum.com.br | https://www.kabum.com.br/produto/999186 |
| 32 | kabum.com.br | https://www.kabum.com.br/produto/484316 |
| 33 | kabum.com.br | https://www.kabum.com.br/produto/939824 |
| 34 | kabum.com.br | https://www.kabum.com.br/produto/172268 |
| 35 | kabum.com.br | https://www.kabum.com.br/produto/460434 |
| 36 | kabum.com.br | https://www.kabum.com.br/produto/519474 |
| 37 | kabum.com.br | https://www.kabum.com.br/produto/644868 |
| 38 | kabum.com.br | https://www.kabum.com.br/produto/713377 |
| 39 | kabum.com.br | https://www.kabum.com.br/produto/1049888 |
| 40 | kabum.com.br | https://www.kabum.com.br/produto/112948 |
| 41 | kabum.com.br | https://www.kabum.com.br/produto/461160 |
| 42 | kabum.com.br | https://www.kabum.com.br/produto/1072265 |

## Assistente de IA no chat (Google Gemini)

- **Como funciona:** com `config/gemini.local.php` configurado, a conversa nova começa com `atendimento = 'ia'`. A mensagem do cliente aparece na hora; o navegador pede a resposta da IA em seguida (`dados-chat.php`, `acao: 'responder'`) e mostra "digitando…" enquanto espera.
- **Contexto real:** a cada resposta, o Gemini recebe o catálogo ativo (preço, oferta, estoque, especificações e link), o frete, a forma de pagamento, o Monte seu PC e, para cliente logado, os 5 pedidos mais recentes (itens, total, situação e rastreio). CPF, telefone, endereço e senha nunca são enviados. A conversa é mandada com `store: false`.
- **Passa para humano** (`atendimento = 'humano'`, a IA para de responder): botão "Falar com um atendente"; decisão da própria IA (resposta em JSON `{resposta, transferir}`, pedida com `response_format`); qualquer erro da API (o erro vai para o log do PHP e o cliente recebe a mensagem de transferência). No painel: "Assumir conversa" / "Devolver para a IA", e responder também assume.
- **API:** Interactions API (`POST https://generativelanguage.googleapis.com/v1beta/interactions`, cabeçalho `x-goog-api-key`), modelo padrão `gemini-3.5-flash-lite`, configurável.
- **Resiliência:** em erro temporário do Google (503 "alta demanda", 429, 500) tenta de novo uma vez e depois usa o modelo reserva `gemini-3.8-flash`; só então transfere para o atendente.
- **Formatação:** a IA responde com uma frase curta e no máximo 3 produtos, um por linha (`• Nome — R$ preço — produto.php?id=N`); no chat, os endereços internos da loja viram links ("ver produto", "catálogo", "Monte seu PC"...). Só uma lista fixa de páginas da loja vira link, montado com nós de texto (sem HTML da mensagem).
- **Banco:** `chat_conversas.atendimento` (`ia`/`humano`) e o autor `ia` em `chat_mensagens`. Bancos antigos são atualizados sozinhos por `chat_preparar_tabelas()`.
- **Arquivos:** `config/ia.php` (novo), `config/gemini.local.example.php` (novo), `tests/testar-gemini.php` (novo), `dados-chat.php`, `dados-admin.php`, `config/chat.php`, `js/chat.js`, `js/admin.js`, `admin.php`, `styles/chat.css`, `styles/admin.css`, `institucional.php` (política de privacidade).
- **Testes:** 3 testes novos em `tests/testes.php` (leitura da resposta nos dois formatos da API, JSON com e sem crases, e o contexto sem dados sensíveis).

## 1. Bugs corrigidos

| Antes | Agora |
|---|---|
| A página inicial não mostrava nenhum produto: o HTML das seções "Ofertas" e "Destaques" tinha sumido e o JavaScript procurava elementos que não existiam. | A home tem uma oferta em destaque, "Ofertas da semana" e "Destaques" com filtro (Hardware, Monitores, Periféricos), tudo vindo do banco. |
| Links quebrados: "Hardware", "Ofertas" e "Continuar comprando" apontavam para `#produtos` e `#ofertas`, que não existiam. A busca do carrinho não fazia nada. | Um só cabeçalho (`partials/header.php`) em todas as páginas, com busca e links funcionando. |
| O frete no carrinho estava fixo em R$ 29 no JavaScript. | O frete vem de `config/frete.php` (PAC e SEDEX, com prazo). |
| O ticket médio dividia o faturamento (só pedidos pagos) por **todos** os pedidos. | Faturamento ÷ pedidos **pagos**. |
| O admin via o mesmo texto fixo como pagamento e podia marcar como "Enviado" um pedido não pago. | A coluna mostra o status real (Pago, Aguardando, Cancelado, Expirado…) e a forma escolhida (Pix ou boleto). Só pedidos pagos podem ser preparados ou enviados, e "Enviado" exige o código de rastreio. |
| O select de categorias do admin tinha duplicatas ("CPU" e "Processadores", "GPU" e "Placa de vídeo"). | A lista vem de `config/categorias.php`, e o script de atualização padroniza as categorias antigas do banco. |
| O pagamento aprovado apagava o carrinho **inteiro**, até itens adicionados depois. | Ao finalizar o pedido saem só os itens e as quantidades que foram comprados. |
| Pedidos não pagos nunca expiravam e o estoque só baixava depois do pagamento: duas pessoas podiam comprar a última unidade. | O estoque é **reservado** ao finalizar o pedido. O pedido não pago expira em 72 horas (ou pode ser cancelado) e devolve o estoque. Um pagamento confirmado depois de expirar ainda é aceito. |
| "Pedidos registrados" na Minha conta nunca passava de 10. | Mostra todos os pedidos. |
| No Monte seu PC, o destaque das peças incompatíveis era um código vazio. | As peças com problema ficam vermelhas e as opções incompatíveis aparecem com ⚠ dentro dos selects. |
| A imagem do produto de exemplo não existia. | Produto sem foto mostra um desenho da categoria (`img/categorias/`). |
| O LEIA-ME dizia que as senhas eram MD5 de "123", mas eram de "1234". | Banco novo com contas documentadas (ver LEIA-ME). |
| O código 419 (CSRF) virava erro 500 no Apache. | Usa 403, que é o código HTTP padrão. |

## 2. Segurança

- **XSS no Monte seu PC**: o nome da peça era inserido com `innerHTML`. Agora todo texto vindo do banco é inserido com `textContent` ou escapado.
- **CSRF**: toda requisição que altera dados exige o cabeçalho `X-CSRF-Token`, cujo token vem de uma `<meta>` na página. Os endpoints só aceitam corpo em JSON (antes aceitavam `$_POST`, o que permitia formulários de outros sites).
- **Cookie de sessão** com `HttpOnly`, `SameSite=Lax` e `Secure` quando há HTTPS, além de `use_strict_mode`.
- **Limite de tentativas de login**: 5 erros por conta (ou 20 por IP) em 15 minutos, contra força bruta.
- **Esqueci minha senha por código** enviado por e-mail: veja a seção 6.
- **Senhas** com pelo menos 8 caracteres, letras e números. Senhas MD5 antigas viram bcrypt no primeiro login.
- **Dados de cartão**: as colunas `numCartao`, `cvv` etc. foram removidas (o PCI-DSS proíbe guardar o CVV). A loja aceita só Pix e boleto e não pede dados de cartão.
- **Upload de imagem**: só para o admin, com no máximo 2 MB. O conteúdo real do arquivo é conferido (`finfo` e `getimagesize`), o nome é aleatório e a pasta `img/produtos` não executa PHP.
- **.htaccess**: bloqueia `config/`, `sql/`, `vendor/`, `storage/`, `tests/` e os arquivos `_*.php`, e envia cabeçalhos de segurança (`X-Frame-Options`, `nosniff`...).
- **Redirecionamento após o login** só para páginas internas, o que evita *open redirect*.
- O total do pedido é sempre calculado no servidor, com os preços do banco (nunca com valores enviados pelo navegador).

## 3. Banco de dados

- **Um único** `sql/projeto_tcc.sql` para instalação nova, com dados fictícios (o dump antigo tinha e-mail e hash de senha reais).
- **O histórico de vendas fica preservado**: antes, apagar um usuário ou carrinho apagava os pedidos (`ON DELETE CASCADE`). Agora é `RESTRICT`/`SET NULL`. Produtos já vendidos são **arquivados** (somem da loja), não apagados.
- Novas tabelas: `cupons`, `avaliacoes`, `login_tentativas` e `codigos_verificacao`.
- Novas colunas: `subtotal`, `desconto`, `cupom`, `codigo_rastreio` e `atualizado_em` (pedidos); `ativo` e `criado_em` (produtos); `criado_em` (usuários).
- `CHECK` de preço e estoque não negativos, índices nas consultas mais usadas e `UNIQUE` em carrinho/produto.
- O site não roda mais `CREATE TABLE` / `ALTER TABLE` a cada requisição: a estrutura fica só nos arquivos SQL.

## 4. Funcionalidades novas

**Loja**
- Página do produto (`produto.php?id=`), com especificações, avaliações, quantidade e produtos relacionados.
- Avaliações com estrelas, permitidas só para quem comprou e pagou o produto. A nota média aparece nos cards.
- Cupons de desconto no carrinho (percentual ou valor fixo, com mínimo, validade e limite de usos).
- Checkout com CEP automático (ViaCEP), máscaras, validação de CPF (dígitos verificadores) e escolha de PAC ou SEDEX com prazo. O formulário vem preenchido com o endereço do último pedido.
- Minha conta: lista de pedidos com detalhe (itens, endereço, linha do tempo Pago → Em preparação → Enviado → Entregue e link de rastreio), editar nome e trocar senha.
- E-mails de "pedido recebido" e "pagamento confirmado". Sem SMTP, eles ficam salvos em `storage/emails/` para mostrar na apresentação.
- Páginas institucionais (Sobre, Privacidade/LGPD, Termos, Ajuda, Trocas) e página 404.
- Ordenação "Mais bem avaliados", busca por várias palavras e voltar à página anterior depois do login.

**Monte seu PC**
- Regras de soquete, tipo de memória (DDR4/DDR5), formato (ATX ⊃ mATX ⊃ Mini-ITX) e potência da fonte (consumo × 1,25, usando a potência real da placa-mãe).
- Sugere a fonte mais barata que atende a montagem, com botão "Usar esta fonte".
- Aviso de vídeo integrado quando não há placa de vídeo.
- Link compartilhável (`monte-seu-pc.php?cpu=1&motherboard=8...`), que abre a mesma montagem.
- "Adicionar ao carrinho" numa única requisição: todas as peças entram, ou nenhuma.

**Painel admin**
- Detalhe do pedido (cliente, endereço, itens, cupom), andamento e código de rastreio.
- Impressão das seções Relatórios e Pedidos (botão "Imprimir": só a seção, com cabeçalho, data e filtro em uso). A exportação em CSV e o resumo em TXT foram removidos.
- Gráficos: faturamento por mês (6 meses), faturamento por categoria e produtos mais vendidos, além do uso de cupons. Tudo em HTML/CSS, sem bibliotecas, com tooltip e tabela de dados.
- Gerenciamento de cupons (criar, ativar/desativar, excluir).
- Upload da foto do produto com prévia, campo "ativo" e filtro de produtos arquivados.
- Clientes com data de cadastro, pedidos pagos, total gasto e último pedido.

## 5. Qualidade do código e infraestrutura

- `partials/head.php`, `header.php` e `footer.php` substituem cabeçalhos e rodapés copiados em cada página.
- O CSS e o JS que estavam escritos numa linha só dentro de `minha-conta.php` e `finalizar-compra.php` foram para arquivos próprios e formatados (`styles/conta.css`, `styles/checkout.css`, `js/conta.js`, `js/checkout.js`, `js/carrinho.js`...).
- Os estilos compartilhados (cabeçalho, rodapé, cards) foram para `common.css`. Antes só a home tinha esses estilos.
- Regras de negócio separadas por arquivo em `config/` (pedidos, cupons, validação, e-mail).
- **Testes automatizados** (versão desta época; hoje só os testes em PHP continuam no projeto): 18 testes de regras em PHP, 10 do Monte seu PC e um teste completo no navegador, que cobre cadastro → carrinho → cupom → checkout → pagamento → avaliação → admin.
- Acessibilidade: link "pular para o conteúdo", `aria-label` nos ícones, mensagens com `role="status"`, contraste corrigido na tela de login, respeito a `prefers-reduced-motion` e menu mobile com busca.

## 6. Esqueci minha senha por código no e-mail

- A pessoa informa o e-mail, recebe um código de 6 dígitos, digita o código + a nova senha e já entra na conta.
- O código é gerado com `random_int`, e no banco fica só o hash (`password_hash`), como numa senha.
- Vale 10 minutos, aceita 5 erros e só pode ser usado uma vez. Pedir um novo invalida o anterior.
- É preciso esperar 60 segundos para reenviar e são no máximo 6 códigos por hora por conta (evita spam).
- A resposta é a mesma exista ou não a conta (ninguém descobre quais e-mails são clientes), e o e-mail aparece mascarado na tela (`de••••@gmail.com`).
- **Envio do e-mail:** pelo Gmail (SMTP com "senha de app", via PHPMailer), configurado em `config/email.local.php`. Sem configuração, o e-mail é salvo em `storage/emails/` e a tela mostra um aviso de "modo de teste".
- **Contas:** administrador `admin@example.com` / `Admin@123` e um único cliente, `cliente@example.com` / `Cliente@123`.
- **Arquivos:** `config/verificacao.php`, `auth-esqueci.php`, `auth-reenviar.php`, `auth-redefinir.php`, `esqueci-senha.php` e `js/codigo.js`.

> **Verificação em duas etapas (versão final):** depois de acertar a senha, a pessoa ainda **não** está logada: o login
> envia um código de 6 dígitos para o e-mail da conta e só entra quem digitar o código (`LOGIN_DUAS_ETAPAS = true` em
> `config/loja.php`; `false` volta ao login só com senha). Usa o mesmo código do "esqueci minha senha" (mesmas regras:
> hash no banco, 10 minutos, 5 erros, 60 s para reenviar, 6 por hora), com a finalidade `login` na tabela
> `codigos_verificacao`. O login pendente vale 15 minutos (`LOGIN_PENDENTE_MINUTOS`). Vale para clientes e admin; o
> cadastro e o "esqueci minha senha" entram direto (quem cria a conta ou usa o código de senha já provou o e-mail).
> Arquivos: `auth-login.php` (1ª etapa), `auth-verificar-login.php` (2ª etapa), `auth-reenviar.php`, `login.php` e
> `js/login.js`. Banco antigo: `ALTER TABLE codigos_verificacao MODIFY finalidade ENUM('senha','login') NOT NULL DEFAULT 'senha';`
>
> **Confiar neste navegador por 30 dias:** na tela do código há a opção "Confiar neste navegador por 30 dias"
> (`CONFIAR_DIAS` em `config/loja.php`). Marcada, o navegador recebe um cookie `httponly` com um token aleatório e o
> banco guarda só o SHA-256 dele na tabela nova `dispositivos_confiaveis`. Nesse navegador, durante 30 dias, o login
> pede só e-mail e senha (a senha continua obrigatória). O token só vale para a conta que o criou, e **trocar a senha**
> (em Minha conta ou no "Esqueci minha senha") apaga todos os navegadores confiáveis da conta. Banco antigo: rode o
> `CREATE TABLE dispositivos_confiaveis` que está em `sql/projeto_tcc.sql`.
>
> A versão 2 também tinha **verificação em duas etapas** (código no login, código no cadastro e "confiar neste navegador"). Ela foi **removida na versão 4**: o login voltou a ser só e-mail e senha. Saíram `verificar-codigo.php`, `auth-verificar.php`, a tabela `dispositivos_confiaveis` e a coluna `usuarios.email_verificado`.

## 7. Sem API de pagamento (versão 3)

> A integração com o Mercado Pago **voltou na seção 11**, de forma opcional. Sem credenciais, a loja continua funcionando como descrito aqui.

A integração com o Mercado Pago foi **removida por completo**: SDK (`mercadopago/dx-php` no Composer), `config/mercadopago.php`, `mp-checkout.php`, `mp-webhook.php`, `pagamento-retorno.php`, `pagamento-simulado.php` e as colunas `mp_preference_id` e `mp_payment_id`.

**Como a compra funciona agora**
1. No checkout, o cliente escolhe a entrega (PAC/SEDEX) e o pagamento (**Pix ou boleto**) e clica em **Finalizar pedido** (`dados-pedido.php`).
2. O pedido é criado como **Aguardando pagamento**: o estoque fica reservado, os itens saem do carrinho e o cliente vê a tela `pedido-confirmado.php` e recebe o e-mail "Pedido recebido". A tela avisa que é uma loja de demonstração e que nada é cobrado.
3. O **administrador confirma o pagamento** no painel (Pedidos → "Confirmar pagamento"), pela função `pedido_confirmar_pagamento()` em `config/pedidos.php`. O pedido vira **Pago**, o cupom conta um uso e o cliente recebe o e-mail "Pagamento confirmado". A partir daí seguem o andamento (Em preparação → Enviado com rastreio → Entregue), os relatórios e as avaliações.
4. Pedido não pago pode ser **cancelado pelo cliente** (em Minha conta) ou pelo admin, ou **expira em 72 horas**. Nos três casos o estoque volta.

**Banco:** `pagamento` guarda a forma escolhida (Pix/Boleto).

**Testes:** `tests/testes.php` tem testes de confirmação, cancelamento e confirmação depois de expirar (24 no total). O teste no navegador cobre o pedido, o cancelamento pelo cliente, a confirmação pelo admin e a avaliação depois do pagamento.

## 8. Correção: produtos não apareciam com cliente logado

O cabeçalho (`partials/header.php`) usava a variável `$q` para contar os itens do carrinho, e só fazia isso quando um cliente estava logado. Como o arquivo é incluído dentro da página, ele **sobrescrevia** o `$q` do catálogo (`produtos.php`), que guarda o texto da busca. O PHP parava com erro fatal e a lista de produtos não carregava.

**Correção:** a contagem foi para a função `ts_itens_no_carrinho()` em `_bootstrap.php`, e as variáveis dos arquivos de `partials/` passaram a começar com `$ts_`, para não colidir com as das páginas.

**Prevenção:** o novo `tests/paginas.test.js` abre todas as páginas como visitante, cliente e admin e falha se houver erro do PHP, erro HTTP 500 ou lista de produtos vazia. Ele detecta esse bug (foi verificado com o código antigo). O teste de compra também passou a abrir o catálogo e a busca com o cliente logado.

## 9. Gerenciar ofertas e a Oferta da semana no painel admin

Antes, o produto só entrava em oferta pelo campo "Preço antigo" do formulário de produto, e o destaque da página inicial era sempre a oferta de maior desconto. Agora o painel tem a seção **Ofertas**:
- **Colocar produto em oferta:** por porcentagem de desconto ou pelo preço da oferta, com prévia ("de R$ 749,90 por R$ 599,92 (-20%)"). O preço normal vai para `preco_antigo` e o da oferta para `preco`.
- **Editar a oferta:** o desconto é sempre calculado sobre o preço normal, então não "empilha" descontos.
- **Tirar da oferta:** o preço normal volta automaticamente.
- **⭐ Oferta da semana:** o administrador escolhe o produto do destaque da página inicial, ou deixa "automática" (maior desconto). Ela ganha um selo nos cards e na página do produto e não se repete em "Mais ofertas". Se o produto sair de oferta, esgotar ou for arquivado, a loja volta para a automática.
- **Validações no servidor:** o preço da oferta tem de ser menor que o normal, o desconto vai de 1% a 90%, só produto em oferta pode ser o da semana, e só o admin pode alterar (cliente e visitante recebem 403).

**Banco:** nova coluna `pecas.oferta_semana` (no `projeto_tcc.sql`).

**Arquivos:** `config/produtos.php` (`oferta_da_semana()`), `dados-admin.php` (ações `offers`, `offer-save`, `offer-remove`, `offer-week`), `dados-produtos.php` (`?semana=1`), `admin.php`, `js/admin.js`, `js/script.js` e `techshop-loja-virtual.php`.

**Testes:** o teste no navegador coloca um produto em oferta, escolhe como Oferta da semana, confere a página inicial, edita o preço, tira outro produto da oferta (o preço volta) e volta para "automática".

## 10. Correção: rodapé do menu do admin cortado

Com o item "Ofertas", o menu lateral do painel passou a ficar mais alto que telas com pouca altura (notebook, ou navegador com zoom), e "Voltar para a loja", "Sair da conta" e o nome do administrador ficavam cortados. Agora o menu fica mais compacto em telas baixas e, se ainda assim não couber, rola dentro dele mesmo (`styles/admin.css`).

## 11. Pagamento on-line com o Mercado Pago (Checkout Transparente)

A versão 3 tinha tirado a API de pagamento (seção 7). A integração voltou, agora pela **API de Orders** do Checkout Transparente, e **é opcional**: sem credenciais, a loja continua no modo manual da seção 7.

**Como a compra funciona com o Mercado Pago**
1. O checkout carrega o **MercadoPago.js** (`https://sdk.mercadopago.com/js/v2`) e o inicializa com a **Public Key** (`js/checkout.js`). O servidor usa o **Access Token**, que nunca vai para o navegador (`config/mercadopago.php`).
2. **Cartão:** ao escolher "Cartão de crédito", aparece o formulário do próprio Mercado Pago (**Card Payment Brick**), com bandeira, parcelas (até 12x) e banco emissor. Os campos do cartão ficam em iframes do Mercado Pago, que devolvem um **token** de uso único. Só o token, a bandeira, as parcelas e o tipo (crédito/débito) chegam a `dados-pedido.php`.
3. `dados-pedido.php` cria o pedido e reserva o estoque como antes e, em seguida, cria a order (`POST /v1/orders`) com o **total calculado no servidor**:
   - cartão **aprovado** → o pedido vira **Pago** na hora (`pedido_confirmar_pagamento()`, que envia o e-mail);
   - cartão **recusado** → o pedido é encerrado, o estoque volta e **os itens e o cupom voltam para o carrinho**. A tela mostra o motivo em português (`mp_mensagem_recusa()`) e pede o cartão de novo;
   - **Pix** → a tela do pedido mostra o **QR Code** e o **copia e cola** e se atualiza sozinha a cada 5 segundos (`js/pedido.js` + `dados-pagamento.php`). Se a geração falhar, há um botão "Gerar código Pix".
4. A confirmação do Pix chega pelo **webhook** (`mp-webhook.php`). Como o webhook não chega ao localhost, a loja também **consulta** a order ao abrir a tela do pedido, a "Minha conta" e a lista de pedidos do admin (`mp_sincronizar_pendentes()`).
5. Ao **cancelar** um pedido (cliente ou admin), a loja confere antes se o Pix não acabou de ser pago e cancela a cobrança no Mercado Pago (`mp_antes_de_cancelar()`).

**Ambiente de teste e painel admin**
- Com `modo_teste`, a order vai com o comprador `test@testuser.com` (o único aceito pelo Mercado Pago com credenciais de teste) e o Pix vai com o nome `APRO`, que faz o Mercado Pago aprovar o Pix de teste sozinho. Assim a demonstração mostra o fluxo completo, sem pagar nada.
- A lista de pedidos do admin se atualiza sozinha a cada 10 segundos enquanto houver pedido aguardando pagamento, e avisa "Pedido #TS-.. pago!" quando o Mercado Pago confirma.

**Segurança**
- Número e CVV do cartão **nunca** passam pelo servidor da loja (só o token), então o banco continua sem dados de cartão.
- O valor cobrado é sempre o total do banco. Um pagamento só confirma o pedido se a order tiver a **referência** do pedido (`TS-<id>`) e o **mesmo valor**.
- O webhook é só um aviso: o status verdadeiro é sempre buscado na API com o Access Token, e a assinatura `x-signature` é conferida (HMAC-SHA256) quando o `webhook_secret` está configurado.
- **Idempotência** (`X-Idempotency-Key`): se a requisição for repetida por queda de conexão, o Mercado Pago não cobra duas vezes.
- Antes de cancelar no Mercado Pago a pedido do cliente, a loja confere que o pedido é dele.
- As credenciais ficam em `config/mercadopago.local.php` (agora no `.gitignore`).

**Banco:** novas colunas em `finalizar_pedido` (`mp_order_id`, `mp_payment_id`, `mp_status_detail`, `parcelas`, `pix_copia_cola`, `pix_qr_base64`, `pix_ticket_url`), já no `projeto_tcc.sql`. Para quem já tem o banco: `sql/atualizar-mercadopago.sql`. A forma de pagamento "Cartao" foi adicionada a `FORMAS_PAGAMENTO`.

**Textos da loja:** rodapé, página inicial, página do produto e política de privacidade mudam sozinhos conforme o modo (Pix e cartão com Mercado Pago; Pix e boleto sem ele).

**Testes:** `php tests/mercadopago.test.php` testa a integração sem banco e sem internet: monta as orders, converte os status, confere a assinatura do webhook e chama um servidor falso do Mercado Pago (aprovado, recusado, Pix e erro 500).

**Arquivos:** `config/mercadopago.php`, `config/mercadopago.local.example.php`, `dados-pedido.php`, `dados-pagamento.php`, `mp-webhook.php`, `finalizar-compra.php`, `pedido-confirmado.php`, `js/checkout.js`, `js/pedido.js`, `dados-conta.php`, `dados-admin.php`, `sql/atualizar-mercadopago.sql` e `tests/mercadopago.test.php`.
