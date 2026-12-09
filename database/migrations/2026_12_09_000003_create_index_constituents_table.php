<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Nifty 50 members for market breadth + sector heatmap.
        // List & sectors from NSE's official ind_nifty50list.csv (Admin → Content → Nifty 50 → "Sync from NSE").
        // Weights are approximate free-float weights; correct them from NSE's monthly factsheet.
        Schema::create('index_constituents', function (Blueprint $table) {
            $table->id();
            $table->string('symbol', 30)->unique();
            $table->string('name', 120);
            $table->string('sector', 60);
            $table->decimal('weight', 6, 2)->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $rows = [
            ['ADANIENT', 'Adani Enterprises', 'Metals & Mining', 0.5], ['ADANIPORTS', 'Adani Ports & SEZ', 'Services', 0.9],
            ['APOLLOHOSP', 'Apollo Hospitals', 'Healthcare', 0.6], ['ASIANPAINT', 'Asian Paints', 'Consumer Durables', 0.9],
            ['AXISBANK', 'Axis Bank', 'Financial Services', 3.0], ['BSE', 'BSE Ltd', 'Financial Services', 0.6],
            ['BAJAJ-AUTO', 'Bajaj Auto', 'Automobile and Auto Components', 0.8], ['BAJFINANCE', 'Bajaj Finance', 'Financial Services', 2.3],
            ['BAJAJFINSV', 'Bajaj Finserv', 'Financial Services', 0.9], ['BEL', 'Bharat Electronics', 'Capital Goods', 1.2],
            ['BHARTIARTL', 'Bharti Airtel', 'Telecommunication', 4.6], ['CIPLA', 'Cipla', 'Healthcare', 0.7],
            ['COALINDIA', 'Coal India', 'Oil Gas & Consumable Fuels', 0.7], ['DRREDDY', "Dr. Reddy's Laboratories", 'Healthcare', 0.6],
            ['EICHERMOT', 'Eicher Motors', 'Automobile and Auto Components', 0.7], ['ETERNAL', 'Eternal', 'Consumer Services', 1.5],
            ['GRASIM', 'Grasim Industries', 'Construction Materials', 0.8], ['HCLTECH', 'HCL Technologies', 'Information Technology', 1.5],
            ['HDFCBANK', 'HDFC Bank', 'Financial Services', 12.9], ['HDFCLIFE', 'HDFC Life Insurance', 'Financial Services', 0.7],
            ['HINDALCO', 'Hindalco Industries', 'Metals & Mining', 0.9], ['HINDUNILVR', 'Hindustan Unilever', 'Fast Moving Consumer Goods', 1.9],
            ['ICICIBANK', 'ICICI Bank', 'Financial Services', 8.7], ['ITC', 'ITC', 'Fast Moving Consumer Goods', 3.4],
            ['INFY', 'Infosys', 'Information Technology', 4.8], ['INDIGO', 'InterGlobe Aviation', 'Services', 1.0],
            ['JSWSTEEL', 'JSW Steel', 'Metals & Mining', 0.8], ['JIOFIN', 'Jio Financial Services', 'Financial Services', 0.9],
            ['KOTAKBANK', 'Kotak Mahindra Bank', 'Financial Services', 2.7], ['LT', 'Larsen & Toubro', 'Construction', 3.9],
            ['M&M', 'Mahindra & Mahindra', 'Automobile and Auto Components', 2.6], ['MARUTI', 'Maruti Suzuki', 'Automobile and Auto Components', 1.7],
            ['MAXHEALTH', 'Max Healthcare', 'Healthcare', 0.6], ['NTPC', 'NTPC', 'Power', 1.3],
            ['NESTLEIND', 'Nestle India', 'Fast Moving Consumer Goods', 0.7], ['ONGC', 'ONGC', 'Oil Gas & Consumable Fuels', 0.8],
            ['POWERGRID', 'Power Grid Corporation', 'Power', 1.0], ['RELIANCE', 'Reliance Industries', 'Oil Gas & Consumable Fuels', 8.5],
            ['SBILIFE', 'SBI Life Insurance', 'Financial Services', 0.7], ['SHRIRAMFIN', 'Shriram Finance', 'Financial Services', 0.9],
            ['SBIN', 'State Bank of India', 'Financial Services', 3.2], ['SUNPHARMA', 'Sun Pharmaceutical', 'Healthcare', 1.6],
            ['TCS', 'Tata Consultancy Services', 'Information Technology', 2.9], ['TATACONSUM', 'Tata Consumer Products', 'Fast Moving Consumer Goods', 0.6],
            ['TMPV', 'Tata Motors Passenger Vehicles', 'Automobile and Auto Components', 0.8], ['TATASTEEL', 'Tata Steel', 'Metals & Mining', 1.2],
            ['TECHM', 'Tech Mahindra', 'Information Technology', 0.8], ['TITAN', 'Titan Company', 'Consumer Durables', 1.3],
            ['TRENT', 'Trent', 'Consumer Services', 0.8], ['ULTRACEMCO', 'UltraTech Cement', 'Construction Materials', 1.2],
        ];
        $now = now();
        DB::table('index_constituents')->insert(array_map(fn ($r) => [
            'symbol' => $r[0], 'name' => $r[1], 'sector' => $r[2], 'weight' => $r[3], 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ], $rows));
    }

    public function down(): void
    {
        Schema::dropIfExists('index_constituents');
    }
};
