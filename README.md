# TechShop

Loja virtual de peças de computador, desenvolvida como trabalho de conclusão do ensino médio técnico em Informática no CEDUP Abílio Paulo (2026).

Projeto feito em dupla. Davi Guilherme Crestani: back-end e parte do front-end.

## Telas

| Página inicial | Catálogo |
|---|---|
| ![Página inicial da TechShop](docs/inicio.png) | ![Catálogo de produtos com filtros](docs/catalogo.png) |

| Monte seu PC | Painel administrativo |
|---|---|
| ![Montador de PC](docs/montador.png) | ![Painel administrativo com dados fictícios](docs/admin.png) |

Os dados mostrados no painel são fictícios.

## Funcionalidades

- Catálogo, avaliações, carrinho, cupons e checkout com busca de endereço por CEP (ViaCEP)
- Pagamento por Pix **simulado**: nenhum valor é cobrado
- Montador de PC que verifica a compatibilidade das peças
- Login em duas etapas e recuperação de senha com código por e-mail
- Painel administrativo com pedidos, estoque, ofertas e relatórios
- Chat com assistente de IA (Google Gemini) e atendimento humano

## Tecnologias

PHP, JavaScript, MySQL/MariaDB, HTML, CSS, PHPMailer e API do Google Gemini.

## Como rodar

Requer XAMPP com PHP 8.1 ou mais novo e Composer.

1. Coloque o projeto em `C:\xampp\htdocs\techshop`.
2. Ligue o Apache e o MySQL.
3. No phpMyAdmin, importe `sql/projeto_tcc.sql`. **Atenção:** ele apaga e recria as tabelas do banco `projeto_tcc`.
4. Na pasta do projeto, rode `composer install`.
5. Acesse <http://localhost/techshop/>.

| Conta de demonstração | E-mail | Senha |
|---|---|---|
| Administrador | `admin@example.com` | `Admin@123` |
| Cliente | `cliente@example.com` | `Cliente@123` |

Essas contas são só para uso local. Troque as senhas antes de colocar o site no ar.

Sem e-mail configurado, o código de login fica salvo em `storage/emails/`: abra o arquivo `.html` no navegador.

### Opcional

- **E-mail real:** copie `config/email.local.example.php` para `config/email.local.php` e preencha.
- **Assistente de IA:** copie `config/gemini.local.example.php` para `config/gemini.local.php` e coloque sua chave.

Esses dois arquivos guardam segredos e já estão no `.gitignore`.

## Testes

```
php tests/testes.php
```

Os testes usam o banco configurado em `config/database.php`.

## Imagens

As fotos dos produtos pertencem aos respectivos fabricantes e são usadas só para fins acadêmicos. As fontes estão em [MUDANCAS.md](MUDANCAS.md).

Mais detalhes em [LEIA-ME.txt](LEIA-ME.txt).
