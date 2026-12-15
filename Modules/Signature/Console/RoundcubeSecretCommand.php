<?php

namespace Modules\Signature\Console;

use Illuminate\Console\Command;

/**
 * Makes the secret the platform and the Roundcube plugin share, and prints where it goes on each
 * side. It writes no file and changes nothing: the old secret works until the new one is pasted.
 */
class RoundcubeSecretCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'roundcube:secret';

    /**
     * The console command description.
     */
    protected $description = 'Print a new secret for the Roundcube plugin and the two lines to paste. No file is written.';

    public function handle(): int
    {
        $secret = bin2hex(random_bytes(32));

        $this->info("In the platform's .env (then: php artisan optimize):");
        $this->line("ROUNDCUBE_SECRET={$secret}");
        $this->newLine();
        $this->info("In the plugin's config.inc.php:");
        $this->line("\$config['maraqa_identity_manager_secret'] = '{$secret}';");

        return self::SUCCESS;
    }
}
