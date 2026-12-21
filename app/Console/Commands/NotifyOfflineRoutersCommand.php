<?php

namespace App\Console\Commands;

use App\Services\RouterOfflineAlertService;
use Illuminate\Console\Command;

class NotifyOfflineRoutersCommand extends Command
{
    protected $signature = 'routers:notify-offline';

    protected $description = 'SMS account owners when a router has been offline for 15 minutes';

    public function handle(RouterOfflineAlertService $routerOfflineAlertService): int
    {
        $notified = $routerOfflineAlertService->checkAndNotify();

        $this->info(sprintf('Sent %d router offline notification(s).', $notified));

        return self::SUCCESS;
    }
}
