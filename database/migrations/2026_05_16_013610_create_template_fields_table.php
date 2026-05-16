<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Mirrors the nested `fields` arrays in short_code_mapping.json:
        // each template-version groups fields into ordered sections
        // (likely Doc Creator UI form pages).
        Schema::create('template_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('template_version_id')->constrained()->cascadeOnDelete();
            $table->string('shortcode_key');
            $table->unsignedInteger('group_index');
            $table->unsignedInteger('order_in_group');
            $table->timestamps();

            $table->index(['template_version_id', 'group_index', 'order_in_group']);
            $table->index('shortcode_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('template_fields');
    }
};
