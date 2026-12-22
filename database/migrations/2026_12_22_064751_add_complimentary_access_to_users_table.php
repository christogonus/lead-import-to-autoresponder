<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lets an admin give someone Lead2Crm without a Paddle subscription. Access is
 * complimentary while complimentary_granted_at is set and complimentary_until
 * is empty (no end) or still in the future.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('complimentary_granted_at')->nullable();
            $table->timestamp('complimentary_until')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['complimentary_granted_at', 'complimentary_until']);
        });
    }
};
