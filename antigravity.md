# Installationsvejledning til Antigravity – MonsterOCR

Du (agenten) skal installere MonsterOCR på brugerens PHP-webserver og bekræfte, at den virker. Følg trinene i rækkefølge. Stop og spørg brugeren, hvis et trin kræver noget, du ikke kan finde ud af selv: domæne, sti, SSH-adgang eller API-nøgle.

## Hvad er MonsterOCR

En lille PHP-app uden framework og uden Composer. Brugere uploader et foto af en dåsetap. Serveren sender billedet til Google Gemini, som aflæser den graverede kode (typisk 2 × 6 tegn). Koden gemmes i SQLite. En admin-side viser koderne, en IP-log, en testside og indstillinger.

```
index.php          scanner (offentlig)
admin.php          admin (login med adgangskode)
api.php            JSON-API, som begge sider bruger
inc/bootstrap.php  database, sessions, konstanter
inc/gemini.php     Gemini-kald og upload-validering
assets/            style.css og admin.js
data/              SQLite-database – oprettes automatisk, MÅ IKKE kunne hentes udefra
```

## Regler

- Gem aldrig Gemini API-nøglen i repoet eller i en fil, der committes. Den indsættes i Admin, som gemmer den i databasen, eller sættes som miljøvariablen `GEMINI_API_KEY`.
- Commit aldrig `data/*.sqlite*`. `.gitignore` udelukker dem allerede.
- Ret ikke i `api.php`, `admin.php` eller `inc/`, medmindre et trin her siger det, eller brugeren beder om det.
- Slet ikke en eksisterende `data/monsterocr.sqlite` ved geninstallation. Den indeholder brugerens koder og log.

## 1. Find ud af serveren

Spørg brugeren, eller find selv ud af:

1. **Domæne og URL-sti**, fx `https://eksempel.dk/monster/`
2. **Mappe på serveren**, fx `/var/www/eksempel.dk/public_html/monster`
3. **Webserver**: Apache eller nginx. Tjek med `apache2 -v` / `httpd -v` / `nginx -v` eller headeren `Server` i `curl -sI https://domæne/`
4. **Proxy foran**: står serveren bag Cloudflare eller en anden proxy? Tjek for headeren `cf-ray` i `curl -sI`.
5. **Adgang**: SSH, SFTP eller kun kontrolpanel. Med kun FTP skal filerne uploades, og trinene med kommandoer springes over. Bed i så fald brugeren tjekke PHP-versionen i kontrolpanelet.

## 2. Tjek PHP

```bash
php -v                                         # skal være 8.0 eller nyere
php -m | grep -iE 'pdo_sqlite|curl|fileinfo'   # alle tre skal stå der
```

Webserverens PHP kan være en anden version end CLI-versionen. Hvis du er i tvivl, så læg midlertidigt en `check.php` med `<?php echo PHP_VERSION, ' ', extension_loaded('pdo_sqlite')?'sqlite ok':'SQLITE MANGLER', ' ', extension_loaded('curl')?'curl ok':'CURL MANGLER';` i mappen, åbn den i browseren, og **slet den bagefter**.

Mangler en udvidelse på Debian/Ubuntu: `sudo apt install php-sqlite3 php-curl` og genstart PHP-FPM eller Apache. På et webhotel slås den til i kontrolpanelet.

## 3. Læg filerne på serveren

Fra repoet:

```bash
cd /sti/til/webrod
git clone https://github.com/<bruger>/MonsterOCR.git monster
```

Eller upload indholdet af zip-filen til den valgte mappe. Mappen `data/` med dens `.htaccess` og `index.html` skal med.

Opdatering af en eksisterende installation: `git pull` i mappen. Databasen i `data/` bliver ikke rørt.

## 4. Rettigheder

PHP-brugeren (typisk `www-data`, `apache`, `nginx` eller webhotellets bruger) skal kunne skrive i `data/`:

```bash
cd /sti/til/monster
sudo chown -R www-data:www-data data      # brug den rigtige PHP-bruger
chmod 775 data
```

SQLite laver ekstra filer (`-wal`, `-shm`) ved siden af databasen. Derfor skal hele mappen være skrivbar, ikke kun filen.

## 5. Luk for databasen – VIGTIGT

Mapperne `data/` og `inc/` må ikke kunne hentes over HTTP.

**Apache:** De medfølgende `.htaccess`-filer klarer det, hvis `AllowOverride` tillader det. Test i trin 7.

**nginx:** `.htaccess` ignoreres. Tilføj i den rigtige `server { }`-blok, med stien tilpasset:

```nginx
location ~ ^/monster/(data|inc)/ { deny all; return 404; }
```

Kør derefter `sudo nginx -t && sudo systemctl reload nginx`.

**Alternativ** (begge servere): flyt databasen uden for webroden. Sæt miljøvariablen `MONSTEROCR_DATA=/sti/uden/for/webrod/monsterocr-data` i PHP-FPM-poolen (`env[MONSTEROCR_DATA] = …`) eller i Apache (`SetEnv MONSTEROCR_DATA …`), opret mappen, og giv PHP skriveadgang.

