<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_article_images', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('content_article_id')->constrained()->cascadeOnDelete();
            $table->string('image_path');
            $table->string('alt')->nullable();
            $table->string('eyebrow')->nullable();
            $table->string('company_name')->nullable();
            $table->string('refund_date')->nullable();
            $table->text('caption')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_article_images');
    }
};
