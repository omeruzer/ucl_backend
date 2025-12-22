<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

class DBResetCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'db-reset';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Reset DB';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Starting DB Reset...');
        Artisan::call('migrate:fresh');
        Artisan::call('db:seed');
        $this->info('Finish DB Reset...');
    }
}
