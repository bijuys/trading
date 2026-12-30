<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('paper_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('starting_capital', 14, 2)->default(1000000.00);
            $table->decimal('cash_balance', 14, 2)->default(1000000.00);
            $table->decimal('realized_pnl', 14, 2)->default(0);
            $table->decimal('total_charges', 12, 2)->default(0);
            $table->unsignedInteger('reset_count')->default(0);
            $table->timestamp('last_reset_at')->nullable();
            $table->timestamps();
        });

        Schema::create('paper_trades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('paper_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('journal_trade_id')->nullable()->constrained('journal_trades')->nullOnDelete();

            // Instrument snapshot
            $table->string('symbol', 80);
            $table->string('instrument_name', 120);
            $table->string('segment', 12);                  // futures | options
            $table->string('exchange', 10)->default('NSE');
            $table->string('underlying', 40)->default('NIFTY');
            $table->date('expiry')->nullable();
            $table->decimal('strike', 12, 2)->nullable();
            $table->string('option_type', 2)->nullable();   // CE | PE
            $table->unsignedInteger('lot_size')->default(75);

            // Order & Execution
            $table->string('direction', 4);                 // buy | sell
            $table->unsignedInteger('lots');
            $table->decimal('quantity', 14, 2);             // lots * lot_size
            $table->decimal('entry_price', 14, 4);
            $table->decimal('exit_price', 14, 4)->nullable();
            $table->decimal('stop_loss', 14, 4)->nullable();
            $table->decimal('target', 14, 4)->nullable();
            $table->decimal('charges', 12, 2)->default(0);
            $table->decimal('margin_used', 14, 2)->default(0);

            // Tracking
            $table->string('status', 8)->default('open');   // open | closed
            $table->string('exit_reason', 16)->nullable();  // manual | stop_loss | target | reset
            $table->decimal('gross_pnl', 14, 2)->nullable();
            $table->decimal('net_pnl', 14, 2)->nullable();
            $table->decimal('return_pct', 9, 2)->nullable();
            $table->decimal('r_multiple', 8, 2)->nullable();
            $table->decimal('last_ltp', 14, 4)->nullable();
            $table->timestamp('last_ltp_at')->nullable();
            $table->dateTime('entry_at');
            $table->dateTime('exit_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['user_id', 'entry_at']);
            $table->index(['paper_account_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('paper_trades');
        Schema::dropIfExists('paper_accounts');
    }
};
