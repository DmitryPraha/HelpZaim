<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_requests', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('service_type', 64);
            $table->string('estimated_amount', 120)->nullable();
            $table->string('contact_value', 255);
            $table->text('comment')->nullable();
            $table->string('attachment_disk', 64)->nullable();
            $table->string('attachment_path')->nullable();
            $table->string('attachment_original_name')->nullable();
            $table->string('attachment_mime', 160)->nullable();
            $table->unsignedBigInteger('attachment_size')->nullable();
            $table->string('source_page')->nullable();
            $table->string('status', 32)->default('new')->index();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['service_type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_requests');
    }
};
