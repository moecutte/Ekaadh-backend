<?php

namespace App\Console\Commands;

use App\Support\StudioClassicConverter;
use Illuminate\Console\Command;

class ConvertInvitationDesignsToStudioCommand extends Command
{
    protected $signature = 'invitation-designs:to-studio';

    protected $description = 'Convert classic, Velvet, overlay, and public HTML designs into studio designs';

    public function handle(): int
    {
        $count = StudioClassicConverter::convertAll();
        $this->info("Converted {$count} invitation design(s) to studio.");

        return self::SUCCESS;
    }
}
