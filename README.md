# BizPlan

Gestionale web per **azienda** (artigiani, impiantisti, piccole imprese): bacheca post-it, calendario, rapportini, scadenze, prima nota, schede contabili, previsioni, magazzino, preventivi, ordini clienti, fatture elettroniche, DDT, turni, files, documenti aziendali e colleghi. Dal profilo si attivano o disattivano i moduli del menu. Il referente invita un account già registrato; i dati condivisi si sommano dopo l’accettazione. I conti restano di chi li ha creati. Ogni visitatore può scegliere il tema chiaro o scuro. Esiste un’area amministrazione per logo, icona, colori, SMTP, API assistente AI, pagine, template, banner, sondaggi, cookie, visite e SEO.

> Il codice deriva da FamilyPlan: in produzione tipica il path è `/www/wwwroot/bizplan.it/src` (utente PHP `www`).

La registrazione apre una **prova gratuita** sul piano di default (`is_trial_default`). In registrazione si può scegliere, senza obbligo, di ricevere la newsletter; la scelta si cambia dal profilo. Gli utenti possono attivare l’**autenticazione a due fattori (TOTP)**. L’admin può creare un utente da **Utenti**, modificarne nome, email, password, spazio file, piano e stato abbonamento, e spostarlo sotto un altro utente principale. I piani pubblici sono in `/prezzi`.

## Stack

- PHP 8.2+ (sviluppato su 8.4)
- SQLite di default (MySQL opzionale)
- Nessuna dipendenza Composer obbligatoria
- UI in italiano. Il font predefinito è Inter; colori e font si cambiano dall’admin. Il tema chiaro o scuro lo sceglie chi naviga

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

## Installazione su Apache (produzione)

Guida per Ubuntu/Debian con Apache 2.4 e PHP 8.2+ (8.3 o 8.4 consigliati). Il **DocumentRoot deve essere `public/`**, mai la radice del progetto.

### 1. Pacchetti

```bash
sudo apt update
sudo apt install -y apache2 php php-fpm php-cli php-sqlite3 php-mysql \
    php-mbstring php-xml php-curl php-gd php-intl unzip git certbot python3-certbot-apache
```

Abilita i moduli Apache:

```bash
sudo a2enmod rewrite headers ssl proxy proxy_fcgi setenvif reqtimeout
sudo a2enconf php8.3-fpm
sudo systemctl restart apache2
```

Se usi PHP 8.4, sostituisci `php8.3-fpm` con `php8.4-fpm` e adatta il socket in `deploy/apache.conf`.

Se preferisci `libapache2-mod-php` invece di PHP-FPM, commenta il blocco `<FilesMatch \.php$>` nel virtual host.

### 2. Codice

```bash
sudo mkdir -p /var/www/html
sudo git clone https://github.com/gcorreale/FamilyPlan.git /var/www/html/FamilyPlan
cd /var/www/html/FamilyPlan
sudo cp .env.example .env
```

### 3. File `.env` di produzione

Modifica `/var/www/html/FamilyPlan/.env`:

```env
APP_NAME=FamilyPlan
APP_ENV=production
APP_DEBUG=false
APP_URL=https://tuodominio.it
APP_KEY=

DB_CONNECTION=sqlite
DB_DATABASE=database/familyplan.sqlite

SESSION_LIFETIME=120
SESSION_SECURE=true
SESSION_NAME=familyplan_sess

RATE_LIMIT_REQUESTS=120
RATE_LIMIT_WINDOW=60
LOGIN_MAX_ATTEMPTS=5
LOGIN_LOCKOUT_MINUTES=15
TRUSTED_PROXIES=
```

- `APP_KEY` viene generata al primo avvio se lasciata vuota.
- `SESSION_SECURE=true` solo con HTTPS.
- Se Apache è dietro Cloudflare o un load balancer, metti in `TRUSTED_PROXIES` gli IP del proxy (altrimenti non usare `X-Forwarded-For`).

Per MySQL, crea prima il database vuoto e poi:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=familyplan
DB_USER=familyplan
DB_PASS=una-password-lunga
```

```bash
sudo mysql -e "CREATE DATABASE familyplan CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'familyplan'@'localhost' IDENTIFIED BY 'una-password-lunga';
GRANT ALL ON familyplan.* TO 'familyplan'@'localhost';
FLUSH PRIVILEGES;"
```

### 4. Permessi

L’utente di Apache (`www-data`) deve poter scrivere su storage, upload e SQLite:

```bash
cd /var/www/html/FamilyPlan
sudo chown -R root:www-data .
sudo find . -type d -exec chmod 755 {} \;
sudo find . -type f -exec chmod 644 {} \;
sudo chown -R www-data:www-data storage public/uploads database
sudo chmod 750 storage public/uploads database
sudo chmod 640 .env
```

Al primo hit HTTP l’app crea `database/familyplan.sqlite` e le tabelle.

### 5. Virtual host

Copia e adatta `deploy/apache.conf`:

```bash
sudo cp /var/www/html/FamilyPlan/deploy/apache.conf /etc/apache2/sites-available/familyplan.conf
sudo nano /etc/apache2/sites-available/familyplan.conf
```

Sostituisci `familyplan.example` con il dominio reale e, se serve, il socket PHP-FPM (`/run/php/php8.3-fpm.sock`).

```bash
sudo a2dissite 000-default.conf
sudo a2ensite familyplan.conf
sudo apache2ctl configtest
sudo systemctl reload apache2
```

### 6. HTTPS (Let’s Encrypt)

Punta il DNS A/AAAA del dominio al server, poi:

```bash
sudo certbot --apache -d tuodominio.it
```

Certbot aggiorna il virtual host e rinnova i certificati in automatico.

### 7. Firewall

```bash
sudo ufw allow OpenSSH
sudo ufw allow 'Apache Full'
sudo ufw enable
```

### 8. Primo accesso

1. Apri `https://tuodominio.it`
2. Vai su `https://tuodominio.it/admin/login`
3. Entra con `admin@familyplan.local` / `ChangeMe!FamilyPlan2026`
4. Cambia subito password in **Account** e attiva la **2FA**
5. Imposta logo, colori, SMTP e SEO da admin

### 9. Controlli rapidi

| Controllo | Cosa deve succedere |
| --- | --- |
| `https://tuodominio.it` | Home CMS |
| `https://tuodominio.it/register` | Registrazione utente |
| `https://tuodominio.it/admin/login` | Login admin |
| `https://tuodominio.it/.env` | 403 / accesso negato |
| `https://tuodominio.it/app/` senza login | redirect a `/login` |

Log Apache: `/var/log/apache2/familyplan-error.log`  
Log PHP app: `storage/logs/php.log`

### 10. Aggiornamenti

Prima di ogni pull fai una copia del database. Con SQLite in modalità WAL non basta copiare il solo file `.sqlite`.

```bash
cd /var/www/html/FamilyPlan
php -r '$db = new PDO("sqlite:database/familyplan.sqlite"); $db->exec("VACUUM INTO '\''/root/familyplan-backup.sqlite'\''");'
sudo git pull
sudo systemctl reload apache2
```

Poi apri il sito una volta: le migrazioni partono da sole e aggiungono tabelle e colonne mancanti. Non lanciare SQL a mano.

Non sovrascrivere `.env`, `database/*.sqlite` né i file in `public/uploads` e `storage`.

Dopo questo aggiornamento non servono comandi SQL. Al primo accesso partono le migrazioni automatiche fino allo schema corrente (**v51**). In particolare: v45 aggiunge i piani a pagamento su `account_profiles` e lo stato abbonamento su `users` (gli utenti già presenti restano `subscription_status=active`); **v47** crea la tabella `company_asset_folders` e la colonna `folder_id` su `company_assets` per le cartelle in Documenti aziendali e Files; **v48** aggiunge le colonne Outlook della Rubrica (`name_title`, `middle_name`, `file_as_mode`, `email2`/`email3`, telefoni tipizzati, `address_type`, `is_mailing_address`, foto, web/IM…) con backfill da campi legacy (`phone`→`phone_business`, `phone_other`→`phone_home`, `pec`→`email2`); **v49** riparte i nomi vuoti da `display_as` (retrofill `first_name`/`last_name`/`middle_name`); **v50** aggiunge archivio scadenze (`deadline_archive_folders`, `is_archived` / `archive_folder_id` / `archived_at`) e i promemoria avanzati (`remind_from` / `remind_to`, `remind_all_day` default 1); **v51** aggiunge `cost_center` su `events` (centro di costo del calendario, stesso concetto delle scadenze) e il Calendario mostra le scadenze con Ricorda «Dal..al» su tutti i giorni del range. `Database::ensureColumn` accetta identificatori con cifre (`email2`, `phone_row1_type`, …): senza questo fix la v48 poteva fallire sull’`UPDATE` di backfill e far andare in **500** ogni richiesta. Gli step 48/49/50/51, se falliscono, vengono loggati e **non bloccano il boot** (si ritentano al successivo avvio). Prima del pull fai un backup del database; dopo il pull apri il sito una volta così parte la migrazione. Se la pagina resta vecchia, ricarica PHP.

