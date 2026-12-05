<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class UsdIdrExchangeRate
{
    private const CACHE_KEY = 'exchange-rate.usd-idr';

    /**
     * @return array{rate: float|null, date: string|null}
     */
    public function latest(): array
    {
        $cached = Cache::get(self::CACHE_KEY);

        if (is_array($cached) && array_key_exists('rate', $cached)) {
            return $cached;
        }

        $exchangeRate = $this->fetchLatest();
        $ttlSeconds = $exchangeRate['rate'] === null ? 300 : 21600;

        Cache::put(self::CACHE_KEY, $exchangeRate, now()->addSeconds($ttlSeconds));

        return $exchangeRate;
    }

    /**
     * @return array{rate: float|null, date: string|null}
     */
    private function fetchLatest(): array
    {
        try {
            $client = Http::acceptJson()->timeout(5);

            if (PHP_OS_FAMILY === 'Windows' && defined('CURLOPT_SSL_OPTIONS') && defined('CURLSSLOPT_NATIVE_CA')) {
                $client = $client->withOptions([
                    'curl' => [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA],
                ]);
            }

            $response = $client->get('https://api.frankfurter.dev/v1/latest', [
                'base' => 'USD',
                'symbols' => 'IDR',
            ]);
        } catch (ConnectionException $exception) {
            Log::warning('Unable to fetch the USD to IDR exchange rate.', [
                'exception' => $exception->getMessage(),
            ]);

            return ['rate' => null, 'date' => null];
        }

        if (! $response->successful()) {
            Log::warning('The USD to IDR exchange rate provider returned an unsuccessful response.', [
                'status' => $response->status(),
            ]);

            return ['rate' => null, 'date' => null];
        }

        $rate = $response->json('rates.IDR');
        $date = $response->json('date');

        if (! is_numeric($rate) || (float) $rate <= 0 || ! is_string($date)) {
            Log::warning('The USD to IDR exchange rate provider returned an invalid response.');

            return ['rate' => null, 'date' => null];
        }

        return ['rate' => (float) $rate, 'date' => $date];
    }
}
