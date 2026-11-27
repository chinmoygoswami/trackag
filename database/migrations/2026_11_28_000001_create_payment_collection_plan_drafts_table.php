<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('payment_collection_plan_drafts')) {
            Schema::create('payment_collection_plan_drafts', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('customer_id');
                $table->date('collection_month');
                $table->decimal('planned_amount', 15, 2);
                $table->timestamps();
                $table->unique(['user_id', 'customer_id', 'collection_month'], 'collection_draft_owner_party_month_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_collection_plan_drafts');
    }
};
