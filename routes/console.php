<?php

use Illuminate\Support\Facades\Schedule;

// Substitui o routes/console.php padrão. Requer `php artisan schedule:work` (dev) ou cron `schedule:run` (produção).
Schedule::command('orders:expire-pending')->everyFiveMinutes()->withoutOverlapping();
