<?php

namespace App\Services\Pixelforge;

use App\Data\Pixelforge\PriceList;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * The price list used for estimates, cached so the Generate page does not
 * call Pixelforge on every view.
 */
class PixelforgePriceList
{
    private const CACHE_KEY = 'pixelforge.price-list';

    private const CACHE_SECONDS = 3600;

    /**
     * After a failure, use the fallback briefly and then ask Pixelforge again.
     */
    private const FALLBACK_CACHE_SECONDS = 60;

    public function __construct(private PixelforgeClient $client)
    {
        //
    }

    /**
     * The current price list. If Pixelforge cannot be reached, use the
     * published prices from config so the Generate page still shows an
     * estimate. Charges never depend on this list.
     */
    public function current(): PriceList
    {
        $cached = Cache::get(self::CACHE_KEY);

        if (is_array($cached)) {
            return PriceList::fromArray($cached);
        }

        try {
            $priceList = $this->client->pricing();
            $cacheSeconds = self::CACHE_SECONDS;
        } catch (PixelforgeException $exception) {
            Log::warning('Pixelforge pricing is unavailable, so estimates use the fallback price list.', [
                'error_code' => $exception->errorCode,
                'http_status' => $exception->httpStatus,
            ]);

            $priceList = PriceList::fromArray(config()->array('pixelforge.fallback_price_list'));
            $cacheSeconds = self::FALLBACK_CACHE_SECONDS;
        }

        // Cache plain arrays: the cache store refuses to unserialize objects.
        Cache::put(self::CACHE_KEY, $priceList->toArray(), $cacheSeconds);

        return $priceList;
    }
}
