<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Attendee extends Model
{
    use HasFactory;

    protected $fillable = [
        'seminar_id', 'serial', 'name', 'nrc', 'pa', 'email', 'phone',
        'transaction_id', 'source', 'status', 'certificate_path', 'issued_at', 'error',
    ];

    protected $casts = [
        'issued_at' => 'datetime',
    ];

    /** True when the person registered through the public form. */
    public function isSelfRegistered(): bool
    {
        return $this->source === 'public';
    }

    public function seminar(): BelongsTo
    {
        return $this->belongsTo(Seminar::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(CertificateEvent::class);
    }

    /** Certificate file name, e.g. cpd_202612_007.pdf */
    public function fileName(): string
    {
        return sprintf(
            config('cpd.file_pattern'),
            substr($this->serial, 0, 6),
            substr($this->serial, 6)
        );
    }

    public function publicUrl(): string
    {
        return rtrim(config('cpd.public_url'), '/') . '/' . $this->fileName();
    }

    /** The INSERT statement the legacy distribution system consumed. */
    public function sqlStatement(): string
    {
        $q = fn ($v) => ($v === null || $v === '')
            ? 'NULL'
            : "'" . str_replace("'", "''", (string) $v) . "'";

        return sprintf(
            "INSERT INTO `user_management` (`id`, `names`, `nrc`, `pa`, `email`, `month`, `certificate_path`) VALUES (NULL, %s, %s, %s, %s, %s, %s);",
            $q($this->name),
            $q($this->nrc),
            $q($this->pa),
            $q($this->email),
            $q($this->seminar->month_label),
            $q($this->publicUrl())
        );
    }
}
