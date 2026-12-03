# M05-S02 Live verification against Pixelforge (10 min)

**Depends on** [M05-S01](M05-S01-laravel-cloud-deployment.md).

## Work

Run each prompt on the **deployed** app and record the result. These runs are also the generations left for reviewers.

| Prompt                                                       | Edges         | Expected                                                                  |
| ------------------------------------------------------------ | ------------- | ------------------------------------------------------------------------- |
| `[succeed] mountain lake at dawn` (medium, 1024x1024)        | E01, E13, E30 | `succeeded`. Price between the estimate and the maximum.                  |
| `[succeed] city skyline` (high, 1536x1024, 2 reference URLs) | E01, E07      | `succeeded`. Image tokens 1,530.                                          |
| `[fail] broken robot`                                        | E51           | `failed`, "Not charged".                                                  |
| `[blocked] test`                                             | E14           | `failed` (content policy), $0.                                            |
| `[overloaded] test`                                          | E15           | Retries visible, then `failed`, $0.                                       |
| `[duplicate] two cats`                                       | E34           | One charge. The delivery log shows 2 deliveries, and the second gets 204. |
| 4 × `[slow] snail`                                           | E18, E47      | The 4th waits for a slot. All finish.                                     |

Then compare money:

1. `php artisan tinker` on Cloud: `app(PixelforgeClient::class)->usage(today, today)`.
2. Compare it with `Generation::whereDate('completed_at', today)->sum('provider_cost_nanos')`. They must be equal to the nanodollar (E61).

## Todo

- [ ] Run the 7 prompt checks
- [ ] Usage comparison equal
- [ ] Record evidence

## Evidence

| Check       | Status  | Evidence |
| ----------- | ------- | -------- |
| Live matrix | Pending |          |
| Usage match | Pending |          |
