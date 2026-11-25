# CLAUDE.md

Contexto do projeto para o Claude Code. Leia isto antes de mexer em qualquer código.

## Estado atual (atualizar isso a cada sessão importante)

**Pronto e funcionando**: mesa, cardápio delivery, motoboy (rota inteligente + baixa/reposição automática de estoque), painel admin, dashboard financeiro "Compras e Lucros", horário de Brasília em tudo, Docker configurado (ver `docker-compose.yml` na raiz).

**Pendente**: chave real do Google Maps (`GOOGLE_MAPS_API_KEY`/`EMPRESA_LAT`/`EMPRESA_LNG`) — sem ela, `RotaInteligenteService` usa o fallback local (nearest neighbor).

**iFood/99Food**: sem integração real (fora do escopo). O canal "iFood" só é simulado manualmente pelo admin (Novo Pedido → Delivery → canal iFood), pra gerar `codigo_confirmacao_entrega` e demonstrar esse fluxo pro motoboy.

## Stack

- **Framework**: Laravel 12, PHP ^8.2
- **Auth**: Laravel Sanctum, via token Bearer (não usa cookies/sessão na API)
- **Banco**: MySQL
- **Front-end do painel**: separado (consome a API REST em `routes/api.php`)

## Convenções do projeto (IMPORTANTE — seguir sempre)

Este projeto **não usa os padrões default do Laravel**. Siga exatamente o que já existe:

- Tabelas em **português, snake_case, singular**: `pedido`, `entrega`, `entregador`, `pagamento`, `usuario` (não `users`, `orders`, etc.)
- Chaves primárias custom: `id_pedido`, `id_entrega`, `id_entregador`, `id_usuario` — nunca o `id` padrão do Laravel
- Timestamps custom: `dt_cadastro` / `dt_atualizacao` (via `const CREATED_AT` / `const UPDATED_AT` no model) em vez de `created_at`/`updated_at`. Alguns models não têm `dt_atualizacao` (ex: `RotaEntregaItem`, `FechamentoCaixaEntregador`) — nesse caso `const UPDATED_AT = null;`
- Colunas prefixadas por tipo: `vl_` (valor/decimal), `dt_` (data/timestamp), `fl_` (boolean/flag), `nm_` (nome), `ds_` (descrição/texto), `id_` (FK)
- Enums em MAIÚSCULO: `perfil` (`ADMIN`, `GERENTE`, `CLIENTE`, `ENTREGADOR`, `ATENDENTE`), `status_entrega` (`AGUARDANDO`, `COLETADO`, `EM_ROTA`, `ENTREGUE`, `CANCELADA`), `forma` de pagamento (`PIX`, `CARTAO`, `DINHEIRO`), `tipo_pedido` (`MESA`, `DELIVERY`, `BALCAO`)
- Os namespaces de aplicação permanecem em inglês (ex.: `App\Models` e `App\Http\Controllers\Api\...`), embora os diretórios físicos tenham sido traduzidos: `app/Modelos`, `app/Http/Controladores`, `app/Tarefas`, `app/Provedores` e `app/Servicos`. O `composer.json` mapeia esses prefixos PSR-4; também mapeia `Api/Administracao` para `Api\Admin` e `Api/PedidosOnline` para `Api\Delivery`. Preserve os namespaces e atualize os mapeamentos se reorganizar esses caminhos. As demais áreas seguem em pastas próprias, como `Api/Mesa` e `Api/Motoboy`.
- Existem **duas tabelas de usuário**: `usuario` (a que o model `User` realmente usa, com `perfil`) e `users` (resquício do scaffold padrão do Laravel, tabela `role`, **não usada** — não desenvolver em cima dela, é dívida técnica pendente de limpeza)
- Middleware de auth: `auth.api` valida token Sanctum e `role:admin,gerente,...` aceita os perfis listados. Admin e gerente acessam o painel completo; atendente acessa as rotas operacionais e consulta o cardápio sem editá-lo; entregador acessa apenas as rotas do motoboy.
- O aplicativo Motoboy mantém o pareamento para entregadores e também aceita e-mail e senha de admin, gerente e atendente; nesse caso cria ou reutiliza o registro de entregador do próprio usuário para suas entregas.
- A sessão do painel ADMIN expira após 60 minutos sem interação; o painel registra interações em `POST /api/auth/activity`. Consultas automáticas não renovam esse prazo. O limite absoluto de `SANCTUM_EXPIRATION_MINUTES` continua em vigor e o pareamento do entregador não usa esse limite de inatividade.
- Senha e token podem ser vistos pelo dono do navegador no DevTools. Use HTTPS em toda a conexão entre navegador e API; tokens no localStorage continuam acessíveis a scripts da página, portanto proteja o painel contra XSS e nunca compartilhe capturas com credenciais.

