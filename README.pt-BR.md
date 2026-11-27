<p align="center">
  <img src="public/brand/logo.svg" alt="Argos" height="64">
</p>

<p align="center">
  <strong>Analytics de funil open source e self-hosted.</strong><br>
  Veja onde as pessoas abandonam, por que travam e quais canais trazem quem converte.
</p>

<p align="center">
  <a href="LICENSE"><img src="https://img.shields.io/badge/licen%C3%A7a-MIT-4f46e5" alt="Licença MIT"></a>
  <img src="https://img.shields.io/badge/PHP-8.3%2B-777bb4?logo=php&logoColor=white" alt="PHP 8.3+">
  <img src="https://img.shields.io/badge/PostgreSQL-11%2B-336791?logo=postgresql&logoColor=white" alt="PostgreSQL 11+">
  <a href="https://github.com/blzbruno/argos-analytics/actions/workflows/ci.yml"><img src="https://github.com/blzbruno/argos-analytics/actions/workflows/ci.yml/badge.svg" alt="CI"></a>
  <a href="CONTRIBUTING.md"><img src="https://img.shields.io/badge/PRs-bem--vindos-22c55e" alt="PRs bem-vindos"></a>
</p>

<p align="center">
  <a href="docs/self-hosting.md">Instalação</a> ·
  <a href="docs/sdk.md">SDK JavaScript</a> ·
  <a href="docs/configuration.md">Configuração</a> ·
  <a href="docs/architecture.md">Arquitetura</a> ·
  <a href="CONTRIBUTING.md">Como contribuir</a> ·
  <a href="README.md">English</a>
</p>

<p align="center">
  <img src="docs/images/dashboard.jpg" alt="Dashboard de funil do Argos" width="100%">
</p>

> A documentação técnica detalhada (`docs/`) está em inglês. Este README resume o projeto em português.

## O que é o Argos?

O Argos é uma plataforma de analytics de funil que roda no seu próprio servidor. Você coloca um script pequeno no site, descreve o funil como uma lista de eventos (*landing → planos → checkout → compra*) e o Argos mostra:

- quantas pessoas chegam a cada etapa;
- quanto tempo levam entre uma etapa e outra;
- onde abandonam;
- de qual canal e dispositivo cada pessoa veio;
- o que fez quem nunca entrou no funil.

Ele também pega o que quebra a jornada: **rage clicks** e **erros de JavaScript** são registrados automaticamente, sem código extra.

Os dados ficam nos seus bancos. Não há cookies de terceiros, cobrança por evento nem amostragem.

## Funcionalidades

