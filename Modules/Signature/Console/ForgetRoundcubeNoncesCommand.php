<?php

namespace Modules\Signature\Console;

use Illuminate\Cache\DatabaseStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Modules\Signature\Http\Middleware\VerifyRoundcubeSignature;

/**
 * Removes the nonces of Roundcube's requests that no longer count. The database cache drops an
 * expired row only when it is asked for again, which a nonce never is: one row for every request
 * would stay for good. Runs every night.
 */
class ForgetRoundcubeNoncesCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'roundcube:forget-nonces';

    /**
     * The console command description.
     */
    protected $description = "Remove the expired nonces of Roundcube's requests from the database cache.";

    public function handle(): int
    {
        $store = Cache::store()->getStore();

        // The other stores forget by themselves.
        if (! $store instanceof DatabaseStore) {
            $this->info('The cache is not in the database: nothing to remove.');

            return self::SUCCESS;
        }

        $count = $store->getConnection()
            ->table(config('cache.stores.'.Cache::getDefaultDriver().'.table'))
            ->where('key', 'like', $store->getPrefix().VerifyRoundcubeSignature::NONCE_KEY.'%')
            ->where('expiration', '<=', now()->getTimestamp())
            ->delete();

        $this->info("Removed {$count} expired nonces.");

        return self::SUCCESS;
    }
}
