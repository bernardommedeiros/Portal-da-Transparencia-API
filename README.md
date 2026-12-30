# Portal da Transparência API

[![CI](https://github.com/bernardommedeiros/Portal-da-Transparencia-API/actions/workflows/ci.yml/badge.svg)](https://github.com/bernardommedeiros/Portal-da-Transparencia-API/actions/workflows/ci.yml)

API REST em Laravel para consulta e gestão de despesas públicas. É o backend do app [Portal da Transparência Mobile](https://github.com/bernardommedeiros/Portal-da-Transparencia-Mobile).

- **Consulta pública:** órgãos, fornecedores, despesas, comprovantes e totais, sem login.
- **Gestão autenticada:** criação, edição e exclusão exigem token (Laravel Sanctum).
- **CPF e CNPJ:** validação dos dígitos verificadores, incluindo o CNPJ alfanumérico.
- **Comprovantes:** PDF, JPG ou PNG de até 5 MB, com o tipo conferido pelo conteúdo do arquivo.

**Stack:** PHP 8.3, Laravel 13, PostgreSQL 16, Pest, Docker e GitHub Actions.

> Os dados de demonstração são fictícios.

## Como rodar

### Com Docker

```bash
docker compose up --build
```

A API sobe em `http://localhost:8000`, já com dados de demonstração. A senha do usuário gestor é gerada na primeira execução e aparece no log:

```bash
docker compose logs api
```

### Sem Docker

Requer PHP 8.3 com `pdo_pgsql`, Composer e um PostgreSQL com o banco e o usuário descritos no `.env.example`.

```bash
composer setup
```

```bash
php artisan db:seed
```

```bash
composer dev
```

Para escolher a senha do gestor, defina `ADMIN_PASSWORD` no `.env` antes do `db:seed`.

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

Os testes usam SQLite em memória. No CI, rodam em PostgreSQL, e a imagem de produção é construída e iniciada. O estilo de código é verificado com `composer lint`.

## Endpoints

Todos sob `/api`. 🔒 exige o header `Authorization: Bearer <token>`.

| Método | Rota | Descrição |
| :--- | :--- | :--- |
| POST | `/login` | Recebe `email` e `password`, devolve o token |
| GET | `/me` 🔒 | Usuário autenticado |
| POST | `/logout` 🔒 | Invalida o token atual |
| GET | `/orgaos`, `/orgaos/{id}` | Lista completa e detalhe |
| GET | `/orgaos/paginado` | `page`, `per_page` (até 100), `search` |
| POST, PUT, DELETE | `/orgaos`, `/orgaos/{id}` 🔒 | `name`, `cor` (1 a 8, opcional) |
| GET | `/fornecedores`, `/fornecedores/{id}` | Lista completa e detalhe |
| GET | `/fornecedores/paginado` | `page`, `per_page`, `search` (nome ou documento) |
| POST, PUT, DELETE | `/fornecedores`, `/fornecedores/{id}` 🔒 | `name`, `document` |
| GET | `/despesas`, `/despesas/{id}` | Lista completa e detalhe |
| GET | `/despesas/paginado` | `page`, `per_page`, `orgao_id`, `fornecedor_id`, `valor_min`, `valor_max` |
| POST, PUT, DELETE | `/despesas`, `/despesas/{id}` 🔒 | `orgao_id`, `fornecedor_id`, `descricao`, `valor`, `data_despesa` |
| GET | `/despesas/{id}/comprovante` | Arquivo do comprovante |
| POST, DELETE | `/despesas/{id}/comprovante` 🔒 | `file` (multipart) |
| GET | `/despesas/total/orgao` | Total gasto por órgão |
| GET | `/despesas/total/fornecedor` | Total gasto por fornecedor |
| GET | `/despesas/total/mes` | Total gasto por mês (`mes` no formato `AAAA-MM`), só dos meses com despesa |

Cada órgão tem uma `cor` da paleta do app e um `motivo`, a forma do azulejo (0 a 7). Sem `cor`, a API usa a menos usada. O `motivo` é sorteado pela API entre os que ainda não aparecem naquela cor, e só muda se a troca de cor causar repetição.

`data_despesa` é o dia em que o gasto aconteceu, no formato `AAAA-MM-DD`. É obrigatória, não pode ser futura e define a ordem das listas e os totais por mês; `created_at` continua sendo só o momento do cadastro. As despesas que existiam antes desse campo receberam o dia do cadastro, no fuso de Brasília, e podem ser corrigidas pela edição.

Erros trazem sempre `message` em português. Órgãos e fornecedores com despesas vinculadas não podem ser excluídos (`409`).
