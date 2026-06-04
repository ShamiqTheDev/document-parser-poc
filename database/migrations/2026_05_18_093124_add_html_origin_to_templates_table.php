<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('templates', function (Blueprint $table) {
            // Reusable HTML template (Phase E). Null for Nexus-imported template families.
            $table->longText('html_content')->nullable();
            // 'nexus_import' (Phase B) or 'docx_upload' (Phase E).
            $table->string('origin')->default('nexus_import')->index();
            // The source document UUID for docx_upload origin; null for nexus_import.
            $table->string('document_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('templates', function (Blueprint $table) {
            $table->dropColumn(['html_content', 'origin', 'document_id']);
        });
    }
};
