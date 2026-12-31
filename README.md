# Portal da Transparência API

[![CI](https://github.com/bernardommedeiros/Portal-da-Transparencia-API/actions/workflows/ci.yml/badge.svg)](https://github.com/bernardommedeiros/Portal-da-Transparencia-API/actions/workflows/ci.yml)

API REST em Laravel para consulta e gestão de despesas públicas. É o backend do app [Portal da Transparência Mobile](https://github.com/bernardommedeiros/Portal-da-Transparencia-Mobile).

- **Consulta pública:** órgãos, fornecedores, despesas, comprovantes e totais, sem login.
- **Gestão autenticada:** criação, edição e exclusão exigem token (Laravel Sanctum).
- **CPF e CNPJ:** validação dos dígitos verificadores, incluindo o CNPJ alfanumérico.
- **Dados pessoais:** sem login, o CPF de um fornecedor aparece como `***.456.789-**` e não é encontrado pela busca. O CNPJ é sempre público.
- **Comprovantes:** PDF, JPG ou PNG de até 5 MB, com o tipo conferido pelo conteúdo do arquivo. As fotos são publicadas sem localização nem dados do aparelho.
- **Auditoria:** quem criou, editou ou excluiu cada registro, e o que mudou.
- **Documentação:** OpenAPI gerada do código e navegável com Scalar em `/docs/api` (especificação JSON em `/docs/api.json`).

**Stack:** PHP 8.3, Laravel 13, PostgreSQL 16, Pest, Larastan, Docker e GitHub Actions.

> Os dados de demonstração são fictícios, e os comprovantes que vêm com eles são recibos de exemplo, sem valor fiscal.

## Como rodar

```bash
git clone https://github.com/bernardommedeiros/Portal-da-Transparencia-API.git
cd Portal-da-Transparencia-API
```

Com a API no ar, suba o app pelo [README dele](https://github.com/bernardommedeiros/Portal-da-Transparencia-Mobile#-rodar-app-e-api-no-computador).

### Com Docker

```bash
docker compose up --build
```

A API sobe em `http://localhost:8000`, já com dados de demonstração. A senha do usuário gestor é gerada na primeira execução e aparece no log:

```bash
docker compose logs api
```

Se perder a senha, defina outra com a API no ar:

```bash
docker compose exec api php artisan gestor:definir gestor@example.com
```

### Sem Docker

Requer PHP 8.3 com `pdo_pgsql`, Composer e um PostgreSQL com o banco e o usuário descritos no `.env.example`. Para criar os dois, entre no `psql` como administrador e rode:

```sql
CREATE USER portal PASSWORD 'portal';
CREATE DATABASE portal_transparencia OWNER portal;
```

Depois, na pasta do projeto:

```bash
composer setup
```

```bash
php artisan db:seed
```

```bash
composer dev
```

O `db:seed` cria o gestor, 120 despesas e comprovantes de exemplo. Se o banco já tinha as despesas de demonstração sem comprovante, rode `php artisan demo:comprovantes`: ele só completa as que ninguém editou.

Para escolher a senha do gestor, defina `ADMIN_PASSWORD` no `.env` antes do `db:seed`. Para criar outro gestor ou redefinir uma senha esquecida:

```bash
php artisan gestor:definir gestor@example.com
```

## Produção

A imagem de produção fica em `docker/producao`; o `Dockerfile` da raiz é só para desenvolvimento. Para ensaiar a publicação no seu computador:

```bash
APP_KEY="base64:$(openssl rand -base64 32)" docker compose -f compose.producao.yaml up --build
```

O guia [Publicação da API](docs/PUBLICACAO.md) compara as hospedagens e traz o passo a passo.

## Testes

```bash
composer test
```

Os testes usam SQLite em memória. No CI, rodam em PostgreSQL, e a imagem de produção é construída e iniciada. O estilo de código é verificado com `composer lint`, e os tipos, com `composer analise`.

## Organização do código

| Pasta | Papel |
| :--- | :--- |
| `app/Http/Controllers` | Recebe a requisição e devolve a resposta, sem regra de negócio. |
| `app/Http/Requests` | Validação e filtros de cada rota. |
| `app/Http/Resources` | Os campos que a API publica. Uma coluna nova no banco só aparece se for incluída aqui. |
| `app/Services/Comprovantes.php` | Envio, troca e exclusão de arquivos, sempre em acordo com o banco. |
| `app/Models/Concerns` | `Pesquisavel` (busca) e `Auditavel` (histórico), usados pelos modelos. |
| `app/Exceptions/RespostasDeErro.php` | Todas as mensagens de erro, em português. |
| `app/Support` | Regras sem banco nem rota: documentos, textos, metadados de imagem, recibo de exemplo e quem tem login. |

## Endpoints

Todos sob `/api`. 🔒 exige o header `Authorization: Bearer <token>`. Os detalhes de cada campo estão em `/docs/api`.

| Método | Rota | Descrição |
| :--- | :--- | :--- |
| POST | `/login` | Recebe `email` e `password`, devolve o token |
| GET | `/me` 🔒 | Usuário autenticado |
| PUT | `/me/senha` 🔒 | `current_password` e `password` (10 a 72 caracteres); encerra as outras sessões |
| POST | `/logout` 🔒 | Invalida o token atual |
| GET | `/orgaos`, `/orgaos/{id}` | Lista completa e detalhe |
| GET | `/orgaos/paginado` | `page`, `per_page` (até 100), `search` |
| POST, PUT, DELETE | `/orgaos`, `/orgaos/{id}` 🔒 | `name`, `cor` (1 a 8, opcional) |
| GET | `/fornecedores`, `/fornecedores/{id}` | Lista completa e detalhe |
| GET | `/fornecedores/paginado` | `page`, `per_page`, `search` (nome ou documento) |
| POST, PUT, DELETE | `/fornecedores`, `/fornecedores/{id}` 🔒 | `name`, `document` |
| GET | `/despesas`, `/despesas/{id}` | Lista completa e detalhe |
| GET | `/despesas/paginado` | `page`, `per_page`, `ordem` (`recente`, `antiga`, `maior`, `menor`) e os [filtros](#busca-e-filtros) |
| POST, PUT, DELETE | `/despesas`, `/despesas/{id}` 🔒 | `orgao_id`, `fornecedor_id`, `descricao`, `valor`, `data_despesa` |
| GET | `/despesas/{id}/comprovante` | Arquivo do comprovante |
| POST, DELETE | `/despesas/{id}/comprovante` 🔒 | `file` (multipart) |
| GET | `/despesas/total` | Soma e quantidade de despesas |
| GET | `/despesas/total/orgao` | Total gasto por órgão |
| GET | `/despesas/total/fornecedor` | Total gasto por fornecedor |
| GET | `/despesas/total/mes` | Total gasto por mês (`mes` no formato `AAAA-MM`), só dos meses com despesa |
| GET | `/auditoria` 🔒 | `page`, `per_page`, `tipo` (`orgao`, `fornecedor`, `despesa`), `registro_id` |

### Busca e filtros

A lista paginada e os quatro totais aceitam `search`, `orgao_id`, `fornecedor_id`, `valor_min`, `valor_max`, `data_inicio`, `data_fim` (`AAAA-MM-DD`) e `comprovante` (`sim` ou `nao`). Os totais trazem `total` e `quantidade`.

`search` não diferencia acentos nem maiúsculas e exige todas as palavras, em qualquer ordem. Nas despesas, procura na descrição, no órgão e no nome ou documento do fornecedor. O CPF só entra na busca de quem tem login. Só as dez primeiras palavras contam.

### Regras

Cada órgão tem uma `cor` da paleta do app e um `motivo`, a forma do azulejo (0 a 7). Sem `cor`, a API usa a menos usada. O `motivo` é sorteado pela API entre os que ainda não aparecem naquela cor, e só muda se a troca de cor causar repetição.

`data_despesa` é o dia em que o gasto aconteceu, no formato `AAAA-MM-DD`. É obrigatória, não pode ser futura e define a ordem das listas e os totais por mês; `created_at` continua sendo só o momento do cadastro. As despesas que existiam antes desse campo receberam o dia do cadastro, no fuso de Brasília, e podem ser corrigidas pela edição.

As consultas trazem `ETag`: quem repete uma consulta que não mudou recebe `304`, sem baixar tudo de novo.

Erros trazem sempre `message` em português. Órgãos e fornecedores com despesas vinculadas não podem ser excluídos (`409`).
