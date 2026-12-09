# Projekt: WSC Sulu Matomo Bundle (AI-Chatbot-Tracking)

**Repository:** `Sulu-Bundles/wsc_sulubundle_matomo` (Forgejo)
**Autor:** Christian Säum – Christian.Saeum@Web-SEO-Consulting.eu
**Lizenz:** AGPL-3.0-or-later (GNU Affero General Public License v3)

---

## Ziel

KI-Chatbots (ChatGPT-User, Claude-User, Perplexity-User, …) rufen Seiten ab, wenn ein Nutzer im Chat
danach fragt. Sie führen **kein JavaScript** aus und fehlen deshalb im normalen Matomo-Tracking.
Das Bundle erkennt diese Abrufe **serverseitig** und meldet sie über die **Matomo HTTP Tracking API**
(`recMode=1`, „Bot only“). Matomo zeigt sie in den AI-Berichten (ab Matomo 5.8).

## Scope

**Enthalten**
- Erkennung per User-Agent (Wortgrenzen-Matching, Liste = Chatbots, die Matomo bei `recMode=1` speichert).
- Versand an `<matomo-url>/matomo.php` nach der Auslieferung der Antwort, ohne den Bot zu verzögern.
- Tracking auch bei Treffern im Sulu-HTTP-Cache (Symfony-HttpCache) und ohne Cache (Dev, Varnish).
- Konfiguration: Matomo-URL, Site-ID je Webspace oder Host, zusätzliche/ignorierte User-Agents, Timeout, `source`, Pfad-Ausschlüsse.

**Nicht enthalten**
- Tracking normaler Besucher (dafür gibt es das JS-Tracking bzw. walkerOS).
- Admin-UI für die Einstellungen (Konfiguration per YAML/Env; Sulu-Webspaces liegen in XML, nicht in der DB).
- Tracking von Varnish-Treffern (Varnish beantwortet den Request vor PHP; dort muss das Tracking per Logs/Edge laufen).
- `cip`/`cdt` (benötigen `token_auth`).

## Vorlage

