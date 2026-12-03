# Repository findings

Snapshot of `E:\laragon\www\take-home-assessment` on 2026-12-03, before any assessment code.

## Installed stack

| Item            | Version or state                                                                                                                                                                                                  |
| --------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| PHP             | 8.5.1 (Laragon, NTS, Windows)                                                                                                                                                                                     |
| Laravel         | 13.45.0, Vue starter kit (with Teams)                                                                                                                                                                             |
| Inertia         | `inertiajs/inertia-laravel` ^3.0, `@inertiajs/vue3` ^3                                                                                                                                                            |
| Auth            | Fortify ^1.37 (registration, password reset, **email verification on**) and passkeys (installed via Fortify)                                                                                                      |
| Frontend        | Vue 3 + TypeScript strict, Tailwind v4, shadcn-vue (reka-ui) primitives in `components/ui`, `@lucide/vue` icons, `vue-sonner` toasts, vite-plus (`vp`) for build, lint and format                                 |
| Routing helpers | Wayfinder (Vite plugin generates `resources/js/routes`, `actions`, `wayfinder`)                                                                                                                                   |
| Tests           | PHPUnit 12, SQLite in memory, `QUEUE_CONNECTION=sync`, 90 kit tests                                                                                                                                               |
| Quality         | Pint `laravel` preset, PHPStan level 7 (Larastan), `composer ci:check` runs everything                                                                                                                            |
| Boost           | `laravel/boost` 2.11. Guidelines in `AGENTS.md`. Skills in `.claude/skills`. MCP server configured in `.mcp.json` (start a new Claude Code session to load its tools, including `search-docs` and `record-rule`). |
| Money library   | `brick/math` (installed as a framework dependency)                                                                                                                                                                |
| Local env       | SQLite, `QUEUE_CONNECTION=database`, `CACHE_STORE=database`, `MAIL_MAILER=log`, `APP_URL=http://localhost:8000`                                                                                                   |

## Setup incidents already fixed

- `composer.json` had been overwritten with only `laravel/boost`, which removed the framework from the autoloader. It was restored from the cached starter kit archive, without the one-time `install:features` hook. `composer.lock` was regenerated.
- A PHP server from another project (`invitation_maker`) held port 8000, so `/login` showed that app. Stop it, or run this project on another port.
- Nothing is committed yet except the initial README commit. Commit early (M01-S01).

## What the kit gives us

- Auth pages (login, register, password reset, email verification, 2FA, passkeys), profile and security settings, and team management under `/{current_team}/…`.
- `routes/web.php`: `/` (Welcome), `/{current_team}/dashboard` (auth, verified, team membership), invitation accept and decline. `routes/settings.php`: profile, security, appearance and teams.
- Post-login redirects go to the current team's dashboard through `app/Http/Responses/*` and the `RedirectsToCurrentTeam` concern.
- `AppSidebar.vue` has one main item (Dashboard) and footer links to the kit's repository and docs (replace these).
- Layouts are assigned centrally in `resources/js/app.ts` by page-name prefix (`auth/`, `settings/`, `teams/`, `Welcome`; everything else gets `AppLayout`).
- `lib/flashToast.ts` shows `Inertia::flash('toast', …)` messages with vue-sonner.

## Conventions (infer-conventions sweep, 2026-12-03)

The sweep ran read-only across all ten checklist groups. This is a fresh kit, so most dimensions are framework defaults or have too little code to show a signal. The conventions below are the ones the new code should follow.

**Backend**

- Validate controller input with **one Form Request per action** in `app/Http/Requests/<Area>/` (verb-led names such as `StoreGenerationRequest`). Read input with `$request->validated('field')`. Shared rule sets live in traits in `app/Concerns`.
- Authorize in the controller with **`Gate::authorize('ability', $model)`** backed by a policy in `app/Policies`. No `$this->authorize()`, no `can:` middleware.
- After a successful mutation, **`Inertia::flash('toast', ['type' => 'success', 'message' => __('Sentence.')])`** then `to_route(...)`.
- Business operations go in **Action classes with a public `handle()`**, in `app/Actions/<Domain>/`, injected into controllers or other actions. Multi-write work uses the closure form `DB::transaction(fn () => …)`.
- DTOs are **plain `readonly` classes** with promoted constructor properties in `app/Data/`, built with named arguments. No spatie/laravel-data.
- Enums are **string-backed with PascalCase cases** in `app/Enums/`, carry behaviour as methods (`label()` and similar), are cast on the model and are stored in `string` columns (no DB enum columns).
- Models use `#[Fillable([...])]` and `#[Hidden([...])]` attributes, a `casts()` method and a full `@property` docblock. No repository or query layer: query Eloquent directly in controllers, actions and traits.
- Migrations use `foreignId()->constrained()` with an explicit cascade or null-on-delete rule and a real `down()`.
- Dates use `now()` (immutable Carbon via `Date::use(CarbonImmutable::class)`).

