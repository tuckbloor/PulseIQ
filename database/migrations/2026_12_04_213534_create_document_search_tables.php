<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $postgres = DB::getDriverName() === 'pgsql';
        if ($postgres) {
            DB::statement('CREATE EXTENSION IF NOT EXISTS vector');
        }

        Schema::create('document_search_indexes', function (Blueprint $table): void {
            $table->foreignId('revision_id')->primary()->constrained('document_revisions')->cascadeOnDelete();
            $table->string('model', 160);
            $table->string('status', 20);
            $table->string('message')->nullable();
            $table->unsignedInteger('dimensions')->nullable();
        });
        Schema::create('document_search_passages', function (Blueprint $table) use ($postgres): void {
            $table->id();
            $table->foreignId('revision_id')->constrained('document_search_indexes', 'revision_id')->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->text('content');
            if ($postgres) {
                $table->vector('embedding');
            } else {
                $table->json('embedding');
            }
            $table->unique(['revision_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_search_passages');
        Schema::dropIfExists('document_search_indexes');
    }
};
