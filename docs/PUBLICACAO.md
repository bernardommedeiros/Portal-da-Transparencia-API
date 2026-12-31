# Publicação da API

A API está publicada na Railway desde 31/12/2026. Este guia traz a hospedagem recomendada, o passo a passo e as conferências finais.

## Hospedagem recomendada: Railway, plano Free

Ela reúne API, PostgreSQL e armazenamento de arquivos num só projeto, sem mensalidade e sem cartão. A API dorme quando ninguém usa e acorda na próxima visita, o que serve bem a um portfólio.

Preços consultados em 30/12/2026, em dólares:

| Opção | Custo mensal | PostgreSQL | Comprovantes | Ponto fraco |
| :--- | :--- | :--- | :--- | :--- |
| **Railway Free** | US$ 0, com US$ 5 de uso incluídos | Incluído, até 0,5 GB | Bucket de até 10 GB | A API para se o uso passar de US$ 5 no mês. Não permite escolher a região. |
| Railway Hobby | US$ 5, com US$ 5 de uso incluídos | Incluído, até 5 GB | US$ 0,015 por GB | Pede cartão. É o próximo passo se a API não puder dormir. |
| Render Free + Neon Free | US$ 0 | Neon, 1 GB | Neon, 5 GB | Leva cerca de 1 minuto para acordar e exige duas contas. O PostgreSQL grátis da própria Render expira em 30 dias. |
| Laravel Cloud Starter | US$ 5, com US$ 5 de uso incluídos | Cobrado pelo uso | US$ 0,02 por GB | Tem mensalidade e não tem região no Brasil. |
| Fly.io | A partir de US$ 2,19 pela máquina de 256 MB | US$ 38, ou um serviço externo | Volume a US$ 0,15 por GB | Não tem plano grátis. |

