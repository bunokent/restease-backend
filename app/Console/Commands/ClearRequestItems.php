<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

#[Signature('request-items:clear')]
#[Description('Clear all files in public/storage/request_items')]
class ClearRequestItems extends Command
{
    /**
     * Execute the console command.
     */
    public function handle()
    {
        Storage::disk('public')->deleteDirectory('request_items');

        $this->info('request_items folder cleared successfully.');

        return 0;
    }
}
