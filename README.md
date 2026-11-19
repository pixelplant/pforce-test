# Pixelforge Studio

Image generation on top of the (simulated) Pixelforge API. Users see a price range up front, pay
Pixelforge's exact cost + 25% once a generation succeeds, and pay nothing when it fails.

Laravel 13 · Inertia 3 · Vue 3 · Postgres · Pest

## Running locally

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
# set DB_*, PIXELFORGE_API_KEY, PIXELFORGE_WEBHOOK_SECRET
php artisan migrate --seed        # seeds admin@example.com / password with $5 credit
composer dev                      # server, queue worker, scheduler, vite, logs
```

For webhooks locally, run a tunnel (e.g. `cloudflared tunnel --url http://localhost:8000`) and set
the key's webhook URL in the Pixelforge dashboard to `https://<tunnel>/webhooks/pixelforge`.
Without a tunnel everything still works, because the scheduler polls in-flight generations.

To _open the app_ through the tunnel URL, use `composer dev:tunnel` instead of `composer dev`. It
builds the assets and runs everything except Vite, because browsers block an https page from
loading assets off the local `http://[::1]:5173` dev server. Re-run it after frontend changes.

Tests: `php artisan test` · static analysis: `composer types:check` · frontend: `npm run check && npm run types:check`

## Deploying (Laravel Cloud)

- Env: `PIXELFORGE_API_KEY`, `PIXELFORGE_WEBHOOK_SECRET` (use a **separate key** from local),
  `QUEUE_CONNECTION=database`.
- Enable a **queue worker** (`php artisan queue:work`) and the **scheduler**.
- Deploy command: `php artisan migrate --force`.
- Set the production key's webhook URL to `https://<app>/webhooks/pixelforge`.
- There's no public sign-up. Create the test account with
  `php artisan users:create reviewer@example.com --admin --credit=5.00`. It prints a generated
  password; pass `--password=` to choose one. `users:make-admin` promotes an existing account.

## How it works

```
POST /generations ──► lock user, check available credit ≥ max estimate
                      create Generation (pending, hold = max estimated charge)
                      dispatch SubmitGeneration
SubmitGeneration ───► POST /v1/generations  (Idempotency-Key = our UUID, metadata.generation_uuid)
                      429/503/network → release with Retry-After / capped backoff + jitter
                      400/422 → failed locally, hold released, $0
webhook / poll / create response ──► ApplyProviderUpdate  (the only place state changes)
```

### Money

- **All amounts are integer nano-USD** (`bigint`, 1 USD = 10⁹). That is the precision
  `GET /v1/usage` reports. Each published rate is per 1M tokens with ≤ 3 decimals, so
  `tokens × rate × 1000` is always a whole number of nano-USD and provider cost is **exact**,
  with no rounding at all. Decimal strings from the API go through bcmath, never floats.
- **Actual cost** uses the `usage` and the `rates` snapshotted on the generation at creation
  time, not today's pricing.
- **Markup:** `charge = ceil(cost × 1.25)` to the nano-dollar. That's the only rounding in
  the system: under $0.000000001 per generation, and never below cost + 25%.
- **Display:** 4 decimals in the UI. Estimates round min down and max up, so the range shown
  always contains the real price. Exact values are on hover and on the detail page, which
  shows the line-by-line maths.
- **Estimate:** output and image tokens are exact. Text is `ceil(chars/4) ± 15%` and
  reasoning has a min/max per quality, so the estimate is a range. Constants come from
  `GET /v1/pricing` (cached 1h, with the last known value as a fallback). There's one
  implementation, server side, and the form calls `/generations/estimate` with the prompt
  _length_ only.

### Exactly-once billing

- The move to `succeeded` and the charge happen in **one transaction** on a
  `SELECT … FOR UPDATE`-locked row. A final status is never left, so a second success
  snapshot can't charge again.
- Belt and braces: `ledger_entries` has a **unique `(generation_id, type)`** index, so the
  database itself refuses a second charge.
- `users.balance_nano` only changes alongside a ledger entry, so it always equals the sum of
  that user's entries.

### Webhooks

- The HMAC-SHA256 signature is verified over the **raw body** with `hash_equals`. Timestamps
  older than 300s are rejected.
