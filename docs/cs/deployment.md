# Nasazení a provoz

[English](../en/deployment.md) · [Úvod](../../README.md) · [Backend](backend.md) · [Pracovní postupy](process-flows.md) · [Runbooky](../runbooks/R1-R5.md) · [Go / no-go](../go-no-go.md)

Popis vychází z `Dockerfile`, `docker-compose.yml`, `docker/` a `scripts/`. **Sestava byla vyzkoušena 28. 12. 2026** (PHP 8.6, MariaDB 13.1) v Podmanu s Docker Compose na Macu (arm64), za napodobeninou Nginx Proxy Manageru s jeho hlavičkami: hlavní postupy, souběžné prodeje, migrace při startu a aktualizaci, start bez dostupné databáze, záloha a obnova. Nezkoušeno: váš server, Docker Engine na x86-64, skutečný Nginx Proxy Manager a produkční adresa EET. Před ostrým provozem proveďte celý postup na zkušebním serveru.

## Co běží

```mermaid
flowchart LR
  user[Prohlížeč] -->|HTTPS| proxy[Nginx Proxy Manager]
  proxy -->|HTTP 8080, síť NPM| app["app: nginx a PHP-FPM"]
  app --> db[(MariaDB 13)]
  app --> storage[(svazek app_storage)]
  app -->|první odeslání| eet[EET a ARES]
  worker[worker] --> db
  worker --> storage
  worker -->|fronta| eet
  worker --> smtp[SMTP]
  scheduler[scheduler] --> db
  scheduler -->|ověřovací volání| eet
```

| Služba | Příkaz | Sítě | Poznámka |
|---|---|---|---|
| `mariadb` | MariaDB 13 | `internal` | Data ve svazku `mariadb_data`. V síti má jméno `pokladna-db`. |
| `app` | `migrate --force` a `app:assert-no-dev-accounts`, potom supervisord: nginx + PHP-FPM | `internal`, `proxy` | Web se spustí až po migraci. V síti proxy má jméno `pokladna`. Kontrola zdraví `http://127.0.0.1:8080/up`. |
| `worker` | `queue:work database --queue=eet,mail,exports,default --tries=1 --timeout=60` | `internal`, `egress` | Bez něj se neodešlou QR tržby, opakování, pozvánky ani doklady e-mailem. |
| `scheduler` | `schedule:work` | `internal`, `egress` | **Právě jeden.** |

`Dockerfile` sestaví frontend (Node 24) a PHP 8.6 (Debian trixie) s rozšířeními `mbstring, pdo_mysql, pcntl, bcmath, gd, soap, zip`. PHP běží s produkčním `php.ini` a limitem paměti 256 MB. Vývojový seeder a adresář `backups/` se do image nekopírují.

Všechny trvale běžící služby se po pádu nebo restartu serveru spustí samy (`restart: unless-stopped`); Docker se musí spouštět při startu systému.

Vývoj MariaDB 13 jde po krátkodobých vydáních: nové verze v rámci 13 získáte příkazem `docker compose pull mariadb` (systémové tabulky se upraví samy). Dlouhodobě podporovaná řada je 12.3; na starší řadu se po založení dat vrátit nedá.

## Předpoklady

- Server s Dockerem a Docker Compose, doména směřující na server a běžící Nginx Proxy Manager (řeší HTTPS).
- Jméno sítě, ve které Nginx Proxy Manager běží: `docker network ls`, případně `docker inspect <kontejner NPM>`.
- Odchozí HTTPS na `trzbyeet.gov.cz` a `ares.gov.cz`, odchozí SMTP.
- SMTP účet pro pozvánky a doklady.
- Z portálu MOJE daně (DIS+): aktivní EET, číslo evidenční jednotky a produkční pokladní certifikát `.p12` s heslem.

## Nastavení

Potřebujete dva soubory vedle `docker-compose.yml`. Ani jeden nepatří do gitu.

### 1. `.env`: tajemství pro Compose

Compose z něj dosazuje `${…}`. Na serveru to **není** vývojový `.env` aplikace.

