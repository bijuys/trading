<?php

namespace Tests\Feature;

use App\Models\JournalTrade;
use App\Models\PaperAccount;
use App\Models\PaperTrade;
use App\Models\User;
use App\Services\Market\MarketDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class PaperTradingTest extends TestCase
{
    use RefreshDatabase;

    private function approvedUser(): User
    {
        return User::factory()->create([
            'status' => User::STATUS_APPROVED,
            'approved_at' => now(),
        ]);
    }

    private function mockLiveMarket(float $spot = 24000, float $fut = 24080, float $ceLtp = 150, float $peLtp = 140): void
    {
        $mock = Mockery::mock(MarketDataService::class);
        $mock->shouldReceive('snapshot')->andReturn([
            'source' => 'fyers',
            'delayed' => false,
            'updated_at' => '10:30:00',
            'symbols' => ['nifty_fut' => 'NSE:NIFTY26DECFUT'],
            'indices' => [
                'nifty' => ['lp' => $spot, 'ch' => 50, 'chp' => 0.21],
                'nifty_fut' => ['lp' => $fut, 'ch' => 60, 'chp' => 0.25],
                'vix' => ['lp' => 13.5],
            ],
        ]);
        $mock->shouldReceive('options')->andReturn([
            'expiry' => '2026-12-31',
            'source' => 'Fyers',
            'spot' => $spot,
            'atm' => 24000,
            'pcr' => 1.05,
            'max_pain' => 24000,
            'strikes' => [
                [
                    'strike' => 24000,
                    'ce_oi' => 5000000, 'ce_oich' => 100000, 'ce_ltp' => $ceLtp, 'ce_symbol' => 'NSE:NIFTY26DEC24000CE',
                    'pe_oi' => 5200000, 'pe_oich' => 150000, 'pe_ltp' => $peLtp, 'pe_symbol' => 'NSE:NIFTY26DEC24000PE',
                ],
            ],
        ]);
        $this->app->instance(MarketDataService::class, $mock);
    }

    public function test_guest_is_redirected_from_paper_trading(): void
    {
        $this->get(route('paper.index'))->assertRedirect(route('login'));
        $this->getJson(route('paper.state'))->assertStatus(401);
    }

    public function test_approved_user_can_view_paper_trading_page_and_state(): void
    {
        $this->mockLiveMarket();
        $user = $this->approvedUser();

        $this->actingAs($user)
            ->get(route('paper.index'))
            ->assertOk()
            ->assertSee('Paper trading');

        $this->actingAs($user)
            ->getJson(route('paper.state'))
            ->assertOk()
            ->assertJsonPath('account.starting_capital', 1000000)
            ->assertJsonPath('market.spot', 24000)
            ->assertJsonPath('market.fut_price', 24080);
    }

    public function test_user_can_buy_option_modify_sl_tp_exit_and_send_to_journal_once(): void
    {
        $this->mockLiveMarket(24000, 24080, 150, 140);
        $user = $this->approvedUser();

        // Place BUY option order
        $orderRes = $this->actingAs($user)->postJson(route('paper.orders.store'), [
            'segment' => 'options',
            'direction' => 'buy',
            'lots' => 2,
            'strike' => 24000,
            'option_type' => 'CE',
            'symbol' => 'NSE:NIFTY26DEC24000CE',
            'instrument_name' => 'NIFTY 24000 CE',
            'stop_loss' => 120,
            'target' => 210,
            'notes' => 'Breakout setup',
        ])->assertOk()->assertJsonPath('ok', true);

        $tradeId = $orderRes->json('trade.id');
        $trade = PaperTrade::findOrFail($tradeId);
        $this->assertEquals(150, $trade->entry_price);
        $this->assertEquals(150, $trade->quantity); // 2 * 75

        // Update SL / TP
        $this->actingAs($user)->patchJson(route('paper.trades.update', $trade), [
            'stop_loss' => 130,
            'target' => 220,
        ])->assertOk()->assertJsonPath('trade.stop_loss', 130)->assertJsonPath('trade.target', 220);

        // Exit trade manually at 180
        $this->actingAs($user)->postJson(route('paper.trades.close', $trade), [
            'exit_price' => 180,
        ])->assertOk()->assertJsonPath('trade.status', 'closed')->assertJsonPath('trade.exit_reason', 'manual');

        $trade->refresh();
        $this->assertEquals(4500, $trade->gross_pnl); // (180 - 150) * 150

        // One-click Add to Journal
        $j1 = $this->actingAs($user)->postJson(route('paper.trades.journal', $trade))
            ->assertOk()
            ->assertJsonPath('created', true);

        $journalId = $j1->json('journal_trade_id');
        $this->assertDatabaseHas('journal_trades', [
            'id' => $journalId,
            'user_id' => $user->id,
            'source' => 'paper',
            'symbol' => 'NSE:NIFTY26DEC24000CE',
            'gross_pnl' => 4500,
        ]);

        // Second click is idempotent
        $this->actingAs($user)->postJson(route('paper.trades.journal', $trade))
            ->assertOk()
            ->assertJsonPath('created', false)
            ->assertJsonPath('journal_trade_id', $journalId);

        $this->assertEquals(1, JournalTrade::where('user_id', $user->id)->count());
    }

    public function test_stop_loss_auto_triggers_when_live_price_hits_sl(): void
    {
        $user = $this->approvedUser();
        $account = PaperAccount::forUser($user);

        // Open a BUY trade at 24100 with SL at 24050
        $trade = PaperTrade::create([
            'user_id' => $user->id,
            'paper_account_id' => $account->id,
            'symbol' => 'NSE:NIFTY26DECFUT',
            'instrument_name' => 'NIFTY FUTURES',
            'segment' => 'futures',
            'direction' => 'buy',
            'lots' => 1,
            'quantity' => 75,
            'lot_size' => 75,
            'entry_price' => 24100,
            'stop_loss' => 24050,
            'target' => 24250,
            'margin_used' => 216900,
            'charges' => 50,
            'status' => 'open',
            'entry_at' => now(),
        ]);

        // Live price drops to 24040 -> below SL
        $this->mockLiveMarket(24000, 24040);

        $res = $this->actingAs($user)->getJson(route('paper.state'))->assertOk();
        $this->assertCount(1, $res->json('triggered'));
        $this->assertEquals('stop_loss', $res->json('triggered.0.reason'));

        $trade->refresh();
        $this->assertEquals('closed', $trade->status);
        $this->assertEquals('stop_loss', $trade->exit_reason);
        $this->assertEquals(24050, $trade->exit_price);
    }

    public function test_user_cannot_modify_another_users_paper_trade(): void
    {
        $userA = $this->approvedUser();
        $userB = $this->approvedUser();
        $accountA = PaperAccount::forUser($userA);

        $tradeA = PaperTrade::create([
            'user_id' => $userA->id,
            'paper_account_id' => $accountA->id,
            'symbol' => 'NSE:NIFTY26DECFUT',
            'instrument_name' => 'NIFTY FUTURES',
            'segment' => 'futures',
            'direction' => 'buy',
            'lots' => 1,
            'quantity' => 75,
            'lot_size' => 75,
            'entry_price' => 24100,
            'margin_used' => 216900,
            'status' => 'open',
            'entry_at' => now(),
        ]);

        $this->actingAs($userB)->postJson(route('paper.trades.close', $tradeA))->assertStatus(403);
        $this->actingAs($userB)->postJson(route('paper.trades.journal', $tradeA))->assertStatus(403);
        $this->actingAs($userB)->patchJson(route('paper.trades.update', $tradeA), ['stop_loss' => 24000])->assertStatus(403);
    }

    public function test_tick_endpoint_falls_back_cleanly_when_live_feed_offline(): void
    {
        $user = $this->approvedUser();
        \Illuminate\Support\Facades\Cache::forget('tw.live.hb');

        $this->actingAs($user)
            ->getJson(route('paper.tick'))
            ->assertOk()
            ->assertJsonPath('live', false);

        $this->actingAs($user)
            ->getJson(route('api.market.tick'))
            ->assertOk()
            ->assertJsonPath('live', false);
    }

    public function test_tick_endpoint_streams_cached_quotes_and_triggers_sl(): void
    {
        $user = $this->approvedUser();
        $account = PaperAccount::forUser($user);
        $futSym = \App\Services\Market\FyersClient::currentNiftyFuture();
        $niftySym = \App\Services\TwConfig::get('symbols.nifty');

        $trade = PaperTrade::create([
            'user_id' => $user->id,
            'paper_account_id' => $account->id,
            'symbol' => $futSym,
            'instrument_name' => 'NIFTY FUTURES',
            'segment' => 'futures',
            'direction' => 'buy',
            'lots' => 1,
            'quantity' => 75,
            'lot_size' => 75,
            'entry_price' => 24100,
            'stop_loss' => 24050,
            'margin_used' => 216900,
            'charges' => 50,
            'status' => 'open',
            'entry_at' => now(),
        ]);

        \Illuminate\Support\Facades\Cache::put('tw.live.hb', ['t' => time(), 'symbols' => 2], now()->addMinutes(5));
        \Illuminate\Support\Facades\Cache::put('tw.live.q', [
            $niftySym => ['lp' => 24000, 't' => time()],
            $futSym => ['lp' => 24040, 't' => time()],
            'NSE:NIFTY26DEC24000CE' => ['lp' => 155.5, 't' => time()],
        ], now()->addMinutes(5));

        $res = $this->actingAs($user)
            ->getJson(route('paper.tick'))
            ->assertOk()
            ->assertJsonPath('live', true)
            ->assertJsonPath('spot', 24000)
            ->assertJsonPath('fut_price', 24040)
            ->assertJsonPath('triggered.0.reason', 'stop_loss');

        $this->assertEquals(155.5, $res->json('quotes')['NSE:NIFTY26DEC24000CE']);
        $this->assertEquals('closed', $trade->fresh()->status);
    }

    public function test_account_reset_restores_starting_capital(): void
    {
        $this->mockLiveMarket();
        $user = $this->approvedUser();

        $this->actingAs($user)->postJson(route('paper.reset'), [
            'capital' => 275000,
            'clear_history' => true,
        ])->assertOk();

        $account = PaperAccount::forUser($user)->fresh();
        $this->assertEquals(275000, $account->starting_capital);
        $this->assertEquals(275000, $account->cash_balance);
        $this->assertEquals(1, $account->reset_count);

        $this->actingAs($user)->postJson(route('paper.reset'), [
            'capital' => 500,
        ])->assertStatus(422);
    }
}