- **Dedup:** the event row is inserted with `ON CONFLICT DO NOTHING` on the unique `event_id`,
  in the _same transaction_ as applying it. If applying fails, we return 500, nothing is
  recorded, and Pixelforge's retry gets a clean second chance. If it succeeds, every repeat
  delivery is a no-op.
- **Out of order:** statuses have a rank (pending < queued < processing < final), and only
  forward moves are applied. Late `processing` after `succeeded`, or a slow create response
  saying `queued`, are ignored.
- **Webhook before the create response:** we send our UUID in `metadata`, so the webhook can
  find the row before we know Pixelforge's id.
- Webhook routes have no session, cookies or CSRF.

### Limits and failures

- Submission runs in a queued job. Rate, concurrency and overload errors create nothing
  upstream, so the job releases itself and retries for up to 15 minutes, honouring
  `Retry-After`. The UI shows why it's waiting.
- Because the **Idempotency-Key is our UUID**, a create request that timed out after
  Pixelforge accepted it returns the _same_ generation on retry. It is never double-created
  or double-billed.
- If we give up after an _ambiguous_ error (timeout or 5xx), the generation is marked
  `submission_unconfirmed`. If Pixelforge later reports it after all, we accept it and charge
  for it, because the user got the image and we were billed.
- **Polling fallback:** `generations:sync` runs every minute and fetches any in-flight
  generation that hasn't been updated for 45s, since webhooks aren't guaranteed.

### Credits (stretch)

- Accounts start with the credit given to `users:create`. "Buy credits" is simulated.
- Submitting **holds the maximum estimated charge**. Available = balance − holds, checked
  under a row lock, so concurrent submits can't overspend.
- On completion the hold is replaced by the exact charge. On failure it's released.

### Admin report (stretch)

- `/admin/report` shows per UTC day (by **completion** date, as Pixelforge bills) and per
  user: credits spent, provider cost, and profit.
- It calls `GET /v1/usage` live and shows Pixelforge's figure beside ours with the difference
  (✓ when equal to the nano-dollar).

## Known trade-offs

- Images aren't stored. Signed URLs expire after 24h (allowed by the brief) and the UI says so.
- An unconfirmed submission revived late can push a balance slightly negative, because its
  hold had been released. This is rare and visible in the ledger.
- Usage is per API key, so the report only matches if this environment's key is used nowhere else.

## Code structure

```
app/
├── Domain/
│   ├── Billing/          Money (nano-USD), CostCalculator, Estimate, Pricing, Ledger
│   └── Generations/      GenerationStatus (state machine), ApplyProviderUpdate, FindGenerationForSnapshot
├── Integrations/
│   └── Pixelforge/       HTTP client, error mapping, webhook signature verification
├── Http/                 Thin controllers, form requests, resources
├── Jobs/                 SubmitGeneration (retries and backoff)
├── Console/Commands/     generations:sync (polling fallback), users:make-admin
└── Models/               Eloquent models
```

- **Domain** holds the business rules: how money is computed, and how a generation moves
  through its lifecycle and gets billed. It knows nothing about HTTP.
- **Integrations** is the only place that knows Pixelforge's wire format.
- Controllers, jobs and commands are entry points that call into those two.
- Eloquent models stay in `app/Models`. A separate domain model layer would add mapping
  code without making the money logic any safer.

## Where to look

| Concern                      | File                                                                    |
| ---------------------------- | ----------------------------------------------------------------------- |
| State machine and settlement | `app/Domain/Generations/ApplyProviderUpdate.php`                        |
| Lifecycle ranks              | `app/Domain/Generations/GenerationStatus.php`                           |
| Pricing maths                | `app/Domain/Billing/CostCalculator.php`, `app/Domain/Billing/Money.php` |
| Ledger / holds               | `app/Domain/Billing/Ledger.php`                                         |
| Submission and retries       | `app/Jobs/SubmitGeneration.php`                                         |
| Webhook endpoint             | `app/Http/Controllers/Webhooks/PixelforgeWebhookController.php`         |
| Signature                    | `app/Integrations/Pixelforge/WebhookSignature.php`                      |
| Polling fallback             | `app/Console/Commands/SyncActiveGenerations.php`                        |
| Tests                        | `tests/Feature/GenerationLifecycleTest.php`, `tests/Unit/MoneyTest.php` |