**Frontend**

- Reference every backend URL through **Wayfinder** imports (`@/routes/...` or `@/actions/...`). No hardcoded paths.
- Forms use **Inertia's `<Form>` component** with `v-bind="x.form()"`, uncontrolled named inputs, slot `errors` and `processing`, and `<InputError>` under each field. Never `useForm`. Non-form mutations use `router.visit(wayfinderFn(...))`.
- Pages never import a layout. Set breadcrumbs and titles with `defineOptions({ layout: { … } })`.
- Type-only `defineProps<...>()`. Domain types go in `resources/js/types/*.ts`, re-exported from `types/index.ts`, imported with `import type { X } from '@/types'`. Use `type`, not `interface`.
- Pages live at `resources/js/pages/<lowercase-folder>/<PascalCase>.vue`, and the `Inertia::render()` name matches the path exactly (`generations/Index`).
- Compose UI from `components/ui/<name>` primitives (generated, do not edit). App components are flat PascalCase files in `components/`. Confirm dialogs are `*Modal.vue`.
- Tailwind utilities only (no `<style>` blocks). Prefer semantic tokens (`bg-background`, `text-muted-foreground`). Dark mode is class-based, so add `dark:` variants to raw colours.

**Tests**

- PHPUnit classes in `tests/Feature/<Area>/<Subject>Test.php` extending `Tests\TestCase`, with `RefreshDatabase`.
- Method names `test_` plus a snake_case sentence. No `#[Test]` attribute. Most kit tests omit `: void`.
- Factories and states for data. Requests use `$this->actingAs($user)->post(route(...))`.
- Inertia assertions: `assertInertia(fn (Assert $page) => $page->component('generations/Index')->…)` with `Inertia\Testing\AssertableInertia as Assert`. Assert toasts with `assertInertiaFlash('toast', [...])`.

## Convention rules awaiting confirmation

`infer-conventions` Step 3 needs the owner to approve each rule before it is recorded into `.ai/rules`. Boost's `record-rule` tool was not loaded in this session (Boost was installed after the session started), so recording waits for M01-S01. The plan follows these conventions either way.

| #   | Proposed rule (glob)      | Note                                                                                                                                                            | Strength |
| --- | ------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------- |
| R1  | `app/Http/Controllers/**` | After a successful mutation, `Inertia::flash('toast', ['type' => 'success', 'message' => __('Sentence.')])`, then redirect with `to_route()`.                   | Strong   |
| R2  | `app/Http/Controllers/**` | Authorize with `Gate::authorize('ability', $model)` backed by a policy. Do not use `$this->authorize()` or `can:` middleware.                                   | Medium   |
| R3  | `app/Http/**`             | Validate controller input with one Form Request per action in `app/Http/Requests/{Area}`. Never validate inline in controllers.                                 | Medium   |
| R4  | `app/Data/**`             | DTOs are plain `readonly` classes with promoted constructor properties, built with named arguments. Do not use spatie/laravel-data.                             | Medium   |
| R5  | `app/Enums/**`            | Enums are string-backed with PascalCase cases. Put labels and rules on the enum as methods, and cast enum columns on the model.                                 | Medium   |
| R6  | `resources/js/**`         | Reference backend URLs only through Wayfinder functions from `@/routes` or `@/actions`.                                                                         | Strong   |
| R7  | `resources/js/**`         | Build forms with Inertia `<Form>` bound to a Wayfinder `.form()` result, with `InputError` per field. Do not use `useForm`.                                     | Strong   |
| R8  | `resources/js/pages/**`   | Never wrap pages in a layout. Layouts are assigned by name prefix in `app.ts`, and pages pass breadcrumbs through `defineOptions({ layout })`.                  | Strong   |
| R9  | `resources/js/**`         | Type-only `defineProps<...>()`. Shared types in `resources/js/types`, imported with `import type`. Use `type`, not `interface`.                                 | Medium   |
| R10 | `tests/**`                | Name test methods `test_` plus a snake_case sentence. Do not use the `#[Test]` attribute.                                                                       | Strong   |
| R11 | `tests/Feature/**`        | Assert Inertia pages with `assertInertia(fn (Assert $page) => …)`, aliasing `AssertableInertia as Assert`. Assert toasts with `assertInertiaFlash('toast', …)`. | Medium   |
| R12 | `app/Concerns/**`         | Shared traits live in `app/Concerns`, not `app/Traits`.                                                                                                         | Weak     |

The sweep rejected these as framework defaults or too thin to record: Action `handle()` (1 real example), no repository layer, model `@property` docblocks, page naming, Tailwind tokens and team membership setup in tests. It found no conflicts that block work. One trap: `resources/js/types/teams.ts` mixes camelCase and snake_case keys because it mirrors two serialisers. New generation types should pick one casing (camelCase, built in PHP data classes) and keep it.
