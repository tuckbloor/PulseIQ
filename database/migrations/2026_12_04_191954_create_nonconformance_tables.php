<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nonconformances', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description');
            $table->string('severity');
            $table->date('occurred_on');
            $table->string('status')->index();
            $table->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reporter_name');
            $table->text('containment')->nullable();
            $table->text('root_cause')->nullable();
            $table->unsignedInteger('cycle')->default(1);
            $table->foreignId('verifier_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('verification_due_on')->nullable();
            $table->text('verification_criteria')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['verifier_id', 'status']);
        });

        Schema::create('capa_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nonconformance_id')->constrained();
            $table->unsignedInteger('cycle');
            $table->string('type');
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

        Schema::create('nonconformance_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nonconformance_id')->constrained();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name');
            $table->string('event');
            $table->text('details')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nonconformance_activities');
        Schema::dropIfExists('capa_actions');
        Schema::dropIfExists('nonconformances');
    }
};