- **📊 Funis e abandono:** conversão etapa a etapa, maior gargalo, tempo médio e mediano entre etapas, insights automáticos e comparação com o período anterior. Também quebra por canal e dispositivo e lista de leads parados em cada etapa, com filtros.
- **🔎 Construtor de insights:** escolha qualquer evento, compare com outro e quebre por **qualquer propriedade** que você envia (plano, forma de pagamento, UTM, país…). Salve para acompanhar depois.
- **🗂️ Catálogo de eventos:** todos os eventos recebidos, com volume, minigráfico e classificação automática (marco de funil, interação `int_*`, automático).
- **🩺 Saúde e anomalias:** rage clicks e erros de JS agrupados, com severidade, tendência e feed de alertas. O detalhe do erro mostra navegadores, URLs, pessoas afetadas e o último stack trace.
- **🚪 Visitantes sem funil:** quem visitou mas nunca disparou a primeira etapa, com páginas de entrada, origens, dispositivos e amostra de sessões.
- **👤 Pessoas e timelines:** o `identify` costura o histórico anônimo à pessoa. Com o [Microsoft Clarity](https://clarity.microsoft.com) ligado, você vai direto para a gravação da sessão.
- **🧭 Atribuição de canal:** o primeiro toque é classificado por click IDs (Google, Meta, Microsoft, TikTok, LinkedIn, X, Pinterest, Snapchat), UTMs e referrer.
- **🔐 Feito para self-host:** 2FA por TOTP com códigos de recuperação, SQL parametrizado, endpoints públicos com rate limit, eventos particionados por mês no PostgreSQL e um dataset de demonstração com um comando.

| | |
|---|---|
| <img src="docs/images/insights.jpg" alt="Construtor de insights"> | <img src="docs/images/health.jpg" alt="Saúde e anomalias"> |
| <img src="docs/images/events.jpg" alt="Catálogo de eventos"> | <img src="docs/images/visitors-without-funnel.jpg" alt="Visitantes sem funil"> |

## Instalação rápida

**Requisitos:** PHP 8.3+, Composer, MySQL 8 ou MariaDB 10.6+, PostgreSQL 11+ e Apache com `mod_rewrite`.

```bash
git clone https://github.com/blzbruno/argos-analytics.git argos && cd argos
composer install --no-dev

cp App/Config.example.php App/Config.php    # credenciais dos bancos, APP_URL e segredos

./vendor/bin/phinx migrate                  # MySQL / MariaDB
./vendor/bin/phinx migrate -c phinx-pg.php  # PostgreSQL

php scripts/create-admin.php                # primeiro administrador
php scripts/seed-demo.php                   # opcional: projeto fictício com 30 dias de dados
```

Aponte o DocumentRoot do servidor para `public/`, abra `/login` e cadastre seu app autenticador.

O guia completo, com virtual host, cron, Cloudflare, backup e atualização, está em **[docs/self-hosting.md](docs/self-hosting.md)**.

## Rastreando o seu site

Crie um projeto no painel e cole o snippet dele no `<head>` do site. Pageviews, rage clicks e erros de JS são capturados sozinhos. Depois envie os eventos do funil:

```js
// uma etapa do funil, com propriedades opcionais
argos('track', 'select_plan', { plano: 'anual', valor: 397 });

// quando você descobre quem é o visitante (cadastro, checkout, login)
argos('identify', { email: 'joana@example.com', nome: 'Joana Silva' });
```

Referência completa: **[docs/sdk.md](docs/sdk.md)**.

## Como funciona

- **Ingestão:** `POST /e/` resolve o projeto pela chave pública e a pessoa pelo id anônimo, acrescenta dados de rede do servidor (IP e geolocalização do Cloudflare) e grava o evento no PostgreSQL.
- **Análise:** funis, insights e anomalias são calculados na hora, com SQL sobre os eventos brutos. Nada é pré-agregado, então editar um funil recalcula o histórico.
- **Identidade:** o `identify` liga o id anônimo à pessoa e atribui a ela os eventos anteriores.

Detalhes em **[docs/architecture.md](docs/architecture.md)**.

## Stack

PHP 8.3 (MVC próprio, sem framework), Twig, Phinx, PostgreSQL, MySQL/MariaDB, daisyUI 5, Tailwind CSS 4, Chart.js e jQuery, sem etapa de build. Testes com PHPUnit 11 e GitHub Actions.

## Limitações atuais

- **Sem multi-tenancy:** todo administrador vê todos os projetos. Cada instalação atende uma equipe ou empresa.
- **Interface só em português:** internacionalização é o primeiro item do roadmap.
- **Apache documentado:** ainda não há guia para Nginx nem imagem Docker.

## Roadmap

- [ ] Internacionalização (interface em inglês)
- [ ] Docker / docker-compose
- [ ] Permissões por projeto
- [ ] Exportação CSV de funis, leads e insights
- [ ] Relatórios de retenção e coortes

## Como contribuir

Toda ajuda é bem-vinda: bugs, documentação, traduções e código. Leia o **[CONTRIBUTING.md](CONTRIBUTING.md)** e o [código de conduta](CODE_OF_CONDUCT.md). Vulnerabilidades devem ser reportadas de forma privada, como descrito no **[SECURITY.md](SECURITY.md)**.

## Licença

[MIT](LICENSE). Os componentes de terceiros estão listados em [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md).
