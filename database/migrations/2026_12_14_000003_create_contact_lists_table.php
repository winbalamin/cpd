<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_lists', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->string('description', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('email_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_list_id')->constrained()->cascadeOnDelete();

            $table->string('email', 190);
            $table->string('name', 120)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('organization', 160)->nullable();

            $table->timestamps();

            $table->unique(['contact_list_id', 'email']);
            $table->index('email');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_contacts');
        Schema::dropIfExists('contact_lists');
    }
};
