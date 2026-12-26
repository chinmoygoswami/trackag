<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tally_invoice_outstandings')) {
            return;
        }

        Schema::create('tally_invoice_outstandings', function (Blueprint $table) {
            $table->id();
            $table->string('master_id')->nullable();
            $table->string('sr_no')->nullable();
            $table->string('financial_year', 20);
            $table->date('invoice_date')->index();
            $table->string('invoice_no');
            $table->string('party_name');
            $table->string('bill_type', 100);
            $table->decimal('bill_amount', 15, 2);
            $table->decimal('credit_amount', 15, 2);
            $table->decimal('pending_amount', 15, 2);
            $table->date('due_on')->nullable()->index();
            $table->integer('overdue_by')->nullable();
            $table->json('raw_payload');
            $table->timestamps();
            $table->unique(['financial_year', 'invoice_no', 'party_name', 'bill_type'], 'tally_invoice_outstanding_identity_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tally_invoice_outstandings');
    }
};
