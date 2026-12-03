# M07-S01 Ledger, signup credit and buy credits (25 min)

**Depends on** [M06](../modules/M06-admin-report.md). **Skills** `laravel-best-practices`, `fortify-development` (`CreateNewUser`), `inertia-vue-development`. **Decisions** [D17](../OPEN_DECISIONS.md#d17--starting-balance), [D19](../OPEN_DECISIONS.md#d19--credit-packs), [D29](../OPEN_DECISIONS.md#d29--balances-introduced-after-required-scope-is-deployed).

## Work

1. Migrations:
    - `users.credit_balance_nanos` bigint, default 0.
    - `credit_transactions` per the [architecture section](../ARCHITECTURE.md#m07-additions), with unique `(generation_id, type)` and unique `purchase_key`.
    - A data step gives existing users the signup credit (E76).
2. `app/Enums/CreditTransactionType.php` (`Purchase`, `GenerationCharge`, `SignupCredit`) and `app/Models/CreditTransaction.php`.
3. `CreateNewUser`: add the signup credit (`config('pixelforge.signup_credit_nanos')`) and its ledger row inside the existing transaction.
4. `app/Actions/Credits/PurchaseCredits.php`, `handle(User, string $pack, string $purchaseKey)`:
    - Lock the user.
    - If the key already exists, return.
    - Insert a `purchase` row with `balance_after_nanos` and increment the balance.
5. `POST /credits/purchases` → `CreditPurchaseController` with `PurchaseCreditsRequest` (`pack` in the configured packs, `purchase_key` a UUID). Toast "Added $10.00 in credits." then redirect back.
6. Shared prop `credits: { balance, available }` (available = balance − Σ `max_price_nanos` of in-flight generations).
7. Sidebar balance plus `components/BuyCreditsModal.vue` with the three packs and a `purchase_key` made when the modal opens.

## Tests

`tests/Feature/Credits/PurchaseCreditsTest.php`

| Edge     | Test                                            | Asserts                                        |
| -------- | ----------------------------------------------- | ---------------------------------------------- |
| E72 (P1) | `test_repeated_purchase_key_credits_once`       | Two posts → one ledger row, balance +$10 once. |
| E73      | `test_unknown_pack_is_rejected`                 | 422. Balance unchanged.                        |
| E68      | `test_purchase_adds_to_balance`                 | Exact nanodollars and `balance_after`.         |
| E76      | `test_new_and_existing_users_get_signup_credit` | Registration and migration both give it.       |

## Todo

- [x] Migrations + enum + model
- [x] Signup credit (new users, and existing users once by migration, D29)
- [x] `PurchaseCredits` + controller + modal + shared prop
- [x] Tests green

## Evidence

| Check        | Status | Evidence                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   |
| ------------ | ------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Ledger tests | Passed | 2026-12-03, local, uncommitted. `PurchaseCreditsTest`: guests redirected; E68 a $10 pack adds exactly 10,000,000,000 nanodollars with `balance_after` and the "Added $10.00 in credits." toast; E72 the same `purchase_key` twice credits once; E73 seven rejected inputs (no pack, unknown pack, fraction, negative, text, missing or malformed key); an `amount` sent with the pack is ignored; another user's key is refused; the shared `credits` prop (balance, available, packs) and the raw columns kept out of `auth.user`. `SignupCreditTest`: E76 registration gives $1.00 with a ledger row; the D29 migration credits existing users once and changes nothing on a second run. |
