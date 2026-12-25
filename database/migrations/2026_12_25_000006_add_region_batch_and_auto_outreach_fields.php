<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->unsignedTinyInteger('discovery_batch_size')->default(10)->after('discovery_cities');
            $table->boolean('auto_dispatch_discovery')->default(false)->after('discovery_batch_size');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn([
                'discovery_batch_size',
                'auto_dispatch_discovery',
            ]);
        });
    }
};
