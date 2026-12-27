<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Event extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_PENDING_REVIEW = 'pending_review';

    public const STATUS_INVITE_ONLY = 'invite_only';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    /** @var list<string> */
    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_PENDING_REVIEW,
        self::STATUS_INVITE_ONLY,
        self::STATUS_PUBLISHED,
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
    ];

    /** @var list<string> */
    public const LIVE_STATUSES = [
        self::STATUS_PUBLISHED,
        self::STATUS_INVITE_ONLY,
    ];

    protected $fillable = [
        'organizer_id',
        'owner_user_id',
        'title',
        'slug',
        'description',
        'category',
        'venue',
        'address',
        'city',
        'event_date',
        'event_time',
        'cover_image',
        'cover_image_mobile',
        'card_image',
        'share_image',
        'invitation_image',
        'is_featured',
        'is_private',
        'pricing_type',
        'platform_charges_waived',
        'package_id',
        'package_paid_at',
        'ticket_design',
        'invitation_design_id',
        'private_event_category_id',
        'couple_name_1',
        'couple_name_2',
        'invitation_field_values',
        'pending_invitations',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'event_date' => 'date',
            'is_featured' => 'boolean',
            'is_private' => 'boolean',
            'platform_charges_waived' => 'boolean',
            'package_paid_at' => 'datetime',
            'invitation_field_values' => 'array',
            'pending_invitations' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (Event $event) {
            $event->speakers()->get()->each->delete();
            $event->galleryImages()->get()->each->delete();
        });
    }

    /**
     * Resolve relative cover paths (e.g. images/events/foo.jpg) to a public URL.
     * Absolute http(s) URLs are returned unchanged.
     */
    protected function coverImage(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => self::resolvePublicAssetUrl($value),
        );
    }

    protected function coverImageMobile(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => self::resolvePublicAssetUrl($value),
        );
    }

    protected function cardImage(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => self::resolvePublicAssetUrl($value),
        );
    }

    protected function shareImage(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => self::resolvePublicAssetUrl($value),
        );
    }

    protected function invitationImage(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => self::resolvePublicAssetUrl($value),
        );
    }

    public function cardCoverUrl(): ?string
    {
        return $this->card_image ?: ($this->cover_image_mobile ?: $this->cover_image);
    }

    public function shareCoverUrl(): ?string
    {
        return $this->share_image ?: $this->cover_image;
    }

    public function invitationCoverUrl(): ?string
    {
        return $this->invitation_image ?: $this->cover_image;
    }

    private static function resolvePublicAssetUrl(?string $value): ?string
    {
        if (! $value) {
            return null;
        }

        if (str_starts_with($value, 'http://') || str_starts_with($value, 'https://')) {
            return $value;
        }

        return asset(ltrim($value, '/'));
    }

    public function organizer(): BelongsTo
    {
        return $this->belongsTo(OrganizerProfile::class, 'organizer_id');
    }

    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'event_staff')->withTimestamps();
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(OrganizerPackage::class, 'package_id');
    }

    public function isFreeEvent(): bool
    {
        return $this->pricing_type === 'free';
    }

    public function platformChargesWaived(): bool
    {
        return (bool) $this->platform_charges_waived;
    }

    public function freeEventFeePerTicket(): float
    {
        return (float) Setting::getValue('free_ticket_organizer_fee', 0.25);
    }

    public function freeEventCapacity(): int
    {
        $this->loadMissing('ticketTypes');

        return max(0, (int) $this->ticketTypes->sum('quantity_available'));
    }

    /**
     * Upfront platform charge for a free public event (capacity × per-ticket fee).
     */
    public function freeEventChargeAmount(): float
    {
        if (! $this->isFreeEvent() || $this->is_private || $this->platformChargesWaived()) {
            return 0.0;
        }

        return round($this->freeEventCapacity() * $this->freeEventFeePerTicket(), 2);
    }

    public function packageIsPaid(): bool
    {
        if (! $this->isFreeEvent() || $this->is_private) {
            return true;
        }

        if ($this->platformChargesWaived()) {
            return true;
        }

        return $this->package_paid_at !== null;
    }

    /**
     * Free public events must be paid by the organizer after admin publish (unless waived).
     */
    public function needsPackagePayment(): bool
    {
        return $this->isFreeEvent()
            && ! $this->is_private
            && $this->allowsInvitations()
            && ! $this->packageIsPaid()
            && $this->freeEventChargeAmount() > 0;
    }

    public function allowsInvitations(): bool
    {
        return in_array($this->status, self::LIVE_STATUSES, true);
    }

    public function canSendInvitationsNow(): bool
    {
        if (! $this->allowsInvitations()) {
            return false;
        }

        if ($this->isFreeEvent() && ! $this->is_private && ! $this->packageIsPaid()) {
            return false;
        }

        return true;
    }

    public function isPubliclyBookable(): bool
    {
        if ($this->status !== self::STATUS_PUBLISHED || $this->is_private) {
            return false;
        }

        if ($this->isFreeEvent() && ! $this->packageIsPaid()) {
            return false;
        }

        return true;
    }

    public function pricingIsLocked(): bool
    {
        return Order::query()
            ->where('event_id', $this->id)
            ->where('status', 'paid')
            ->ticketSales()
            ->exists();
    }

    public function pendingInviteCount(): int
    {
        $guests = is_array($this->pending_invitations) ? ($this->pending_invitations['guests'] ?? []) : [];

        return count($guests);
    }

    public function hasPendingInvitations(): bool
    {
        return $this->pendingInviteCount() > 0;
    }

    public function activeComplimentaryGuestCount(): int
    {
        return $this->invitations()->where('status', 'active')->count();
    }

    /**
     * Remaining ticket seats available for complimentary invites (same pool as public sales).
     */
    public function complimentaryGuestSlotsLeft(): int
    {
        if ($this->is_private) {
            return PHP_INT_MAX;
        }

        $this->loadMissing('ticketTypes');

        return max(0, (int) $this->ticketTypes->sum(fn (TicketType $type) => $type->remaining()));
    }

    public function totalInvitationCapacity(): int
    {
        $this->loadMissing('ticketTypes');

        return max(0, (int) $this->ticketTypes->sum('quantity_available'));
    }

    public function inviteHostName(): string
    {
        if ($this->is_private) {
            return $this->owner?->name ?: 'Host';
        }

        return $this->organizer?->business_name
            ?: $this->organizer?->user?->name
            ?: 'Organizer';
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function privateEventCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'private_event_category_id');
    }

    public function invitationDesign(): BelongsTo
    {
        return $this->belongsTo(InvitationDesign::class, 'invitation_design_id');
    }

    public function coupleDisplayName(): ?string
    {
        $a = trim((string) $this->couple_name_1);
        $b = trim((string) $this->couple_name_2);
        if ($a === '' || $b === '') {
            $values = $this->invitation_field_values ?? [];
            $a = trim((string) ($values['couple_name_1'] ?? $a));
            $b = trim((string) ($values['couple_name_2'] ?? $b));
        }
        if ($a === '' || $b === '') {
            return null;
        }

        return $a.' & '.$b;
    }

    public function isManagedBy(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        if ($this->owner_user_id && $this->owner_user_id === $user->id) {
            return true;
        }

        if ($user->isOrganizer() && $this->organizer_id && $user->organizerProfile?->id === $this->organizer_id) {
            return true;
        }

        return false;
    }

    public function isCustomerOwned(): bool
    {
        return $this->is_private && $this->owner_user_id !== null;
    }

    public function isExpired(): bool
    {
        if (! $this->event_date) {
            return false;
        }

        return $this->event_date->copy()->startOfDay()->lt(now()->startOfDay());
    }

    public function isUpcoming(): bool
    {
        return ! $this->isExpired();
    }

    public function ticketTypes(): HasMany
    {
        return $this->hasMany(TicketType::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function pendingPrivateOrder(): HasOne
    {
        return $this->hasOne(Order::class)->ofMany(
            ['id' => 'max'],
            function ($query) {
                $query->where('source', 'private_event')->where('status', 'pending');
            }
        );
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(EventInvitation::class);
    }

    public function speakers(): HasMany
    {
        return $this->hasMany(EventSpeaker::class)->orderBy('sort_order')->orderBy('id');
    }

    public function galleryImages(): HasMany
    {
        return $this->hasMany(EventGalleryImage::class)->orderBy('sort_order')->orderBy('id');
    }

    public function programmeItems(): HasMany
    {
        return $this->hasMany(EventProgrammeItem::class)->orderBy('sort_order')->orderBy('starts_at')->orderBy('id');
    }

    public function scopePublished($query)
    {
        return $query->where('status', self::STATUS_PUBLISHED);
    }

    public function scopeLiveForGuests($query)
    {
        return $query->whereIn('status', self::LIVE_STATUSES);
    }

    /** Public browse / purchase listings (excludes private and invite-only events). */
    public function scopePublicListing($query)
    {
        return $query->where('status', self::STATUS_PUBLISHED)
            ->where('is_private', false)
            ->where(function ($q) {
                $q->where('pricing_type', '!=', 'free')
                    ->orWhereNotNull('package_paid_at');

                // Free events waived by admin (column added 2026-09-22).
                if (\Illuminate\Support\Facades\Schema::hasColumn('events', 'platform_charges_waived')) {
                    $q->orWhere('platform_charges_waived', true);
                }
            });
    }

    public function scopeUpcoming($query)
    {
        return $query->where(function ($q) {
            $q->whereNull('event_date')
                ->orWhereDate('event_date', '>=', now()->toDateString());
        });
    }

    public function scopePast($query)
    {
        return $query->whereNotNull('event_date')
            ->whereDate('event_date', '<', now()->toDateString());
    }

    public static function listingWhen(?string $when): string
    {
        return strtolower(trim((string) $when)) === 'past' ? 'past' : 'upcoming';
    }

    public function resolveRouteBinding($value, $field = null)
    {
        $query = $this->newQuery();
        if ($field) {
            return $query->where($field, $value)->firstOrFail();
        }

        if (ctype_digit((string) $value)) {
            return $query->whereKey($value)->firstOrFail();
        }

        return $query->where('slug', $value)->firstOrFail();
    }
}
