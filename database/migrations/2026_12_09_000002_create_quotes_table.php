<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotes', function (Blueprint $table) {
            $table->id();
            $table->string('text', 400);
            $table->string('author', 120)->nullable(); // empty = proverb / unknown
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Well-known trading & investing quotes. Attributions only where they are widely documented;
        // traditional market sayings are left without an author.
        $quotes = [
            ['The stock market is a device for transferring money from the impatient to the patient.', 'Warren Buffett'],
            ['Rule No. 1: Never lose money. Rule No. 2: Never forget rule No. 1.', 'Warren Buffett'],
            ['Be fearful when others are greedy and greedy when others are fearful.', 'Warren Buffett'],
            ['Risk comes from not knowing what you\'re doing.', 'Warren Buffett'],
            ['Price is what you pay. Value is what you get.', 'Warren Buffett'],
            ['Opportunities come infrequently. When it rains gold, put out the bucket, not the thimble.', 'Warren Buffett'],
            ['The four most dangerous words in investing are: "This time it\'s different."', 'Sir John Templeton'],
            ['It\'s not whether you\'re right or wrong that\'s important, but how much money you make when you\'re right and how much you lose when you\'re wrong.', 'George Soros'],
            ['The elements of good trading are: (1) cutting losses, (2) cutting losses, and (3) cutting losses.', 'Ed Seykota'],
            ['Win or lose, everybody gets what they want out of the market.', 'Ed Seykota'],
            ['If you can\'t take a small loss, sooner or later you will take the mother of all losses.', 'Ed Seykota'],
            ['There is nothing new in Wall Street. There can\'t be because speculation is as old as the hills.', 'Jesse Livermore'],
            ['It never was my thinking that made the big money for me. It always was my sitting.', 'Jesse Livermore'],
            ['The market is never wrong — opinions often are.', 'Jesse Livermore'],
            ['Losers average losers.', 'Paul Tudor Jones'],
            ['Don\'t focus on making money; focus on protecting what you have.', 'Paul Tudor Jones'],
            ['I\'m always thinking about losing money as opposed to making money.', 'Paul Tudor Jones'],
            ['The goal of a successful trader is to make the best trades. Money is secondary.', 'Alexander Elder'],
            ['The hard work in trading comes in the preparation. The actual process of trading, however, should be effortless.', 'Jack Schwager'],
            ['Throughout my financial career, I have continually witnessed examples of other people that I have known being ruined by a failure to respect risk.', 'Larry Hite'],
            ['The key to trading success is emotional discipline.', 'Victor Sperandeo'],
            ['Do more of what works and less of what doesn\'t.', 'Steve Clark'],
            ['In investing, what is comfortable is rarely profitable.', 'Robert Arnott'],
            ['Know what you own, and know why you own it.', 'Peter Lynch'],
            ['The investor\'s chief problem — and even his worst enemy — is likely to be himself.', 'Benjamin Graham'],
            ['Markets can remain irrational longer than you can remain solvent.', 'John Maynard Keynes (attributed)'],
            ['Respect the market. Have an open mind. Know what to stake. Know when to take a loss.', 'Rakesh Jhunjhunwala'],
            ['The trend is your friend.', null],
            ['Cut your losses short and let your profits run.', null],
            ['Plan your trade and trade your plan.', null],
            ['Bulls make money, bears make money, pigs get slaughtered.', null],
            ['Trade what you see, not what you think.', null],
            ['Don\'t fight the tape.', null],
            ['Let the market come to you.', null],
            ['Never let a win go to your head, or a loss to your heart.', null],
            ['Amateurs think about how much they can make. Professionals think about how much they could lose.', null],
            ['Your first loss is your best loss.', null],
            ['No stop-loss, no trade.', null],
        ];
        $now = now();
        DB::table('quotes')->insert(array_map(fn ($q) => ['text' => $q[0], 'author' => $q[1], 'is_active' => true, 'created_at' => $now, 'updated_at' => $now], $quotes));
    }

    public function down(): void
    {
        Schema::dropIfExists('quotes');
    }
};