Fontes: [Railway](https://docs.railway.com/pricing/free-plan), [Render](https://render.com/docs/free), [Neon](https://neon.com/pricing), [Laravel Cloud](https://laravel.com/cloud/docs/pricing) e [Fly.io](https://docs.fly.io/about/pricing). Confira de novo antes de publicar.

**Atenção ao período de teste.** Contas novas da Railway começam com 30 dias de teste e US$ 5 de crédito. Quando ele acaba, os serviços param: escolha o plano Free na página de planos e publique de novo. Faça isso logo, porque os dados do banco são apagados 30 dias depois do fim do crédito.

## Ensaio local

Sobe a imagem de produção com PostgreSQL e um armazenamento compatível com S3:

```bash
export APP_KEY="base64:$(openssl rand -base64 32)"
docker compose -f compose.producao.yaml up --build
```

A API responde em `http://localhost:8080/api/orgaos`. O gestor do ensaio é `gestor@example.com`, com a senha `ensaio-local`. Para apagar tudo depois, use `docker compose -f compose.producao.yaml down --volumes`.

## Passo a passo na Railway

1. Crie a conta em [railway.com](https://railway.com) com o GitHub e um projeto vazio.
2. No projeto, adicione um **PostgreSQL** e um **Bucket**.
3. Adicione um serviço a partir do repositório `Portal-da-Transparencia-API` e escolha a branch `dev`. A primeira tentativa pode falhar, porque faltam as variáveis.
4. Nas configurações do serviço, gere o domínio público na porta `8080` e defina `/up` como caminho de verificação (*healthcheck*).
5. Preencha as variáveis da tabela abaixo e publique.
6. Faça as [conferências](#conferências-depois-de-publicar).
7. Mude `CRIAR_DADOS_DEMO` para `false` e apague `ADMIN_PASSWORD` do painel.

| Variável | Valor na Railway |
| :--- | :--- |
| `RAILWAY_DOCKERFILE_PATH` | `docker/producao/Dockerfile` |
| `PORT` | `8080` |
| `APP_KEY` 🔑 | Resultado de `echo "base64:$(openssl rand -base64 32)"` |
| `APP_URL` | Endereço gerado no passo 4, com `https://` |
| `DB_URL` 🔑 | `${{Postgres.DATABASE_URL}}`, se o banco se chamar `Postgres` |
| `CORS_ALLOWED_ORIGINS` | Veja [Acesso do app](#acesso-do-app-cors) |
| `TRUSTED_PROXIES` | `*` |
| `FILESYSTEM_DISK` | `s3` |
| `AWS_BUCKET`, `AWS_ENDPOINT` | Aba *Credentials* do bucket |
| `AWS_DEFAULT_REGION` | `auto` |
| `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY` 🔑 | Aba *Credentials* do bucket |
| `AWS_USE_PATH_STYLE_ENDPOINT` | `false`, a menos que a aba *Credentials* indique *path-style* |
| `CRIAR_DADOS_DEMO` | `true` só na primeira vez; cria também os comprovantes de exemplo no bucket |
| `ADMIN_EMAIL`, `ADMIN_PASSWORD` 🔑 | Acesso do gestor, com uma senha forte |
| `ASSISTENTE_ATIVO`, `GEMINI_API_KEY` 🔑 | Opcionais. Veja [Assistente](#assistente) |

🔑 é secreta: fica só no painel, nunca no repositório. A lista completa, com as opcionais, está em [`.env.producao.example`](../.env.producao.example).

## Migrations

A API aplica as migrations sozinha sempre que inicia, e espera cerca de 30 segundos se o banco ainda estiver acordando. Se uma migration falhar, a versão nova não entra no ar.

Isso serve para uma única cópia da API. Com mais de uma, defina `MIGRAR_AO_INICIAR=false` e rode `php artisan migrate --force` uma vez por publicação.

Antes de uma migration que apague ou transforme dados, faça uma cópia do banco com `pg_dump`.

## Comprovantes

O disco da hospedagem é apagado a cada publicação, por isso os arquivos vão para um bucket. Ele deve ser **privado**: quem entrega os comprovantes ao app é a API.

Qualquer serviço compatível com S3 funciona, só trocando as variáveis `AWS_*`. No Neon, use `AWS_USE_PATH_STYLE_ENDPOINT=true`.

Se a demonstração foi criada antes de existirem comprovantes de exemplo, rode uma vez, no terminal do serviço:

```bash
php artisan demo:comprovantes
```

Ele não toca em despesa cadastrada ou editada por um gestor, e pode ser repetido.

## Acesso do app (CORS)

`CORS_ALLOWED_ORIGINS` lista os endereços de onde o app pode chamar a API, separados por vírgula:

- `https://portal-da-transparencia-mobile.vercel.app`: o app publicado na Vercel a partir da `main`.
- `https://localhost`: o app no Android. É o endereço interno do Capacitor, não o seu computador.
- `https://portal-da-transparencia-mobile-*.vercel.app`: as prévias da Vercel. **Inclua enquanto a versão nova do app estiver só na `dev`**, porque cada prévia tem um endereço diferente.

Sem essa variável, a API aceita qualquer endereço, como no desenvolvimento.

No projeto do app na Vercel, defina `VITE_API_URL` com o endereço da API mais `/api`, também para o ambiente *Preview*, e publique o app de novo. Para o Android, faça o mesmo no `.env` antes de gerar o aplicativo.

## Assistente

1. Crie a chave no [Google AI Studio](https://aistudio.google.com/) e grave-a como `GEMINI_API_KEY`, só no painel.
2. Mude `ASSISTENTE_ATIVO` para `true` e publique de novo.
3. Confira se `curl $API/api/assistente` responde `{"ativo":true}`.
4. Faça uma pergunta que não seja das sugeridas, porque elas não usam a IA.

Para desligar, volte `ASSISTENTE_ATIVO` para `false` e publique: o app esconde a entrada.

No plano grátis, o Google pode usar e revisar o texto das perguntas. O pago não usa para melhorar produtos. Os limites padrão (14 chamadas por minuto e 480 por dia) ficam abaixo dos do plano grátis do modelo; confira os da sua conta e ajuste `ASSISTENTE_CHAMADAS_MINUTO` e `ASSISTENTE_CHAMADAS_DIA`. Cada visitante gasta no máximo 9 por minuto e 60 por dia; os nomes são `ASSISTENTE_VISITANTE_CHAMADAS_MINUTO` e `ASSISTENTE_VISITANTE_CHAMADAS_DIA`.

Se o assistente responder só "não conseguiu responder agora", procure `assistente` no log. O campo `erro` traz o motivo, como `InvalidApiKeyException` (chave recusada) ou `RateLimitedException` (limite do Google).

## Conferências depois de publicar

Troque o endereço pelo seu:

```bash
API=https://sua-api.up.railway.app
curl -i $API/up
curl $API/api/orgaos
```

Confira se o limite de login conta por visitante e não pode ser burlado. As cinco primeiras respostas devem ser `401`, e a sexta, `429`:

```bash
for i in 1 2 3 4 5 6; do
  curl -s -o /dev/null -w '%{http_code}\n' -H "X-Forwarded-For: 1.1.1.$i" \
    -H 'Accept: application/json' -d 'email=a@example.com&password=x' $API/api/login
done
```

Logo depois, tente entrar no app por outra rede, como a do celular. Se aparecer "Muitas tentativas seguidas", a API está enxergando todos os visitantes como um só, e `TRUSTED_PROXIES` precisa de ajuste. A Railway não documenta esse comportamento, então este teste é necessário.

Por fim, entre no app como gestor, anexe um comprovante, publique a API de novo e veja se ele continua abrindo.

A documentação da API fica em `/docs/api`, aberta ao público.

## Se algo der errado

- **Esqueceu a senha do gestor:** no terminal do serviço, rode `php artisan gestor:definir seu@email.com`.
- **A API não inicia:** o log diz qual variável falta ou por que o banco não respondeu.
- **O app diz que não conseguiu falar com o servidor:** confira `VITE_API_URL` e `CORS_ALLOWED_ORIGINS`.
- **Erro ao anexar comprovante:** confira as variáveis `AWS_*`.
- **Voltar atrás:** republique a versão anterior pelo painel. Isso não desfaz migrations.
