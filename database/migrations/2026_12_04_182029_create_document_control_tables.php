<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('quality_role')->nullable()->index();
        });

        Schema::create('controlled_documents', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('title');
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('document_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('controlled_document_id')->constrained();
            $table->unsignedInteger('number');
            $table->string('status');
            $table->string('filename');
            $table->string('path');
            $table->text('summary');
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('review_due_on')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['controlled_document_id', 'number']);
            $table->index(['controlled_document_id', 'status']);
        });

        Schema::create('document_distributions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_revision_id')->constrained();
            $table->foreignId('recipient_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('recipient_name');
            $table->date('due_on');
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamps();
            $table->unique(['document_revision_id', 'recipient_id']);
        });

        Schema::create('document_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_revision_id')->constrained();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name');
            $table->string('action');
            $table->text('details')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_activities');
        Schema::dropIfExists('document_distributions');
        Schema::dropIfExists('document_revisions');
        Schema::dropIfExists('controlled_documents');
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['quality_role']);
            $table->dropColumn('quality_role');
        });
    }
};
