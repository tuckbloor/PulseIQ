<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quality_suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->text('scope');
            $table->string('contact_name')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('status')->index();
            $table->date('next_review_on')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('supplier_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quality_supplier_id')->constrained();
            $table->foreignId('assessor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('assessor_name');
            $table->date('period_from');
            $table->date('period_to');
            $table->unsignedInteger('deliveries');
            $table->unsignedInteger('on_time_deliveries');
            $table->unsignedInteger('rejected_deliveries');
            $table->string('decision');
            $table->date('next_review_on')->nullable();
            $table->text('evidence');
            $table->timestamps();
        });

        Schema::create('supplier_incidents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quality_supplier_id')->constrained();
            $table->foreignId('nonconformance_id')->unique()->constrained()->restrictOnDelete();
            $table->string('order_reference')->nullable();
            $table->timestamps();
        });

        Schema::create('quality_customers', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('contact_name')->nullable();
            $table->string('contact_email')->nullable();
            $table->timestamps();
        });

        Schema::create('customer_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quality_customer_id')->constrained();
            $table->foreignId('nonconformance_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type');
            $table->string('title');
            $table->text('description');
            $table->date('received_on');
            $table->date('due_on')->nullable();
            $table->text('response')->nullable();
            $table->date('responded_on')->nullable();
            $table->string('responder_name')->nullable();
            $table->text('resolution')->nullable();
            $table->string('closed_by_name')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['closed_at', 'due_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_feedback');
        Schema::dropIfExists('quality_customers');
        Schema::dropIfExists('supplier_incidents');
        Schema::dropIfExists('supplier_assessments');
        Schema::dropIfExists('quality_suppliers');
    }
};
