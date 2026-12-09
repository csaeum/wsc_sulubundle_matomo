# Architektur

Die ausführliche Fassung (Befund, Verworfenes, Konfigurationsbegründung) steht in `Projekt.md`. Hier der Kern.

```
Bot ──► SuluHttpCache (Symfony-HttpCache + FOSHttpCache-Events) ──► Kernel
          │ PRE_FORWARD: Request markieren                          │ kernel.response: Ziel als interne Header
          │ POST_HANDLE (jeder Request, auch Treffer):              │ (hinter Cache) bzw. Payload bauen (ohne Cache)
          │   Header lesen+entfernen, tracken, Versand nach send()  │ kernel.terminate: Versand (nur ohne Cache)
          ▼                                                         ▼
        Matomo  ◄──────────── POST /matomo.php (recMode=1) ─────────┘
```

## Warum der Cache-Subscriber

`public/index.php` des Projekts nutzt außer in `dev` und im Admin `$kernel->getHttpCache()`. `SuluHttpCache` umhüllt den
Kernel; bei einem Treffer laufen `kernel.response` und `kernel.terminate` nicht. Der Trait
`EventDispatchingHttpCache` löst aber `POST_HANDLE` für jeden Haupt-Request aus. Der Cache existiert vor dem Container;
Konfiguration dort kommt aus Env-Variablen, das Ziel (Webspace → Site-ID) aus mitgecachten internen Headern.

## Ablauf je Fall

| Fall | Wer trackt | Wann |
|---|---|---|
| Cache MISS | `AiBotCacheSubscriber` (`POST_HANDLE`) | nach `Response::send()` (Shutdown-Funktion) |
| Cache HIT | `AiBotCacheSubscriber` | wie oben, Ziel aus den gecachten Headern |
| Kein Cache (Dev, Varnish-Durchreichung) | `MatomoTrackingListener` | `kernel.terminate` |

Im MISS-Fall sendet der Kernel-Listener nicht selbst (Request ist markiert), sonst würde doppelt gezählt.

## Klassen

| Klasse | Aufgabe |
|---|---|
| `Config\TrackingConfig` | Verhalten aus `WSC_MATOMO_AI_*` |
| `DependencyInjection\Configuration` | Ziele (`wsc_sulu_matomo:`) |
| `Detector\AiBotDetector` | UA-Matching mit Wortgrenzen |
| `Tracking\TrackingTarget`, `TrackingTargetResolver` | Matomo-URL + Site-ID je Webspace/Host |
| `Tracking\AiBotTracker` | Entscheidung, Payload, Versand (wirft nie) |
| `EventListener\MatomoTrackingListener` | Kernel-Pfad |
| `HttpCache\AiBotCacheSubscriber` | Cache-Pfad, Eintrag im Projekt-Kernel |
