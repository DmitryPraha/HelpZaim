<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('uploads', function (Blueprint $table): void {
            $table->string('analysis_version', 64)->nullable()->after('analysis_payload');
            $table->decimal('analysis_confidence', 5, 4)->nullable()->after('analysis_version');
        });
    }

    public function down(): void
    {
        Schema::table('uploads', function (Blueprint $table): void {
            $table->dropColumn(['analysis_version', 'analysis_confidence']);
        });
    }
};
