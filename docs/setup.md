# Einrichtung und Betrieb

## Konfiguration

Zwei Quellen, bewusst getrennt (Begründung in `architecture.md`):

### Verhalten: Umgebungsvariablen

Auch der HTTP-Cache liest sie, daher keine Bundle-Konfiguration.

| Variable | Standard | Bedeutung |
|---|---|---|
| `WSC_MATOMO_AI_ENABLED` | `0` | Globaler Schalter (`1`, `true`, `on`) |
| `WSC_MATOMO_AI_SOURCE` | `sulu` | Wert des Matomo-Parameters `source` |
| `WSC_MATOMO_AI_TIMEOUT` | `2` | Timeout und Maximaldauer des Matomo-Requests in Sekunden |
| `WSC_MATOMO_AI_ADDITIONAL_USER_AGENTS` | leer | Weitere Kennungen, kommagetrennt (Wortgrenzen-Match, ohne Groß/Klein) |
| `WSC_MATOMO_AI_IGNORED_USER_AGENTS` | leer | Kennungen aus der Standardliste, die nicht getrackt werden |
| `WSC_MATOMO_AI_EXCLUDED_PATHS` | `^/admin(/\|$),^/_(wdt\|profiler\|fragment)` | Regex-Muster (Komma-getrennt) für Pfade ohne Tracking. Ungültige Muster werden verworfen |

Standardliste: `ChatGPT-User`, `MistralAI-User`, `Gemini-Deep-Research`, `Claude-User`, `Perplexity-User`,
`Google-GeminiNotebook`, `Google-NotebookLM` (entspricht `plugins/BotTracking/BotDetector.php` in Matomo 5).

### Ziele: Bundle-Konfiguration

Auflösung: Webspace-Eintrag → Host-Eintrag → `default_site_id` + `tracking_url`. Ein Eintrag ohne eigene
`tracking_url` nutzt die Standard-URL. Ohne Site-ID oder mit ungültiger URL wird nicht getrackt. Ein konfigurierter
Webspace ohne gültige URL fällt **nicht** auf die Standard-Site zurück.

Webspace-Keys und Hosts werden unverändert übernommen, auch mit `-` und `.` (z. B. `my-website`,
`shop.example.com`). Der Key muss genau dem Webspace-Key aus der Sulu-Webspace-XML entsprechen.

## Verhalten und Grenzen

- **Nach einer Änderung der Ziele** die gecachten Seiten leeren (`bin/console cache:clear` bzw. Cache-Invalidierung):
  Das Ziel steckt als interner Header in der gecachten Antwort.
- Die internen Header `X-WSC-Matomo-Site-Id` und `X-WSC-Matomo-Url` verlassen den Cache nie.
- **Varnish** oder ein anderer Proxy vor PHP: Treffer beantwortet der Proxy, PHP sieht sie nicht. Dort wird nur
  getrackt, was durchgereicht wird (Kernel-Listener). Für Treffer müsste das Tracking im Proxy oder über dessen Logs
  laufen.
- Der Versand nutzt `register_shutdown_function` (Cache) bzw. `kernel.terminate`. Mit PHP-FPM wird der Client vorher
  über `fastcgi_finish_request()` freigegeben. Bei anderen SAPIs kann der Client bis zum Ende des Matomo-Requests
  (höchstens `WSC_MATOMO_AI_TIMEOUT`) warten.
- Fehler: im Cache per `error_log` (Präfix `[wsc/sulu-matomo-bundle]`), im Kernel über den Monolog-Logger.

## Entwicklung

Kein PHP auf dem Host nötig, alles läuft im DDEV-Testprojekt (`~/Entwicklungsumgebung/ddev/sulu-bundles`).

```bash
# Quellcode spiegeln (nie im DDEV editieren)
rsync -a --delete --exclude .git --exclude .idea --exclude vendor --exclude composer.lock \
  --exclude .phpunit.cache --exclude .php-cs-fixer.cache \
  ~/Entwicklungsumgebung/Forgejou/Sulu-Bundles/wsc_sulubundle_matomo/ \
  ~/Entwicklungsumgebung/ddev/sulu-bundles/packages/wsc_sulubundle_matomo/

cd ~/Entwicklungsumgebung/ddev/sulu-bundles
ddev exec 'cd packages/wsc_sulubundle_matomo && composer update && composer cs-check && composer phpstan && composer test'
```

