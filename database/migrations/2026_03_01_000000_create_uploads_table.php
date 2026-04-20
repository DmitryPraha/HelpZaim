<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('uploads', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('access_token_hash', 64)->nullable();
            $table->timestamp('access_token_issued_at')->nullable();
            $table->string('original_name');
            $table->string('mime', 120);
            $table->unsignedBigInteger('size');
            $table->json('source_documents')->nullable();
            $table->string('path');
            $table->string('disk', 64)->nullable();
            $table->string('status', 32)->default('processing');
            $table->string('lifecycle_status', 64)->nullable();
            $table->string('lifecycle_reason', 255)->nullable();
            $table->timestamp('lifecycle_changed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('uploads');
    }
};
