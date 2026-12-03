<?php

namespace App\Models;

use App\Concerns\HasTeams;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property int|null $current_team_id
 * @property bool $is_admin
 * @property int $credit_balance_nanos
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Team|null $currentTeam
 * @property-read Collection<int, Team> $ownedTeams
 * @property-read Collection<int, Membership> $teamMemberships
 * @property-read Collection<int, Team> $teams
 * @property-read Collection<int, Generation> $generations
 * @property-read Collection<int, CreditTransaction> $creditTransactions
 */
#[Fillable(['name', 'email', 'password', 'current_team_id'])]
// The admin flag and balance reach the browser only through the `can` and
// `credits` shared props, never as raw columns.
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'is_admin', 'credit_balance_nanos'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasTeams, Notifiable;

    /**
     * The database defaults, mirrored so a user created a moment ago can be
     * given credit before it is read back.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_admin' => false,
        'credit_balance_nanos' => 0,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'credit_balance_nanos' => 'integer',
        ];
    }

    /**
     * Get the user's image generations.
     *
     * @return HasMany<Generation, $this>
     */
    public function generations(): HasMany
    {
        return $this->hasMany(Generation::class);
    }

    /**
     * Get the ledger of every change to the user's credit balance.
     *
     * @return HasMany<CreditTransaction, $this>
     */
    public function creditTransactions(): HasMany
    {
        return $this->hasMany(CreditTransaction::class);
    }

    /**
     * Credit held back for the user's unfinished generations.
     *
     * Each one reserves its maximum price until it finishes. Nothing is
     * stored: the reservation disappears as soon as the status is final.
     */
    public function reservedCreditNanos(): int
    {
        return (int) $this->generations()->unfinished()->sum('max_price_nanos');
    }

    /**
     * The balance minus reservations: what a new generation may cost at most.
     */
    public function availableCreditNanos(): int
    {
        return $this->credit_balance_nanos - $this->reservedCreditNanos();
    }
}