`pdir/contao-matomo-ai-tracking` (MIT, <https://github.com/pdir/contao-matomo-ai-tracking>) ist Vorlage, nicht Zielcode.
Übernommen wird die Idee (Detector, Tracker, Ziel, Response/Terminate-Ablauf, Cache-Subscriber mit
internen Headern), neu geschrieben für Sulu 3. Der MIT-Hinweis steht in `README.md`.
Contao-spezifisch und ersetzt: `ScopeMatcher` → Sulu-Kontext (`sulu.context`) + Pfad-Ausschlüsse,
`PageFinder`/`tl_page` → Webspace/Host-Mapping per Konfiguration, `ContaoManager\Plugin` → Symfony-Bundle
und eine Zeile im Projekt-`Kernel`.

## Matomo-Schnittstelle (gegen Doku geprüft am 2026-12-09)

Quelle: developer.matomo.org/api-reference/tracking-api („Bot tracking“) und
`plugins/BotTracking/BotDetector.php` (Matomo `5.x-dev`).

`POST <matomo-url>/matomo.php`

| Parameter | Pflicht | Inhalt |
|---|---|---|
| `idsite` | ja | Site-ID |
| `rec` | ja | `1` |
| `recMode` | ja | `1` (nur Bots; Nicht-Bots verwirft Matomo) |
| `ua` | ja | vollständiger Original-User-Agent |
| `url` | ja (oder `download`) | vollständige abgerufene URL |
| `http_status` | optional | Status der Antwort |
| `bw_bytes` | optional | Antwortgröße in Byte |
| `pf_srv` | optional | Serverzeit in ms |
| `source` | optional | Quelle des Trackings (Standard: `sulu`) |

Erkannte User-Agents (Matomo-Liste): `ChatGPT-User`, `MistralAI-User`, `Gemini-Deep-Research`,
`Claude-User`, `Perplexity-User`, `Google-GeminiNotebook`, `Google-NotebookLM`.

## Architektur

```
src/
  WSCSuluMatomoBundle.php            Bundle, Alias wsc_sulu_matomo
  DependencyInjection/               Configuration (Ziele), Extension
  Config/TrackingConfig.php          Verhalten aus Env-Variablen (auch im HTTP-Cache lesbar)
  Detector/AiBotDetector.php         UA-Matching
  Tracking/TrackingTarget.php        Matomo-URL + Site-ID
  Tracking/TrackingTargetResolver.php  Webspace → Host → Standard
  Tracking/AiBotTracker.php          Entscheidung, Payload, Versand
  EventListener/MatomoTrackingListener.php   kernel.response / kernel.terminate
  HttpCache/AiBotCacheSubscriber.php         FOSHttpCache PRE_FORWARD / POST_HANDLE
  Resources/config/ai_user_agents.php, services.yaml
```

### Zwei Konfigurationsquellen, bewusst getrennt

| Was | Wo | Warum |
|---|---|---|
| Verhalten: `enabled`, Timeout, `source`, zusätzliche/ignorierte UAs, Pfad-Ausschlüsse | **Env-Variablen** `WSC_MATOMO_AI_*` | Der HTTP-Cache läuft vor dem Container und kann nur Env lesen. Eine Quelle für beide Pfade. |
| Ziele: Matomo-URL, Site-ID je Webspace/Host | **Bundle-Konfiguration** `wsc_sulu_matomo:` (YAML) | Webspaces sind XML; die Zuordnung braucht Struktur. Wird nur im Kernel-Listener gelesen und per Header in den Cache getragen. |

### Entscheidung HTTP-Cache (am Projekt geprüft)

Befund im Testprojekt (`~/Entwicklungsumgebung/ddev/sulu-bundles`, Sulu 3.0.x):

- `public/index.php`: Außer bei `APP_ENV=dev` und außer im Admin-Kontext wird
  `$kernel = $kernel->getHttpCache()` verwendet. Der Cache umhüllt also den Kernel.
- `App\Kernel::getHttpCache()` erzeugt `new SuluHttpCache($this)`. `SuluHttpCache extends
  Symfony\Bundle\FrameworkBundle\HttpCache\HttpCache` und nutzt den Trait `FOS\HttpCache\SymfonyCache\EventDispatchingHttpCache`.
- Der Trait löst die FOSHttpCache-Events aus: `PRE_HANDLE`, `POST_HANDLE`, `PRE_FORWARD`, `POST_FORWARD`,
  `PRE_INVALIDATE`, `PRE_STORE`. **`POST_HANDLE` feuert für jeden Request, Treffer wie Fehlschläge.**
- Bei einem Treffer startet der Kernel nicht: `kernel.response` und `kernel.terminate` laufen nicht.
- `SuluHttpCache::getSubscribers()` ist `protected`; ein Bundle kann sich dort nicht selbst eintragen,
  weil der Cache vor dem Container existiert. Eintrag also im Projekt-`Kernel::getHttpCache()` per
  `$this->httpCache->addSubscriber(…)` (so sieht es auch der auskommentierte Block im Sulu-Skeleton vor).

**Entscheidung** (wie beim Referenzbundle):

1. `AiBotCacheSubscriber` (FOSHttpCache-Subscriber) trackt auf `POST_HANDLE` (Priorität −1024), nur für
   Hauptrequests. Er hängt am Cache und erfasst damit Treffer und Fehlschläge.
2. `PRE_FORWARD` markiert Requests, die der Cache an den Kernel weitergibt (Request-Attribut). Der
   Kernel-Listener sendet dann **nicht selbst**, damit ein Fehlschlag nicht doppelt gezählt wird.
3. Das Ziel (Site-ID, Matomo-URL) kennt nur der Kernel (Webspace aus dem Request-Analyzer). Der Listener
   schreibt es deshalb als interne Header `X-WSC-Matomo-Site-Id` / `X-WSC-Matomo-Url` in **jede**
   Website-Antwort, auch für Nicht-Bots, weil die Antwort gecacht und später an einen Bot ausgeliefert wird.
   Die Header werden mitgecacht und im Subscriber vor der Auslieferung **immer entfernt**.
4. Versand im Cache per `register_shutdown_function` (läuft nach `Response::send()`, bei FPM nach
   `fastcgi_finish_request()`), Fehler per `error_log`.
5. Ohne Cache (Dev, Varnish) läuft der Kernel-Listener allein: Payload in `kernel.response`
   (Priorität −1024), Versand in `kernel.terminate`, Fehler über den Monolog-Logger.
6. Änderungen an der Ziel-Konfiguration greifen bei gecachten Seiten erst nach `cache:clear`/Invalidierung
   (Header stecken in der gecachten Antwort). Dokumentiert in der Setup-Doku.

Verworfen: Tracking per `kernel.request` (läuft bei Treffern ebenfalls nicht), eigener Cache-Wrapper als
Pflicht (zwingt das Projekt zum Austausch der Cache-Klasse statt einer Zeile).

### Weitere Entscheidungen

- **Nur Website-Kontext:** Listener prüft `sulu.context === website`; zusätzlich Standard-Ausschlüsse
  `^/admin(/|$)`, `^/_(wdt|profiler|fragment)`. Nur `GET`, kein XHR, kein bevorzugtes Format `json`.
- **Fehler nie an den Bot:** Versand nur nach der Antwort, `timeout`/`max_duration` kurz (Standard 2 s), alles in
  `try/catch`, nur loggen.
- **Namensschema:** Paket `wsc/sulu-matomo-bundle`, Namespace `WSC\SuluMatomoBundle`, Alias `wsc_sulu_matomo`
  (wie `wsc/sulu-walkeros-bundle`).
- **PHP/Sulu:** PHP ≥ 8.4, `sulu/sulu ^3.0`, PHPUnit 12.
- **Mehrere Sites je Webspace:** nicht vorgesehen (eine Site-ID je Webspace oder Host).

## Konfiguration (Zielbild)

```yaml
# config/packages/wsc_sulu_matomo.yaml
wsc_sulu_matomo:
    tracking_url: 'https://matomo.example.com'   # Standard
    default_site_id: 1                            # optional
    webspaces:
        website:   { site_id: 1 }
        website_b: { site_id: 2, tracking_url: 'https://matomo2.example.com' }
    hosts:                                        # optional, schlägt Webspace nicht; Fallback nach Webspace
        shop.example.com: { site_id: 3 }
```

```
WSC_MATOMO_AI_ENABLED=1
WSC_MATOMO_AI_SOURCE=sulu
WSC_MATOMO_AI_TIMEOUT=2
WSC_MATOMO_AI_ADDITIONAL_USER_AGENTS=MyAgent,OtherAgent
WSC_MATOMO_AI_IGNORED_USER_AGENTS=mistralai-user
WSC_MATOMO_AI_EXCLUDED_PATHS=^/admin(/|$),^/_(wdt|profiler|fragment)
```

Auflösung des Ziels: Webspace-Eintrag → Host-Eintrag → `default_site_id`/`tracking_url`. Ohne Site-ID oder
mit ungültiger URL wird nicht getrackt.

## Teststrategie

| Stufe | Was | Wo |
|---|---|---|
| Unit (PHPUnit) | Detector (Wortgrenzen, additional/ignored), `TrackingConfig` (Env-Parsing, Defaults, ungültige Muster), `TrackingTarget`/Resolver, Tracker (Entscheidung, Payload, Versand mit Mock-Client), Listener, Cache-Subscriber | `tests/`, Ausführung im DDEV |
| Integration | Echter Sulu-Kernel im Testprojekt, `APP_ENV=prod` mit `SuluHttpCache`, Mock-Matomo (PHP-Built-in-Server, protokolliert Requests) | `tests/Integration/` (Skript), Ausführung per `ddev exec` |
| Negativ | normaler Browser-UA, Googlebot, Admin-Pfad, POST, XHR | Integrationsskript |
| Echt | Matomo-Instanz von Christian | erst nach Nennung von URL und Site-ID |

Integrationsfälle: (1) `curl -A "ChatGPT-User/1.0"` auf eine Seite → genau 1 Request am Mock mit erwarteten
Parametern; (2) derselbe Aufruf noch einmal, aus dem Cache bedient (Header `X-Symfony-Cache: HIT`) → genau
1 weiterer Request; (3) `APP_ENV=dev` ohne Cache → Kernel-Listener allein; (4) Negativfälle → 0 Requests;
(5) interne Header sind nie in der Antwort an den Client.

## Akzeptanzkriterien (Gesamt)

- [ ] AI-Chatbot-Abruf (GET, Website) erzeugt genau einen Matomo-Request mit `idsite, rec=1, recMode=1, ua, url` (+ optionale Felder).
- [ ] Cache-Fehlschlag und Cache-Treffer erzeugen je genau einen Request.
- [ ] Ohne Cache erzeugt der Kernel-Listener genau einen Request.
- [ ] Browser-UA, Googlebot, Admin-Pfad, POST, XHR erzeugen keinen Request.
- [ ] Nicht erreichbares oder langsames Matomo verzögert die Antwort nicht merklich und erzeugt keinen Fehler beim Bot; Fehler stehen im Log.
- [ ] Interne Header erscheinen nie in einer ausgelieferten Antwort.
- [ ] Unit-Tests, PHPStan Level 8, PHP-CS-Fixer grün; Integrationstest bestanden.
- [ ] Doku (`README.md`, `docs/setup.md`) beschreibt Installation, Kernel-Zeile, Env-Variablen, Cache-Verhalten.

## Offene Punkte

- **Test gegen echte Matomo-Instanz:** wartet auf URL und Site-ID von Christian (Matomo ≥ 5.8 nötig).
- **CI** (`.forgejo/workflows`, GitHub-Release-Workflow, Dependabot, Push-Mirror): laut `git.md` erst nach Rückfrage einrichten.
- Ob die Ziel-Konfiguration später in ein Sulu-Admin-Formular soll, ist nicht entschieden (nicht im Scope).
- Aktualisierung der User-Agent-Liste bei neuen Matomo-Versionen: manuell (Liste liegt in `Resources/config/ai_user_agents.php`).
