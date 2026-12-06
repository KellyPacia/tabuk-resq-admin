<?php

namespace App\Models;

use App\Concerns\HasTeams;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property bool $must_change_password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property string|null $phone
 * @property string $role
 * @property string $responder_status
 * @property string $admin_status
 * @property int|null $approved_by
 * @property string|null $rejected_reason
 * @property Carbon|null $requested_at
 * @property string|null $requested_ip
 * @property string|null $responder_id_number
 * @property string|null $responder_agency
 * @property int|null $responder_reviewed_by
 * @property Carbon|null $responder_reviewed_at
 * @property string|null $responder_reject_reason
 * @property int|null $barangay_id
 * @property bool $is_active
 * @property bool $on_duty
 * @property string $duty_status
 * @property Carbon|null $duty_started_at
 * @property float|null $last_latitude
 * @property float|null $last_longitude
 * @property Carbon|null $last_location_at
 * @property Carbon|null $approved_at
 * @property Carbon|null $data_privacy_consented_at
 * @property int|null $current_team_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Barangay|null $barangay
 * @property-read Team|null $currentTeam
 * @property-read Collection<int, Team> $ownedTeams
 * @property-read Collection<int, Membership> $teamMemberships
 * @property-read Collection<int, Team> $teams
 */
#[Fillable(['name', 'email', 'password', 'must_change_password', 'current_team_id', 'phone', 'role', 'responder_status', 'responder_id_number', 'responder_agency', 'responder_reviewed_by', 'responder_reviewed_at', 'responder_reject_reason', 'barangay_id', 'is_active', 'on_duty', 'duty_status', 'duty_started_at', 'last_latitude', 'last_longitude', 'last_location_at', 'approved_at', 'data_privacy_consented_at'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasTeams, Notifiable, TwoFactorAuthenticatable;

    /**
     * Roles that can be assigned to the responder duty roster.
     *
     * @var list<string>
     */
    public const RESPONDER_ROLES = ['citizen', 'responder'];

    /**
     * Approval states a responder application can hold.
     */
    public const RESPONDER_STATUS_NONE = 'none';

    public const RESPONDER_STATUS_PENDING = 'pending';

    public const RESPONDER_STATUS_APPROVED = 'approved';

    public const RESPONDER_STATUS_REJECTED = 'rejected';

    /**
     * Every responder approval state.
     *
     * @var list<string>
     */
    public const RESPONDER_STATUSES = [
        self::RESPONDER_STATUS_NONE,
        self::RESPONDER_STATUS_PENDING,
        self::RESPONDER_STATUS_APPROVED,
        self::RESPONDER_STATUS_REJECTED,
    ];

    /**
     * Approval states a self-registered administrator can hold.
     */
    public const ADMIN_STATUS_PENDING = 'pending';

    public const ADMIN_STATUS_APPROVED = 'approved';

    public const ADMIN_STATUS_REJECTED = 'rejected';

    /**
     * Every administrator approval state.
     *
     * @var list<string>
     */
    public const ADMIN_STATUSES = [
        self::ADMIN_STATUS_PENDING,
        self::ADMIN_STATUS_APPROVED,
        self::ADMIN_STATUS_REJECTED,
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
            'must_change_password' => 'boolean',
            'two_factor_confirmed_at' => 'datetime',
            'is_active' => 'boolean',
            'on_duty' => 'boolean',
            'duty_started_at' => 'datetime',
            'last_latitude' => 'float',
            'last_longitude' => 'float',
            'last_location_at' => 'datetime',
            'responder_reviewed_at' => 'datetime',
            'requested_at' => 'datetime',
            'approved_at' => 'datetime',
            'data_privacy_consented_at' => 'datetime',
        ];
    }

    /**
     * Whether an administrator has approved this staff account.
     */
    public function isApproved(): bool
    {
        return $this->approved_at !== null;
    }

    /**
     * Whether this account may enter the dashboard.
     *
     * For administrators the approval timestamp is the only thing that matters,
     * so accounts that existed before the approval feature keep working. Citizens
     * and responders are governed by their own status fields.
     */
    public function isAdminApproved(): bool
    {
        return $this->role !== 'admin' || $this->approved_at !== null;
    }

    /**
     * The message shown to an administrator who cannot sign in yet.
     */
    public function adminApprovalMessage(): ?string
    {
        if ($this->isAdminApproved()) {
            return null;
        }

        return $this->admin_status === self::ADMIN_STATUS_REJECTED
            ? __('Your admin account request was declined.')
            : __('Your admin account is waiting for approval by an existing administrator.');
    }

    /**
     * The administrator who approved or rejected this account request.
     */
    public function adminApprover(): BelongsTo
    {
        return $this->belongsTo(self::class, 'approved_by');
    }

    /**
     * The Firebase registration tokens this user's devices registered.
     *
     * @return HasMany<DeviceToken, $this>
     */
    public function deviceTokens(): HasMany
    {
        return $this->hasMany(DeviceToken::class);
    }

    /**
     * The barangay the user belongs to (citizens and responders).
     */
    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
    }

    /**
     * Role name the mobile app receives for this account.
     */
    public function apiRole(): string
    {
        return $this->isApprovedResponder() ? 'responder' : 'citizen';
    }

    /**
     * Whether the account is a responder an administrator has approved.
     */
    public function isApprovedResponder(): bool
    {
        return in_array($this->role, self::RESPONDER_ROLES, true)
            && $this->responder_status === self::RESPONDER_STATUS_APPROVED;
    }

    /**
     * The administrator who approved or rejected the application.
     */
    public function responderReviewer(): BelongsTo
    {
        return $this->belongsTo(self::class, 'responder_reviewed_by');
    }

    /**
     * Names of the staff currently on duty, used wherever dispatch is shown.
     */
    public static function onDutyNames(): ?string
    {
        $names = static::query()
            ->whereIn('role', self::RESPONDER_ROLES)
            ->where('responder_status', self::RESPONDER_STATUS_APPROVED)
            ->where('on_duty', true)
            ->where('duty_status', '!=', 'off_duty')
            ->orderBy('name')
            ->pluck('name');

        return $names->isEmpty() ? null : $names->implode(', ');
    }
}
