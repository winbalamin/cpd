<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seminar_id')->nullable()->constrained()->nullOnDelete();

            $table->string('subject', 200);
            $table->longText('body');
            $table->boolean('is_html')->default(false);

            // issued | with_email | public | manual
            $table->string('scope', 20)->default('manual');

            $table->string('from_name', 120)->nullable();
            $table->string('from_email', 190);
            $table->string('reply_to', 190)->nullable();

            $table->boolean('include_link')->default(true);
            $table->boolean('attach_certificate')->default(false);

            // draft | sending | sent | partial | failed
            $table->string('status', 20)->default('draft')->index();

            $table->unsignedInteger('total_recipients')->default(0);
            $table->unsignedInteger('sent_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);

            $table->timestamp('queued_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('last_error')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_campaigns');
    }
};
