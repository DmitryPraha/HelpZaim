<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            'document_download_receipts',
            'download_access_tokens',
            'generated_documents',
            'document_packages',
            'upload_correction_logs',
            'user_profiles',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        if (Schema::hasColumn('security_audit_events', 'document_package_id')) {
            Schema::table('security_audit_events', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('document_package_id');
            });
        }

        if (Schema::hasColumn('security_audit_events', 'user_id')) {
            if (Schema::getConnection()->getDriverName() === 'sqlite') {
                DB::statement('DROP INDEX IF EXISTS security_audit_events_user_id_created_at_index');
            }

            Schema::table('security_audit_events', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('user_id');
            });
        }

        Schema::table('uploads', function (Blueprint $table): void {
            foreach ([
                'draft_statement',
                'draft_payload',
                'correction_payload',
                'correction_confirmed_at',
                'review_required_at',
                'user_id',
            ] as $column) {
                if (Schema::hasColumn('uploads', $column)) {
                    if ($column === 'user_id') {
                        $table->dropConstrainedForeignId('user_id');
                    } else {
                        $table->dropColumn($column);
                    }
                }
            }
        });
    }

    public function down(): void
    {
        // Public-only helpzaim intentionally does not restore internal production tables.
    }
};
