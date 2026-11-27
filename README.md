<p align="center">
  <img src="public/brand/logo.svg" alt="Argos" height="64">
</p>

<p align="center">
  <strong>Open-source, self-hosted funnel analytics.</strong><br>
  See where people drop off, why they get stuck, and which channels bring the ones who convert.
</p>

<p align="center">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-4f46e5" alt="MIT license"></a>
  <img src="https://img.shields.io/badge/PHP-8.3%2B-777bb4?logo=php&logoColor=white" alt="PHP 8.3+">
  <img src="https://img.shields.io/badge/PostgreSQL-11%2B-336791?logo=postgresql&logoColor=white" alt="PostgreSQL 11+">
  <a href="https://github.com/blzbruno/argos-analytics/actions/workflows/ci.yml"><img src="https://github.com/blzbruno/argos-analytics/actions/workflows/ci.yml/badge.svg" alt="CI"></a>
  <a href="CONTRIBUTING.md"><img src="https://img.shields.io/badge/PRs-welcome-22c55e" alt="PRs welcome"></a>
</p>

<p align="center">
  <a href="docs/self-hosting.md">Self-hosting</a> ·
  <a href="docs/sdk.md">JavaScript SDK</a> ·
  <a href="docs/configuration.md">Configuration</a> ·
  <a href="docs/architecture.md">Architecture</a> ·
  <a href="CONTRIBUTING.md">Contributing</a> ·
  <a href="README.pt-BR.md">Português</a>
</p>

<p align="center">
  <img src="docs/images/dashboard.jpg" alt="Argos funnel dashboard" width="100%">
</p>

## What is Argos?

Argos is a funnel analytics platform you run on your own server. Add a small script to your site, describe your funnel as a list of events (*landing → pricing → checkout → purchase*), and Argos shows:

- how many people reach each step;
- how long they take between steps;
- where they drop off;
- which channel and device each person came from;
- what the people who never entered the funnel did instead.

It also catches what breaks the journey: **rage clicks** and **JavaScript errors** are recorded automatically, with no extra code.

Your data stays in your own databases. There are no third-party cookies, no per-event pricing and no sampling.

## Table of contents

