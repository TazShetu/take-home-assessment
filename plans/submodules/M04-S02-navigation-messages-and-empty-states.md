# M04-S02 Navigation, messages and empty states (5 min, cut first if late)

**Depends on** [M04-S01](M04-S01-history-and-live-status.md). **Skills** `inertia-vue-development`, `wayfinder-development`. **Decisions** [D25](../OPEN_DECISIONS.md#d25--testing-keywords-on-the-generate-page). D24 (landing page) moved to [M08-S02](M08-S02-accessibility-and-visual-polish.md) to save time.

## Work

1. `AppSidebar.vue`: main items **Generate** and **History** (Wayfinder). Replace the kit footer links with a link to the Pixelforge docs (and later the GitHub repository).
2. Put one human message per failure code in one place (a `message()` method on a small `app/Enums/GenerationFailure.php`). Codes: `content_policy_violation`, `provider_unavailable`, `daily_limit_exceeded`, `invalid_api_key` (generic), `validation_failed`, `generation_failed`, `internal_error`. Every message ends with "You were not charged."
3. History empty state: "No images yet", linking to Generate (E57).
4. Generate page: a collapsible "Testing tips" panel listing the six keywords (D25).

## Tests

| Edge | Test                                                                 | Asserts                          |
| ---- | -------------------------------------------------------------------- | -------------------------------- |
| E57  | `GenerationHistoryTest::test_empty_history_renders`                  | Page renders with zero items.    |
| —    | `GenerationFailureTest::test_every_failure_message_says_not_charged` | All cases end with the sentence. |

## Todo

- [ ] Sidebar items
- [ ] Failure messages enum
- [ ] Empty state + testing tips

## Evidence

| Check                   | Status  | Evidence |
| ----------------------- | ------- | -------- |
| Navigation and messages | Pending |          |
