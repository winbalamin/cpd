<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmailCampaign extends Model
{
    use HasFactory;

    protected $fillable = [
        'seminar_id', 'contact_list_id', 'subject', 'body', 'is_html', 'scope',
        'from_name', 'from_email', 'reply_to',
        'include_link', 'attach_certificate', 'status',
        'total_recipients', 'sent_count', 'failed_count',
        'queued_at', 'completed_at', 'last_error',
    ];

    protected $casts = [
        'is_html' => 'boolean',
        'include_link' => 'boolean',
        'attach_certificate' => 'boolean',
        'queued_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function seminar(): BelongsTo
    {
        return $this->belongsTo(Seminar::class);
    }

    public function contactList(): BelongsTo
    {
        return $this->belongsTo(ContactList::class);
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(EmailRecipient::class, 'campaign_id');
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isSending(): bool
    {
        return $this->status === 'sending';
    }

    public function pendingCount(): int
    {
        return $this->recipients()->where('status', 'pending')->count();
    }

    /** Percentage of recipients that have reached a final state. */
    public function progressPercent(): int
    {
        if ($this->total_recipients < 1) {
            return 0;
        }

        $done = $this->sent_count + $this->failed_count;

        return (int) max(0, min(100, round($done / $this->total_recipients * 100)));
    }

    /**
     * Recalculate counters from the recipient rows and settle the campaign
     * status once nothing is left pending. Safe to call after every send.
     */
    public function refreshProgress(): void
    {
        $counts = $this->recipients()
            ->selectRaw('status, COUNT(*) AS total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $sent = (int) ($counts['sent'] ?? 0);
        $failed = (int) ($counts['failed'] ?? 0);
        $pending = (int) ($counts['pending'] ?? 0);

        $attributes = [
            'total_recipients' => $sent + $failed + $pending,
            'sent_count' => $sent,
            'failed_count' => $failed,
        ];

        if ($this->status !== 'draft' && $pending === 0) {
            $attributes['status'] = match (true) {
                $sent === 0 => 'failed',
                $failed === 0 => 'sent',
                default => 'partial',
            };
            $attributes['completed_at'] = $this->completed_at ?? now();
        }

        $this->forceFill($attributes)->save();
    }
}
