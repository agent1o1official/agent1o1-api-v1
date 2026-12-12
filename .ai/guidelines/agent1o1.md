# Agent1o1

Agent1o1 is a SaaS for AI automation. The main product is **Orb**, a chat-first assistant that can reach everything in the workspace. Around it sit Agents, Playbooks (workflows), Pages and Templates. `PLAN.md` is the source of truth for the architecture and build order: read the relevant section before adding an area, a folder or a new kind of class.

## Platform

- PHP 8.5 and Laravel 13. Use modern features where they make code clearer: readonly classes, property hooks, asymmetric visibility (`public private(set)`), `clone()` with properties, the pipe operator, `#[\NoDiscard]`, `array_find()`/`array_any()`/`array_all()`/`array_first()`/`array_last()`, and the `Uri` classes for URL parsing.
- Every PHP file starts with `declare(strict_types=1);`. Pint adds it (see `pint.json`).
- `AppServiceProvider` makes Eloquent strict outside production, makes all dates `CarbonImmutable`, and blocks destructive database commands in production. Do not loosen these. Never run `migrate:fresh`, `db:wipe` or similar against production.

## Areas and layers

Code is plain Laravel 13 folders. Inside each folder, files are grouped by one shared list of area names:

- **Products:** `Orb`, `Agents`, `Pages`, `Templates`
- **Engines:** `Runtime` (Orb and Agents), `Workflows` (Playbooks)
- **Shared:** `Integrations`, `Channels`, `Ai`, `Knowledge`, `Skills`, `Triggers`, `Runs`, `Approvals`, `Artifacts`
- **Platform:** `Auth`, `Workspaces`, `Billing`, `Notifications`
- **Outside:** `Admin` (reads everything, used by nothing)

For example: `app/Actions/Orb/`, `app/Models/Channels/`, `app/Services/Integrations/<Feature>/`, `app/Data/Runs/`.

- A layer only uses layers below it. Shared never uses Engines or Products; Engines never use Products; Platform uses nothing above it. `Runtime` never uses `Orb` or `Agents`.
- To tell a higher layer something happened (an approval resolved, a run finished), fire an event.
- Never create a new top-level area or folder without approval. If something doesn't fit, ask.

## How code is written

- **One Action per operation**, in `app/Actions/<Area>/`, with a `handle()` method. Controllers, MCP tools, AI tools, jobs, listeners and commands contain no business logic: they validate, call an Action and return.
- Actions never touch `Illuminate\Http` (no `Request`, no responses). Pass data objects in.
- **Data objects** live in `app/Data/<Area>/` as `final readonly` classes with typed constructor properties. Don't pass loose arrays between layers.
- **Enums** for every status, kind and type, in `app/Enums/<Area>/`, cast on the model.
- **External providers sit behind drivers** with a Manager, for example `ChannelManager`, `AiManager`, `SandboxManager` and `PaymentManager`. Only `Services/Channels` talks to messaging providers and only `Services/Ai` talks to model providers.
- **Every model is in the morph map** in `AppServiceProvider`. Add new models when you create them.
- Models use UUID keys (`HasUuids`, which generates ordered UUIDv7 values).

## One port in, one port out

- **In:** every message to Orb, from any door (web, mobile, desktop, public API, MCP, WhatsApp, Telegram, Slack, email, SMS…), becomes an `IncomingMessage` data object and goes through `App\Actions\Orb\ReceiveMessage`. Doors only translate; they never contain Orb logic.
- **Out:** everything Orb sends to a person goes through `App\Services\Orb\Delivery`, which picks the channel.

## API

- Responses use Eloquent API Resources. Routes are split by audience: own apps, public API, admin and webhooks.
- The public API and MCP use Passport tokens with scopes.

## Tests

- Pest. Feature tests for behaviour, `tests/Arch` for structure rules. When you add a layer rule from `PLAN.md` section 10, add it as an arch test.
- Run `php artisan test --compact` and `vendor/bin/pint --dirty --format agent` before finishing.

## Commits

- Every commit message is exactly one line in Conventional Commits format: `type(scope): what changed`. No body, no footer, no `Co-Authored-By` or session lines.
- Types: `feat`, `fix`, `refactor`, `perf`, `test`, `docs`, `chore`, `ci`, `build`. Add `!` after the scope for a breaking change, for example `feat(integrations)!: rename node keys`.
- Scope is one area name in lowercase (`orb`, `agents`, `channels`, `billing`…) or `foundation`, `deps`, `ci` or `arch`.
- Use the imperative mood ("add", not "added"), at most 72 characters, no full stop, one change per commit.
- Examples: `feat(orb): add decision cards with Allow once`, `fix(channels): retry WhatsApp sends after a rate limit`, `chore(deps): require PHP 8.5`.
