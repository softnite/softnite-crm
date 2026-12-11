<?php

namespace App\Models;

use App\Models\Central\LoginDirectory;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * A person who logs in. The same class is used in two databases:
 *
 *   central database  → Master Admin (Softnite). Only name / email / password.
 *   Admin database    → role admin | sub_admin | agent, with agent details.
 *
 * @property int $id
 * @property string $name
 * @property ?string $email
 * @property ?string $agent_code
 * @property string $role
 * @property string $agent_kind human | ai
 * @property ?array $languages
 * @property ?string $phone_1
 * @property ?string $phone_2
 * @property bool $takes_incoming
 * @property bool $takes_outgoing
 * @property string $locale
 * @property string $status available | break | offline
 * @property ?Carbon $status_changed_at
 * @property ?Carbon $last_seen_at
 * @property bool $is_active
 * @property ?Carbon $cycle_start first day of the agent's paid month (wallet billing)
 * @property ?Carbon $billed_until last paid day
 * @property string $monthly_fee decimal, what the paid month cost
 * @property bool $billing_hold the wallet could not pay: the agent cannot log in
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ADMIN = 'admin';

    public const SUB_ADMIN = 'sub_admin';

    public const AGENT = 'agent';

    /** A client company's login: sees only its own campaigns, leads, reports, tickets and invoices. */
    public const PARTNER = 'partner';

    /** Who pays the agent and approves leave: the Admin, or Softnite itself (Master Admin). */
    public const PAYROLL_ADMIN = 'admin';

    public const PAYROLL_SOFTNITE = 'softnite';

    protected $fillable = [
        'name',
        'email',
        'agent_code',
        'partner_id',
        'password',
        'role',
        'agent_kind',
        'languages',
        'phone_1',
        'phone_2',
        'takes_incoming',
        'takes_outgoing',
        'locale',
        'status',
        'status_changed_at',
        'last_seen_at',
        'is_active',
        'payroll_by',
        'cycle_start',
        'billed_until',
        'monthly_fee',
        'billing_hold',
        'agent_service_id',
        'mobile',
        'address',
        'pincode',
        'state',
        'aadhaar',
        'photo_path',
        'menus',
        'weekly_off',
    ];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'aadhaar'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'languages' => 'array',
            'takes_incoming' => 'boolean',
            'takes_outgoing' => 'boolean',
            'is_active' => 'boolean',
            'status_changed_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'cycle_start' => 'date',
            'billed_until' => 'date',
            'billing_hold' => 'boolean',
            'must_change_password' => 'boolean',
            'aadhaar' => 'encrypted',
            'menus' => 'array',
            'weekly_off' => 'array',
        ];
    }

    /** Keep the central login directory in step with this Admin's users (email and agent ID). */
    protected static function booted(): void
    {
        static::saved(function (User $user) {
            if (! tenancy()->initialized) {
                return;
            }
            foreach (['email', 'agent_code'] as $field) {
                if ($user->wasChanged($field) || $user->wasRecentlyCreated) {
                    LoginDirectory::forget($user->getOriginal($field));
                    if ($user->{$field}) {
                        LoginDirectory::point($user->{$field}, tenant('id'));
                    }
                }
            }
        });

        static::deleted(function (User $user) {
            if (tenancy()->initialized) {
                LoginDirectory::forget($user->email);
                LoginDirectory::forget($user->agent_code);
            }
        });
    }

    /**
     * Numbers this agent takes calls on (in) or calls leads with (out).
     *
     * @return BelongsToMany<VirtualNumber, $this>
     */
    public function numbers(): BelongsToMany
    {
        return $this->belongsToMany(VirtualNumber::class, 'number_user');
    }

    /** @return BelongsToMany<Group, $this> */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class);
    }

    /** @return HasMany<AgentHoliday, $this> */
    public function holidays(): HasMany
    {
        return $this->hasMany(AgentHoliday::class);
    }

    /** @return HasMany<Lead, $this> */
    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class, 'assigned_to');
    }

    /** Master Admin = a user of the central database. */
    public function isMaster(): bool
    {
        return ! tenancy()->initialized;
    }

    public function isAdmin(): bool
    {
        return tenancy()->initialized && $this->role === self::ADMIN;
    }

    /** Admin or sub-admin: both run the call center screens. */
    public function isManager(): bool
    {
        return tenancy()->initialized && in_array($this->role, [self::ADMIN, self::SUB_ADMIN], true);
    }

    public function isAgent(): bool
    {
        return tenancy()->initialized && $this->role === self::AGENT;
    }

    public function isPartner(): bool
    {
        return tenancy()->initialized && $this->role === self::PARTNER;
    }

    /** Which database this user lives in: "central" (Master Admin) or "tenant:{admin code}". */
    public function scope(): string
    {
        return tenancy()->initialized ? 'tenant:'.tenant('id') : 'central';
    }

    /** On Softnite's own payroll: leave and salary are handled by the Master Admin, not the Admin. */
    public function isSoftnitePayroll(): bool
    {
        return $this->payroll_by === self::PAYROLL_SOFTNITE;
    }

    /** Switched on, and (agents) not on hold because the wallet could not pay their month. */
    public function mayUseApp(): bool
    {
        return $this->is_active && ! $this->billing_hold;
    }

    /**
     * What the agent does, with grade and price.
     *
     * @return BelongsTo<AgentService, $this>
     */
    public function agentService(): BelongsTo
    {
        return $this->belongsTo(AgentService::class);
    }

    /**
     * A partner login's company, or the partner an agent works for.
     *
     * @return BelongsTo<Partner, $this>
     */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /** @return HasOne<SalaryProfile, $this> */
    public function salaryProfile(): HasOne
    {
        return $this->hasOne(SalaryProfile::class);
    }

    /**
     * Who may chat and video-call with whom: managers with their agents and each other, a partner with its own agents.
     * Nobody with an AI agent.
     */
    public function canTalkTo(User $other): bool
    {
        if ($this->id === $other->id || ! $other->is_active || $this->agent_kind === 'ai' || $other->agent_kind === 'ai') {
            return false;
        }
        if ($this->isPartner() || $other->isPartner()) {
            [$partner, $agent] = $this->isPartner() ? [$this, $other] : [$other, $this];

            return $agent->isAgent() && $partner->partner_id !== null && $agent->partner_id === $partner->partner_id;
        }

        return $this->isManager() || $other->isManager();
    }

    public function speaks(string $language): bool
    {
        return in_array($language, $this->languages ?? [], true);
    }

    /** The page this person lands on after login. */
    public function homeUrl(): string
    {
        return match (true) {
            $this->isMaster() => '/master',
            $this->isAgent() => '/agent',
            $this->isPartner() => '/partner',
            default => '/admin',
        };
    }
}
