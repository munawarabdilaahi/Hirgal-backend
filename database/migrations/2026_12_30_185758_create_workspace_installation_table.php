<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_installations', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->foreignId('plan_id')->constrained('plans')->restrictOnDelete();
            $table->string('name');
            $table->timestamp('trial_started_at')->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('trial_reminder_sent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_installations');
    }
};
