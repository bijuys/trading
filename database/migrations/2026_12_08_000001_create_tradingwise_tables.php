<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Key/value settings editable from the admin panel. Secrets are stored encrypted.
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->boolean('is_secret')->default(false);
            $table->timestamps();
        });

        // 5-minute Nifty commentary, one row per closed candle.
        Schema::create('commentaries', function (Blueprint $table) {
            $table->id();
            $table->timestamp('candle_time')->unique(); // candle open time (IST stored as UTC)
            $table->decimal('price', 12, 2)->nullable();
            $table->decimal('change_pct', 8, 2)->nullable();
            $table->string('bias', 20)->default('neutral'); // bullish | bearish | neutral
            $table->text('body');
            $table->json('context')->nullable();
            $table->string('source', 20)->default('rules'); // rules | ai
            $table->timestamps();
        });

        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('body');
            $table->string('level', 20)->default('info'); // info | warning | danger | success
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('news_sources', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('url', 1000);
            $table->string('category', 30)->default('market'); // market | global
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('tweet_handles', function (Blueprint $table) {
            $table->id();
            $table->string('handle');
            $table->string('display_name')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('heavyweights', function (Blueprint $table) {
            $table->id();
            $table->string('symbol');          // NSE symbol, e.g. HDFCBANK
            $table->string('name');
            $table->decimal('weight', 6, 2)->default(0); // approx index weight %
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20); // user | assistant
            $table->text('content');
            $table->timestamps();
            $table->index(['user_id', 'id']);
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('action', 100);
            $table->string('description', 500)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['activity_logs', 'chat_messages', 'heavyweights', 'tweet_handles', 'news_sources', 'announcements', 'commentaries', 'settings'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