## Estrutura de dados relevante

| Tabela | Papel |
|---|---|
| `usuario` | Login de qualquer perfil (admin, gerente, cliente, entregador, atendente) |
| `pedido` | Pedido do cliente. `tipo_pedido = DELIVERY` é o que interessa pro módulo motoboy. Tem `codigo_qr` (único, gerado na impressão da comanda) |
| `entrega` | 1:1 com `pedido`. Guarda coordenadas, status, `rota_json`, `codigo_confirmacao_entrega` (validação iFood/99Food) |
| `entregador` | 1:1 com `usuario` (perfil ENTREGADOR). Tem `fl_online`, lat/long atual, `veiculo_tipo` |
| `pagamento` | 1:1 com `pedido`. `forma`, `vl_final`, `troco_para` (só se `forma = DINHEIRO`) |
| `rota_entrega` | Agrupamento de entregas por proximidade (rota inteligente). 1 entregador : N rotas |
| `rota_entrega_item` | N:N entre `rota_entrega` e `entrega`, com `ordem_sequencia` e `dt_entregue` |
| `fechamento_caixa_entregador` | Prestação de contas diária por entregador (taxas a receber, dinheiro recebido) |
| `ingrediente` | Matéria-prima/estoque. Tem `qtd_atual` (saldo mantido de forma transacional a cada `estoque_movimento`, não derivado por soma) |
| `compra` / `compra_item` | Compra de ingredientes. `AdminEstoqueController::registrarCompra()` cria `estoque_movimento` ENTRADA automaticamente na mesma transação |
| `produto_ingrediente` | Receita/BOM do produto. `AdminOrderController::baixarEstoquePorPedido()` desconta na transição PENDENTE→CONFIRMADO; cancelar um pedido já confirmado repõe (`reporEstoquePorPedido()`) |

## Módulo do Motoboy — o que estamos construindo

App/PWA separado para os entregadores fixos do estabelecimento. Fluxo: motoboy bipa o QR Code da comanda impressa → sistema atribui o pedido (ou a rota inteira, se houver outros pedidos agrupáveis no mesmo raio) → motoboy vê endereço, itens, forma de pagamento (com troco em destaque se for dinheiro) → inicia e conclui a entrega (com código de confirmação quando aplicável).

**Lógica de agrupamento** (`App\Services\RotaInteligenteService`):
1. Filtro grosso por raio via Haversine direto no banco (candidatos sem entregador ainda, `status_entrega = AGUARDANDO`)
2. Ordenação da sequência via Google Directions API (`waypoints=optimize:true`), com fallback local (nearest neighbor) se a API falhar ou a chave não estiver configurada

**Endpoints já planejados/implementados** (ver `routes/api.php`, grupo `motoboy` com middleware `auth.api` + `role:entregador`):
- `GET /motoboy/pedidos/scan/{codigoQr}` — bipar QR Code
- `GET /motoboy/rotas/ativa` — só devolve paradas ainda em andamento (entregue/cancelada saem da lista, mesmo com a rota ainda ativa), `PATCH /motoboy/rotas/{id}/reordenar`
- `PATCH /motoboy/entregas/{id}/iniciar`, `PATCH /motoboy/entregas/{id}/concluir`
- `GET /motoboy/entregas/historico?periodo=dia|geral`
- `GET /admin/motoboys/fechamento`, `POST /admin/motoboys/{id}/fechamento/pagar`

**Estoque/financeiro** (`AdminEstoqueController`, mesmo grupo `admin` + `role:admin`):
- `GET|POST /admin/ingredientes`, `POST /admin/estoque/movimento` (saída/ajuste avulso)
- `GET|POST /admin/compras`, `GET /admin/compras/{id}`
- `GET /admin/financeiro/resumo?meses=6` — receita (de `pagamento`) − custo (de `compra`) = lucro, por mês

**Cardápio** (`AdminProdutoController`, mesmo grupo `admin` + `role:admin`):
- `GET|POST /admin/categorias`
- `GET|POST /admin/produtos`, `PATCH /admin/produtos/{id}` (editar, ativar/desativar)

