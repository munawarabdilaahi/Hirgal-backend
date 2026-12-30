<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->unsignedInteger('monthly_price_cents');
            $table->unsignedSmallInteger('member_limit');
            $table->unsignedSmallInteger('trial_days')->default(0);
            $table->timestamps();
        });

        DB::table('plans')->insert([
            ['slug' => 'team', 'name' => 'Team', 'monthly_price_cents' => 1500, 'member_limit' => 10, 'trial_days' => 0],
            ['slug' => 'business', 'name' => 'Business', 'monthly_price_cents' => 3900, 'member_limit' => 30, 'trial_days' => 14],
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('plans');
    }
};