```sh
APP_KEY=base64:…          # echo "base64:$(openssl rand -base64 32)"
DB_PASSWORD=…
DB_ROOT_PASSWORD=…
PROXY_NETWORK=npm_default # síť Nginx Proxy Manageru (výchozí proxy)
# volitelně DB_DATABASE, DB_USERNAME (výchozí pokladna)
```

Nastavte `chmod 600 .env`. **`APP_KEY` uložte i mimo server.** Šifruje certifikáty, jejich hesla a 2FA; bez něj jsou po obnově ze zálohy nepoužitelné. Při dalším nasazení ho neměňte.

### 2. `.env.runtime`: nastavení aplikace

```sh
APP_URL=https://pokladna.example.cz
TRUSTED_HOSTS=pokladna.example.cz,127.0.0.1
TRUSTED_PROXIES=172.18.0.0/16
SESSION_SECURE_COOKIE=true
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.cz
MAIL_PORT=587
MAIL_USERNAME=…
MAIL_PASSWORD=…
MAIL_FROM_ADDRESS=pokladna@example.cz
MAIL_FROM_NAME=Pokladna
LOG_STACK=daily
```

- **`TRUSTED_HOSTS` musí obsahovat `127.0.0.1`.** Jinak kontrola zdraví dostane 400, `app` nebude zdravá a `worker` ani `scheduler` nenastartují. Bez nastavení jsou povolené jen `localhost` a `127.0.0.1`, takže veřejná doména skončí chybou 400.
- **`TRUSTED_PROXIES`** je podsíť sítě Nginx Proxy Manageru: `docker network inspect npm_default --format '{{(index .IPAM.Config 0).Subnet}}'`. Bez ní aplikace nepozná HTTPS a skutečnou IP klienta.
- `APP_URL` používá i worker pro odkaz v pozvánce.

| Proměnná | Výchozí | Význam |
|---|---|---|
| `APP_URL` | `http://localhost` | Veřejná HTTPS adresa. |
| `TRUSTED_HOSTS`, `TRUSTED_PROXIES` | `localhost,127.0.0.1` a `127.0.0.1` | Viz výše. |
| `SESSION_SECURE_COOKIE`, `SESSION_LIFETIME` | prázdné, 120 | Cookie jen přes HTTPS; délka relace v minutách. |
| `MAIL_*` | mailer `log` | Skutečný SMTP. S `log` nebo `array` produkce odmítne pozvánky; doklady by skončily jen v logu. |
| `TWO_FACTOR_ENABLED`, `TWO_FACTOR_REQUIRED` | `false` | Dvoufázové přihlášení; vynucení pro administrátory působí jen při zapnutém 2FA. |
| `REGISTRATION_ENABLED` | `false` | Zakládání účtů z přihlašovací stránky. |
| `ICO_CHECK` | `true` | Kontrolní součet IČO. V produkci ponechat. |
| `ARCHIVE_PDF` | `false` | `true` ukládá PDF do `archive/`, pak je musí zálohovat i záloha souborů. |
| `LOG_CHANNEL`, `LOG_STACK`, `LOG_LEVEL` | `stack`, `single`, `debug` | Doporučeno `daily` a `info`. |
| `HASH_DRIVER` | bcrypt | Volitelně `argon2id`; rozhodněte před prvním účtem a potom neměňte. |
| `EET_ENDPOINT` | podle `EET_ENV` | Ponechte prázdné. |
| `EET_TIMEOUT` | 3 | Mezní doba odezvy v sekundách, nejméně 2. |
| `EET_CA_BUNDLE` | systémové CA | Jiný soubor CA pro TLS spojení. |
| `EET_RESPONSE_CA_BUNDLE` | `resources/eet/response-ca.pem` | Autorita pro ověření podpisu odpovědí. |
| `OPENSSL_BINARY` | `openssl` | CLI pro certifikáty ve starším formátu PKCS#12. |

`docker-compose.yml` **natvrdo** nastavuje `APP_ENV=production`, `APP_DEBUG=false`, `DB_*`, databázovou relaci, cache a frontu, `EET_ENV=production` a `EET_VERIFY_TLS=true`. `.env.runtime` je nepřepíše. Zkušební instalace proti playgroundu potřebuje vlastní override soubor Compose a testovací certifikát.

## První nasazení