- [Features](#features)
- [Quick start](#quick-start)
- [Track your site](#track-your-site)
- [How it works](#how-it-works)
- [Tech stack](#tech-stack)
- [Current limitations](#current-limitations)
- [Roadmap](#roadmap)
- [Contributing](#contributing)
- [Security](#security)
- [License](#license)

## Features

### 📊 Funnels and drop-off

Step-by-step conversion, the biggest bottleneck, average and median time between steps, automatic insights, and comparison with the previous period. Also: breakdown by acquisition channel and device, and a filterable list of leads stuck at each step.

### 🔎 Insights builder

Pick any event, compare it with another, and break it down by **any property** you send (plan, payment method, UTM, country…). Choose total events or unique users, line or bar chart, and save the result for later.

<img src="docs/images/insights.jpg" alt="Insights builder" width="100%">

### 🗂️ Event catalog

Every event your project receives, with volume, sparkline and last occurrence. Events are classified automatically: funnel milestones, `int_*` interactions, and automatic events.

<img src="docs/images/events.jpg" alt="Event catalog" width="100%">

### 🩺 Health and anomalies

Rage clicks and JavaScript errors are grouped by element or by message, source and line. Each group gets a severity, a trend against the previous period and a ranked alert feed. The error detail shows browsers, URLs, affected people and the latest stack trace.

<img src="docs/images/health.jpg" alt="Health and anomalies" width="100%">

### 🚪 Visitors without a funnel

See who visited but never fired the first step: entry pages, traffic sources, devices, and sample sessions. This is the leak before your funnel even starts.

<img src="docs/images/visitors-without-funnel.jpg" alt="Visitors without a funnel" width="100%">

### 👤 People and timelines

Call `identify` once and the visitor's earlier anonymous history is stitched to that person. Browse the full event timeline of a person or a session. With [Microsoft Clarity](https://clarity.microsoft.com) enabled, jump straight to the session recording.

<img src="docs/images/timeline.jpg" alt="User timeline" width="100%">

### 🧭 Channel attribution

The first touch is classified from ad click IDs (Google, Meta, Microsoft, TikTok, LinkedIn, X, Pinterest, Snapchat), UTMs and the referrer. It works out of the box, with no tagging rules to maintain.

### 🔐 Built for self-hosting

- TOTP two-factor authentication with recovery codes.
- Fully parameterized SQL and rate-limited public endpoints.
- Monthly-partitioned event storage in PostgreSQL.
- A one-command demo dataset to try everything locally.

## Quick start

**Requirements:** PHP 8.3+, Composer, MySQL 8 / MariaDB 10.6+, PostgreSQL 11+, Apache with `mod_rewrite`.

```bash
git clone https://github.com/blzbruno/argos-analytics.git argos && cd argos
composer install --no-dev

cp App/Config.example.php App/Config.php    # set DB credentials, APP_URL and secrets

./vendor/bin/phinx migrate                  # MySQL / MariaDB
./vendor/bin/phinx migrate -c phinx-pg.php  # PostgreSQL

php scripts/create-admin.php                # first admin user
php scripts/seed-demo.php                   # optional: fake project with 30 days of data
```

Point your web server's document root to `public/`, open `/login`, and enroll your authenticator app.

See **[docs/self-hosting.md](docs/self-hosting.md)** for the full guide: Apache virtual host, cron, Cloudflare, backups and updates.

## Track your site

Create a project in the panel and paste its snippet into the `<head>` of your site. Page views, rage clicks and JS errors are captured automatically. Then send the events that make up your funnel:

```js
// a funnel step, with optional properties
argos('track', 'select_plan', { plano: 'anual', valor: 397 });

// when you learn who the visitor is (sign-up, checkout, login)
argos('identify', { email: 'jane@example.com', nome: 'Jane Doe' });
```

Full reference: **[docs/sdk.md](docs/sdk.md)**, covering commands, automatic events, cross-subdomain tracking, Clarity and the HTTP API.

<img src="docs/images/snippet.jpg" alt="Project settings with the installation snippet" width="100%">

## How it works

```mermaid
flowchart LR
    site["Your site<br/>argos('track', …)"] -- "GET /tag/{key}.js" --> argos
    site -- "POST /e/" --> argos["Argos<br/>PHP 8.3"]
    argos --> pg[("PostgreSQL<br/>events, partitioned by month")]
    argos --> my[("MySQL / MariaDB<br/>users · projects · funnels · identities")]
    panel["Panel"] --> argos
```

- **Ingestion:** `POST /e/` resolves the project from its public key and the person from the anonymous id, adds server-side network data (IP, Cloudflare geolocation), and appends the event to PostgreSQL.
- **Analysis:** funnels, insights and anomaly reports are computed on the fly with SQL over the raw events. Nothing is pre-aggregated, so editing a funnel recalculates history.
- **Identity:** `identify` links an anonymous id to a person and back-fills that person's earlier events.

More in **[docs/architecture.md](docs/architecture.md)**.

## Tech stack

| Layer | Technology |
|-------|------------|
| Back end | PHP 8.3, a lightweight custom MVC (no framework), Twig, Phinx |
| Storage | PostgreSQL (events, JSONB + GIN, monthly partitions) · MySQL/MariaDB (configuration and identities) |
| Front end | daisyUI 5, Tailwind CSS 4, Chart.js, jQuery. No build step |
| Auth | bcrypt passwords, TOTP (RFC 6238), JWT session cookie |
| Tests | PHPUnit 11, GitHub Actions |

## Current limitations

We prefer to be upfront:

- **The panel UI is in Portuguese (pt-BR).** The SDK and docs are in English. Internationalization is the top item on the roadmap, and help is very welcome.
- **No multi-tenancy.** Every admin sees every project. Argos is designed for one team or company per installation.
- **Apache is the documented setup.** Nginx works with a standard front-controller config, but it is not documented yet.
- **No Docker image yet.**

## Roadmap

- [ ] Internationalization (English UI first)
- [ ] Docker / docker-compose setup
- [ ] Per-project permissions and roles
- [ ] CSV export for funnels, leads and insights
- [ ] Retention and cohort reports
- [ ] Nginx and Caddy guides

Have an idea? [Open an issue](https://github.com/blzbruno/argos-analytics/issues).

## Contributing

Contributions of all sizes are welcome: bug reports, docs, translations and code. Read **[CONTRIBUTING.md](CONTRIBUTING.md)** for the development setup and conventions, and follow the [code of conduct](CODE_OF_CONDUCT.md).

```bash
composer install
composer test
```

## Security

Please report vulnerabilities privately as described in **[SECURITY.md](SECURITY.md)**, not in public issues.

## License

Argos is released under the [MIT License](LICENSE). Third-party components are listed in [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md).

Argos is an independent project and is not affiliated with Microsoft Clarity or any analytics vendor mentioned here.
