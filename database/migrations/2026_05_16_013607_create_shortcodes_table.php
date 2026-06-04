<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('shortcodes', function (Blueprint $table) {
            $table->id();

            $table->string('key');
            $table->string('code');
            $table->string('label')->nullable();
            $table->string('type')->index();
            $table->string('dataref')->nullable();

            $table->json('options')->nullable();
            $table->json('args')->nullable();
            $table->string('value')->nullable();

            $table->json('synonyms')->nullable();

            $table->string('source_version');
            $table->boolean('in_scope')->default(true)->index();

            $table->timestamps();

            $table->unique(['key', 'source_version']);
            $table->index('code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shortcodes');
    }
};