```sh
docker compose up -d --build
docker compose ps -a
docker compose logs app          # migrace a start webu
docker compose exec -u www-data app php artisan app:create-admin
```

Příkazy artisan ve službě `app` spouštějte s `-u www-data`, jinak mohou vzniknout soubory logu, do kterých web nezapíše.

Kontejner `app` se sám připojí do sítě `PROXY_NETWORK`; ta už musí existovat. Žádný port se nepublikuje na hostitele. V Nginx Proxy Manageru založte **Proxy Host**:

| Pole | Hodnota |
|---|---|
| Domain Names | veřejná doména (stejná jako v `APP_URL` a `TRUSTED_HOSTS`) |
| Scheme / Forward Hostname / Port | `http` / `pokladna` / `8080` |
| SSL | certifikát Let’s Encrypt, **Force SSL** a **HSTS Enabled** |

Nginx Proxy Manager předává původní doménu a `X-Forwarded-Proto` sám. Jiná proxy musí předat hlavičky `Host`, `X-Forwarded-For` a `X-Forwarded-Proto`, jinak aplikace odpoví 400 nebo přesměruje na `http://`.

Potom v aplikaci:

1. Přihlaste se a založte firmu.
2. **Certifikáty:** nahrajte produkční `.p12`. EIČ v certifikátu musí odpovídat firmě.
3. **Nastavení účetních řad:** evidenční jednotka (číslo z DIS+), pokladní zařízení s certifikátem a řady pro aktuální rok.
4. **Nastavení firmy:** IBAN pro převody a zapnutí evidence tržeb.
5. **Uživatelé:** pozvěte obsluhu. Tím zároveň ověříte SMTP.

## Ověření po nasazení

```sh
curl -fsS https://pokladna.example.cz/up > /dev/null && echo OK
docker compose exec -u www-data app php artisan migrate:status
docker compose exec -u www-data app php artisan schedule:list
docker compose exec -u www-data app php artisan queue:failed
docker compose exec -u www-data app php artisan eet:canary
docker compose exec -u www-data app php artisan ops:watchdog
```

`eet:canary` pošle za každý platný certifikát přiřazený aktivnímu zařízení ověřovací zprávu (u firem se zapnutým odesíláním). V **Audit EET** má být „Ověření v pořádku“. Po první skutečné tržbě tam musí být **„Potvrzeno“**, ne „Neověřený podpis“: proti produkci zatím ověření podpisu vyzkoušeno nebylo.

`/up` potvrzuje jen běh frameworku, ne frontu ani spojení s EET.

## Worker, plánovač a sledování

| Úloha | Kdy | Co dělá |
|---|---|---|
| `eet:requeue` | každou minutu | Vrátí uvízlá odesílání a zařadí splatné tržby. |
| `ops:watchdog` | každých 5 minut | Ověří databázi; zapíše chybu při selhaných tržbách nebo lhůtě pod 12 hodin. |
| `eet:warn` | každou hodinu | Zapíše blížící se lhůty a certifikáty končící do 60 dnů. |
| `eet:canary` | denně 06:10 UTC | Ověřovací volání. |

**Aplikace neposílá žádná upozornění e-mailem.** Konec platnosti certifikátu ukazuje administrátorům v rozhraní 60 dní předem, ostatní výstrahy končí v `storage/logs`. Zaveďte si sledování logů (`eet.deadline`, `eet.certificate_expiring`, `ops.watchdog`) a připomínku obnovy certifikátu v kalendáři.

## Certifikáty

| Certifikát | Kde je | Obnova |
|---|---|---|
| HTTPS | Nginx Proxy Manager | Let’s Encrypt obnovuje sám. |
| Pokladní (`.p12`) | šifrovaně v databázi, nahrává se v aplikaci | Platí 366 dnů. Nahrajte nový před koncem platnosti; po vypršení starého se použije automaticky. |
| Autorita odpovědí EET (I.CA) | `resources/eet/response-ca.pem` v image | Vydávající platí do 17. 6. 2032. Při změně autority nastavte `EET_RESPONSE_CA_BUNDLE`. |

## Zálohy a obnova

Zálohovat je třeba **tři věci**: databázi, soubory a `APP_KEY`. První dvě udělá skript; spouštějte ho z adresáře nasazení při běžících kontejnerech:

```sh
./scripts/backup.sh
```

Vzniknou `backups/db-<čas>.sql.gz` a `backups/storage-<čas>.tar.gz` (exporty, archivovaná PDF, logy; bez cache PDF), čitelné jen pro vlastníka souboru. S `BACKUP_REMOTE` se zkopírují přes rsync. Heslo k databázi si skript čte uvnitř kontejneru. Spouštějte ho denně z cronu. **`APP_KEY` uložte odděleně od záloh.** Zálohy obsahují údaje zákazníků a šifrované certifikáty; chraňte je a kopírujte mimo server.

**Obnova** (nejdřív zkusit mimo produkci, se stejným `APP_KEY`):

```sh
docker compose stop app worker scheduler
./scripts/restore.sh backups/db-<čas>.sql.gz backups/storage-<čas>.tar.gz
docker compose up -d
docker compose exec -u www-data app php artisan ops:watchdog
```

Skript oba archivy nejdřív zkontroluje, takže poškozený soubor databázi nepřepíše. Po obnově otevřete jeden doklad a ověřte, že `eet:canary` projde (tím se prověří dešifrování certifikátu). Na kontejnerech (MariaDB 13.1) byly skripty vyzkoušeny 28. 12. 2026: po smazání obou svazků vrátila obnova shodná data i soubory.

## Aktualizace verze

```sh
./scripts/backup.sh
git pull
docker compose stop app worker scheduler
docker compose up -d --build
docker compose logs app
```

Migrace proběhne při startu `app`; `worker` a `scheduler` počkají, až bude zdravá. Služby zastavte předem: migrace mohou měnit tabulky, se kterými stará verze neumí pracovat. Návrat ke starší verzi znamená obnovit zálohu z doby před aktualizací. Nikdy nepoužívejte `docker compose down -v`, smaže data.

## Problémy

| Projev | Příčina a řešení |
|---|---|
| `app` se restartuje nebo není zdravá, `worker` neběží | Selhala migrace (`docker compose logs app`), nebo `TRUSTED_HOSTS` neobsahuje `127.0.0.1`. |
| `network … declared as external, but could not be found` | `PROXY_NETWORK` neodpovídá síti Nginx Proxy Manageru. |
| Nginx Proxy Manager vrací 502 | `app` ještě nenaběhla, nebo NPM není ve stejné síti; cíl musí být `pokladna:8080`. |
| Chyba 400 na veřejné doméně | Doména chybí v `TRUSTED_HOSTS`, nebo proxy nepředává hlavičku `Host`. |
| Export skončí chybou serveru a v logu je „Allowed memory size“ | Exportujte kratší období (vyzkoušeno 6 000 dokladů najednou). |
| Přesměrování na `http://`, neplatná cookie | Chybí `TRUSTED_PROXIES` nebo hlavička `X-Forwarded-Proto`. |
| Start `app` končí chybou o vývojových účtech | V databázi jsou účty `@pokladna.test`; produkční databázi naplňujte jen skutečnými účty. |
| Tržby zůstávají ve frontě | Vypnuté odesílání, neběží `worker`, neplatný certifikát nebo chyba uvedená ve **Frontě EET**. |
| „Neověřený podpis“ | Autorita v `EET_RESPONSE_CA_BUNDLE` neodpovídá; tržby zůstávají neodeslané, řešte hned. |
| Pozvánku nelze poslat | `MAIL_MAILER` je `log` nebo `array`. |

## Přechod z historického nasazení s Redis/Horizon

Zazálohujte databázi, klíče a soubory a ověřte obnovu mimo produkci. Pozastavte zápisy a starý plánovač; sepište čekající, rozpracované, odložené i selhané úlohy všech front. Rozpracované nechte doběhnout, ostatní porovnejte s evidencí a doručenou poštou; potvrzené tržby ani poštu neposílejte naslepo znovu. Teprve potom zastavte staré workery, proveďte migrace, přepněte ovladače všech procesů na databázi a spusťte worker a plánovač. Uživatelé se přihlásí znovu. Staré úložiště zachovejte do ověření; nespouštějte dva plánovače.
