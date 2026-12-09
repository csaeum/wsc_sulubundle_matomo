# WSC Sulu Matomo Bundle

Sulu-3-Bundle, das Abrufe von **KI-Chatbots** (ChatGPT-User, Claude-User, Perplexity-User, …) serverseitig erkennt und
per **Matomo HTTP Tracking API** (`recMode=1`) meldet. Diese Bots führen kein JavaScript aus und fehlen deshalb im
normalen Matomo-Tracking. Die AI-Berichte in Matomo brauchen **Matomo 5.8 oder neuer**.

- Erkennung per User-Agent (Wortgrenzen), Liste = Chatbots, die Matomo bei `recMode=1` speichert
- Versand **nach** der Auslieferung der Antwort (`kernel.terminate` bzw. nach `Response::send()`), Fehler nur geloggt
- Erfasst auch **Treffer im Sulu-HTTP-Cache** (FOSHttpCache-Event `POST_HANDLE`)
- Site-ID je Webspace oder Host, zusätzliche/ignorierte User-Agents, Timeout, `source`, Pfad-Ausschlüsse
- Nur Website-Kontext, nur `GET`, kein XHR, kein JSON

## Installation

```bash
composer require wsc/sulu-matomo-bundle
```

`config/bundles.php`:

```php
WSC\SuluMatomoBundle\WSCSuluMatomoBundle::class => ['all' => true],
```

`config/packages/wsc_sulu_matomo.yaml`:

```yaml
wsc_sulu_matomo:
    tracking_url: 'https://matomo.example.com'
    default_site_id: 1            # optional, wenn kein Webspace/Host passt
    webspaces:
        website:   { site_id: 1 }
        website_b: { site_id: 2, tracking_url: 'https://matomo2.example.com' }
    hosts:
        shop.example.com: { site_id: 3 }
```

`.env.local`:

```
WSC_MATOMO_AI_ENABLED=1
```

**HTTP-Cache (eine Zeile im Projekt-Kernel).** `src/Kernel.php`, in `getHttpCache()` nach `new SuluHttpCache($this)`:

```php
use WSC\SuluMatomoBundle\HttpCache\AiBotCacheSubscriber;

$this->httpCache = new SuluHttpCache($this);
$this->httpCache->addSubscriber(AiBotCacheSubscriber::fromEnvironment());
```

Ohne diese Zeile werden Bots nur bei Cache-Fehlschlägen erfasst, nicht bei Treffern. Danach Cache leeren
(`bin/console cache:clear`).

Alle Optionen und die Hintergründe: [`docs/setup.md`](docs/setup.md), Architektur und Cache-Entscheidung:
[`docs/architecture.md`](docs/architecture.md).

## Lizenz

AGPL-3.0-or-later, siehe `LICENSE`.

Die Idee (Detector, Tracker, Cache-Subscriber mit internen Headern) stammt vom Contao-Bundle
[`pdir/contao-matomo-ai-tracking`](https://github.com/pdir/contao-matomo-ai-tracking) (MIT, © pdir GmbH, Mathias Arzberger).
Der Code ist für Sulu 3 neu geschrieben.
