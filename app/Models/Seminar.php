<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Seminar extends Model
{
    use HasFactory;

    protected $fillable = [
        'template_id', 'code', 'slug', 'month_label', 'event_date',
        'time_text', 'cpd_hours_text', 'status', 'notes',
        'registration_open', 'registration_opens_at', 'registration_closes_at', 'capacity',
    ];

    protected $casts = [
        'event_date'            => 'date',
        'registration_open'     => 'boolean',
        'registration_opens_at' => 'datetime',
        'registration_closes_at' => 'datetime',
    ];

    public function template(): BelongsTo
    {
        return $this->belongsTo(Template::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(SeminarEntry::class)->orderBy('position');
    }

    public function attendees(): HasMany
    {
        return $this->hasMany(Attendee::class);
    }

    /** Human date used on the certificate, e.g. "13 December 2026". */
    public function certificateDate(): string
    {
        return $this->event_date->format('j F Y');
    }

    /** Next free 3-digit sequence inside this seminar's serial series. */
    public function nextSequence(): int
    {
        $max = Attendee::where('seminar_id', $this->id)
            ->selectRaw('MAX(CAST(SUBSTRING(serial, 7) AS UNSIGNED)) AS m')
            ->value('m');

        return ((int) $max) + 1;
    }

    public function issuedCount(): int
    {
        return $this->attendees()->where('status', 'issued')->count();
    }

    /**
     * Public link slug — "2026-dec", falling back to "2026-dec-202612" when a
     * month somehow has two seminars open at once.
     */
    public static function makeSlug(string $monthLabel, string $code): string
    {
        $base = Str::slug($monthLabel) ?: $code;
        $slug = $base;

        $n = 1;
        while (static::where('slug', $slug)->exists()) {
            $slug = $base . '-' . $code;
            if (static::where('slug', $slug)->exists()) {
                $slug = $base . '-' . $code . '-' . (++$n);
            }
        }

        return $slug;
    }

    public function registrationUrl(): string
    {
        return url('/register/' . ($this->slug ?: $this->code));
    }

    /**
     * Turn the public form on, creating the slug on first use.
     *
     * @param  int|null     $capacity  stop accepting entries once this many attendees exist
     * @param  string|null  $opensAt   Y-m-d H:i (or anything strtotime understands)
     * @param  string|null  $closesAt  Y-m-d H:i
     */
    public function openRegistration(?int $capacity = null, ?string $opensAt = null, ?string $closesAt = null): static
    {
        $this->slug ??= static::makeSlug($this->month_label, $this->code);
        $this->registration_open = true;
        $this->capacity = $capacity;
        $this->registration_opens_at = $opensAt;
        $this->registration_closes_at = $closesAt;
        $this->save();

        return $this;
    }

    public function closeRegistration(): static
    {
        $this->registration_open = false;
        $this->save();

        return $this;
    }

    /**
     * Why the public form is closed, or null when it is accepting entries.
     */
    public function registrationBlockedReason(): ?string
    {
        if (! $this->registration_open) {
            return 'This seminar is not open for registration.';
        }

        if ($this->registration_opens_at && now()->lt($this->registration_opens_at)) {
            return 'Registration opens on ' . $this->registration_opens_at->format('d F Y, g:i A') . '.';
        }

        if ($this->registration_closes_at && now()->gt($this->registration_closes_at)) {
            return 'Registration closed on ' . $this->registration_closes_at->format('d F Y, g:i A') . '.';
        }

        if ($this->capacity && $this->attendees()->count() >= $this->capacity) {
            return 'This seminar is full.';
        }

        return null;
    }

    public function acceptsRegistrations(): bool
    {
        return $this->registrationBlockedReason() === null;
    }

    public function seatsLeft(): ?int
    {
        if (! $this->capacity) {
            return null;
        }

        return max(0, $this->capacity - $this->attendees()->count());
    }
}
