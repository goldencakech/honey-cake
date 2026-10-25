<?php

namespace App\Console\Commands;

use App\Services\TableSessionService;
use Illuminate\Console\Command;

class ExpireSessions extends Command
{
    protected $signature = 'sessions:expire';

    protected $description = 'Menandai sesi meja ACTIVE yang melewati expiresAt sebagai EXPIRED';

    public function handle(TableSessionService $sessions): int
    {
        $count = $sessions->expireOverdue();
        $this->info("{$count} sesi ditandai EXPIRED.");

        return self::SUCCESS;
    }
}
