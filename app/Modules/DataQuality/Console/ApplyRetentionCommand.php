<?php

namespace App\Modules\DataQuality\Console;

use App\Modules\DataQuality\Actions\ApplyRetention;
use Illuminate\Console\Command;

class ApplyRetentionCommand extends Command
{
    protected $signature = 'aid:retention {--dry-run : Only count what is due}';

    protected $description = 'Erase personal data whose retention period is over (households and complainant contacts).';

    public function handle(ApplyRetention $retention): int
    {
        $result = $retention->run((bool) $this->option('dry-run'));
        $this->info(($this->option('dry-run') ? 'Due: ' : 'Erased: ')."{$result['households']} households, {$result['cases']} complaint contacts.");

        return self::SUCCESS;
    }
}