### Integrationstest

```bash
cd ~/Entwicklungsumgebung/ddev/sulu-bundles
ddev exec packages/wsc_sulubundle_matomo/tests/Integration/run.sh
```

Der Test startet einen Mock-Matomo (`php -S`, protokolliert Requests) und den echten Sulu-Kernel des Testprojekts
(`TestKernel`, `APP_ENV=prod` mit `SuluHttpCache` und `APP_ENV=dev` ohne Cache) und prüft per `curl`:

- Bot-Erstaufruf (Cache MISS) und Zweitaufruf (Cache HIT): je genau ein Request mit `idsite`, `rec`, `recMode`, `ua`,
  `url`, `http_status`, `source`
- Browser, Googlebot, Admin-Pfad, POST, XHR, JSON-Accept: kein Request
- interne Header nie in der Antwort
- Matomo nicht erreichbar bzw. 5 s langsam bei 1 s Timeout: Antwort an den Bot unbeeinträchtigt, Fehler im Log
- Dev ohne Cache: Kernel-Listener allein, genau ein Request je Aufruf

Das Testprojekt wird nur gelesen. Der Test nutzt `var/cache/matomo-test` und `var/matomo-test-share` und räumt beide
am Ende weg. Der PHP-Built-in-Server ist single-threaded und schließt Antworten ohne `Content-Length` erst am
Skriptende; der Test misst deshalb bei der 404-Seite die Zeit bis zum ersten Byte. Unter PHP-FPM ist dieses Verhalten
nicht geprüft (siehe `STATUS.md`).

### Echtes Matomo prüfen

```bash
# .env.local des Projekts: WSC_MATOMO_AI_ENABLED=1, tracking_url und site_id in wsc_sulu_matomo.yaml, Cache leeren
curl -A "ChatGPT-User/1.0" https://www.example.com/   # zweimal: Fehlschlag und Treffer
```

Die Aufrufe erscheinen nach kurzer Zeit in den AI-Berichten der Site (Matomo ≥ 5.8).

### Lokale Matomo-Instanz (DDEV)

Projekt `~/Entwicklungsumgebung/ddev/matomo-sulu` (Matomo 6.0.0, Docroot `matomo`, https://matomo-sulu.ddev.site,
Site-ID 1 „Sulu Test“). Der Admin-Zugang steht nicht im Repo. Aus dem Sulu-Testprojekt erreichbar:

```bash
cd ~/Entwicklungsumgebung/ddev/matomo-sulu && ddev start
# Bot-Abrufe ansehen:
ddev mysql -e "select bot_name,http_status_code,response_size_bytes,source from matomo_log_bot_request"
```

### Produktiv-Matomo (Abnahme 2026-12-16)

Abnahme gegen die Produktiv-Instanz `https://matomo.example.com` (Site-ID 1, Issue #10).
Konfiguration des Laufs:

```yaml
wsc_sulu_matomo:
    tracking_url: 'https://matomo.example.com'
    webspaces:
        website: { site_id: 1 }
```

```
WSC_MATOMO_AI_ENABLED=1
WSC_MATOMO_AI_SOURCE=sulu-test   # Test-Einträge bleiben in Matomo als Test erkennbar
WSC_MATOMO_AI_TIMEOUT=5
```

Der Lauf nutzt den `TestKernel` des Integrationstests (`APP_ENV=prod`, `SuluHttpCache`) mit
`WSC_TEST_MATOMO_URL` und `WSC_TEST_SITE_ID` statt des Mock-Matomo. Aufrufe mit Host `sulu-bundles.ddev.site`:

| Aufruf | Cache | Ergebnis in Matomo |
|---|---|---|
| `ChatGPT-User`, 1. Aufruf | miss, store | 1 Eintrag |
| `ChatGPT-User`, 2. Aufruf | fresh (Treffer) | 1 weiterer Eintrag |
| Browser, Googlebot | – | keiner |

In den AI-Berichten (Matomo ≥ 5.8) sind die Einträge an `source = sulu-test` und dem Host
`sulu-bundles.ddev.site` erkennbar. Test-Einträge lassen sich nur in Matomo selbst löschen. Für einen weiteren
Lauf immer `WSC_MATOMO_AI_SOURCE` auf einen eigenen Wert setzen, damit die Produktiv-Statistik nicht verfälscht wird.
