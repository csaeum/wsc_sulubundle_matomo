# STATUS – WSC Sulu Matomo Bundle

> Beschreibt immer nur den **aktuellen Moment**. Geschichte steht in Git und in den Issues.
> Hintergrund: `Projekt.md`, Doku: `docs/`.

## Aktueller Stand — 2026-12-09

**Aktives Issue:** #10 — Test gegen echte Matomo-Instanz (blockiert)
**Erledigt diese Sitzung:** Issues #1–#9: Bundle, Detector, Config, Ziele, Tracker, Kernel-Listener, Cache-Subscriber,
Integrationstest (DDEV, Mock-Matomo), Doku. Alles lokal auf Branch `feature/ai-tracking`, **nicht gepusht**.
**Nächster Schritt:** Christian nennt Matomo-URL und Site-ID (Matomo ≥ 5.8), dann #10 nach `docs/setup.md`
(„Echtes Matomo prüfen“). Danach: Push, Merge-Entscheidung, CI-Setup (siehe unten).
**Blocker / Offene Fragen:** URL und Site-ID der echten Matomo-Instanz. CI/Mirror laut `git.md` noch nicht eingerichtet
(erst nach Rückfrage).
**Stolperfallen:**
- Kein PHP/Composer auf dem Host, alles per `ddev exec` (NixOS: kein `/bin/bash`, Shebang `#!/usr/bin/env bash`).
- Der Integrationstest läuft auf dem PHP-Built-in-Server, nicht unter PHP-FPM. Das „Antwort wird nicht verzögert“ unter
  FPM (`fastcgi_finish_request`) ist durch die Symfony-Doku, nicht durch einen eigenen Lauf belegt.
- `tests/Integration` ist von PHPStan ausgenommen (braucht Klassen des Sulu-Projekts).
- Forgejo-MCP: `forgejo-neu` ist der Server für `forgejo-git.localdomain`; `forgejo` zeigt auf eine andere Instanz.

## Streng beachten (prüft kein Test)

- Neue Quellcode-Dateien bekommen den AGPL-Header (PHP-CS-Fixer erzwingt ihn für PHP; Shell-Skripte manuell).
- Commit/Push nur auf Anforderung; nie direkt auf `main` (Feature-Branch).
