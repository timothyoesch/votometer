<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * E-mail subscriptions to a Geschäft on the public pages (D-109): only the
 * address and the Geschäft, plus what double opt-in and sending need.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('public_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->string('email', 254);
            $table->foreignId('official_affair_id')->constrained()->cascadeOnDelete();
            // For the links in the e-mails; only the hash is stored.
            $table->string('token_hash', 64)->unique();
            $table->timestamp('confirmed_at')->nullable();
            // The last change already sent.
            $table->unsignedBigInteger('last_change_id')->nullable();
            $table->timestamps();
            $table->unique(['email', 'official_affair_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('public_subscriptions');
    }
};
