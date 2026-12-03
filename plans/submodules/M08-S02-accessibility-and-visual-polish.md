# M08-S02 Landing page, accessibility and visual polish (optional, 20 min)

**Decisions** [D24](../OPEN_DECISIONS.md#d24--landing-page-after-login).

## Work

1. ~~D24: after login and registration, land on Generate.~~ Done in M04-S02 at the owner's request.
2. Accessibility: labels on every input, `aria-live="polite"` on status badges, visible focus, and alt text from the prompt.
3. Visual: responsive image grid on History, dark mode checked, skeletons while the estimate loads.

## Todo

- [x] Labels on every input: the prompt's character counter is linked to it (`aria-describedby`), and reference images are a `fieldset` with a `legend` and linked help text. Size, quality, packs and report dates already had labels or legends.
- [x] Status announcements: one `role="status"` region on History reads "Image ready: …" or "Generation failed, not charged: …" when a generation on the page finishes. **Changed from the plan's `aria-live` on each badge:** the badge element is replaced when its status changes, and a live region only announces changes once it exists. A bare "Succeeded" would also not say which image finished. Opening the page or another page of it announces nothing.
- [x] Generate's price: only the price is a live region now (it was the whole panel, token table and tips included), and `aria-busy` holds the announcement until the newest price arrives.
- [x] Visible focus: Testing tips keywords and toggle, the cost breakdown toggle, "Show the full prompt", and the image link (an inset outline, because the rounded box clips anything outside).
- [x] Alt text from the prompt, cut to 150 characters by `lib/text.ts` (`Intl.Segmenter`, so emoji made of several code points are never split), plus "(opens in a new tab)" for screen readers. The duplicate "Loading" on the card's spinner is hidden.
- [x] Responsive grid on History: one column, two from 36rem and three from 56rem, using container queries so the columns follow the space beside the sidebar. Images are contained, not cropped, so wide and tall sizes show in full.
- [x] Skeletons while the first estimate loads (including the pause before the request), and the old price dims while a new one loads. Skeletons stop pulsing for people who prefer reduced motion.
- [x] Dark mode checked in code: app components use theme colours, and the only palette colour (emerald for success) has a dark variant everywhere.
- [ ] Look over it in a browser, light and dark (no browser tools in this session)

## Evidence

| Check             | Status  | Evidence                                                                                                                                                                                                                                                                                                                                                                                                                                              |
| ----------------- | ------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Checks            | Passed  | 2026-12-03, local, uncommitted. `npm run check` (format and lint, no warnings), `vue-tsc`, `npm run build` (the container, outline and reduced-motion classes are in the CSS), full suite 254 tests (251 passed, 3 skipped as before). `shorten()` checked by hand: short text unchanged, whitespace collapsed, a family emoji kept whole, "…" only when cut. No PHP behaviour changed, and the project has no frontend test runner, so no new tests. |
| Browser look-over | Pending | The owner's check, light and dark.                                                                                                                                                                                                                                                                                                                                                                                                                    |
