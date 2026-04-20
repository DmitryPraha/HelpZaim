<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_audit_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('upload_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 64);
            $table->string('outcome', 32);
            $table->string('route_name', 120)->nullable();
            $table->string('http_method', 12);
            $table->string('ip_address', 64)->nullable();
            $table->string('user_agent_hash', 64)->nullable();
            $table->string('session_hash', 64)->nullable();
            $table->json('context')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['action', 'created_at']);
            $table->index(['upload_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_audit_events');
    }
};
