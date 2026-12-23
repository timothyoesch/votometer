<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When an account was first used (D-093): first sign-in or first password
 * of one's own. Only accounts that were never activated get an activation
 * link. Existing accounts count as activated, the safe direction: a link
 * for a used account would allow taking it over.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('activated_at')->nullable()->after('email_verified_at');
        });

        DB::table('users')->update(['activated_at' => DB::raw('coalesce(created_at, now())')]);

        // A broker of its own, so activation and reset tokens don't replace each other.
        Schema::create('user_activation_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_activation_tokens');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('activated_at');
        });
    }
};
