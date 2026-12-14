<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailContact extends Model
{
    use HasFactory;

    protected $fillable = [
        'contact_list_id', 'email', 'name', 'phone', 'organization',
    ];

    public function contactList(): BelongsTo
    {
        return $this->belongsTo(ContactList::class);
    }

    public function displayName(): string
    {
        return $this->name ?: $this->email;
    }
}
