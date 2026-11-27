# JavaScript SDK

The Argos SDK is a small script served by your own installation. It records page views, rage clicks and JavaScript errors automatically, and exposes two commands for your own events: `track` and `identify`.

- [Install](#install)
- [Commands](#commands)
- [Automatic events](#automatic-events)
- [Naming events](#naming-events)
- [Cross-subdomain tracking](#cross-subdomain-tracking)
- [Microsoft Clarity](#microsoft-clarity)
- [What is stored in the browser](#what-is-stored-in-the-browser)
- [HTTP API](#http-api)

## Install

Open **Projetos & Funis → your project → Editar funil** and copy the installation snippet (*código de instalação*). The panel UI is currently in Portuguese; this guide shows the original labels in bold. It looks like this:

```html
<script type="text/javascript">
    (function(w,d,s,q,i,b){
        w[q]=w[q]||function(){(w[q].q=w[q].q||[]).push(arguments)};
        try {
            if(!localStorage.getItem('argos_anon_id')){
                localStorage.setItem('argos_anon_id', 'a'+Date.now().toString(36)+Math.random().toString(36).slice(2));
            }
        } catch(e){}
        var t=d.createElement(s);t.async=1;t.src=b+"/tag/"+i+".js";
        var y=d.getElementsByTagName(s)[0];y.parentNode.insertBefore(t,y);
    })(window, document, "script", "argos", "prj_XXXXXXXXXXXXXXXX", "https://analytics.example.com");
</script>
```

Paste it inside `<head>` on every page you want to track.

- `prj_XXXXXXXXXXXXXXXX` is the project's public key. It identifies the project. It is not a secret.
- `https://analytics.example.com` is the URL of your Argos installation.

The stub creates a `window.argos()` queue right away. You can call `argos(...)` before the real script (`/tag/{key}.js`) finishes loading; queued calls are sent as soon as it loads.

You can regenerate the public key in the project settings. The old snippet stops working immediately.

## Commands

### `track`

```js
argos('track', eventName, properties?, funnelId?);
```

| Argument     | Type    | Description |
|--------------|---------|-------------|
| `eventName`  | string  | Event name. Use the same name as the funnel step it represents (for example `signup`). |
| `properties` | object  | Optional. Any JSON-serializable data, such as the plan or the value. Every key can be used as a breakdown in the Insights builder. |
| `funnelId`   | number  | Optional. Assigns the event to a specific funnel of the project. Without it, the event goes to the project's oldest funnel. |

```js
argos('track', 'view_pricing');
argos('track', 'select_plan', { plano: 'anual', valor: 397 });
argos('track', 'purchase', { plano: 'anual', valor: 397, forma_pagamento: 'pix' }, 12);
```

### `identify`

```js
argos('identify', { email: 'jane@example.com', nome: 'Jane Doe' });
```

Links the anonymous visitor to a person.

- Everything this visitor did before `identify` (page views, events) is attached to the person retroactively, so the funnel, the leads list and the user timeline show one continuous journey.
- `email` is required and must be valid. `nome` (name) is optional.
- Events sent while `identify` is still being processed wait for it, so no event is recorded with the wrong identity.
- The SDK remembers the identification in the browser and does not send it again on later page views.

## Automatic events

These events need no code:

| Event        | When | Properties |
|--------------|------|------------|
| `pageview`   | Every page load. | URL, referrer, `utm_*`, click IDs (`gclid`, `gbraid`, `wbraid`, `dclid`, `fbclid`, `msclkid`, `ttclid`, `twclid`, `li_fat_id`, `epik`, `sccid`), `device`, `so` (OS), `navegador` (browser), user agent |
| `rage_click` | 3 or more clicks within about 20 px in under 1.5 s, on `button`, `a` or `[data-track]` elements | element, id, class, the first 40 characters of its visible text, URL, device |
| `js_error`   | `window.onerror` and unhandled promise rejections, at most 5 per session (cross-origin `Script error.` is ignored) | message, source, line, column, stack (500 characters), URL, device |

The server adds network data to every event: IP and, behind Cloudflare, country, city, continent, coordinates, postal code and timezone. These keys are always taken from the server; values sent by the browser are discarded.

### How the acquisition channel is chosen

The dashboard groups visitors by channel using the first page view of each visitor, in this order:

1. A trusted ad click ID: `gclid`/`gbraid`/`wbraid`/`dclid` → Google Ads, `msclkid` → Microsoft Ads, `ttclid` → TikTok Ads, `twclid` → X Ads, `li_fat_id` → LinkedIn Ads, `epik` → Pinterest Ads, `sccid` → Snapchat Ads.
2. `fbclid` plus a paid signal (`utm_medium` = `cpc`, `ppc`, `paid`, `ads` or `cpm`, or a Facebook/Instagram `utm_source`) → Meta Ads. `fbclid` alone also appears on organic shares, so it is not enough.
3. `utm_source` / `utm_medium`.
4. The referrer: social networks (*Redes sociais*), search engines (*Busca orgânica*) or the referring host.
5. Otherwise, **Direto** (direct).

## Naming events

The Event catalog classifies every event automatically:

| Badge         | Rule |
|---------------|------|
| **Marco** (milestone) | The event is a step of at least one funnel. |
| **Interação** (interaction) | The name starts with `int_` (for example `int_click_cta`, `int_play_video`). |
| **Automático** (automatic) | `pageview`, `rage_click`, `js_error`. |
| *sem tag* (untagged) | Anything else. |

Use `snake_case` names and the `int_` prefix for UI interactions you want to analyze in Insights without turning them into funnel steps.

## Cross-subdomain tracking

To recognize the same visitor on `example.com` and `app.example.com`, set **Domínio raiz para cookie entre subdomínios** (root domain for cookies) to `example.com` in the project settings. The anonymous id is then mirrored in a `Domain=.example.com` cookie, which the browser shares across subdomains.

## Microsoft Clarity

Optionally, fill **Clarity Project ID** in the project settings (free at [clarity.microsoft.com](https://clarity.microsoft.com)). The SDK then:

- loads Clarity on the page;
- calls `clarity('identify', …)` with the anonymous id and, after `identify`, with the e-mail;
- adds a `clarity_session_id` to every event.

The session details, the user profile and the JS error details then show a **Ver gravação** (watch recording) link that opens the matching recording in Clarity.

## What is stored in the browser

| Storage          | Key                        | Purpose |
|------------------|----------------------------|---------|
| `localStorage`   | `argos_anon_id`            | Anonymous visitor id |
| `localStorage`   | `argos_identified`         | E-mail already sent with `identify` |
| `sessionStorage` | `argos_clarity_session_id` | Session id shared with Clarity |
| `sessionStorage` | `argos_js_error_count`     | Per-session cap for `js_error` |
| Cookie           | `argos_anon_id`            | Only when a root domain is configured |

Argos does not use third-party cookies. Check your privacy/cookie policy and the data protection laws that apply to you (LGPD, GDPR…) before tracking visitors.

## HTTP API

The SDK talks to two public endpoints. You can call them directly, for example to send events from a back end.

### `GET /tag/{public_key}.js`

Returns the SDK bound to the project, with `Cache-Control: public, max-age=300`. For an unknown or archived key it returns `// invalid tag`.

### `POST /e/`

Records one event.

```http
POST /e/ HTTP/1.1
Content-Type: application/json

{
  "project_id": "prj_XXXXXXXXXXXXXXXX",
  "event_name": "purchase",
  "anonymous_id": "a1b2c3d4e5f6",
  "properties": { "plano": "anual", "valor": 397 },
  "funnel_id": 12
}
```

| Field          | Required | Description |
|----------------|----------|-------------|
| `project_id`   | yes      | Project public key |
| `event_name`   | yes      | Event name (`identify` for identification) |
| `anonymous_id` | yes      | Stable id of the visitor or device |
| `properties`   | no       | JSON object. For `identify`: `{ "email": "...", "nome": "..." }` |
| `funnel_id`    | no       | Only used if the funnel belongs to the project |

| Status | Meaning |
|--------|---------|
| `200`  | Recorded |
| `400`  | Invalid payload, unknown or archived project, or invalid e-mail on `identify` |
| `429`  | Rate limit: more than 60 requests in 10 s from the same IP |

CORS is open (`Access-Control-Allow-Origin: *`, `POST, OPTIONS`), because the endpoint is called from your sites. The public key only lets someone **write** events to that project. It never gives access to data.