## 6. Konfiguration

Ret kun i `inc/bootstrap.php`, og kun hvis det er nødvendigt:

- `TRUST_PROXY`: sæt til `true`, **hvis** serveren står bag Cloudflare eller en reverse proxy (trin 1.4). Ellers logges proxyens IP i stedet for brugerens. Lad den stå på `false`, hvis der ikke er en proxy, så brugere ikke kan forfalske deres IP.
- `SCAN_LIMIT_PER_HOUR`: maks. antal indsendelser pr. IP i timen. Standard er 60.

Gemini-nøgle og model sættes **ikke** her, men i Admin (trin 8).

Upload-grænse: appen accepterer billeder op til 8 MB. Tjek at `upload_max_filesize` og `post_max_size` i php.ini er mindst `10M`. Med nginx skal `client_max_body_size 10m;` også være sat.

## 7. Røgtest

Udskift `URL` med den rigtige adresse:

```bash
URL=https://eksempel.dk/monster

curl -s -o /dev/null -w '%{http_code}\n' $URL/                          # 200
curl -s -o /dev/null -w '%{http_code}\n' $URL/admin.php                 # 200
curl -s $URL/api.php?a=codes                                             # {"error":"Ikke logget ind."}
curl -s -o /dev/null -w '%{http_code}\n' $URL/data/monsterocr.sqlite    # SKAL være 403 eller 404
curl -s -o /dev/null -w '%{http_code}\n' $URL/inc/bootstrap.php         # SKAL være 403 eller 404
```

Hvis databasen svarer **200**, er den åben for alle. Gå tilbage til trin 5, før du fortsætter.

Hvis `api.php` giver `"Serverfejl. Tjek at mappen data/ er skrivbar for PHP."`, er rettighederne i trin 4 forkerte. Se også PHP's fejllog.

Når siden har været besøgt én gang, skal databasen findes i `data/monsterocr.sqlite`.

## 8. Overdrag til brugeren

Bed brugeren om at:

1. Åbne `URL/admin.php` og logge ind med **2026**.
2. Gå til **Indstillinger**:
   - Indsætte deres Gemini API-nøgle fra https://aistudio.google.com/apikey
   - Vælge model, fx `gemini-3.5-flash` eller `gemini-3.6-flash`
   - Trykke **Test nøgle** og derefter **Gem**
3. Skifte adgangskoden med det samme, under **Indstillinger → Skift adgangskode**.
4. Gå til **Test aflæsning** og trække nogle dåsetap-billeder ind sammen med de rigtige koder, for at se om Gemini rammer.
5. Tjekke, at der **ikke** står en rød advarsel om databasen øverst i Admin.

Du skal ikke selv indtaste nøglen eller adgangskoden, medmindre brugeren udtrykkeligt giver dig dem og beder om det.

## Fejlsøgning

| Symptom | Årsag / løsning |
|---|---|
| Hvid side eller 500 | Se PHP-fejllog. Ofte forkert PHP-version eller manglende `pdo_sqlite` |
| "Serverfejl. Tjek at mappen data/ er skrivbar" | Trin 4 |
| "Der er ikke sat en Gemini API-nøgle" | Nøglen indsættes i Admin → Indstillinger |
| Usikker på om nøgle/model virker | Admin → Indstillinger → **Test nøgle** laver et lille kald til Gemini uden at gemme noget |
| "Gemini afviste kaldet" | Forkert nøgle eller model, eller nøglen har ikke adgang til modellen |
| "Modellen … findes ikke" | Ret modelnavnet i Admin |
| "Gemini-kvoten er brugt op" | Free tier-grænsen er nået. Vent, eller sænk `SCAN_LIMIT_PER_HOUR` |
| "Kunne ikke kontakte Gemini" | Serveren kan ikke nå `generativelanguage.googleapis.com` over HTTPS – tjek firewall og CA-certifikater |
| Upload fejler ved store billeder | `upload_max_filesize`, `post_max_size` og nginx' `client_max_body_size` (trin 6) |
| Alle logposter har samme IP | Proxy foran – sæt `TRUST_PROXY = true` (trin 6) |
| Rød advarsel om database i Admin | Trin 5 |
| Kan ikke logge ind efter mange forsøg | IP'en er spærret i 15 min. efter 10 forkerte forsøg |
| Glemt adgangskode | Kør på serveren: `php -r 'require "inc/bootstrap.php"; set_setting("password_hash", password_hash("2026", PASSWORD_DEFAULT));'` fra app-mappen. Så er den 2026 igen |

## Afslut med en kort rapport til brugeren

- URL til scanner og admin
- Apache eller nginx, og hvordan `data/` er beskyttet (resultatet af røgtesten)
- Om `TRUST_PROXY` blev ændret
- Hvad brugeren selv mangler at gøre (trin 8)
