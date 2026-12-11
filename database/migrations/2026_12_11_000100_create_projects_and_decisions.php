<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Projects group a workspace's reviews of the same thing (usually one site),
 * and decisions are what people settled on them: marks kept, questions
 * answered, passes approved. Decisions outlive the reviews they came from,
 * so a review's links are nulled, never cascaded, when it is pruned.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('name');
            $table->string('key');
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'key']);
        });

        Schema::table('reviews', function (Blueprint $table) {
            $table->foreignId('project_id')->nullable()->after('workspace_id')->constrained()->nullOnDelete();
        });

        Schema::create('decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('review_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('annotation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 16);
            $table->text('text');
            $table->text('detail')->nullable();
            $table->string('page')->nullable();
            $table->unsignedInteger('pass')->nullable();
            $table->string('decided_by')->nullable();
            $table->timestamp('decided_at');
            $table->timestamp('retired_at')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'retired_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('decisions');

        Schema::table('reviews', function (Blueprint $table) {
            $table->dropConstrainedForeignId('project_id');
        });

        Schema::dropIfExists('projects');
    }
};
