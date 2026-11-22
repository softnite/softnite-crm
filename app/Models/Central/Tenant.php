<?php

namespace App\Models\Central;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;

/**
 * An Admin — one customer company of Softnite CRM (Softnite itself is the first one).
 * Lives in the central database and owns its own database "crm_t_{id}".
 *
 * @property string $id short code, e.g. "softnite"
 * @property string $company_name
 * @property string $contact_person
 * @property string $mobile
 * @property string $email
 * @property ?int $package_id
 * @property ?Carbon $expiry_date valid till (only when the plan is renewed for some months)
 * @property ?Carbon $maintenance_until yearly maintenance is paid till this day
 * @property ?Carbon $maintenance_grace_until time to pay the first maintenance bill
 * @property string $status active | suspended
 * @property string $webhook_token secret used in the operator / Facebook webhook URLs
 * @property string $wallet_balance prepaid money left (change it only through App\Services\Billing\Wallet)
 * @property bool $video_enabled video calls switched on by the Master Admin
 * @property string $video_rate_per_minute ₹ per started minute of a video call
 */
class Tenant extends BaseTenant implements TenantWithDatabase
{
    use HasDatabase;

    public function getIncrementing(): bool
    {
        return false;
    }

    public function getKeyType(): string
    {
        return 'string';
    }

    /** Real columns; anything else goes into the "data" JSON column (stancl/tenancy). */
    public static function getCustomColumns(): array
    {
        return [
            'id',
            'company_name',
            'contact_person',
            'mobile',
            'email',
            'package_id',
            'expiry_date',
            'maintenance_until',
            'maintenance_grace_until',
            'numbers_billed_until',
            'status',
            'webhook_token',
            'wallet_balance',
            'video_enabled',
            'video_rate_per_minute',
            'billing_name',
            'billing_gstin',
            'billing_address',
            'billing_state',
            'billing_pincode',
            'wallet_alert_amount',
            'logo_path',
            'minute_rate_human',
            'minute_rate_ai',
            'price_group_video',
            'price_recording',
            'billing_mode',
            'softnite_partner_id',
            'created_at',
            'updated_at',
        ];
    }

    protected function casts(): array
    {
        return [
            'expiry_date' => 'date',
            'maintenance_until' => 'date',
            'maintenance_grace_until' => 'date',
            'numbers_billed_until' => 'date',
            'wallet_balance' => 'decimal:2',
            'video_enabled' => 'boolean',
            'video_rate_per_minute' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Package, $this> */
    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    /**
     * The Softnite partner who brought this Admin (if any).
     *
     * @return BelongsTo<SoftnitePartner, $this>
     */
    public function softnitePartner(): BelongsTo
    {
        return $this->belongsTo(SoftnitePartner::class, 'softnite_partner_id');
    }

    /**
     * Softnite's numbers this Admin has now.
     *
     * @return HasMany<PhoneNumber, $this>
     */
    public function phoneNumbers(): HasMany
    {
        return $this->hasMany(PhoneNumber::class);
    }

    /** @return HasMany<WalletInvoice, $this> */
    public function walletInvoices(): HasMany
    {
        return $this->hasMany(WalletInvoice::class);
    }

    /** @return HasMany<WalletTransaction, $this> */
    public function walletTransactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class);
    }

    /**
     * ₹ per talk minute for a call handled by a 'human' or an 'ai' agent: this Admin's own price if the
     * Master Admin set one, else the package's.
     */
    public function minuteRate(string $kind): float
    {
        return $kind === 'ai'
            ? (float) ($this->minute_rate_ai ?? ($this->package?->price_per_minute_ai ?? 0))
            : (float) ($this->minute_rate_human ?? ($this->package?->price_per_minute_human ?? 0));
    }

    /** Any per-minute price set (then calls use the wallet). */
    public function chargesCalls(): bool
    {
        return $this->minuteRate('human') > 0 || $this->minuteRate('ai') > 0;
    }

    /** Public link of the Admin's logo (set by the Master Admin), or null for the Softnite logo. */
    public function logoUrl(): ?string
    {
        return $this->logo_path ? asset('storage/'.$this->logo_path).'?v='.$this->updated_at?->timestamp : null;
    }

    /** Agents' monthly fee, call minutes and video are all paid from the prepaid wallet. */
    public function paysFromWallet(): bool
    {
        return $this->billing_mode !== 'invoice';
    }

    /** Not switched off by the Master Admin. */
    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /** The services work: active, and neither the plan nor the yearly maintenance is over. */
    public function isUsable(): bool
    {
        return $this->isActive() && ! $this->isExpired();
    }

    /** The plan or the yearly maintenance is over: the Admin can only renew, nothing else works. */
    public function isExpired(): bool
    {
        return ($end = $this->servicesEndOn()) !== null && $end->lt(today());
    }

    /**
     * Last day of service: the end of the plan (only when it is renewed for some months; with wallet billing each
     * agent's month is taken from the wallet) or of the yearly maintenance (only when the package has a price for it).
     */
    public function servicesEndOn(): ?Carbon
    {
        $ends = [
            $this->paysFromWallet() ? null : $this->expiry_date,
            (float) ($this->package->maintenance_fee ?? 0) > 0 ? $this->maintenance_until ?? $this->maintenance_grace_until : null,
        ];

        return collect($ends)->filter()->sort()->first();
    }

    /** "Softnite Ltd" → "softniteltd" (letters and digits only). */
    public static function codeFrom(string $text): string
    {
        return substr(strtolower(preg_replace('/[^a-z0-9]/i', '', $text)), 0, 20);
    }
}
