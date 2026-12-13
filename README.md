# MonsterOCR

Scanner koden på dåsetaps (ring-pulls) med Gemini og samler dem i en admin-liste med IP-log.

- **Scanner** (`index.php`): træk et foto ind, indsæt med Ctrl+V eller tag et foto på mobilen. Gemini aflæser koden, og den vises med ét felt pr. tegn, så et forkert tegn kan rettes. Koden gemmes automatisk (uden mellemrum og linjeskift) efter 5 sekunder uden rettelser, eller med det samme med “Gem nu”. Tiden kan ændres i `DELAY` øverst i `assets/scan.js`.
- **Admin** (`admin.php`): liste over koder med hak for "brugt", søgning, filter, kopiér og slet. Desuden IP-log, testside til billeder og indstillinger.

## Krav

- PHP 8.0 eller nyere med `pdo_sqlite`, `curl` og `fileinfo` (findes på de fleste webhoteller)
- En Gemini API-nøgle fra [Google AI Studio](https://aistudio.google.com/apikey)

## Installation

1. Upload hele mappen til serveren.
2. Sørg for, at mappen `data/` er skrivbar for PHP (typisk `chmod 775 data`).
3. Åbn `admin.php`, og log ind med **2026**.
4. Gå til **Indstillinger**:
   - Indsæt din Gemini-nøgle.
   - Vælg model (standard er `gemini-3.5-flash`).
   - Skift adgangskode.
5. Gå til **Test aflæsning**, og kør nogle billeder igennem for at se, om koderne bliver ramt.

Databasen (`data/monsterocr.sqlite`) oprettes automatisk første gang.

## Beskyt databasen

Mapperne `data/` og `inc/` har en `.htaccess`, der lukker for adgang på **Apache**. Kører serveren **nginx**, bliver `.htaccess` ignoreret. Admin viser en rød advarsel, hvis databasen kan hentes udefra. Luk den så på en af disse to måder:

**nginx:**
```nginx
location ~ ^/(data|inc)/ { deny all; return 404; }
```

**Eller** flyt databasen uden for webroden med en miljøvariabel:
```
MONSTEROCR_DATA=/home/brugernavn/monsterocr-data
```

## Indstillinger i `inc/bootstrap.php`

| Konstant | Standard | Betydning |
|---|---|---|
| `DEFAULT_PASSWORD` | `2026` | Bruges kun, første gang databasen oprettes |
| `DEFAULT_MODEL` | `gemini-3.5-flash` | Kan ændres i Admin |
| `SCAN_LIMIT_PER_HOUR` | `60` | Maks. antal indsendelser pr. IP i timen. Beskytter din gratis kvote |
| `TRUST_PROXY` | `false` | Sæt til `true` bag Cloudflare eller en proxy, så den rigtige IP logges |

Gemini-nøglen kan også gives som miljøvariablen `GEMINI_API_KEY` i stedet for at gemme den i Admin.

## Log

Loggen gemmer tidspunkt, IP, browser (user agent), kode og hændelse:

- aflæst (Gemini har læst en kode, endnu ikke gemt)
- ny kode
- dublet
- rettet
- ingen kode fundet
- fejl
- spærret
- admin-login og forkert login

Efter 10 forkerte login-forsøg på 15 minutter bliver IP'en spærret for login.

> Bemærk: IP-adresser er personoplysninger efter GDPR. Scanner-siden fortæller brugerne, at IP gemmes. Slet gamle logposter, når de ikke længere skal bruges.

## Filer

```
index.php          scanner
admin.php          admin (login, koder, log, test, indstillinger)
api.php            JSON-API
inc/bootstrap.php  database, sessions, hjælpefunktioner
inc/gemini.php     kald til Gemini + upload-validering
assets/            CSS, scanner- og admin-JavaScript
data/              SQLite-database (oprettes automatisk)
```
