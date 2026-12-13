<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Append-only trail: who issued / re-issued what, and why.
        Schema::create('certificate_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendee_id')->constrained()->cascadeOnDelete();
            $table->string('action', 30);   // issued | reissued | corrected | failed
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['attendee_id', 'action']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificate_events');
    }
};
