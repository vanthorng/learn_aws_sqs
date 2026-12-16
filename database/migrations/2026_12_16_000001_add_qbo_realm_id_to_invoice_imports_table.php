<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_imports', function (Blueprint $table) {
            $table->string('qbo_realm_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('invoice_imports', function (Blueprint $table) {
            $table->dropColumn('qbo_realm_id');
        });
    }
};
