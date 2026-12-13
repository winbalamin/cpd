<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SeminarEntry extends Model
{
    use HasFactory;

    protected $fillable = ['seminar_id', 'position', 'title', 'speaker'];

    public function seminar(): BelongsTo
    {
        return $this->belongsTo(Seminar::class);
    }
}
