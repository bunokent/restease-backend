<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Snapshots `includes_cremation` from the service package onto the
     * sold client package, so the sold value is preserved even if the
     * catalog package later changes.
     */
    public function up(): void
    {
        Schema::table('client_packages', function (Blueprint $table) {
            $table->boolean('includes_cremation')
                ->default(false)
                ->after('service_package_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('client_packages', function (Blueprint $table) {
            $table->dropColumn('includes_cremation');
        });
    }
};
