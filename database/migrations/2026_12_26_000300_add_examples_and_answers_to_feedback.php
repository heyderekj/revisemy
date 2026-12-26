<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The picture a person pasted to show what they mean.
        foreach (['annotations', 'findings'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->foreignId('example_screenshot_id')->nullable()->constrained('screenshots')->nullOnDelete());
        }

        // The answers an agent offers with its question.
        Schema::table('annotation_comments', fn (Blueprint $table) => $table->json('options')->nullable());
    }

    public function down(): void
    {
        foreach (['annotations', 'findings'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId('example_screenshot_id'));
        }

        Schema::table('annotation_comments', fn (Blueprint $table) => $table->dropColumn('options'));
    }
};
