<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('at_username', 64)->nullable()->default('q4gl-ml')->after('sender_id');
            $table->string('at_sender_transactional', 32)->nullable()->after('at_username');
            $table->string('at_sender_promotional', 32)->nullable()->after('at_sender_transactional');
        });

        Schema::table('approval_items', function (Blueprint $table) {
            $table->timestamp('scheduled_for')->nullable()->index()->after('approved_at');
        });
    }

    public function down(): void
    {
        Schema::table('approval_items', function (Blueprint $table) {
            $table->dropColumn('scheduled_for');
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn([
                'at_username',
                'at_sender_transactional',
                'at_sender_promotional',
            ]);
        });
    }
};
