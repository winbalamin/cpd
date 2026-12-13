<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seminar_id')->constrained()->cascadeOnDelete();
            $table->char('serial', 9)->unique();        // 202612001
            $table->string('name');
            $table->string('nrc', 40);
            $table->string('pa', 20)->nullable();
            $table->string('email')->nullable();
            $table->enum('status', ['pending', 'issued', 'failed'])->default('pending');
            $table->string('certificate_path')->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['seminar_id', 'status']);
            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendees');
    }
};