**Motoboy — HTTPS local**: o dev server do motoboy (`motoboy/vite.config.js`) roda em HTTPS com certificado autoassinado (`.tools/dev-cert.pem`/`dev-key.pem`, gerados via `mkcert`) porque o navegador só libera câmera (`getUserMedia`, usado no scanner de QR) fora de `localhost` se a conexão for segura — importante pra testar em celular pela rede local. Sem isso, o scanner cai no fallback de digitar o código manualmente.

**Acesso de fora da rede (ngrok)**: `npm run dev:online` na raiz sobe tudo + o túnel. O ngrok grátis só tem um domínio, então o túnel aponta pro frontend (5173) e o Vite dele faz proxy de `/api` e `/images` (backend 8000) e de `/motoboy` (app do motoboy, que roda com `base: '/motoboy/'` na 5174). Webhook do Asaas também passa por aí (`/api/asaas/webhook`). Não apontar o túnel direto pra 8000, senão cardápio e motoboy ficam inacessíveis.

**Configuração necessária** em `.env` / `config/services.php`:
```
GOOGLE_MAPS_API_KEY=
EMPRESA_LAT=
EMPRESA_LNG=
```

**Confirmação de pagamento por WhatsApp:** pedidos online podem autorizar, no checkout,
uma mensagem transacional para o telefone informado. O webhook autenticado do Asaas
agenda uma única confirmação por pedido depois da aprovação de Pix ou cartão online.
O envio usa a instância Evolution da empresa e a fila `whatsapp` na conexão `database`;
essa conexão deve usar o mesmo banco/transação do pedido, e um worker deve processar
essa fila. A migration correspondente deve ser aplicada antes de habilitar o fluxo.
A confirmação não substitui a pesquisa pós-venda nem a resposta automática de atendimento.

O histórico fica em `confirmacao_pagamento_whatsapp` e, para envios confirmados pela
Evolution, em `whatsapp_mensagem`. Quando a instância está indisponível antes do envio,
o job tenta novamente com backoff. `INCERTO` ou `ENVIANDO` exige conferência manual:
a Evolution pode ter recebido a mensagem mesmo que a resposta ou o worker tenha falhado;
não reenviar automaticamente esses casos. A confirmação de entrega/leitura depende dos
eventos recebidos pela Evolution, não apenas da aceitação da chamada de envio.

## Como rodar localmente

Jeito principal (da raiz do projeto, não daqui de `backend/`):
```bash
npm run dev
```
Sobe Docker (`docker compose up -d` — banco + backend) e `frontend`+`motoboy` juntos. Senhas em `.env`/`.env.docker`/`.env.testing.docker` (gitignored, recriar a partir dos `.example` em máquina nova — os valores reais de `DB_PASSWORD` e `APP_KEY` precisam bater com o que já está rodando, não é só copiar o example).

Comandos dentro do container (equivalentes ao `php artisan ...` local):
```bash
docker exec restaurante_app php artisan migrate:status
docker exec restaurante_app php artisan test
docker exec restaurante_app php artisan db:seed --class=AdminDemoDataSeeder --force
```

Sem Docker (fallback):
```bash
composer install
cp .env.example .env   # se ainda não existir
php artisan key:generate
php artisan migrate
php artisan serve
```

Testar API:
```bash
curl -X POST http://localhost:8000/api/auth/login \
  -H "Content-Type: application/json" \
  -d '{"email":"...","password":"..."}'
```

## Testes automatizados

Os testes ficam em `backend/tests/Feature` e `backend/tests/Unit`, conforme as duas suites configuradas em `phpunit.xml`. Use `Feature` para fluxos HTTP/integrados e `Unit` para lógica isolada, sem dependência do banco.

## O que evitar

- Não criar novas tabelas/colunas em inglês ou fora do padrão de nomenclatura acima
- Não usar `$table->id()` padrão do Laravel sem customizar o nome da PK
- Não usar `created_at`/`updated_at` default — sempre `dt_cadastro`/`dt_atualizacao` (ou `null` quando não fizer sentido)
- Não desenvolver em cima da tabela `users` (Laravel default) — é a `usuario` que vale
- Antes de criar uma migration nova, rodar `php artisan migrate:status` pra confirmar o que já foi aplicado (algumas tabelas podem ter vindo de SQL direto, fora do histórico de migrations do Laravel)
- O schema base que não faz parte das migrations fica em `database/schema/base-mariadb.sql`; não remover migrations históricas que podem já ter sido aplicadas em outros ambientes
