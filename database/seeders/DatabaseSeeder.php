<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\Heavyweight;
use App\Models\NewsSource;
use App\Models\TweetHandle;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $admin = config('tradingwise.admin');
        $user = User::firstOrNew(['email' => strtolower($admin['email'])]);
        if (! $user->exists) {
            $user->fill([
                'name' => $admin['name'],
                'password' => $admin['password'],
                'phone' => '0000000000',
                'address' => 'Head office',
                'city' => 'Mumbai',
                'postal_code' => '400001',
                'state' => 'Maharashtra',
                'country' => 'India',
            ]);
            $user->forceFill(['status' => User::STATUS_APPROVED, 'is_admin' => true, 'approved_at' => now()])->save();
            $this->command?->warn("Admin created: {$admin['email']} — change the password after first login.");
        }

        // Approximate weights; update from NSE's monthly Nifty 50 factsheet in Admin → Content → Heavyweights.
        $heavy = [
            ['HDFCBANK', 'HDFC Bank', 12.9], ['ICICIBANK', 'ICICI Bank', 8.9], ['RELIANCE', 'Reliance Industries', 8.6],
            ['INFY', 'Infosys', 4.9], ['BHARTIARTL', 'Bharti Airtel', 4.7], ['LT', 'Larsen & Toubro', 3.9],
            ['ITC', 'ITC', 3.4], ['TCS', 'Tata Consultancy Services', 2.9], ['SBIN', 'State Bank of India', 3.2],
            ['AXISBANK', 'Axis Bank', 3.0],
        ];
        foreach ($heavy as $i => [$sym, $name, $w]) {
            Heavyweight::firstOrCreate(['symbol' => $sym], ['name' => $name, 'weight' => $w, 'sort' => $i + 1]);
        }

        $feeds = [
            ['Economic Times Markets', 'https://economictimes.indiatimes.com/markets/rssfeeds/1977021501.cms', 'market'],
            ['Moneycontrol Market Reports', 'https://www.moneycontrol.com/rss/marketreports.xml', 'market'],
            ['LiveMint Markets', 'https://www.livemint.com/rss/markets', 'market'],
            ['Business Standard Markets', 'https://www.business-standard.com/rss/markets-106.rss', 'market'],
            ['Google News — Nifty / Sensex', 'https://news.google.com/rss/search?q=nifty+OR+sensex+when:1d&hl=en-IN&gl=IN&ceid=IN:en', 'market'],
            ['Google News — Global macro & geopolitics', 'https://news.google.com/rss/search?q=(geopolitics+OR+%22crude+oil%22+OR+%22federal+reserve%22+OR+tariffs+OR+war)+when:1d&hl=en-IN&gl=IN&ceid=IN:en', 'global'],
        ];
        foreach ($feeds as [$name, $url, $cat]) {
            NewsSource::firstOrCreate(['name' => $name], ['url' => $url, 'category' => $cat]);
        }

        foreach ([['NSEIndia', 'NSE India'], ['ETMarkets', 'ET Markets'], ['moneycontrolcom', 'Moneycontrol'], ['CNBCTV18Live', 'CNBC-TV18'], ['livemint', 'Mint']] as $i => [$h, $n]) {
            TweetHandle::firstOrCreate(['handle' => $h], ['display_name' => $n, 'sort' => $i]);
        }

        if (Announcement::count() === 0) {
            Announcement::create([
                'title' => 'Welcome to Tradingwise',
                'body' => 'Live Nifty data, option-chain analytics and 5-minute commentary in one place. Always trade with a stop-loss.',
                'level' => 'info',
            ]);
        }
    }
}
