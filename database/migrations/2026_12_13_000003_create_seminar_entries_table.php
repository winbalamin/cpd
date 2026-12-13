<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A month can carry more than one seminar (Dec 2026 had two), and each
        // seminar is a Title/Speaker pair printed on the certificate.
        Schema::create('seminar_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seminar_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('position')->default(0);
            $table->text('title');
            $table->text('speaker');
            $table->timestamps();

            $table->unique(['seminar_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seminar_entries');
    }
};
