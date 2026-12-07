# tests/newman: the collections CI runs

The Code Quality caller runs every `*.postman_collection.json` in this folder
(`enable-newman: true`, `newman-collection-path: tests/newman`), with the
environment `ci-seed.sh` writes (`baseUrl`, `username`, `password`, ...).

## pipelinq-api-reach-read and pipelinq-api-reach-write

Every route of pipelinq's own API in `appinfo/routes.php`: the admin and user API
under `/api` and the customer portal API under `/portal/api` (491 routes; the
`/api/v1/` aliases answer from the same controllers and are not counted twice).
`-read` holds the GET routes, `-write` the POST, PUT, PATCH and DELETE routes,
one folder per controller. Each route gets:

- an anonymous call that must be refused (401/403) and must not return data. The
  public routes (web forms, web chat, mailing-list links, webhooks, the portal)
  assert their anonymous answer instead.
- a non-admin call: 403 where the route is admin-only, otherwise its answer.
- the admin call: status and body shape. Routes with an id are called with a
  made-up id, so they assert the error path (404, 400, 410 or 422); writes are
  sent with an empty body, so they assert the refusal of missing fields.
- brute-force protected and rate-limited routes get one anonymous call only (a
  429 counts as a refusal there): every refused call is an attempt against the
  runner's address.

Admin calls left out on purpose, because with an empty body they change the
shared instance (settings, imports, runs, exports, secrets); their anonymous and
non-admin refusals still run: `backgroundServiceAccount#save`, `bookingLink#revoke`, `brpAdmin#rotateWebhookSecret`, `brpAdmin#save`, `cashShift#open`, `contactSyncSettings#run`, `contactSyncSettings#update`, `cti#updateConfig`, `emailSync#saveSettings`, `emailSync#trigger`, `forecastSettings#update`, `fullExport#start`, `kccWerkplek#setAvailabilityAction`, `mailIntakeAdmin#saveAccounts`, `messagingAdmin#saveServiceAccount`, `portalAdmin#saveConfig`, `portalAdmin#saveServiceAccount`, `posCustomerSettings#update`, `prospectSettings#update`, `reporting#updateSla`, `settings#create`, `settings#reimport`, `settings#update`, `settings#updateUserSettings`, `setup#saveConfig`, `store#publish`, `store#saveSettings`, `ticketAssign#assignOldest`, `weeklyReview#generate`.

`00 setup` creates the non-admin user `newman-reach-user` and an app password per
user; `99 teardown` revokes them. Basic auth with the login password costs a slow
password hash per request, an app password does not, which keeps the requests
inside the request budget (`tests/performance/budget.json` holds the dated
exceptions for the setup calls and the made-up-id lookups). Nothing depends on
demo data.

Happy paths with seeded objects (create, then read back) are the next step.

## Running locally

```bash
npm install -g newman
newman run tests/newman/pipelinq-api-reach-read.postman_collection.json \
  --env-var baseUrl=http://localhost:8080 --env-var username=admin --env-var password=admin
```

## The tests/integration collections

`tests/integration/*.postman_collection.json` carry `@newman exclude` with their
reason: they were written for the shared dev container and its fixed ids.
