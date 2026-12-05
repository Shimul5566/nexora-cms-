<?php

use Illuminate\Support\Facades\Artisan;

Artisan::command('nexora:about', function (): void {
    $this->info('Nexora API is ready.');
})->purpose('Display Nexora API status');
