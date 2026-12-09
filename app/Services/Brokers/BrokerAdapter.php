<?php

namespace App\Services\Brokers;

use App\Models\BrokerConnection;
use Carbon\CarbonInterface;

/**
 * One implementation per broker. Everything is normalised so the sync engine never sees broker formats.
 *
 * Fill: [uid, order_id, side (+1/-1), qty (units), price (₹), filled_at (Carbon IST), product,
 *        exchange, charges (₹ or null if unknown), hint (array for InstrumentService::resolve), raw_symbol, parsed (contract fields)]
 * Order: [order_id, side, type (limit|market|sl|slm), status (open|filled|cancelled|rejected), qty, price, trigger,
 *         placed_at (Carbon), hint, raw_symbol]
 */
interface BrokerAdapter
{
    /** Fields the user fills in: key => [label, secret?, help]. */
    public static function credentialFields(): array;

    /** Make sure $c holds a usable access token (mint / validate). Throws BrokerException. */
    public function ensureToken(BrokerConnection $c): void;

    /** Short account label to show after connecting (client id / name). */
    public function accountName(BrokerConnection $c): ?string;

    /** @return array<int,array> fills between the dates (inclusive), oldest first */
    public function fills(BrokerConnection $c, CarbonInterface $from, CarbonInterface $to): array;

    /** @return array<int,array> today's orders (used to find stop-loss / target levels) */
    public function orders(BrokerConnection $c): array;
}
