<?php

namespace App\Console\Commands;

use App\Models\Casket;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('create:casket')]
#[Description('Create a new casket')]
class CreateCasket extends Command
{
    public function handle(): void
    {
        $type = $this->ask('Enter casket type');
        $color = $this->ask('Enter casket color');
        $size = $this->ask('Enter casket size');
        $price = $this->ask('Enter casket price');

        Casket::create([
            'type' => $type,
            'color' => $color,
            'size' => $size,
            'price' => $price,
        ]);

        $this->info('Casket created successfully!');
    }
}
