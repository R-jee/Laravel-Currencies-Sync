<?php
// app/Console/Commands/SyncCurrencies.php

namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use App\Models\General\Currency;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SyncCurrencies extends Command
{
    protected $signature = 'currencies:sync';
    protected $description = 'Fetch and insert missing currencies with conversion rate (USD to currency)';

    public function handle()
    {
        $apiKey = 'b13e32b25f782672a1bb0819';
        $url = "https://v6.exchangerate-api.com/v6/{$apiKey}/latest/USD";
        $currencyNames = getAllCurrencyNamesArray();

        $response = Http::get($url);
        if ($response->failed()) { \Log::warning('API request failed'); $this->error('API request failed');return 1;}
        $data = $response->json();
        if (!isset($data['conversion_rates'])) { \Log::warning('No conversion_rates found in response.');$this->error('No conversion_rates found in response.');return 1;}

        $existingCurrencies = Currency::all()->keyBy(fn($item) => strtoupper($item->code));
        $inserted = 0;
        $updated = 0;

        foreach ($data['conversion_rates'] as $code => $rate) {
            $code = strtoupper($code);
            if ($code === 'USD') continue;

            if (!isset($existingCurrencies[$code])) {
                Currency::create([
                    'name' => $currencyNames[$code] ?? Str::upper($code),
                    'code' => $code,
                    'conversion_rate' => $rate,
                ]);
                $inserted++;
            } else {
                $currency = $existingCurrencies[$code];

                if ($currency->updated_at === null || Carbon::parse($currency->updated_at)->diffInDays(now()) > 30) {
                    $currency->update(['conversion_rate' => $rate]);
                    $updated++;
                }
            }
        }

        $this->info("✅ Inserted: $inserted | 🔁 Updated: $updated");
        return 0;
    }
}

