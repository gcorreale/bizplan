# FamilyPlan

Applicazione web per gestire **avvenimenti, spese, budget, conti e membri** di una famiglia. Ogni utente registrato vede **solo i propri dati**. Esiste un’area amministrazione separata per logo, SMTP, pagine, colori, template, visite e SEO.

La registrazione è gratuita. Gli utenti possono attivare l’**autenticazione a due fattori (TOTP)**.

## Stack

- PHP 8.2+ (sviluppato su 8.4)
- SQLite di default (MySQL opzionale)
- Nessuna dipendenza Composer obbligatoria
- UI in italiano, colori e font configurabili dall’admin

## Avvio in locale

Document root: cartella `public/`.

```bash
cp .env.example .env
php -S localhost:8080 -t public public/router.php
```

Apri [http://localhost:8080](http://localhost:8080).

Al primo avvio vengono creati database, impostazioni, pagine CMS e l’account admin.

### Credenziali admin predefinite

- URL: `/admin/login`
- Email: `admin@familyplan.local`
- Password: `ChangeMe!FamilyPlan2026`

**Cambiala subito** da *Account* e attiva la 2FA.

### Account utente

Registrazione libera su `/register`. Poi da *Sicurezza* si configura Google Authenticator / Authy / 1Password.

## Aree

### Pubblica

- Pagine CMS (home, privacy, termini, altre)
- SEO: title, description, keywords, robots, Open Graph
- `robots.txt` e `sitemap.xml` dinamici
- Tracciamento visite (IP in hash, non in chiaro)

### Utente (`/app`)

- Panoramica saldi, entrate/uscite, budget, eventi
- Avvenimenti (calendario mensile)
- Movimenti (spese/entrate) con categorie e membri
- Budget mensili/annuali
- Conti (corrente, risparmio, contanti, carta)
- Nucleo familiare
- Profilo e 2FA con codici di recupero

Un utente non può leggere o modificare i record di un altro: ogni query è vincolata a `user_id`.

### Admin (`/admin`)

- Parametri: nome sito, tagline, logo, favicon, timezone, registrazioni, 2FA obbligatoria
- Colori e font
- SMTP + invio di prova
- Pagine e meta SEO per pagina
- Template HTML/CSS con placeholder `{{title}}`, `{{content}}`, `{{excerpt}}`, `{{site_name}}`, `{{site_tagline}}`
- SEO globale
- Visite e pagine più viste
- Gestione utenti (sospendi / riattiva)
- 2FA dell’amministratore

## Sicurezza

Mitigazioni applicate in applicazione e, in produzione, da web server:

| Controllo | Dettaglio |
| --- | --- |
| CSRF | Token per ogni POST |
| Password | Argon2id (o bcrypt) |
| Sessioni | `HttpOnly`, `SameSite=Strict`, regeneration, `use_strict_mode` |
| 2FA | TOTP RFC 6238 + backup codes hashati |
| Rate limit | Per IP e lockout login (5 tentativi / 15 min) |
| Freno globale | 429 se il traffico esplode (mitigazione flood) |
| Header | CSP, HSTS (HTTPS), `X-Frame-Options`, `nosniff`, `Permissions-Policy` |
| XSS | Escape in vista; upload SVG senza script |
| SQL | PDO prepared statements |
| Isolation | Modelli `UserScopedModel` |
| Honeypot | Campo trappola in registrazione |
| IP visite | SHA-256, non salvati in chiaro |
| Upload | MIME reale, max 2 MB |
| Proxy | `X-Forwarded-For` solo se l’IP è in `TRUSTED_PROXIES` |

Config di esempio:

- `deploy/nginx.conf` — `limit_req`, `limit_conn`, timeout, body size
- `deploy/apache.conf`
- `deploy/fail2ban.conf`

In produzione: HTTPS, firewall, fail2ban, e preferibilmente un WAF/CDN (Cloudflare o analogo) davanti al server.

Imposta `APP_DEBUG=false` e `SESSION_SECURE=true` con HTTPS. La `APP_KEY` viene generata al primo boot.

## MySQL

Nel `.env`:

```
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=familyplan
DB_USER=...
DB_PASS=...
```

Crea il database vuoto: lo schema viene applicato all’avvio.

## Struttura

```
app/            Core, controller, model, middleware
database/       schema.sql (SQLite/MySQL)
public/         front controller, asset, upload
views/          layout pubblica, utente, admin
routes/web.php  rotte
deploy/         nginx / apache / fail2ban
storage/        sessioni, log, rate-limit (non web-accessibile)
```

## Requisiti PHP

Estensioni: `pdo_sqlite` (o `pdo_mysql`), `openssl`, `mbstring`, `fileinfo`.
