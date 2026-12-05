<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quality_ai_settings', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('chat_model', 160);
            $table->string('embedding_model', 160);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quality_ai_settings');
    }
};
