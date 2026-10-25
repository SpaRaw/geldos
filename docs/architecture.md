# Architecture

Terse reference for humans and agents. Requirements: `Requirements.md`.

## Runtime

- SPA (React, `frontend/`) builds into `backend/public/spa`. Laravel serves `index.html` for every non-API path (`SpaController`), so SPA and API share one origin. Sanctum cookie auth needs no CORS.
- API: `/api/v1/*`, JSON only, Sanctum stateful (`statefulApi()`), CSRF via `/sanctum/csrf-cookie` + `X-XSRF-TOKEN`.
- Prod: Hetzner Managed Server, Apache, document root `backend/public`, MySQL, SMTP, cron for `schedule:run` and `queue:work --stop-when-empty` (Requirements §9).

## Backend layers (`backend/app`)

| Layer | Path | May depend on | Must not depend on |
|---|---|---|---|
| Domain | `App\Domain\<Context>` | PHP only | `Illuminate\*`, Models, Http, Actions |
| Use cases | `App\Actions\<Context>` | Domain, Models, contracts | `App\Http`, `Illuminate\Http` |
| Delivery | `App\Http\Controllers\Api\V1\<Context>` | Actions, Requests, Resources, Policies | Facades, query builders |
| Persistence | `App\Models` | Eloquent | Http, Actions |

Enforced by phpat inside PHPStan: `backend/tests/Architecture/LayerArchitectureTest.php`.

Patterns:
- Controller: `final readonly`, invokable or resource-style. Flow: FormRequest validates, Policy authorizes, Action executes, JsonResource renders. No business logic.
- Action: `final readonly class XxxAction`, one public `handle(...)` method, constructor DI. Wrap writes in a DB transaction when more than one row changes.
- Domain: value objects (`Money`, `SplitRatio`), pure services (e.g. settlement minimizer). Immutable, `final readonly`, fully unit tested.
- Interfaces live next to their consumer (`App\Domain\<Context>\Contracts`). Bindings go in `AppServiceProvider::register()`.
- Errors: domain exceptions extend `DomainException` under `App\Domain\<Context>\Exceptions`. They are checked: declare `@throws`. Map them to HTTP in `bootstrap/app.php`.
- Money: `int` cents everywhere. DB column `BIGINT` named `*_cents`. EUR only. Never float. Split remainders: deterministic, documented in the domain service.
- Dates: `CarbonImmutable` (`Date::use(CarbonImmutable::class)`), stored UTC.
- Authorization: Policies, never inline `if ($user->id ...)` in controllers.
- Locale: the `SetLocale` middleware (api group, after the Sanctum stateful middleware and before `SubstituteBindings`) sets the locale per request: signed-in user's `locale`, else `Accept-Language` (`de|en`), else `de` (`Locale::DEFAULT`). `User` implements `HasLocalePreference`, so mails and notifications follow `locale`. Backend messages live in `backend/lang/{de,en}`; the German validation file must stay complete (parity test).
- Contexts (namespaces): `Shared` (value objects used by every context, e.g. `Money`), `Identity` (auth, profile, settings), `Friendship`, `Accounts`, `Ledger` (transactions, categories, recurring), `SharedAccounts` (members, splits, settlements), `Savings`, `Dashboard`, `Notifications`.

## Frontend (`frontend/src`)

```
app/            shell, routes.tsx, providers, query-client
components/ui/  shadcn primitives (generated: npx shadcn@latest add <c>, then ./task fix)
features/<ctx>/ api.ts (queries/mutations), schemas.ts (zod), components/, pages/, *.test.tsx
lib/            http client (only axios user), money/date formatting, utils
i18n/           i18next setup, locales/de.json + en.json (key parity test)
test/           setup, msw server, render helpers
```

- Server state: TanStack Query, keys `[context, ...params]`. No global client store unless proven needed.
- Forms: react-hook-form + zod. The same rules as the backend FormRequest. Show server 422 errors on their fields.
- UI: shadcn/ui, mobile-first, WCAG AA. Every string through `t()`.
- Imports: `@/` alias only. Features must not import each other's internals. Share code via `lib/` or `components/`.

## Testing

- Backend: PHPUnit. `tests/Unit` (domain, no DB), `tests/Feature` (HTTP + DB, `RefreshDatabase`, in-memory SQLite; CI also runs MySQL 8.4). Every test class needs `#[CoversClass]`. Coverage gate 90 %.
- Frontend: Vitest + Testing Library + MSW. Query by role/label. Coverage gate 90 %.
- E2E: Playwright (`frontend/e2e`), mobile + desktop projects, against Laravel + the built SPA. Only critical journeys.
