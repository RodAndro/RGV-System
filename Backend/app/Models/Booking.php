<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Activitylog\LogOptions;

class Booking extends Model
{
    use Archivable, HasFactory, SoftDeletes, LogsActivity;

    protected $fillable = [
        'reference_number',
        'first_name',
        'middle_initial',
        'surname',
        'full_name',
        'email',
        'contact_number',
        'address',
        'street_address',
        'street_address_line2',
        'barangay',
        'city_municipality',
        'province',
        'region',
        'postal_code',
        'region_code',
        'province_code',
        'city_municipality_code',
        'barangay_code',
        'preferred_date',
        'preferred_time',
        'purpose_category',
        'reason',
        'status',
        'employee_id',
        'remarks',
        'approved_at',
        'rejected_at',
        'completed_at',
        'cancelled_at',
        'archived_at',
    ];

    protected $casts = [
        'preferred_date' => 'date',
        'preferred_time' => 'datetime:H:i',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
        'completed_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'archived_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->belongsTo(User::class, 'employee_id');
    }

    /**
     * The stored full_name column remains a searchable cache, but the split
     * name fields are authoritative whenever they are present.
     */
    public function getFullNameAttribute(): string
    {
        $first = trim((string) ($this->attributes['first_name'] ?? ''));
        $surname = trim((string) ($this->attributes['surname'] ?? ''));

        if ($first === '' && $surname === '') {
            return (string) ($this->attributes['full_name'] ?? '');
        }

        return self::composeFullName(
            $first,
            (string) ($this->attributes['middle_initial'] ?? ''),
            $surname
        );
    }

    /**
     * Structured address fields are authoritative; the address column stays
     * as a readable/searchable cache for legacy records and exports.
     */
    public function getAddressAttribute(): string
    {
        $parts = array_filter([
            $this->attributes['street_address'] ?? null,
            $this->attributes['street_address_line2'] ?? null,
            $this->attributes['barangay'] ?? null,
            $this->attributes['city_municipality'] ?? null,
            $this->attributes['province'] ?? null,
            $this->attributes['region'] ?? null,
        ], fn ($value) => $value !== null && trim((string) $value) !== '');

        if ($parts === []) {
            return (string) ($this->attributes['address'] ?? '');
        }

        $address = implode(', ', $parts);
        $postal = trim((string) ($this->attributes['postal_code'] ?? ''));

        return $postal !== '' ? $address.' '.$postal : $address;
    }

    public static function composeFullName(?string $first, ?string $middleInitial, ?string $surname): string
    {
        $initial = trim((string) $middleInitial);

        if ($initial !== '') {
            $initial = rtrim($initial, '.').'.';
        }

        $parts = array_filter([
            trim((string) $first),
            $initial,
            trim((string) $surname),
        ], fn (string $part) => $part !== '');

        return implode(' ', $parts);
    }

    /**
     * @param  array<int, string|null>  $parts
     */
    public static function composeAddress(array $parts): string
    {
        $clean = array_values(array_filter(array_map(
            fn ($part) => trim((string) $part),
            $parts
        ), fn (string $part) => $part !== ''));

        return implode(', ', $clean);
    }

    public function scopePending(Builder $query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeApproved(Builder $query)
    {
        return $query->where('status', 'approved');
    }

    public function scopeCompleted(Builder $query)
    {
        return $query->where('status', 'completed');
    }

    public function scopeForDate(Builder $query, string $date)
    {
        return $query->where('preferred_date', $date);
    }

    public function getPreferredTimeFormattedAttribute(): ?string
    {
        $preferredTime = $this->attributes['preferred_time'] ?? null;

        return $preferredTime ? Carbon::parse($preferredTime)->format('g:i A') : null;
    }

    public function getPreferredTime24HourAttribute(): ?string
    {
        $preferredTime = $this->attributes['preferred_time'] ?? null;

        return $preferredTime ? Carbon::parse($preferredTime)->format('H:i:s') : null;
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($booking) {
            if (empty($booking->reference_number)) {
                $booking->reference_number = 'BK-' . strtoupper(uniqid());
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'employee_id', 'remarks'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
