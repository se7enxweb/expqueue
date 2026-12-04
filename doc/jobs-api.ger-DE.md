# Die Jobs-API (Bereich jobs)

**Worum es geht.** Auf einem Exponential-Kernel mit dem Operationskatalog des API-Vertrags (6.0.15 und später) fügt
expqueue den Bereich `jobs` hinzu: die Jobs der Warteschlange als typisierte Operationen der Content-REST-API und von
GraphQL, im OpenAPI-Dokument und im SDL, generierte Clients eingeschlossen (`@exponentialcms/api/jobs`). Ein Frontend
zeigt den Fortschritt eines Exports, Imports oder einer KI-Anfrage, die es gestartet hat; ein Operator-Dashboard listet,
bricht ab und startet neu.

| Operation | REST | GraphQL | Wer | Was |
|---|---|---|---|---|
| `jobs.list` | `GET /api/content/v1/jobs/jobs[?state=&type=&mine=&limit=&offset=]` | `jobsList` | angemeldete Benutzer | eigene Jobs; alle mit `expqueue/view` (`mine=true`: nur eigene); neueste zuerst |
| `jobs.get` | `GET /api/content/v1/jobs/jobs/{uuid}` | `jobsGet` | sein Besitzer oder `expqueue/view` | Zustand, Zusammenfassung, Zeiten, Versuche, Fortschritt |
| `jobs.cancel` | `POST /api/content/v1/jobs/jobs/{uuid}/cancel` | `jobsCancel` | sein Besitzer oder `expqueue/manage` | ein nicht beendeter Job; ein laufender hält beim nächsten Schritt an |
| `jobs.retry` | `POST /api/content/v1/jobs/jobs/{uuid}/retry` | `jobsRetry` | `expqueue/manage` | ein toter oder abgebrochener Job läuft erneut |

Alle sind intern: einer öffentlichen Anfrage nie gezeigt. Mutationen brauchen den Scope `edit` (oder `graphql:write`).

**Standardmäßig aus.** expqueue registriert den Anbieter; ein Siteaccess schaltet den Bereich ein:

```ini
# settings/override/rest.ini.append.php
[ApiOperationSettings]
EnabledSetList[]=jobs
```

## Was nie geliefert wird

Payload, Checkpoint, Ergebnisdaten und Lease-Besitzer eines Jobs. `lastError` nur für den Besitzer und
`expqueue/manage`. `progress.percent` ist null, solange ein Job seine Gesamtzahl nicht kennt. Ein Job, den der
Anfragende nicht sehen darf, ergibt 404.

## Fehler

| HTTP | `code` | Wann |
|---|---|---|
| 401 / 403 | `unauthorized` / `forbidden` / `insufficient_scope` | nicht angemeldet; fremden Job ohne `expqueue/manage` abbrechen; retry ohne diese Richtlinie; Nur-Lese-Schlüssel |
| 404 | `not_found` | kein solcher Job für den Anfragenden, oder der Bereich ist aus |
| 409 | `conflict` | einen beendeten Job abbrechen; einen Job neu starten, der weder tot noch abgebrochen ist |

## Tests

`tests/unit/ApiOperationsTest.php` (phpunit, ohne Kernel).
