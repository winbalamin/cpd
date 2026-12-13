<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Template extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'slug', 'station_path', 'page', 'layout'];

    protected $casts = [
        'layout' => 'array',
        'page'   => 'integer',
    ];

    public function seminars(): HasMany
    {
        return $this->hasMany(Seminar::class);
    }

    /** Absolute path to the station PDF used as the visual base. */
    public function stationAbsolutePath(): string
    {
        return str_starts_with($this->station_path, '/') || preg_match('/^[A-Za-z]:/', $this->station_path)
            ? $this->station_path
            : base_path($this->station_path);
    }
}
