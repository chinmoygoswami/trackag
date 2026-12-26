<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tally_invoice_outstandings', 'master_id')) {
            Schema::table('tally_invoice_outstandings', function (Blueprint $table) {
                $table->string('master_id')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tally_invoice_outstandings', 'master_id')) {
            Schema::table('tally_invoice_outstandings', function (Blueprint $table) {
                $table->dropColumn('master_id');
            });
        }
    }
};
