<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_cases', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('company_brand')->nullable();
            $table->string('company_type')->nullable();
            $table->string('product_type')->nullable();
            $table->string('marker')->nullable();
            $table->text('situation')->nullable();
            $table->text('result')->nullable();
            $table->string('cta')->nullable();
            $table->decimal('amount_disputed', 12, 2)->nullable();
            $table->decimal('amount_refunded', 12, 2)->nullable();
            $table->decimal('extra_fee', 12, 2)->nullable();
            $table->decimal('net_result', 12, 2)->nullable();
            $table->unsignedInteger('timeline_days')->nullable();
            $table->boolean('is_published')->default(true);
            $table->integer('sort_order')->default(0);
            $table->json('proof_dates')->nullable();
            $table->json('breakdown')->nullable();
            $table->json('what_we_did')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_cases');
    }
};
