<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('uploads', 'source_documents')) {
            return;
        }

        Schema::table('uploads', function (Blueprint $table): void {
            $table->json('source_documents')->nullable()->after('access_token_issued_at');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('uploads', 'source_documents')) {
            return;
        }

        Schema::table('uploads', function (Blueprint $table): void {
            $table->dropColumn('source_documents');
        });
    }
};
