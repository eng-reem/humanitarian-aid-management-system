<?php

namespace App\Modules\Core\Console;

use Illuminate\Console\Command;

class GenerateKeys extends Command
{
    protected $signature = 'aid:keys {--force : Overwrite existing keys (makes existing encrypted data unreadable)}';

    protected $description = 'Generate AID_DATA_KEY and AID_BLIND_INDEX_KEY in .env';

    public function handle(): int
    {
        $path = base_path('.env');
        $env = file_get_contents($path);
        foreach (['AID_DATA_KEY', 'AID_BLIND_INDEX_KEY'] as $name) {
            $value = 'base64:'.base64_encode(random_bytes(32));
            if (preg_match("/^{$name}=.+$/m", $env)) {
                if (! $this->option('force')) {
                    $this->warn("{$name} already set, skipped.");

                    continue;
                }
                $env = preg_replace("/^{$name}=.*$/m", "{$name}={$value}", $env);
            } elseif (preg_match("/^{$name}=$/m", $env)) {
                $env = preg_replace("/^{$name}=$/m", "{$name}={$value}", $env);
            } else {
                $env .= PHP_EOL."{$name}={$value}";
            }
            $this->info("{$name} generated.");
        }
        file_put_contents($path, $env);

        return self::SUCCESS;
    }
}