Un backup di soli conti e movimenti sta sotto i 2 MB. Se nel file ci sono documenti o file, l’upload può essere più grande: nel virtual host già in uso alza il limite a 64 MB e, in PHP, `upload_max_filesize` e `post_max_size` a `64M`, poi ricarica PHP. I file di esempio in `deploy/apache.conf` e `deploy/nginx.conf` lo fanno solo per `/app/dati/anteprima`. Su aaPanel le impostazioni PHP si cambiano dal pannello, non sovrascrivendo `public/.user.ini` se il pannello lo protegge.

Su un server già in produzione, dopo questo aggiornamento:

- le famiglie già collegate restano com'erano
- i nuovi ingressi passano da un invito, che l'altra persona deve accettare
- gli utenti già esistenti non devono cambiare password; chi viene creato o reimpostato dall'admin sì, al primo accesso
- la newsletter si invia a gruppi da 5. Tieni aperta la pagina admin finché la coda è vuota, oppure lancia `php bin/newsletter-send.php`

Su **aaPanel**, per BizPlan il codice è tipicamente in `/www/wwwroot/bizplan.it/src` (utente PHP `www`). Prima del pull fai il backup, poi aggiorna. Il pull non tocca `.env`:

```bash
cd /www/wwwroot/bizplan.it/src
# SQLite:
php -r '$db = new PDO("sqlite:database/familyplan.sqlite"); $db->exec("VACUUM INTO '\''/www/backup/bizplan-backup.sqlite'\''");'
# oppure, se usi MySQL, dump con mysqldump prima del pull
git -c safe.directory=/www/wwwroot/bizplan.it/src pull origin main
```

Crea `/www/backup` se non c’è, e dai a `www` il permesso di scriverci. Dopo il pull apri il sito una volta, così partono le migrazioni. Se la pagina resta vecchia, ricarica PHP dal pannello. In **Parametri** puoi abilitare l’assistente AI (URL, modello, API key).

`safe.directory` serve perché il repository appartiene a un altro utente di sistema. Non eseguire `chown` su `public/.user.ini`: aaPanel lo protegge.

Il **DocumentRoot** deve restare `.../src/public`. In `open_basedir` (file `public/.user.ini`) includi tutta la cartella del progetto, non solo `public/`:

```ini
open_basedir=/www/wwwroot/tuodominio.it/src/:/tmp/
```

Poi ricarica PHP dal pannello. Non toccare `.user.ini` con `chown` se il pannello lo protegge.

### Errori frequenti

- **404 su ogni pagina tranne `/`**: `mod_rewrite` non attivo o `AllowOverride All` mancante.
- **500 al primo avvio**: permessi su `storage/` o `database/`; guarda `storage/logs/php.log`.
- **Pagina bianca**: `APP_DEBUG=true` solo temporaneamente, poi rimettilo a `false`.
- **Cookie di sessione assenti**: `SESSION_SECURE=true` senza HTTPS, oppure `APP_URL` con host diverso da quello nel browser.
- **DocumentRoot sbagliato**: se punti alla cartella del progetto e non a `public/`, Apache risponde Forbidden. La radice del progetto ha un `.htaccess` che nega l’accesso.
- **open_basedir**: se PHP dice che `app/bootstrap.php` non è nel percorso consentito, allarga `open_basedir` alla cartella del progetto (quella che contiene `app/`, `database/` e `public/`).

## Aree

### Pubblica

- Pagine CMS (home, privacy, termini, altre)
- SEO: title, description, keywords, robots, Open Graph
- `robots.txt` e `sitemap.xml` dinamici
- Tema chiaro o scuro, ricordato nel browser. Senza una scelta, segue il tema del sistema
- Elenchi e tabelle (Rubrica, Calendario elenco, Scadenze, Prima nota, Schede contabili, Files, Documenti, Fatture/DDT/Preventivi/Ordini, Magazzino, Rapportini, Bacheca elenco, Turni, Componenti, Categorie, ricerca Everything e liste simili) usano righe a colori leggeri alternati: grigio chiaro / verde acqua chiaro, anche nel tema scuro. Restano i colori di stato già presenti (scadenza scaduta/oggi o con allarme attivo, turno festivo o domenica, inviti e schede evidenziate)
- Banner nelle posizioni previste e pagina cookie
- Tracciamento visite solo se l’utente accetta le statistiche (IP in hash, non in chiaro)

### Utente (`/app`)

- **Personalizza menu**: in fondo al menu laterale, **Personalizza menu** apre un pannello per riordinare le voci (trascinamento con mouse o tocco, frecce da tastiera) e mostrarle o nasconderle. L’ordine è salvato per utente e azienda (schema **v68**, migrazione non distruttiva SQLite/MySQL) e applicato dal server al caricamento, senza flash, su desktop e sul menu mobile. Le chiavi sono stabili, non le etichette né gli URL. Il server accetta solo le voci ammesse da permessi e piano; chiavi sconosciute sono ignorate e le voci nuove vanno in fondo. **Dashboard**, **Profilo** e **Sicurezza** restano sempre raggiungibili. Nascondere una voce è solo visivo e non cambia i permessi. Pulsanti **Salva**, **Annulla** e **Ripristina predefinito**.

