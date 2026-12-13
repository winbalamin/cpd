<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seminars', function (Blueprint $table) {
            $table->id();
            $table->foreignId('template_id')->constrained()->restrictOnDelete();
            $table->char('code', 6)->unique();          // 202612
            $table->string('month_label', 20);          // 2026-DEC
            $table->date('event_date');
            $table->string('time_text');                // From 8:30 AM to 12:30 PM
            $table->string('cpd_hours_text', 30);       // 4 Hours
            $table->enum('status', ['draft', 'active', 'closed'])->default('draft');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('event_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seminars');
    }
};
