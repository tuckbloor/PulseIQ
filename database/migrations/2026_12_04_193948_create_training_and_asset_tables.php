<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('training_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('learner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('learner_name');
            $table->string('type');
            $table->string('title');
            $table->text('requirements');
            $table->foreignId('document_revision_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_on');
            $table->string('status');
            $table->text('evidence')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reviewer_name')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->date('expires_on')->nullable();
            $table->timestamps();
            $table->unique(['learner_id', 'document_revision_id']);
            $table->index(['learner_id', 'status', 'due_on']);
        });

        Schema::create('quality_assets', function (Blueprint $table) {
            $table->id();
            $table->string('tag')->unique();
            $table->string('name');
            $table->string('location');
            $table->string('serial_number')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('asset_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quality_asset_id')->constrained();
            $table->string('type');
            $table->text('instructions');
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('assignee_name');
            $table->date('due_on');
            $table->unsignedSmallInteger('repeat_every_days')->nullable();
            $table->string('outcome')->nullable();
            $table->text('evidence')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['quality_asset_id', 'type', 'completed_at']);
            $table->index(['assignee_id', 'completed_at', 'due_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_services');
        Schema::dropIfExists('quality_assets');
        Schema::dropIfExists('training_records');
    }
};
