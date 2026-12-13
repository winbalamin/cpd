<?php

namespace App\Services;

use App\Models\Seminar;
use Illuminate\Support\Facades\DB;

/**
 * Allocates the next serial (YYYYMM + 3-digit sequence) for a seminar.
 * Row-locks the seminar so two concurrent imports cannot collide.
 */
class SerialAllocator
{
    public function next(Seminar $seminar): string
    {
        return DB::transaction(function () use ($seminar) {
            $locked = Seminar::whereKey($seminar->getKey())->lockForUpdate()->firstOrFail();

            return $locked->code . str_pad((string) $locked->nextSequence(), 3, '0', STR_PAD_LEFT);
        });
    }
}
