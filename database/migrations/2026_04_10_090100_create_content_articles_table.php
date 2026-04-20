<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_articles', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('category')->default('Разбор');
            $table->string('format')->nullable();
            $table->string('cluster_slug')->default('guides');
            $table->text('excerpt')->nullable();
            $table->text('intro')->nullable();
            $table->date('machine_date')->nullable();
            $table->string('read_time')->nullable();
            $table->string('proof_gallery_heading')->nullable();
            $table->boolean('is_published')->default(true);
            $table->integer('sort_order')->default(0);
            $table->json('highlights')->nullable();
            $table->json('sections')->nullable();
            $table->json('faq')->nullable();
            $table->json('case_snapshot')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_articles');
    }
};
