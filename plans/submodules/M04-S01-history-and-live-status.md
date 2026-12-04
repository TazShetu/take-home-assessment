# M04-S01 History and live status (20 min)

**Depends on** [M03](../modules/M03-webhooks-and-reconciliation.md). **Skills** `inertia-vue-development`, `wayfinder-development`, `tailwindcss-development`. **Decisions** [D12](../OPEN_DECISIONS.md#d12--live-status-by-polling), [D14](../OPEN_DECISIONS.md#d14--images-after-the-url-expires), [D27](../OPEN_DECISIONS.md#d27--display-precision).

## Work

1. `GET /generations` → `GenerationController@index` (`generations.index`):
    - Query the signed-in user's generations, `orderByDesc('id')`, `paginate(20)`.
    - Map each to the readonly `app/Data/GenerationListItem` (camelCase keys).
    - Fields: id, status, statusLabel, prompt, size, quality, referenceImages, estimatedPrice, maxPrice, price (`null` until final), errorMessage, imageUrl (null once expired), imageExpired, createdAt, completedAt, breakdown lines.
    - Money comes as `{exact, display}`. **Never send the provider cost to users.**
2. `resources/js/pages/generations/Index.vue`:
    - Rows or cards with `GenerationStatusBadge.vue`, the image or an "Image expired (Pixelforge keeps images for 24 hours)" placeholder, "About $X · at most $Y", then "Charged $Z" or "Not charged", the failure reason, and an expandable `GenerationCostBreakdown.vue`.
    - Prompt rendered as plain text.
3. Live status: `usePoll(3000, { only: ['generations'] }, { autoStart: false })`. Start while any item is not final and stop when all are final.

## Tests

`tests/Feature/Generations/GenerationHistoryTest.php`

| Edge     | Test                                                  | Asserts                                                          |
| -------- | ----------------------------------------------------- | ---------------------------------------------------------------- |
| E56 (P1) | `test_users_only_see_their_own_generations`           | Other users' rows are absent.                                    |
| E53      | `test_history_shows_status_estimate_and_actual_price` | `assertInertia` props for succeeded, failed and processing rows. |
| E55      | `test_expired_image_is_flagged`                       | `imageExpired` true, `imageUrl` null.                            |
| E59      | `test_history_is_newest_first_and_paginated`          | Order by id desc, 20 per page.                                   |
| E58      | Manual                                                | `<b>hi</b>` in a prompt shows as text.                           |

## Todo

- [x] Index route + data class
- [x] `Index.vue` + badge + breakdown + money components
- [x] Conditional polling
- [x] Tests green
- [ ] Manual `[slow]` check (waits for the API key)

## Evidence

| Check                     | Status  | Evidence                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                 |
| ------------------------- | ------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| History tests             | Passed  | 2026-12-03, local, uncommitted. `GenerationHistoryTest`, 7 tests: guests redirected, E56 (own rows only), E53 (processing, failed and succeeded props, including the exact breakdown of the factory's $0.0723 generation), exact item keys (no internal fields), E55 (expired image flagged and its URL withheld), E59 (21 rows created in the same second: 20 per page, ordered by id), E57. Money is sent as `{usd, display}`, the shape the estimate endpoint already used. The breakdown shows Pixelforge's cost (D31). Each card is a `GenerationCard.vue`. A broken image falls back to a placeholder, and long prompts collapse. Polling starts after mounting, only while an item on the page is unfinished. E58: the prompt is plain interpolation and no page uses `v-html`. The client and SSR bundles build. |
| Live status with `[slow]` | Pending | Needs the API key and `php artisan dev` (which now runs the scheduler).                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                  |
