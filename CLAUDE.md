<laravel-boost-guidelines>
=== .ai/agent1o1 rules ===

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

- **One Action per operation**, in `app/Actions/<Area>/`, as a `final` class with one public `handle()` method. Controllers, MCP tools, AI tools, jobs, listeners and commands contain no business logic: they validate, call an Action and return.
- Actions never touch `Illuminate\Http` (no `Request`, no responses). Pass data objects in.
- **Data objects** live in `app/Data/<Area>/` as `final readonly` classes with typed constructor properties. Don't pass loose arrays between layers.
- **Enums** for every status, kind and type, in `app/Enums/<Area>/`, cast on the model.
- **External providers sit behind drivers** with a Manager, for example `ChannelManager`, `AiManager`, `SandboxManager` and `PaymentManager`. Only `Services/Channels` talks to messaging providers and only `Services/Ai` talks to model providers.
- **Every model is in the morph map** in `AppServiceProvider`. Add new models when you create them.
- Models live in `app/Models/<Area>/` (the user is `App\Models\Auth\User`) and use UUID keys (`HasUuids`, which generates ordered UUIDv7 values). Migrations use `uuid('id')->primary()`, `foreignUuid()` and `uuidMorphs()`.

## One port in, one port out

- **In:** every message to Orb, from any door (web, mobile, desktop, public API, MCP, WhatsApp, Telegram, Slack, email, SMS…), becomes an `IncomingMessage` data object and goes through `App\Actions\Orb\ReceiveMessage`. Doors only translate; they never contain Orb logic.
- **Out:** everything Orb sends to a person goes through `App\Services\Orb\Delivery`, which picks the channel.

## API

- Routes are split by audience, each in its own folder with one file per area, required from that folder's `index.php`:
  - `routes/api/internal/` → `/api/v1` (our web, mobile and desktop apps), controllers in `Http/Controllers/Api/Internal/V1/<Area>`.
  - `routes/api/public/` → `/api/public/v1` (developer API), controllers in `Http/Controllers/Api/Public/V1/<Area>`.
  - `routes/api/super_admin/` → `/api/super-admin/v1`, controllers in `Http/Controllers/Api/SuperAdmin/V1/<Area>`.
  - `routes/webhooks.php` → `/api/hooks`, controllers in `Http/Controllers/Webhooks/<Provider>`.
- Every JSON answer goes through `App\Http\Responses\ApiResponse` (success, statusCode, message, data), with Eloquent API Resources as the data. Errors get the same envelope from `bootstrap/app.php`; an area exception that needs its own status extends `App\Exceptions\ApiException` and sets `status()` (and `errors()` for details).
- The public API and MCP use Passport tokens with scopes.

## Tests

- Pest. Feature tests in `tests/Feature/<Area>/` for behaviour, `tests/Arch` for structure rules: `ConventionsTest` (Actions, Data, enums, models) and `LayersTest` (which area may use which). A new area name goes in `LayersTest`; a new rule from `PLAN.md` section 10 becomes an arch test.
- Before finishing, run `composer refactor` (Rector), `vendor/bin/pint --dirty --format agent`, `composer analyse` (Larastan at max level, no baseline), `composer test:types` (100% type coverage) and `php artisan test --compact`. `composer check` runs all of them without changing files. Fix the cause of every PHPStan error; never add ignores or a baseline.

## Code comments

Comments follow Laravel's own style, so the code reads like the framework. Pint enforces the formatting (see `pint.json`).

- **Every class and every method has a one-line summary docblock** in Laravel's voice, as a full sentence ending with a full stop: "Handle the incoming message.", "Get the open tasks for the workspace.", "Create a new action instance.", "Determine if the run can be retried."
- **Tags only when they add something the native types can't say:** generics (`@return Collection<int, Task>`), array shapes (`@param array{provider: string, model: string} $options`), `list<...>`, and `@throws` for exceptions the caller should handle. Never repeat a native type with `@param` or `@return`, and never write a bare `array` in PHPDoc.
- **Short class names in docblocks**, imported with `use`, never fully qualified. Two spaces between tag parts: `@param  array<string, mixed>  $data`.
- **Inline comments are rare** and explain why, never what: provider quirks, workarounds and business rules, as full sentences. Prefer extracting a well-named method over a comment.
- **Follow-ups use one of three tags with an area scope:** `TODO(area): ...`, `FIXME(area): ...` or `NOTE(area): ...`, for example `TODO(orb): move to a queued job once replies stream`.
- **Never:** commented-out code, author names or dates, ticket numbers without context, section banners like `// ===== Helpers =====`, or comments that will go stale.

```php
/**
 * Receive a message from any door and start an Orb turn.
 */
final class ReceiveMessage
{
    /**
     * Create a new action instance.
     */
    public function __construct(private Delivery $delivery) {}

    /**
     * Handle the incoming message.
     *
     * @throws WorkspacePausedException
     */
    public function handle(IncomingMessage $message): Turn
    {
        //
    }

    /**
     * Get the open tasks for the message's workspace.
     *
     * @return Collection<int, Task>
     */
    private function openTasks(IncomingMessage $message): Collection
    {
        //
    }
}
```

## Commits

- Every commit message is exactly one line in Conventional Commits format: `type(scope): what changed`. No body, no footer, no `Co-Authored-By` or session lines.
- Types: `feat`, `fix`, `refactor`, `perf`, `test`, `docs`, `chore`, `ci`, `build`. Add `!` after the scope for a breaking change, for example `feat(integrations)!: rename node keys`.
- Scope is one area name in lowercase (`orb`, `agents`, `channels`, `billing`…) or `foundation`, `deps`, `ci` or `arch`.
- Use the imperative mood ("add", not "added"), at most 72 characters, no full stop, one change per commit.
- Examples: `feat(orb): add decision cards with Allow once`, `fix(channels): retry WhatsApp sends after a rate limit`, `chore(deps): require PHP 8.5`.

=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.5. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain — don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.
- Activate the `deploying-to-cloud` skill whenever deploying to Laravel Cloud, configuring Cloud environments or resources, using the Cloud CLI, or troubleshooting Cloud deployments.

=== herd rules ===

# Laravel Herd

- The application is served by Laravel Herd at `https?://[kebab-case-project-dir].test`. Use the `get-absolute-url` tool to generate valid URLs. Never run commands to serve the site. It is always available.
- Use the `herd` CLI to manage services, PHP versions, and sites (e.g. `herd sites`, `herd services:start <service>`, `herd php:list`). Run `herd list` to discover all available commands.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== pest/core rules ===

# Pest

- This project uses Pest. Create tests with `php artisan make:test --pest {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/pest` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

</laravel-boost-guidelines>
