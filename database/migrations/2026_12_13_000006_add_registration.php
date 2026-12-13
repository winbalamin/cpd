<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seminars', function (Blueprint $table) {
            // Public registration link: /register/<slug>
            $table->string('slug', 60)->nullable()->unique()->after('code');

            $table->boolean('registration_open')->default(false)->after('status');
            $table->timestamp('registration_opens_at')->nullable()->after('registration_open');
            $table->timestamp('registration_closes_at')->nullable()->after('registration_opens_at');
            $table->unsignedInteger('capacity')->nullable()->after('registration_closes_at');
        });

        Schema::table('attendees', function (Blueprint $table) {
            $table->string('phone', 30)->nullable()->after('email');
            $table->string('transaction_id', 60)->nullable()->after('phone');
            // admin = imported / typed in, public = self-registered
            $table->string('source', 10)->default('admin')->after('transaction_id');

            $table->unique(['seminar_id', 'nrc']);
        });
    }

    public function down(): void
    {
        Schema::table('attendees', function (Blueprint $table) {
            $table->dropUnique(['seminar_id', 'nrc']);
            $table->dropColumn(['phone', 'transaction_id', 'source']);
        });

        Schema::table('seminars', function (Blueprint $table) {
            $table->dropColumn([
                'slug', 'registration_open', 'registration_opens_at',
                'registration_closes_at', 'capacity',
            ]);
        });
    }
};
