<?php

use Illuminate\Support\Facades\Route;

require __DIR__.'/auth.php';

Route::redirect('/', '/championships');

Route::middleware('auth')->group(function () {
    require __DIR__.'/web/championships.php';
    require __DIR__.'/web/teams.php';
    require __DIR__.'/web/players.php';
});
