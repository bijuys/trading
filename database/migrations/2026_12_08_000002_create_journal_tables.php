<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Instruments are cached lazily from Fyers' public symbol master the first time someone searches for them.
        // Expired derivatives are pruned daily (php artisan tradingwise:instruments-prune).
        Schema::create('instruments', function (Blueprint $table) {
            $table->id();
            $table->string('symbol', 60)->unique();         // Fyers ticker, e.g. NSE:NIFTY26DEC24000CE
            $table->string('name', 120);                    // e.g. "NIFTY 26 Dec 24000 CE"
            $table->string('exchange', 10)->default('NSE');
            $table->string('segment', 12)->index();         // equity | futures | options
            $table->string('underlying', 40)->index();      // e.g. NIFTY, RELIANCE
            $table->date('expiry')->nullable()->index();
            $table->decimal('strike', 12, 2)->nullable();
            $table->string('option_type', 2)->nullable();   // CE | PE
            $table->unsignedInteger('lot_size')->default(1);
            $table->decimal('tick_size', 8, 4)->default(0.05);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        // Strategies: user_id NULL = predefined by admin, otherwise private to that user.
        Schema::create('strategies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('description', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'name']);
        });

        Schema::create('journal_trades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            // Instrument snapshot (kept even after the instrument row is pruned)
            $table->foreignId('instrument_id')->nullable()->constrained()->nullOnDelete();
            $table->string('symbol', 60);
            $table->string('instrument_name', 120)->nullable();
            $table->string('segment', 12);                   // equity | futures | options
            $table->string('exchange', 10)->default('NSE');
            $table->string('underlying', 40)->nullable();
            $table->date('expiry')->nullable();
            $table->decimal('strike', 12, 2)->nullable();
            $table->string('option_type', 2)->nullable();
            $table->unsignedInteger('lot_size')->default(1);

            // Execution
            $table->string('direction', 4);                  // buy | sell
            $table->string('product', 12)->nullable();       // intraday | positional
            $table->dateTime('entry_at');
            $table->dateTime('exit_at')->nullable();
            $table->decimal('quantity', 14, 2);
            $table->decimal('entry_price', 14, 4);
            $table->decimal('exit_price', 14, 4)->nullable();
            $table->decimal('stop_loss', 14, 4)->nullable();
            $table->decimal('target', 14, 4)->nullable();
            $table->decimal('charges', 12, 2)->default(0);

            // Review
            $table->foreignId('strategy_id')->nullable()->constrained()->nullOnDelete();
            $table->string('emotion', 20)->nullable();
            $table->unsignedTinyInteger('confidence')->nullable();      // 1-5
            $table->unsignedTinyInteger('execution_rating')->nullable(); // 1-5
            $table->boolean('followed_plan')->nullable();
            $table->json('mistakes')->nullable();
            $table->text('thoughts')->nullable();
            $table->text('lessons')->nullable();
            $table->json('screenshots')->nullable();

            // Computed on save
            $table->string('status', 8)->default('open');   // open | closed
            $table->decimal('gross_pnl', 14, 2)->nullable();
            $table->decimal('net_pnl', 14, 2)->nullable();
            $table->decimal('return_pct', 9, 2)->nullable();
            $table->decimal('r_multiple', 8, 2)->nullable();
            $table->unsignedInteger('holding_minutes')->nullable();

            $table->text('ai_review')->nullable();
            $table->timestamp('ai_reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'entry_at']);
            $table->index(['user_id', 'status']);
        });

        $now = now();
        $defaults = [
            ['Breakout', 'Entry on a close above resistance / range high'],
            ['Breakdown', 'Entry on a close below support / range low'],
            ['Opening range breakout (ORB)', 'Break of the first 15/30-minute range'],
            ['VWAP pullback', 'Trend-side entry on a pullback to VWAP'],
            ['Support bounce', 'Buy near tested support with tight stop'],
            ['Resistance rejection', 'Sell near tested resistance with tight stop'],
            ['EMA trend follow', 'Trade in the direction of the 20/50 EMA stack'],
            ['Reversal / mean reversion', 'Fade an extended move back to the mean'],
            ['Gap and go', 'Continuation of an opening gap'],
            ['Scalping', 'Quick in-and-out for a few points'],
            ['News / event', 'Trade around results, data or policy events'],
            ['Option selling (straddle / strangle)', 'Premium decay; short ATM/OTM options'],
            ['Debit spread', 'Bull call / bear put spread'],
            ['Credit spread / iron condor', 'Defined-risk premium selling'],
            ['Expiry-day play', 'Gamma / theta trade on expiry day'],
        ];
        DB::table('strategies')->insert(array_map(fn ($s, $i) => [
            'user_id' => null, 'name' => $s[0], 'description' => $s[1], 'is_active' => true, 'sort' => $i + 1,
            'created_at' => $now, 'updated_at' => $now,
        ], $defaults, array_keys($defaults)));
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_trades');
        Schema::dropIfExists('strategies');
        Schema::dropIfExists('instruments');
    }
};
