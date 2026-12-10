<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            $table->text('meaning')->nullable()->after('author'); // shown in the "?" next to the quote
        });

        // Explanations for the seeded quotes: what each one means for a trader's day-to-day practice.
        $meanings = [
            'The stock market is a device for transferring money from the impatient to the patient.' => 'Impatience makes you chase entries, exit winners too early and overtrade out of boredom. Waiting for your setup, and letting a good trade work, is how money moves to your side of the table.',
            'Rule No. 1: Never lose money. Rule No. 2: Never forget rule No. 1.' => 'No one can literally never lose; the point is that protecting capital comes first. A 50% drawdown needs a 100% gain to recover, so keeping losses small matters more than finding the next big winner.',
            'Be fearful when others are greedy and greedy when others are fearful.' => 'Crowd emotion pushes prices to extremes. When everyone is euphoric, tighten stops and avoid chasing; when panic is everywhere (high VIX, heavy put buying), look for opportunity instead of joining the selling.',
            'Risk comes from not knowing what you\'re doing.' => 'Trading an instrument, setup or strategy you don\'t fully understand is where blow-ups come from. Know your edge, your position size and your exit before you click buy or sell.',
            'Price is what you pay. Value is what you get.' => 'A cheap option premium isn\'t automatically good value, and an expensive one isn\'t automatically bad. Judge a trade by its probability and reward-to-risk, not by how low the price looks.',
            'Opportunities come infrequently. When it rains gold, put out the bucket, not the thimble.' => 'A-grade setups don\'t appear every day. When one comes that fits your plan perfectly, take it with your full planned size instead of hesitating — and stay small or flat on mediocre days.',
            'The four most dangerous words in investing are: "This time it\'s different."' => 'Markets repeat the same patterns of greed and fear. When you catch yourself justifying a trade because "this time" the rules don\'t apply, that\'s usually the moment to step back.',
            'It\'s not whether you\'re right or wrong that\'s important, but how much money you make when you\'re right and how much you lose when you\'re wrong.' => 'Win rate alone means little. A trader who is right 40% of the time but makes 3R on winners and loses 1R on losers does very well. Track your average win versus average loss in the journal.',
            'The elements of good trading are: (1) cutting losses, (2) cutting losses, and (3) cutting losses.' => 'Repeated three times on purpose: almost every account that blows up does so because losses were allowed to grow. Exit at your stop without negotiating with the market.',
            'Win or lose, everybody gets what they want out of the market.' => 'Your results reflect your habits and hidden motives — excitement, revenge, the need to be right. Reviewing your journal honestly shows what you are really trading for.',
            'If you can\'t take a small loss, sooner or later you will take the mother of all losses.' => 'Moving or removing a stop to avoid a small loss works a few times, then one day the market keeps going. Taking small losses quickly is the price of staying in the game.',
            'There is nothing new in Wall Street. There can\'t be because speculation is as old as the hills.' => 'Human behaviour drives prices, and it doesn\'t change. Study past market moves and your own past trades — the same situations will come back.',
            'It never was my thinking that made the big money for me. It always was my sitting.' => 'Big profits come from holding a winning position while the trend continues, not from constant activity. Let trailing stops, not nerves, decide when a good trade ends.',
            'The market is never wrong — opinions often are.' => 'Price is the final verdict. If the market moves against your view, your view is what needs to change; arguing with price is expensive.',
            'Losers average losers.' => 'Adding to a losing position to lower your average price turns a small mistake into a big one. Add to winners if your plan allows it, never to losers.',
            'Don\'t focus on making money; focus on protecting what you have.' => 'Defence first: position size, stop-loss and a daily loss limit. Profits take care of themselves when capital is protected.',
            'I\'m always thinking about losing money as opposed to making money.' => 'Before every trade ask "how much can I lose and where am I wrong?" rather than "how much can I make?". That one habit keeps position sizes sensible.',
            'The goal of a successful trader is to make the best trades. Money is secondary.' => 'Judge each trade by whether you followed your process, not by its P&L. Good execution repeated over many trades is what produces money.',
            'The hard work in trading comes in the preparation. The actual process of trading, however, should be effortless.' => 'Mark levels, plan scenarios and decide your entries and stops before the open. Then the live session is simply executing a plan, not making stressful decisions on the fly.',
            'Throughout my financial career, I have continually witnessed examples of other people that I have known being ruined by a failure to respect risk.' => 'Talent and good ideas don\'t save traders who ignore risk. Fixed risk per trade and a stop on every position are non-negotiable.',
            'The key to trading success is emotional discipline.' => 'Most traders know what to do; the hard part is doing it under pressure. Rules, checklists and journalling your emotions help you act the same way when you are scared or excited.',
            'Do more of what works and less of what doesn\'t.' => 'Simple but powerful when you have data. Use the journal\'s strategy and time-of-day reports to find what makes you money, and cut the setups that keep losing.',
            'In investing, what is comfortable is rarely profitable.' => 'The trades that feel safest are often the crowded ones. Following your system when it feels uncomfortable — buying a dip into support, cutting a favourite position — is often where the edge is.',
            'Know what you own, and know why you own it.' => 'Every position needs a reason you can state in one sentence. If you can\'t explain why you are in a trade, or the reason has gone, it\'s time to get out.',
            'The investor\'s chief problem — and even his worst enemy — is likely to be himself.' => 'Fear, greed, overconfidence and revenge trading cost more than any market move. Your journal\'s mistakes report shows exactly where you are working against yourself.',
            'Markets can remain irrational longer than you can remain solvent.' => 'Being "right" eventually doesn\'t help if you are wiped out first. Don\'t fight a strong move on the belief that it must reverse; size so you can survive being early.',
            'Respect the market. Have an open mind. Know what to stake. Know when to take a loss.' => 'A complete trading plan in four lines: humility, flexibility, position sizing and a predefined exit when you are wrong.',
            'The trend is your friend.' => 'Trading in the direction of the main trend puts the odds on your side. Check the trend (price vs EMA 20/50) before taking a trade against it.',
            'Cut your losses short and let your profits run.' => 'The natural instinct is the opposite — grabbing small profits and hoping losers come back. Reversing that instinct is what creates a positive reward-to-risk.',
            'Plan your trade and trade your plan.' => 'Decide entry, stop-loss, target and size before you enter, then stick to it. Most costly mistakes happen when decisions are made in the heat of the moment.',
            'Bulls make money, bears make money, pigs get slaughtered.' => 'You can profit from rising or falling markets, but greed — oversized positions, refusing to book profits, chasing — is what gets punished.',
            'Trade what you see, not what you think.' => 'React to price action and levels on the chart, not to predictions or opinions. If the chart disagrees with your idea, the chart wins.',
            'Don\'t fight the tape.' => 'When the market is clearly moving one way, don\'t keep trying to pick the top or bottom. Wait for the move to show signs of turning before trading against it.',
            'Let the market come to you.' => 'Set your levels in advance and wait for price to reach them. Chasing a move that has already happened usually means a worse entry and a wider stop.',
            'Never let a win go to your head, or a loss to your heart.' => 'A big win can make you overconfident and a big loss can push you into revenge trading. Treat each trade as one of many and keep your size and process the same.',
            'Amateurs think about how much they can make. Professionals think about how much they could lose.' => 'Start every trade from the downside: where is the stop, and what does it cost? Professionals protect capital first and let the upside follow.',
            'Your first loss is your best loss.' => 'The loss you take at your stop is usually the smallest it will ever be. Holding and hoping almost always makes it bigger.',
            'No stop-loss, no trade.' => 'If you can\'t define where you are wrong, you don\'t have a trade — you have a hope. Set the stop before entry, especially in fast-moving options.',
        ];
        foreach ($meanings as $text => $meaning) {
            DB::table('quotes')->where('text', $text)->whereNull('meaning')->update(['meaning' => $meaning]);
        }
    }

    public function down(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            $table->dropColumn('meaning');
        });
    }
};
