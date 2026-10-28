<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The certificate number printed on the Certificate of Full Payment.
     * It stays empty until the certificate is first downloaded (only
     * possible once the package is fully paid), then persists so every
     * re-download keeps the same certificate number.
     */
    public function up(): void
    {
        Schema::table('client_package_details', function (Blueprint $table) {
            $table->string('certificate_no')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('client_package_details', function (Blueprint $table) {
            $table->dropColumn('certificate_no');
        });
    }
};
