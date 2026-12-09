<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Total Nifty option OI sampled through the day, used for "change in the last hour".
        Schema::create('oi_snapshots', function (Blueprint $table) {
            $table->id();
            $table->dateTime('taken_at')->index();
            $table->string('expiry', 20)->nullable();
            $table->decimal('spot', 12, 2)->nullable();
            $table->unsignedBigInteger('total_ce_oi');
            $table->unsignedBigInteger('total_pe_oi');
            $table->bigInteger('ce_oi_change');   // vs previous day, as reported by the source
            $table->bigInteger('pe_oi_change');
            $table->decimal('pcr', 6, 2)->nullable();
            $table->string('source', 10)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('oi_snapshots');
    }
};