- Panoramica / Dashboard: nelle azioni rapide del riquadro hero, in coda subito dopo **Nuovo Post-it** (stessa larghezza delle altre CTA), c’è il pulsante **Everything**: al click apre un dropdown verso il basso (non tagliato, adattato su mobile) con campo di testo e pulsante **Cerca** (anche Invio), accessibile (focus automatico, Esc, click fuori, scorciatoia `/` fuori dai campi), CSP-compliant; unico ingresso UI, invia a `/app/cerca?q=…`. La pagina risultati raggruppa per tipo con conteggi, indica il **campo** della corrispondenza (es. «Note: …»), estratto evidenziato, link alla scheda, filtro per tipo e paginazione. La ricerca è dichiarativa e copre tutti i campi non tecnici di ogni entità (testo, note/descrizioni/annotazioni incluse note riga documento, importi in formati IT/ISO, date gg/mm/aaaa e ISO, stati/etichette UI, join su cliente/categoria/cartella/allegati…); case/accent-insensitive, più parole in AND, `LIKE` con escape e SQL parametrizzato; moduli, ownership e permessi ruolo rispettati. Un test di copertura fallisce se una colonna non tecnica non è inventariata o se un campo note è escluso. Entità: rubrica (+note/allegati), preventivi/ordini/fatture/DDT (+righe), scadenze, calendario, documenti/files (+cartella), prima nota, schede contabili, magazzino (+note marchio/categoria), rapportini, bacheca, componenti, ruoli, turni, lista spesa, categorie. Nel riquadro hero verde compaiono orologio live (HH:MM:SS, fuso del client), città stimata e meteo attuale (°C) con icona colorata; un click sull’icona (pulsante accessibile) apre un pannello CSP-compliant con meteo attuale, prossime ore e previsioni dei 7 giorni (icone coerenti, min/max °C, probabilità precipitazioni, etichette IT Lun/Mar…); chiusura con Esc o click fuori; gestione offline/errori. Posizione da geolocalizzazione browser (con permesso) e fallback IP lato client via BigDataCloud, meteo da Open-Meteo (senza chiave, richiesta current+hourly+daily), cache in `localStorage` ~20 minuti (lat/lon e forecast). Filtri per periodo, per persona e per categoria. All'apertura si vedono solo i propri movimenti; si può passare a tutta la famiglia, a un componente o a tutti tranne sé. All'apertura il periodo è **Questa settimana**, dal lunedì alla domenica della settimana in corso. Incassi, spese, grafici, elenco componenti e previsione seguono quei filtri. La categoria confronta il nome, così entra anche la categoria omonima degli altri componenti; «Senza categoria» mostra i movimenti senza categoria e lascia fuori i trasferimenti. Il saldo disponibile e il calendario non cambiano con la categoria. In spese per categoria compaiono tutte le categorie con un importo, non solo le prime. Con tutta la famiglia il totale di ogni categoria somma le spese in comune e quelle di un solo componente, anche se segnate come nascoste. Sotto l'importo del periodo compare la spesa media mensile di quella categoria, in euro e in percentuale sulla media complessiva degli ultimi 3 mesi completi. I menu della categoria sono in ordine alfabetico. Il saldo disponibile è quello di oggi delle persone nel filtro Chi: il proprio saldo si vede sempre, quello degli altri solo se hanno attivato la condivisione dal profilo. La previsione mostra i prossimi 6 mesi: spese e incassi già inseriti con data futura, più una stima ricavata dalla media degli ultimi 3 mesi completi (senza contare due volte quello che è già segnato). Il calendario in evidenza mostra i tuoi avvenimenti e quelli che gli altri hanno condiviso con la famiglia
- **Assistente AI** (robot in basso a destra): chat con tool OpenAI-compatible in sola lettura su tutti i moduli coperti da Everything (rubrica, preventivi/ordini/fatture/DDT, scadenze anche per centro di costo, calendario, documenti aziendali e files, prima nota, schede contabili, magazzino, rapportini, bacheca, componenti, ruoli, turni, lista spesa, categorie) più create guidate (appuntamento, scadenza, contatto, movimento, rapportino, scheda contabile) con conferma utente. Le schede contabili si cercano con `list_ledgers` e si creano solo con `create_ledger` dopo Conferma, con la stessa validazione e gli stessi calcoli del form; non si modificano e non si cancellano. Modulo Schede contabili (profilo e piano) e permessi Vedere/Modificare del ruolo valgono anche per l’assistente. `search_app` riusa `EverythingSearch` (SQL parametrizzato, moduli/permessi/ownership). Il **microfono** usa la Web Speech API del browser (`SpeechRecognition` / `webkitSpeechRecognition`, lingua `it-IT`, risultati interim + sessione continua con riavvio dopo il silenzio): prima dell’ascolto chiede il permesso con `getUserMedia`; il secondo tap interrompe e invia il testo nel campo. **Requisiti**: HTTPS, permesso microfono, browser **Chrome / Edge / Safari** (**Firefox** non supportato, messaggio chiaro). Stati visivi: in ascolto / errore / non supportato. Header `Permissions-Policy: microphone=(self)`. È dettatura (speech-to-text), non sintesi vocale.
- **Bacheca** (voce di menu subito dopo Dashboard): post-it creati/modificati/eliminati da chi ha permesso. L’eliminazione sposta il post-it (con allegati e letture) nel **Cestino**, da cui si può ripristinare. **Condividi con azienda** è attivo di default e si può disattivare. Sui post-it condivisi gli altri componenti vedono un **numero** nel menu con i pezzi ancora da leggere; aprendo la bacheca si segnano come letti e l’autore riceve l’avviso di chi ha letto. Testo con formattazione (grassetto, corsivo, sottolineato, elenchi, link). Allegati con dropzone (PDF, Office, immagini, testo, ZIP). Elenco con filtro **Post-it attivi** (default) / nascosti / tutti, risultati per pagina, vista **Griglia** o **Elenco**, e azione **Nascondi Post-it**. In pagina c’è un **riepilogo** con i post-it **totali**, **visibili** e **nascosti** della bacheca che l’utente può vedere (rispetta i permessi; non segue Cerca né Visualizza, così i tre numeri restano confrontabili anche con un filtro) e si aggiorna dopo Nascondi, Mostra ed Elimina. **Selezione multipla** in griglia e in elenco: casella su ogni post-it e **Seleziona tutti** quelli della pagina o dell’elenco visibile. Barra con operazioni massive **Nascondi**, **Mostra** ed **Elimina**, ciascuna con richiesta di conferma. Nascondi e Mostra riusano la stessa regola del singolo post-it; Elimina sposta nel cestino come l’eliminazione singola. I post-it che non puoi modificare o eliminare vengono saltati e il messaggio dice quanti. Dopo l’azione si torna alla Bacheca con gli stessi filtri (cerca, visualizza, per pagina, pagina, griglia o elenco); il filtro resta finché non si preme **Azzera**
- **Calendario** (voce di menu, ex Appuntamenti): all'apertura si vedono solo i propri appuntamenti. Filtri **Chi**, **Tipo**, **Centro di costo** (select, opzione Tutti; unione dei centri usati su eventi e scadenze), **Cerca** (titolo, luogo, destinatario, centro di costo…) e pulsanti **Filtra** / **Stampa** (anteprima di stampa a schermo intero/popup con layout dedicato: logo e solo i risultati filtrati, senza menu; conferma con **Stampa** o **Chiudi**, orientamento Verticale/Orizzontale); toggle **Mensile** / **Settimanale** / **Elenco** (la scelta resta in query string e `localStorage`, anche dopo navigazione e modifiche). Accanto a Prec / Oggi / Succ c’è **Vai alla data** (date picker + **Vai**): salta a un giorno/mese specifico in vista mensile, settimanale ed elenco, mantenendo i filtri attivi in query (Chi, Tipo, Centro di costo, Cerca, Dal/Al, per pagina). Le scadenze con Ricorda **Dal .. al** compaiono su **tutti i giorni del range** (oltre al giorno di scadenza, senza duplicati lo stesso giorno) in mensile, settimanale ed elenco; restano escluse le archiviate e rispettano Chi/Tipo/permessi. Creazione/modifica avvenimento include il campo **Centro di costo** (schema **v51**) e gli **allegati** file (schema **v58**: PDF, Office, P7M, immagini, testo o ZIP, max 10 MB; si vedono in modifica, si possono sostituire o togliere; permesso Vedere per scaricare, Modificare per caricare). La **vista settimanale** è in stile planner: colonne lun–dom, fascia tutto il giorno, asse orario, blocchi proporzionali a inizio/fine con colonne affiancate se si sovrappongono, linea dell’ora corrente e scroll sulle ore lavorative; su mobile la griglia scorre in orizzontale. Stessi colori per tipo/stato della mensile; click sul blocco apre il dettaglio/modifica. Dal filtro Chi si apre tutta l’azienda, un collega o tutti tranne sé; in quel caso un avviso lo segnala e compaiono solo gli avvenimenti che gli altri hanno condiviso (il referente vede anche i privati dei sottoutenti). Mouse o tocco su un appuntamento mostra di chi è. Su ogni avvenimento la persona interessata è, di default, se stessi. In **vista elenco** ci sono risultati per pagina e **Vai** a una pagina specifica, come su scadenze e rubrica. L’elenco (mese e Tutti) usa la stessa larghezza delle altre sezioni. Su ogni riga gestibile ci sono **Modifica** e **Duplica**, anche per le scadenze. Si modifica o elimina il proprio appuntamento; **Duplica** apre lo stesso form di modifica già compilato, con tutti i campi modificabili (allegati dell’originale non copiati, si possono caricare sul duplicato). Il referente può gestire anche quelli dei sottoutenti; con permesso edit sul condiviso si gestiscono gli eventi condivisi. La visione del calendario condiviso dipende dal permesso del ruolo
- **Scadenze**: di default elenco solo **Da fare** (non completate); dal filtro Stato si vedono anche completate, disattivate, **Archiviate** o tutte. Le archiviate sono fuori da elenco attivo, dashboard, calendario e promemoria; in vista Archiviate si filtrano per **cartella di archivio** e si possono **ripristinare** (singolo o massivo). Azione massiva **Riapri**, accanto a Completa: riporta a non completate le scadenze spuntate che puoi modificare, come Riapri sulla riga (una scadenza già passata riaperta non si richiude da sola); le voci già aperte e quelle senza permesso vengono saltate e il messaggio dice quante. Azione massiva **Archivia** (con Seleziona tutte): scegli una cartella esistente o **+ Nuova cartella…**. Filtri su due righe (ambito/stato e destinatario/importo), con **Tipo destinatario**, **Centri di costo** a pillole come in Schede contabili (dal menu «Aggiungi centro» si scelgono uno o più centri già usati, ognuno diventa una pillola con × per toglierlo; senza pillole valgono tutti i centri; la scelta resta nell’URL `centro_costo[]` con Cerca, paginazione, Stampa e ritorno dalle azioni, i vecchi link con un solo `centro_costo` funzionano ancora e Azzera toglie le pillole), destinatario, chi paga, importo e risultati per pagina. L’etichetta di stato per le scadenze oltre la data è **Scaduta** (non più «Passata»). **Vicina** indica una scadenza nei prossimi 7 giorni e non è un allarme: campanello e riga evidenziata compaiono solo se la scadenza è scaduta, è oggi, oppure è già iniziata la finestra **Ricorda**. Dopo modifica, completamento, eliminazione, annulla, archivia/ripristina, azioni massive o ritorno dalla pagina di edit i filtri (e la paginazione) restano attivi: il redirect usa solo path interni `/app…` (niente open redirect, parametro `to` via `safe_app_path`). Colonna **Importo**, pulsante **Stampa** sempre visibile (anteprima dedicata con solo le filtrate, poi conferma stampa; righe a sfondo alternato bianco/grigio chiaro). In creazione/modifica: **Tipo destinatario** (prima del centro di costo), **Centro di costo** opzionale, cadenza rate **Bimestrale** oltre a mensile/trimestrale/semestrale/annuale e **allegati** file (stessi tipi e limite delle altre sezioni, schema **v58**). In **Ricorda**: oltre alle ore già presenti c’è **Dal .. al** (intervallo data/ora, campi che compaiono scegliendo l’opzione) e il flag **Ricorda tutto il giorno** (spuntato di default; sulle esistenti resta ON via migrazione v50). Selezionando una o più scadenze compare il **Totale** degli importi selezionati. Dalla dashboard, accanto a **Nuovo movimento**, c’è **Nuova scadenza**. **Importa da Excel** (pulsante accanto a Nuova scadenza): apre la pagina di import, da cui scarichi il template (`template_scadenze.xlsx`) con colonne `data scad.`, `restano gg`, `a favore di`, `descrizione`, `importo`, `restano s/do`; in importazione si mappano data → scadenza, a favore di → destinatario, descrizione → titolo, importo → importo (le colonne «restano» sono ignorate). Le righe già presenti (stessa data, titolo, destinatario e importo) o ripetute nel file vengono saltate. Opzione per condividere le righe importate con l’azienda. Migrazione **schema v50** (idempotente, non blocca il boot se fallisce): backup DB, pull, un accesso al sito
- **Documenti** e **Files**: **Documenti aziendali** hanno elenco con Visualizza / Modifica / Elimina e caricamento in pagina dedicata; condivisione predefinita **Tutta l’azienda**; campi fornitore, categoria, centro di costo, descrizione, n° fattura, data, valuta, **Data scadenza** e **Ricorda scadenza** (crea una Scadenza visibile anche nel Calendario). I documenti aziendali **non** compaiono in Files. **Files** mostra i file caricati lì e gli allegati da Rubrica, Bacheca, Rapportini, Prima nota, Schede contabili, Scadenze, Calendario e Componenti, con spazio, filtri Tipo file / Origine / Condivisione e azioni Visualizza / Scarica / Modifica / Elimina (cestino). **Anteprima in-app** (modale): PDF (pdf.js locale, pagine/zoom/ricerca), DOCX (mammoth.js), XLSX (SheetJS, schede per foglio, sola lettura), immagini e testo; **P7M** (CAdES/PKCS#7) con estrazione lato server del contenuto originale (openssl `smime`/`cms -verify -noverify`, fallback ASN.1), anche buste annidate (`.pdf.p7m.p7m`), senza verifica firma; pulsante **Salva come PDF** (PDF: scarica originale; Office/HTML: html2pdf.js client-side, con fallback stampa browser; se sul server c’è LibreOffice `soffice --headless` viene usato come percorso preferito con fallback automatico). Librerie in `public/assets/vendor/` con `VERSION.txt` e `LICENSE`. Upload ammessi anche `.p7m`. In entrambe le sezioni ci sono **cartelle annidate** (per kind: documenti e file restano separati): breadcrumb visibile **casa Radice › Cartella › Sottocartella** (cartella corrente in grassetto e non cliccabile), titolo **Cartella: NOME** con icona quando si è dentro una cartella, pulsanti **Torna a Radice** / **Cartella superiore** (solo dentro una cartella) e selettore rapido **Tutte le cartelle**; elenco con sezione **Cartelle** (sottocartelle della posizione corrente, icona, conteggio, Apri / Rinomina / Elimina) e sezione **File/Documenti** sotto; cartella vuota con messaggio **Questa cartella è vuota** e azioni utili; spostamento singolo con **Sposta** inline (Radice inclusa); **Seleziona tutto** e barra «N selezionati · Sposta in: [cartella] [Sposta] · Elimina · Deseleziona» (solo file/documenti gestibili; logica in `app.js` per CSP); rinomina/eliminazione cartella che **sposta il contenuto nella cartella superiore** senza cancellarlo. **Nuova cartella** e **caricamento** aprono pagine dedicate con banner **Verrà salvato/creata in: Radice / …** (destinazione modificabile) e Annulla che torna alla cartella corrente (`?cartella=`); dopo caricamento/creazione/spostamento/eliminazione il redirect resta nella cartella di lavoro e il flash indica la cartella (es. «Caricamento completato in test») con link **Vai alla radice**. Migrazione automatica **schema v47**: tabella `company_asset_folders` e colonna `folder_id` su `company_assets` — backup DB, pull, poi un accesso al sito per far partire la migrazione. Su **Bacheca**, **Files** e **Documenti** i contenuti condivisi hanno **letture**: badge non letti nel menu, conteggio «letto da» per l’autore e avvisi di lettura. Nelle dropzone, dopo la selezione, **Cambia** e **Rimuovi** permettono di correggere il file. Il menu Tipo file è in Azienda → Parametri
- **Prima nota** (ex Movimenti): pulsante **Stampa** dei movimenti filtrati (anteprima con layout dedicato, poi conferma), filtri e frecce di ordinamento sulle colonne, compreso il filtro tra movimenti già avvenuti e previsti e il filtro per categoria (stesso nome per tutta l’azienda). Su ogni movimento si può attivare **Nascondi a famiglia**: resta visibile solo a chi lo ha registrato (il referente li vede comunque), e non entra negli elenchi, nei totali, nei grafici, nei budget e nel saldo disponibile degli altri. Nel tipo di movimento le voci sono **Uscita**, **Entrata** e **Trasferimento**; se nel profilo è attivo il salvadanaio compaiono anche **Inserisci in salvadanaio** e **Prelievo da salvadanaio**. Un **trasferimento** sposta il saldo dal proprio conto al conto di un altro componente e non entra in entrate, uscite, budget né grafici. Un **versamento** nel salvadanaio non è un’uscita: viene tolto dal saldo del conto e la pagina Salvadanaio lo somma. Un **prelievo** toglie l’importo dal salvadanaio e lo rimette su un conto, oppure lo sposta in contanti senza rientrare nel saldo di nessun conto. Non si può prelevare più di quanto c’è nel salvadanaio a quella data, e non si può cancellare un versamento se un prelievo resterebbe scoperto. **Nuovo movimento** e **Spesa futura** aprono una pagina dedicata; una spesa futura è un movimento con data successiva a oggi, segnato come Prevista. Si modifica o elimina il proprio movimento; il referente può gestire anche quelli dei sottoutenti. Sulla riga ci sono le icone **Visualizza**, **Modifica**, **Duplica** ed **Elimina**. **Visualizza** apre un popup con data, tipo, importo, conto, categoria, pagamento, descrizione, allegati e autore; **Chiudi** lo chiude e i filtri dell’elenco restano. L’icona compare su ogni movimento visibile, anche in sola lettura. **Duplica** apre il form già compilato con tutti i parametri (tipo, importo, conto, categoria, modalità di pagamento, data, descrizione, trasferimento, salvadanaio, Nascondi all’azienda, allegati da ricaricare): si possono cambiare prima di **Registra**, che crea un nuovo movimento e lascia l’originale. Elenco con caselle, **Seleziona tutti** sulla pagina corrente ed **Elimina** massivo con conferma: i movimenti spuntati vanno nel cestino, come l’eliminazione singola. Dopo apertura, modifica, duplica, eliminazione (anche massiva) o chiusura del form i filtri di ricerca restano attivi fino ad **Azzera**: il ritorno (`to`) passa da `safe_app_path`, come in Scadenze e Schede contabili
- **Anagrafiche fiscali**: in Azienda → Dati fiscali il referente salva ragione sociale (o nome e cognome), partita IVA, codice fiscale, regime (RF01, RF19, …), sede, PEC, IBAN e numero iniziale delle fatture. In Rubrica ogni contatto ha tipo soggetto (azienda, privato, PA), P. IVA, CF, indirizzo strutturato, codice SDI e PEC; P. IVA e CF italiani sono controllati nel formato e nel carattere di controllo. Import CSV e verifica facoltativa VIES. I documenti commerciali si collegano al contatto e copiano i dati fiscali sul documento.
- **Fatture elettroniche**: XML FatturaPA FPR12 (FPA12 verso PA) conforme allo schema ufficiale 1.2.3 e alle specifiche 1.4, senza valori segnaposto. TD01 e TD04 (totale o parziale, collegata alla fattura originale), aliquote multiple, Natura, riferimento normativo, forfettario, bollo virtuale, ritenuta, cassa, sconti di riga, pagamenti anche a rate. Calcoli decimali. Prima dell’emissione l’app elenca in italiano i dati mancanti. Di default l’utente scarica l’XML e lo carica sul portale Fatture e Corrispettivi. Con il servizio **Fatturazione elettronica SDI** acceso (admin, spento di default) compare **Invia allo SDI** dopo la validazione XSD, tramite l’interfaccia `SdiTransmitterInterface`. Schema XSD in `resources/fatturapa/`.
- **Emissione**: le bozze fiscali non hanno numero definitivo. All’emissione, in transazione, si assegna un progressivo univoco per azienda e anno. La fattura emessa non si modifica né si elimina (anche cestino). Si corregge con nota di credito; se l’utente segna lo scarto SDI può correggere mantenendo numero e data. Log di emissione, download XML e cambi di stato.
- **Incassi**: all’emissione si creano scadenze collegate. Incassi totali o parziali generano un’entrata sul conto scelto e aggiornano lo stato (da incassare, parziale, pagata, scaduta). Nota di credito storna senza doppioni. Scadenzario clienti e sollecito email con anteprima.
- **Fatture, preventivi, ordini e DDT**: nuovo e modifica usano lo stesso form a coppie allineate (etichette sulla stessa riga, campi della stessa altezza). Sulla fattura **Tipo fattura** e **Numero** stanno sulla stessa riga; l’hint di numerazione resta sotto Numero senza spostare il campo accanto. Accanto a **Note** c’è **Visibile in stampa**, attivo di default: se è spento, note non compaiono in stampa né in anteprima. Le fatture già salvate restano con le note visibili. Sezioni apribili **Fatturazione elettronica** (barra a pulsante, tutta cliccabile, con freccia che cambia verso da chiusa ad aperta) (Allega PDF, Pubblica Amministrazione, codice destinatario, PEC, esigibilità IVA, emesso in seguito a, pagamento, istituto, IBAN, beneficiario, TipoDocumento TD01 e attributi avanzati) e **Contributi e ritenute** (stessa barra apribile; cassa % e ritenuta %). Migrazioni **schema v57** e **v62** (idempotenti, non bloccano il boot se falliscono). I documenti già salvati restano consultabili.
- **Schede contabili** (voce di menu subito dopo Prima nota): partitario raggruppato per soggetto con colonne data fattura, descrizione (e note se presenti), imponibile, **cassa** (importo e %), IVA, totale fattura, ritenuta %, importo ritenuta, netto, dare, avere, saldo progressivo (dare − avere), gg incasso e descrizione pagamento. Filtri come le altre sezioni (dal/al, componente, soggetto, **centri di costo a pillole**, **Fornitore** (stesso campo soggetto della scheda), **Stato** Tutte (anche completate, predefinito) / Da completare / Completate, cerca anche nelle note e negli **importi**: se il testo è un importo in scrittura italiana, es. `122`, `122,00`, `1.220,00`, `€ 1.220`, trova le schede con quell’importo in imponibile, cassa, IVA, totale fattura, ritenuta, netto, dare o avere, oltre ai risultati testuali; senza segno vale anche per l’importo negativo, con il meno, es. `-1.220,00`, solo per quello negativo; lo zero non conta come importo) e risultati per pagina: dal menu «Aggiungi un centro di costo» si aggiungono uno o più centri, ognuno diventa una pillola con × per toglierlo; senza pillole valgono tutti i centri; i centri scelti restano nell’URL (`centro_costo[]`) dopo Applica filtri e valgono per elenco, totali filtrati, somma della selezione e Stampa; Azzera li toglie. Dall’elenco filtrato, aprendo una scheda con **Modifica**, **Duplica** o **Nuova Scheda contabile**, l’uscita con **← Schede contabili**, **Salva** o **Registra** (e Duplica dentro la modifica) torna all’elenco con gli stessi filtri, pillole dei centri di costo e pagina comprese, finché non si preme **Azzera**; come in Scadenze il ritorno (`to`) passa da `safe_app_path`, quindi solo path interni `/app…`; sopra l’elenco i totali filtrati di imponibile, cassa, IVA, totale, dare, avere, saldo, ritenute e netto. **Selezione multipla** come in Scadenze: casella per riga e **Seleziona tutte** (righe della pagina); la barra mostra «Totale selezionate (N voci)» con somma di imponibile, cassa, IVA, totale, ritenuta, netto, dare, avere e saldo delle righe spuntate (logica in `app.js`, CSP invariata). **Operazioni massive** come in Scadenze, nella stessa barra: **Completa** segna come completate le schede spuntate, **Riapri** le riporta a non completate (come Riapri sulla riga; le schede già aperte vengono saltate e il messaggio dice quante), **Condividi con l’azienda** e **Non condividere** cambiano Nascondi all’azienda (solo su schede proprie o, per il referente, dei sottoutenti; i pulsanti di condivisione compaiono se in pagina c’è almeno una scheda propria); ogni azione chiede conferma, salta le righe senza permesso (il messaggio dice quante) e torna all’elenco con gli stessi filtri, pillole dei centri di costo comprese. Una scheda completata ha la descrizione barrata e il badge «Completata»; su ogni riga **Completata** / **Riapri**, **Modifica**, **Duplica** ed **Elimina** sono icone sulla stessa riga, con il nome dell’azione al passaggio del mouse (`title` e `aria-label`). Completata / Riapri fa lo stesso per la singola scheda. Completare non cambia importi, totali o saldo. Pulsante **Stampa** con anteprima del flusso esistente su quanto filtrato (colonna cassa e totali di imponibile, cassa, IVA, totale, ritenuta, netto, dare, avere, saldo): il foglio usa tutta la larghezza, in A4 orizzontale con margine uniforme di 10 mm, e la descrizione ha testo un po’ più grande e la colonna più larga; la tabella ha griglia leggera, righe alternate stampabili, schede mai spezzate tra due pagine e la riga dei totali delle schede stampate in fondo, dopo l’ultima scheda. **Nuova Scheda contabile** e la modifica aprono la stessa scheda/form: soggetto e data fattura, poi **Descrizione** su una riga intera a tutta larghezza (anche su mobile) e centro di costo sotto; riga imponibile, **Cassa %**, importo cassa, **IVA %**, importo IVA; riga totale fattura, **Ritenuta d’acconto %**, importo ritenuta, netto, dare e avere; riga **Data**, gg incasso e descrizione pagamento; riquadro **NOTE**. Calcolo (regola della fattura professionale): importo cassa = imponibile × cassa %; base IVA = imponibile + cassa; importo IVA = base IVA × IVA %; totale fattura = imponibile + cassa + IVA; importo ritenuta = imponibile × ritenuta %; netto = totale fattura − ritenuta. Gli importi calcolati (cassa, IVA, totale, ritenuta, netto) sono **modificabili a mano**: l’etichetta passa da «calcolato» a «manuale» e l’importo scritto resta, anche dopo il salvataggio e alla riapertura della scheda, finché non si cambia l’imponibile o la percentuale (o l’importo) da cui dipende; **Ricalcola** torna al calcolo automatico. Un importo manuale alimenta quelli successivi (es. IVA manuale → totale e netto). In salvataggio il server rifà lo stesso calcolo e tiene solo gli importi segnati manuali. Tutti gli importi accettano il **segno negativo** (es. nota di credito `-1.000,00`, anche col segno −): imponibile, cassa, IVA, totale, ritenuta, netto, dare e avere; le percentuali restano tra 0 e 100. **Duplica** (in elenco su ogni riga visibile e in testa alla scheda in modifica) apre il form «Duplica scheda contabile» già compilato con tutti i campi dell’originale, compresi importi manuali e Nascondi all’azienda, tutti modificabili; **Registra** crea una nuova scheda dell’utente che duplica, l’originale non cambia. Si può duplicare una scheda che si può vedere (propria, del sottoutente per il referente, o condivisa con permesso Vedere). Gli **allegati non vengono copiati**: il form lo segnala e si possono ricaricare. Allegato file. Campi obbligatori: soggetto, data, imponibile, IVA %, dare, avere, descrizione pagamento, centro di costo. **Descrizione** e note sono facoltative (si può salvare, anche in modifica, con descrizione vuota; elenco e stampa mostrano la riga con la cella vuota); cassa % e percentuale ritenuta sono facoltative (vuoto = 0). **Nascondi all’azienda** come in Prima nota: il referente vede e gestisce anche i record dei sottoutenti. Modulo attivabile dal profilo; permesso ruolo Vedere/Modificare. Everything cerca anche note, cassa %, importo cassa, IVA %, percentuale ritenuta, importo ritenuta e netto. Migrazione **schema v53** (idempotente, non blocca il boot se fallisce): note, percentuale, importo ritenuta e netto. Migrazione **schema v54**: aggiunge **IVA %** e la ricava dagli importi IVA già salvati, senza modificare imponibile, importo IVA e totale esistenti. Migrazione **schema v55** (idempotente, non blocca il boot): colonne `pension_fund_percent` e `pension_fund_amount` (cassa a 0 sulle schede esistenti; nessun importo già salvato viene riscritto, e un importo salvato diverso dal calcolo si riapre come «manuale»). Migrazione **schema v56** (idempotente, non blocca il boot): colonna `is_completed` (0 sulle schede esistenti, importi invariati); backup DB, pull, un accesso al sito
- Lista della spesa: voce nel menu laterale e, in basso, come **Spesa**. Il menu in basso è Dashboard, Bacheca, Calendario, Rapportini e Files. Si aggiungono, modificano e eliminano le voci; modifica ed elimina sono icone sulla stessa riga. Una voce completata diventa più chiara e barrata. **Condividi con la famiglia** si salva da solo e resta attivo anche aggiungendo altre voci: gli altri componenti vedono la lista aperta e possono segnare le voci, ma non modificarle (il referente può gestirle). **Archivia lista della spesa** chiude la lista corrente e la sposta in **Liste spesa completate**, dove resta consultabile, modificabile ed eliminabile da chi l’ha creata o dal referente
- **Rapportini**: elenco con filtri (Chi, date, cerca), risultati per pagina, azioni **Visualizza** / **Modifica** (il referente modifica anche i rapportini privati dei sottoutenti); nella scheda **Stampa** apre l’**anteprima di stampa** (layout a sezioni: etichette grigie / valori bianchi, tabelle con righe alternate); la dialog di sistema parte solo dopo **Stampa**. Di default «Condividi con l’azienda» è selezionato in creazione. Tutte le stampe (calendario, scadenze, prima nota, schede contabili, magazzino, componenti, ruoli, preventivi/ordini/fatture/DDT, rapportini; fallback «Salva come PDF» del visualizzatore file) passano dallo stesso flusso CSP-compliant di anteprima + conferma, con scelta orientamento
- **Rubrica**: **Importa vCard** (pulsante accanto a Nuovo contatto) legge file `.vcf` esportati da Outlook (vCard 2.1 / 3.0 / 4.0, anche multi-contact in un file): upload → anteprima con checkbox → conferma; mappa nome/cognome/titolo/società/posizione/telefoni/email/indirizzi/note/foto se presente; i duplicati sensati (stessa email, stesso telefono normalizzato o stesso nome+cognome) restano deselezionati e vengono saltati. Scheda contatto stile Outlook (form e visualizzazione, senza overflow orizzontale su desktop/mobile fino a 320px): in alto **Titolo** (select stretto ~120px: Sig./Dott./Ing./…), **Nome** e **Cognome** separati (più secondo nome), Società, Posizione; **Memorizza come** (ex «Archivia come») è un menu con etichette calcolate dai campi (es. «Cognome, Nome — Rossi, Mario», «Nome Cognome», Società, «Cognome, Nome (Società)», …) e un’**anteprima live** CSP-safe («In rubrica: … · Nome e cognome: …») aggiornata mentre si digita; in sola lettura l’intestazione mostra **Nome e Cognome insieme** sotto il valore memorizzato. La foto si carica solo dal pulsante **Carica foto** / **Cambia foto**: l’`<input type=file>` della foto e quello degli allegati (`.upload-input`) sono `display:none` (nessun overlay invisibile che apriva per errore il selettore file sulle altre righe; si apre solo da **Carica/Cambia foto** o dal pannello allegati). Foto/avatar a destra; sezione Internet (Email 1/2/3 con Visualizza come, pagina Web, IM); Numeri di telefono (Ufficio/Abitazione/Fax uff./Cellulare con tipo selezionabile); Indirizzi (Ufficio/Abitazione/Altro, casella Indirizzo postale) con indirizzo strutturato (via, civico, CAP, città, provincia), note, allegati (dropzone moderna, apri/anteprima) e posizione facoltativa su mappa (lat/lng sul contatto, ripristinate alla visita successiva). **Cerca indirizzo** usa Nominatim/OpenStreetMap (gratis, preferenza Italia) lato server con User-Agent dedicato, normalizzazione delle abbreviazioni italiane (`V.`, `P.zza`, `C.so`, civico `12/A`, `n.`…) e fallback progressivo della query (completa → senza civico → via+città…); in caso di nessun risultato o errore mostra un messaggio chiaro e lascia compilare/fissare il punto a mano sulla mappa. Sulla mappa in crea/modifica: pin trascinabile, tocco sulla mappa, due azioni distinte **Usa la mia posizione** (`navigator.geolocation`, con messaggi per permesso negato / errore / timeout) e **Usa posizione corrente sulla mappa** (centro/pin attuale dopo lo spostamento), più **Salva posizione** (memorizza lat/lng nei campi del contatto, reverse geocode via `/app/rubrica/geocode?lat=&lon=` per aggiornare i campi indirizzo e feedback chiaro) e **Rimuovi** / **Ripristina** (torna alle coordinate già salvate). Leaflet e PNG marker (`public/assets/vendor/leaflet/images/`) sono same-origin sotto `/assets/vendor/leaflet/` (CSP `script-src 'self'`, tile OSM in `img-src`); `app.js` imposta `L.Icon.Default.imagePath` e usa `L.icon()` con URL assoluti — **non** `Icon.Default.mergeOptions` con path assoluti (Leaflet li antepone a `imagePath` e il segnaposto risulta rotto). Un tocco sul numero apre la chiamata (`tel:`). In scheda, con posizione salvata, i pulsanti **Naviga**, Apple Maps, Waze e App mappe aprono il navigatore e si vedono le coordinate. **Condividi con l’azienda** rende il contatto visibile agli altri (etichetta **Rubrica di …**); modifica ed elimina spettano a chi l’ha creato, al referente, o (sul condiviso) a chi ha permesso edit. Sui contatti condivisi i colleghi con permesso possono aggiungere note firmate. L’elenco ha indice A–Z, risultati per pagina e salto tra pagine come le scadenze. Lo spazio file totale per utente ha una soglia (default 200 MB, espandibile dall’admin)
- Categorie: elenco con colore, filtro per tipo e ricerca per nome. **Nuova categoria** e la modifica aprono una pagina dedicata; elimina è un'icona. Se un componente ha già una categoria con nome uguale o simile, prima del salvataggio compare un avviso: si può cambiare il nome oppure salvare comunque
- Tema chiaro o scuro, come sul sito pubblico. Gli elenchi delle sezioni usano righe alternate grigio chiaro / verde acqua chiaro. Dove un elenco ha i filtri, Invio in un campo di testo, data o select applica i filtri come il pulsante (Cerca, Filtra o Applica filtri); il pulsante resta
- Budget mensili/annuali. La spesa conteggiata è quella di tutta l’azienda, per categorie con lo stesso nome. Un budget annuale usa l'anno intero
- Conti (corrente, risparmio, contanti, carta): elenco con icone per modificare ed eliminare. **Aggiungi conto** apre una pagina dedicata. Il saldo non include i movimenti futuri. Un conto con movimenti non si può eliminare
- **Previsioni** (`/app/previsioni`): visibile solo a chi vede le finanze (Prima nota, fatture, schede o scadenze). Calcola il saldo previsto giorno per giorno a 30, 60 e 90 giorni dai conti scelti, con incassi da scadenza o realistici (ritardo medio del cliente; sotto 3 incassi usa la media azienda; senza storico zero). Le fatture scadute si mostrano a parte e si possono datare o escludere solo nella previsione. Le spese ricorrenti si suggeriscono dallo storico e si confermano a mano, senza doppio conteggio con fatture e scadenze. Preventivi: tasso di accettazione sui chiusi degli ultimi 12 mesi; l’inclusione dei preventivi aperti pesati è spenta di default. Accantonamento tasse stimato (IVA ordinario o forfettario) con liquidità libera, da verificare con il commercialista. Scenari salvati che non alterano i dati reali. Margine per commessa dalle commesse registrate, con ore e materiali dei rapportini collegati e spese con la stessa commessa, senza contare due volte la stessa spesa. I rapportini senza commessa restano raggruppati per numero. Riepilogo email del lunedì facoltativo, spento di default: `php bin/previsioni-settimana.php` (il lunedì) oppure `--force`. Migrazione **schema v64**, idempotente e non distruttiva.
- **Azienda** (`/app/azienda`): tab **Dati fiscali**, **Componenti**, **Ruoli**, **Turni** (se permesso), **Parametri**, **Configurazione**, **I miei dati**. I campi fiscali stanno nella tab Dati fiscali, non in Configurazione.
  - **Componenti**: filtri (cerca, stato, ruolo, per pagina), **Aggiungi** / **Modifica** / **Attiva** / **Disattiva** / **Stampa elenco** (anteprima + conferma). La scheda anagrafica ha nome, cognome, data di nascita, indirizzo, CAP, città, provincia, email, telefono, documenti allegati e checkbox **Aggiungi in Rubrica** (attivo di default). Gli utenti già collegati vengono sincronizzati nell’anagrafica. Resta **Invita utente** (account già registrato): l’invito arriva via email, scade dopo 7 giorni e condivide calendario, spese e budget solo dopo l’accettazione. Solo il referente invita, rimuove o gestisce ruoli; ognuno può uscire da solo
  - **Ruoli**: filtri, elenco, crea / modifica / elimina e stampa. Per ogni ruolo si impostano i permessi **Vedere** / **Modificare** sul contenuto condiviso: Rubrica, Calendario, Rapportini, Documenti, Files, Scadenze, Prima nota, Schede contabili, Magazzino, Preventivi, Ordini, Fatture, DDT, Turni, Bacheca. Il referente ha sempre tutti i permessi. I dati personali restano sempre accessibili; senza «vedere» non si vede il condiviso degli altri (e le voci di menu corrispondenti spariscono); senza «modificare» non si può condividere o aggiornare il magazzino/documenti aziendali
  - **Turni** (`/app/azienda?tab=turni`): due viste — **Griglia** (settimanale, inizio/fine/ore per dipendente, salvataggio settimana) e **Per collega** (mese + collega: intestazione «MESE ANNO codice-ruolo Nome», tabella Data / Ore presenza / Descrizione). La vista collega include **lun–ven, domeniche e festivi nazionali italiani** (fissi + Pasquetta), evidenziati con badge/stile distinto; i sabati compaiono se c’è un turno o se sono festivi. Ore in formato IT `8,00` o pillola **ASSENTE**; descrizione da etichetta/note. Con permesso modifica: click riga / **Aggiungi** / **Modifica** apre dialog (inizio, fine, descrizione, ASSENTE) che riusa il salvataggio turni. Filtri e azioni allineati (Mese, Collega, Mostra, Prec/Succ/Questo mese, Stampa). **Stampa** in entrambe le viste usa l’anteprima CSP come Calendario/Scadenze (`data-print-sheet` → dialog → `window.print`). Nella stampa **Per collega** la colonna Data mostra solo data + abbreviazione giorno (es. `06/12 Dom`), senza «Domenica» né il nome della festività; i badge festivi restano a schermo
- Profilo, scelta della newsletter, condivisione del saldo con l’azienda e 2FA con codici di recupero. Dal profilo si attivano **Visualizza saldo** (il saldo di panoramica e conti, calcolato con entrate e uscite) e **Abilita Salvadanaio**
- **I miei dati** (tab in **Azienda**, anche dal profilo): tab **Esporta**, **Importa** e **Cancella dati**; esporti e reimporti profilo e dati inseriti, scegliendo le sezioni. Il file è JSON. La password, la verifica in due passaggi e l’appartenenza all’azienda non ci entrano. In importazione si sceglie se aggiungere copie o sostituire le sezioni selezionate. Il magazzino entra solo con le voci che hai registrato tu. Flag **Compatibile con FamilyPlan** (export) e import dei file FamilyPlan con flag «Compatibile con BizPlan». `/app/dati` reindirizza al tab Azienda
- **Magazzino** (`/app/magazzino`): marchi, categorie, prodotti, carichi, scarichi, rettifiche e giacenze, con **Stampa** (anteprima + conferma) dell’elenco filtrato della tab attiva. È dell’azienda: accesso in lettura/scrittura regolato dal ruolo. Un prodotto ha codice, unità, scorta minima, costo, ubicazione e fornitore sul carico. Lo scarico non supera la giacenza. La rettifica imposta la quantità contata. Sotto scorta compare quando la giacenza scende alla scorta minima. Il valore è giacenza per costo medio, aggiornato dai carichi che indicano un costo
- **Cestino**: avvenimenti, scadenze, contatti, movimenti, schede contabili, rapportini, documenti commerciali, **post-it** e **Files** eliminati restano qui con ripristino o cancellazione definitiva; sull’icona del menu compare il **numero** degli elementi presenti
- In fondo al menu: la versione impostata nei parametri, il link About e il pulsante **Installa come webapp**. L'icona della scorciatoia è il logo del sito (anche le icone maskable PWA). Su Android, Windows, Chrome ed Edge il pulsante apre la finestra di installazione e crea la scorciatoia tra le app. Sul telefono, nel sito pubblico, il pulsante resta fisso in basso così non resta sotto i contenuti. Su iPhone e iPad il pulsante indica Condividi e poi Aggiungi a Home, perché Safari non consente l'installazione automatica. La scorciatoia apre l'area personale.

I conti restano del singolo utente. I record user-scoped restano del creatore, ma il **referente** può modificarli/cancellarli (anche se privati). Dopo l'accettazione di un invito, incassi, spese e avanzamento dei budget usano i membri della stessa azienda (nei limiti del ruolo). Un avvenimento entra nel calendario degli altri solo se è stato condiviso e il ruolo consente di vederlo (il referente li vede sempre).

### Admin (`/admin`)

Il menu è in tre riquadri colorati, senza titoli: Dashboard, Visite, SEO, Utenti, **Profili commerciali**, Statistiche, Sondaggi e Newsletter; poi Banner, Pagine, Template e Cookie; poi Aspetto, Parametri e Account. Esci sta sotto.

- Parametri: nome sito, tagline, timezone, versione mostrata in fondo al menu (per esempio V. 1.1), pagina About con lo stesso editor a blocchi delle pagine, registrazioni, 2FA obbligatoria, assistente AI (URL API compatibile OpenAI, modello e chiave), SMTP e invio di prova
- **SDI** (`/admin/sdi`): integrazione OpenAPI (specifica `sdi.openapi.json`). Interruttore spento di default. Ambiente Sandbox `test.sdi.openapi.it` o Produzione `sdi.openapi.it` (conferma obbligatoria). Token Bearer distinti, cifrati con `APP_KEY` (in pagina solo le ultime 4 cifre). Verifica connessione in sola lettura (`GET /business_registry_configurations`). Attivazione solo dopo verifica riuscita. Callback `/sdi/callback` con segreto in `auth_header`. Abilitazione per piano e per azienda, approvazione partita IVA, registrazione `POST /business_registry_configurations` e `POST /api_configurations`. Codice destinatario predefinito `JKKZDGR`. Quote mensili, tetto globale, costo unitario. Migrazione **schema v65**.
- **Fatture fornitori** (`/app/fatture-fornitori`): archivio unico per fatture SDI, file XML/P7M/ZIP e inserimento manuale. Funziona anche con OpenAPI spento. Migrazione **schema v67** (la v66 resta l’IP delle visite).
- Aspetto: logo (altezza da 24 a 150 px, titolo visibile o nascosto), icona, colori (incluso il testo dei pulsanti) e font per tutti gli utenti
- Newsletter in HTML, con lo stesso editor a blocchi delle pagine (testo formattato, immagini, slide e video). Parte solo verso gli utenti attivi che hanno accettato la newsletter, a gruppi di 5 per non andare in timeout. Se l'invio SMTP fallisce, dalla stessa pagina si può riprovare. In alto si vede quante newsletter sono partite e quante email sono state consegnate. L'archivio elenca ogni invio; il dettaglio mostra il messaggio partito e l'esito di ogni destinatario
- Pagine: elenco con icone e pagina separata. Editor a blocchi con barra a icone (grassetto, corsivo, sottolineato, barrato, link, allineamento, elenco puntato o numerato). Si possono inserire immagini, slide e video (YouTube, Vimeo o file MP4/WebM), con anteprima nel template scelto
- Template: elenco e creazione su pagina separata, sezioni visive e anteprima. Placeholder: `{{title}}`, `{{content}}`, `{{excerpt}}`, `{{site_name}}`, `{{site_tagline}}`
- SEO globale
- Banner: posizioni, immagine e conteggio di visioni e click
- Sondaggi brevi in registrazione o nell’area utente
- Testi e consensi cookie
- Statistiche globali di incassi e spese, con filtri e grafici, senza dettaglio per singola persona. **Questa settimana** usa il lunedì–domenica della settimana in corso
- Visite: mappa dei paesi, browser, sistema, dispositivo e pagine. Filtri per data, paese, browser e dispositivo. Un clic su un paese della mappa mostra solo quei visitatori. L’IP resta in hash: il paese si calcola al momento della visita, quindi le visite precedenti a questo aggiornamento non hanno un paese
- **Utenti**: creazione, modifica di nome, email, password, soglia spazio file (default 200 MB), piano, stato abbonamento e scadenze. Elenco a **albero** con piano/stato/scadenza per i principali; azioni per **prolungare la prova** o **attivare un piano** manualmente. Disattivando/riattivando un principale si disattivano/riattivano anche le utenze sotto di lui. Una password impostata dall'admin va cambiata al primo accesso
- **Piani commerciali** (`/admin/profili`): piani a pagamento (prezzo mensile/annuale, spazio file, max utenti, moduli, limite AI, prova, Stripe Price ID, badge, feature, pubblico). Si assegnano agli utenti principali. Pagina pubblica `/prezzi`. Con prova scaduta l’app resta in sola lettura (GET ok; scritture bloccate tranne profilo/sicurezza/logout)
- 2FA dell’amministratore

## Sicurezza

Mitigazioni applicate in applicazione e, in produzione, da web server:

| Controllo | Dettaglio |
| --- | --- |
| CSRF | Token per ogni POST |
| Password | Argon2id (o bcrypt). Recupero da «Password dimenticata?» con link a scadenza |
| Sessioni | `HttpOnly`, `SameSite=Strict`, regeneration, `use_strict_mode` |
| 2FA | TOTP RFC 6238 + backup codes hashati. Dopo la password, al massimo 5 codici ogni 15 minuti |
| Azienda | Invito con accettazione. Solo il referente aggiunge, rimuove e gestisce ruoli |
| Ruoli | Permessi vedere/modificare sul condiviso (Rubrica, Calendario, Rapportini, Documenti aziendali, Files, Scadenze, Prima nota, Schede contabili, Magazzino, Preventivi, Ordini, Fatture, DDT, Turni, Bacheca). Dati personali sempre accessibili; referente bypass |
| Ownership referente | Il referente (owner) può vedere/modificare/cancellare le voci dei sottoutenti anche se private (helper `HouseholdAccess::canEditRecord` / `canViewRecord` / `isPrincipalOf`, riusato da modelli e UI). I sottoutenti restano limitati a proprio + condiviso con permesso ruolo. Isolamento tra aziende invariato. Conti correnti restano del creatore |
| Rate limit | Per IP e lockout login (5 tentativi / 15 min) |
| Freno globale | 429 se il traffico esplode (mitigazione flood) |
| Header | CSP (`script-src 'self'`, `worker-src 'self' blob:` per pdf.js, `img-src` con `blob:`/`data:` per anteprime), HSTS (HTTPS), `X-Frame-Options: DENY`, `nosniff`, `Permissions-Policy` (`camera=(self)`, `microphone=(self)`, `geolocation=(self)`). `connect-src` include `nominatim.openstreetmap.org` (reverse geocode dashboard; la ricerca indirizzo Rubrica passa da `/app/rubrica/geocode` su `self`), `api.open-meteo.com` (meteo dashboard) e `api.bigdatacloud.net` (città / fallback IP) |
| XSS | Escape in vista; upload SVG senza script; stampa senza script inline |
| SQL | PDO prepared statements |
| Isolation | Modelli `UserScopedModel` + filtro membri visibili per sezione |
| Honeypot | Campo trappola in registrazione |
| IP visite | SHA-256, non salvati in chiaro. Si conserva solo il paese ricavato dall’indirizzo |
| Upload | MIME reale; documenti fino a 20 MB |
| Proxy | `X-Forwarded-For` solo se l’IP è in `TRUSTED_PROXIES` |

Config di esempio:

- `deploy/nginx.conf` — `limit_req`, `limit_conn`, timeout, body size
- `deploy/apache.conf`
- `deploy/fail2ban.conf`

In produzione: HTTPS, firewall, fail2ban, e preferibilmente un WAF/CDN (Cloudflare o analogo) davanti al server.

Imposta `APP_DEBUG=false` e `SESSION_SECURE=true` con HTTPS. La `APP_KEY` viene generata al primo boot.

## Fatturazione elettronica SDI (OpenAPI)

Il servizio resta spento finché l’admin non lo attiva da `/admin/sdi`. Da spento non partono chiamate a OpenAPI e resta il download XML.

Attivazione:

1. Crea in console OpenAPI un token Sandbox con gli scope elencati in pagina (host `test.sdi.openapi.it`).
2. Incolla il token, salva, premi **Verifica connessione**.
3. Accendi l’interruttore. Per la Produzione serve la conferma e un token `sdi.openapi.it`.
4. Abilita il piano e/o l’azienda. L’azienda chiede l’approvazione della partita IVA, poi registra anagrafica e callback.
5. L’utente registra il codice destinatario `JKKZDGR` sul portale dell’Agenzia delle Entrate e usa **Invia allo SDI** sulle fatture emesse.

Job pianificato (ogni 15 minuti consigliato), controllo di riserva se un callback manca:

```bash
php bin/sdi-sync.php
```

Esempio cron: `*/15 * * * * cd /www/wwwroot/bizplan.it/src && php bin/sdi-sync.php`

`APP_KEY` nel `.env` cifra token e segreto di callback. Non inserire token reali in ambienti di prova.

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
bin/            invio newsletter, riepilogo previsioni e sync SDI da riga di comando
database/       schema.sql (SQLite/MySQL)
public/         front controller, asset, upload
tests/          PHPUnit
views/          layout pubblica, utente, admin
routes/web.php  rotte
deploy/         nginx / apache / fail2ban
storage/        sessioni, log, rate-limit (non web-accessibile)
```

## Requisiti PHP

Estensioni: `pdo_sqlite` (o `pdo_mysql`), `openssl`, `mbstring`, `fileinfo`.

### Anteprima file / P7M / PDF (opzionali sul server)

| Componente | Ruolo | Obbligatorio |
| --- | --- | --- |
| Estensione PHP `openssl` | Fallback estrazione `.p7m` senza CLI | Consigliata |
| `openssl` CLI + `proc_open` | Estrazione `.p7m` più robusta (`cms`/`smime -noverify`) | Opzionale (fallback: estensione PHP + parser ASN.1 puro) |
| LibreOffice (`soffice`) + `proc_open` | Conversione server DOCX/XLSX/DOC → PDF | Opzionale (fallback client-side html2pdf / stampa browser) |

Su **aaPanel** / PHP-FPM tipico:

- `disable_functions` spesso include `shell_exec`, `exec`, `system`, `passthru`, `popen`, a volte `proc_open`. BizPlan **non** dipende da queste funzioni: se mancano, anteprima DOCX/XLSX/PDF e «Salva come PDF» lato client restano attivi; LibreOffice e openssl CLI restano spenti in modo pulito (`sofficeAvailable() = false`).
- `open_basedir` tipico: `/www/wwwroot/bizplan.it/src/:/tmp/`. Non chiamiamo `is_executable` su binari fuori da questi path (niente warning/fatal). Temporanei in `storage/cache/` oppure `/tmp`.
- Per **abilitare** LibreOffice o openssl CLI (opzionale): togliere `proc_open` da `disable_functions` e aggiungere a `open_basedir` i path dei binari (es. `/usr/bin/openssl:/usr/bin/soffice:/usr/bin/libreoffice`), poi ricaricare PHP-FPM.

Limiti: estrazione/conversione max **20 MB**, timeout P7M ~20 s, conversione LibreOffice ~60 s; temporanei puliti dopo l’uso. I file restano sul server; nessun upload a servizi terzi. `.doc` legacy: messaggio «scarica il file» (niente anteprima mammoth); con LibreOffice attivo si può convertire via «Salva come PDF» server.

### Librerie frontend locali (`public/assets/vendor/`)

| Pacchetto | Versione | Licenza | Uso |
| --- | --- | --- | --- |
| pdf.js | 4.10.38 | Apache-2.0 | Anteprima PDF |
| mammoth.js | 1.9.0 | BSD-2-Clause | DOCX → HTML |
| SheetJS Community (xlsx) | 0.18.5 | Apache-2.0 | XLSX sola lettura |
| html2pdf.js | 0.10.2 | MIT | Salva come PDF lato client |
| Leaflet | 1.9.4 | BSD-2-Clause | Mappe rubrica (marker PNG in `leaflet/images/`, path esplicito in `app.js`) |

Limitazioni note: layout DOCX/XLSX semplificato rispetto a Word/Excel; formule XLSX mostrano i **valori calcolati** già salvati nel file (niente ricalcolo Excel); P7M senza verifica crittografica della firma; «Salva come PDF» su HTML non è tipograficamente identico all’originale Office.

## Sviluppo

I test non servono in produzione. In locale:

```bash
composer install
vendor/bin/phpunit
```

Coprono inviti azienda, anagrafica componenti e ruoli, permessi sul condiviso, ownership del referente sulle voci dei sottoutenti (`PrincipalRecordAccessTest`), eliminazioni/modifiche end-to-end sui controller (`PrincipalDestroyControllerTest`: POST destroy/bulk del referente su record di sottoutente, cestino senza 404), isolamento dei movimenti, blocco della cancellazione di un conto con movimenti, il limite dei tentativi 2FA e le previsioni (`PrevisioniTest`: saldi, doppi conteggi, ritardi, accantonamenti, scenari, margini, isolamento).

### Matrice permessi (referente / sottoutente / altro account)

Helper centralizzato: `HouseholdAccess::isPrincipalOf`, `canViewRecord`, `canEditRecord`, `canViewAsset`, `canEditAsset`, `ownOrSharedSql`; UI via `company_can_manage()`. Il cestino (`Trash::discard*`) cancella col `user_id` del titolare del record (non dell’attore), così il referente non prende 404 dopo Elimina.

| Entità | Referente su voce sottoutente | Sottoutente su voce altrui/owner | Altro account |
| --- | --- | --- | --- |
| Calendario / eventi | view+edit+delete (anche privati) | solo proprio; condiviso se ruolo edit | negato |
| Scadenze | view+edit+delete/bulk (anche private) | proprio; condiviso se ruolo edit | negato |
| Rubrica | view+edit+delete (anche privata) | proprio; condiviso/schede collega se edit | negato |
| Bacheca | view+edit+delete (anche privata) | proprio; condiviso se ruolo edit | negato |
| Rapportini | view+edit+delete (anche privati) | proprio; condiviso se view/edit | negato |
| Preventivi/Ordini/Fatture/DDT | view+edit+delete (anche privati) | proprio; condiviso se ruolo | negato |
| Files / Documenti / cartelle | view+edit+delete (anche private) | proprio; company/selected se permesso | negato |
| Prima nota / categorie | view+edit+delete (anche nascosti) | solo proprio | negato |
| Schede contabili | view+edit+delete (anche nascoste) | solo proprio | negato |
| Lista spesa | gestisce liste/voci dei membri | proprio; toggle se lista condivisa | negato |
| Magazzino / turni | household + ruolo (referente sempre) | se ruolo edit sulla sezione | negato |
| Componenti / ruoli | solo referente | negato (salvo uscita propria) | negato |
| Conti | restano del creatore | solo proprio | negato |
