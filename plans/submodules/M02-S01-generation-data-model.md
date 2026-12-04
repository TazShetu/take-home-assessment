# M02-S01 Generation data model (10 min)

**Depends on** [M01](../modules/M01-foundation-and-pixelforge-client.md). **Skills** `laravel-best-practices` (migrations, eloquent). **Decisions** [D28](../OPEN_DECISIONS.md#d28--deleted-users-keep-financial-history), [Architecture data model](../ARCHITECTURE.md#generations-m02-s01).

## Work

1. `php artisan make:model Generation -mf --no-interaction`. Write the migration exactly as the [architecture table](../ARCHITECTURE.md#generations-m02-s01):
    - `user_id` nullable with `nullOnDelete`
    - `uuid` unique, `pixelforge_id` unique nullable
    - `BIGINT` money columns
    - indexes `(user_id, id)`, `(status, last_synced_at)`, `completed_at`
2. `app/Enums/GenerationStatus.php`: `Pending`, `Queued`, `Processing`, `Succeeded`, `Failed`, with `rank()` (0, 1, 2, 3, 3), `isFinal()` and `label()`.
3. `Generation` model:
    - `#[Fillable]` and a `@property` docblock
    - `casts()`: status, size and quality enums; `reference_images` and `rates` as arrays; immutable datetimes
    - `user()` relation and a `scopeInFlight()` for pending, queued and processing
4. Factory states: `pending`, `queued`, `processing`, `succeeded` (usage, rates, costs filled) and `failed`.
5. `app/Policies/GenerationPolicy.php`: `view` allows the owner only.

## Tests

| Edge     | Test                                                                   | Asserts                                        |
| -------- | ---------------------------------------------------------------------- | ---------------------------------------------- |
| E28      | `GenerationModelTest::test_each_generation_gets_a_random_uuid`         | UUID v4 format, unique, not derived from `id`. |
| E56 (P1) | `GenerationPolicyTest::test_users_can_only_view_their_own_generations` | Policy denies other users.                     |

## Todo

- [x] Migration + model + enum
- [x] Factory states + policy
- [x] Tests green

## Evidence

| Check               | Status | Evidence                                                                                                                                                                                                      |
| ------------------- | ------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Migration and tests | Passed | 2026-12-03, local. Migration `2026_12_03_000001_create_generations_table` runs. `GenerationModelTest` (UUID v4 kept or generated) and `GenerationPolicyTest` (owner only, ownerless denied), 4 tests passing. |
