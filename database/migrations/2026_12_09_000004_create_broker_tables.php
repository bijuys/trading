<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per user per broker. Credentials and tokens are encrypted with APP_KEY (model casts).
        Schema::create('broker_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('broker', 12);                    // fyers | dhan | sahi
            $table->text('credentials')->nullable();         // encrypted JSON
            $table->text('access_token')->nullable();        // encrypted
            $table->timestamp('token_expires_at')->nullable();
            $table->string('status', 20)->default('new');    // new | connected | needs_login | error
            $table->boolean('auto_sync')->default(true);
            $table->timestamp('last_synced_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->unsignedInteger('last_imported')->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'broker']);
        });

        // Every execution (fill) we have seen, so trades can be rebuilt and nothing is imported twice.
        Schema::create('broker_fills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('broker_connection_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('fill_uid', 80);
            $table->string('order_id', 60)->nullable();
            $table->string('raw_symbol', 80);                // as the broker spells it (groups fills, matches orders)
            $table->foreignId('instrument_id')->nullable()->constrained()->nullOnDelete();
            $table->string('symbol', 80);                    // journal symbol (Fyers-style when we could resolve it)
            $table->string('instrument_name', 120)->nullable();
            $table->string('segment', 12);
            $table->string('exchange', 10)->nullable();
            $table->string('underlying', 40)->nullable();
            $table->date('expiry')->nullable();
            $table->decimal('strike', 12, 2)->nullable();
            $table->string('option_type', 2)->nullable();
            $table->unsignedInteger('lot_size')->default(1);
            $table->tinyInteger('side');                     // +1 buy, -1 sell
            $table->decimal('qty', 14, 2);
            $table->decimal('price', 14, 4);
            $table->decimal('charges', 12, 2)->default(0);
            $table->string('product', 20)->nullable();
            $table->dateTime('filled_at');
            $table->timestamps();
            $table->unique(['broker_connection_id', 'fill_uid']);
            $table->index(['broker_connection_id', 'raw_symbol', 'filled_at']);
        });

        Schema::table('journal_trades', function (Blueprint $table) {
            $table->foreignId('broker_connection_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
            $table->string('source', 12)->default('manual')->after('broker_connection_id'); // manual | fyers | dhan | sahi
            $table->string('broker_key', 120)->nullable()->after('source');
            $table->string('broker_hash', 40)->nullable()->after('broker_key'); // which fills built it
            $table->timestamp('imported_at')->nullable();
            $table->unique(['user_id', 'broker_key']);
        });
    }

    public function down(): void
    {
        Schema::table('journal_trades', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'broker_key']);
            $table->dropConstrainedForeignId('broker_connection_id');
            $table->dropColumn(['source', 'broker_key', 'broker_hash', 'imported_at']);
        });
        Schema::dropIfExists('broker_fills');
        Schema::dropIfExists('broker_connections');
    }
};
