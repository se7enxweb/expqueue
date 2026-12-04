# The jobs API (feature set jobs)

**What this is.** On an Exponential kernel with the API contract's operation catalogue (6.0.15 and later), expqueue adds
the feature set `jobs`: the jobs of the queue as typed operations of the content REST API and of GraphQL, in the
OpenAPI document and the SDL, generated clients included (`@exponentialcms/api/jobs`). A front end shows the progress
of an export, an import or an AI request it started, and an operator dashboard lists, cancels and retries jobs.

| Operation | REST | GraphQL | Who | What |
|---|---|---|---|---|
| `jobs.list` | `GET /api/content/v1/jobs/jobs[?state=&type=&mine=&limit=&offset=]` | `jobsList` | signed-in users | own jobs; every job with `expqueue/view` (`mine=true`: own ones only); newest first |
| `jobs.get` | `GET /api/content/v1/jobs/jobs/{uuid}` | `jobsGet` | its owner, or `expqueue/view` | state, summary, times, attempts, progress (done, total, percent, message) |
| `jobs.cancel` | `POST /api/content/v1/jobs/jobs/{uuid}/cancel` | `jobsCancel` | its owner, or `expqueue/manage` | a job that has not finished; a running one stops at its next step |
| `jobs.retry` | `POST /api/content/v1/jobs/jobs/{uuid}/retry` | `jobsRetry` | `expqueue/manage` | a dead or cancelled job runs again |

All are internal: never shown to a public request. Mutations need the key scope `edit` (or `graphql:write`).

**Off by default.** expqueue registers the provider; a siteaccess switches the set on:

```ini
# settings/override/rest.ini.append.php
[ApiOperationSettings]
EnabledSetList[]=jobs
```

## Examples

```bash
curl -s -H 'Authorization: Bearer expk_...' 'https://www.example.com/api/content/v1/jobs/jobs?mine=true&limit=5'
curl -s -X POST -H 'Authorization: Bearer expk_...' https://www.example.com/api/content/v1/jobs/jobs/7e304df7-9d5b-4e20-b390-31557905d55b/cancel
```

```graphql
{ jobsGet(uuid: "7e304df7-9d5b-4e20-b390-31557905d55b") { state progress { done total percent message } } }
```

## What is never answered

A job's payload, checkpoint, result data and lease owner (they may hold content, addresses or keys). `lastError` is
answered to the job's owner and to `expqueue/manage` only. `progress.percent` is null while a job does not know its
total. A job the requester may not see answers 404, like an unknown one.

## Errors

| HTTP | `code` | When |
|---|---|---|
| 401 / 403 | `unauthorized` / `forbidden` / `insufficient_scope` | not signed in; cancelling another user's job without `expqueue/manage`; retry without it; a read-only key |
| 404 | `not_found` | no such job for the requester, or the set is off |
| 409 | `conflict` | cancelling a finished job; retrying a job that is neither dead nor cancelled |

Cancelling and retrying are audited by the queue (`system.queue.job.cancel`, `.retry`).

## Tests

`tests/unit/ApiOperationsTest.php` (phpunit, without the kernel): descriptors and schemas, who sees a job, a job
answered without payload, result or lease owner.
