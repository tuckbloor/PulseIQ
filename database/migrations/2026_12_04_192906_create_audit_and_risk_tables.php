<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quality_audits', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('scope');
            $table->date('scheduled_on')->index();
            $table->foreignId('auditor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('auditor_name');
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('closed_by_name')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quality_audit_id')->constrained();
            $table->string('question');
            $table->string('outcome')->nullable();
            $table->text('evidence')->nullable();
            $table->foreignId('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('answered_by_name')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->foreignId('nonconformance_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('quality_risks', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description');
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('owner_name');
            $table->foreignId('audit_check_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('likelihood');
            $table->unsignedTinyInteger('impact');
            $table->date('review_due_on')->index();
            $table->unsignedTinyInteger('residual_likelihood')->nullable();
            $table->unsignedTinyInteger('residual_impact')->nullable();
            $table->text('review_evidence')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reviewed_by_name')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('risk_mitigations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quality_risk_id')->constrained();
            $table->string('title');
            $table->text('instructions');
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('assignee_name');
            $table->date('due_on');
            $table->text('evidence')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['assignee_id', 'completed_at', 'due_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_mitigations');
        Schema::dropIfExists('quality_risks');
        Schema::dropIfExists('audit_checks');
        Schema::dropIfExists('quality_audits');
    }
};
