<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/** Diagnóstico do ambiente: aponta o que impede cadastro/login e como corrigir. */
class Doctor extends Command
{
    protected $signature = 'lnr:doctor {--fix : Corrige o que for possível (registro das rotas /api)} {--routes-only : Só confere/corrige as rotas /api (silencioso se estiver tudo certo)}';

    protected $description = 'Verifica APP_KEY, banco, tabelas, Sanctum e rotas da API';

    private int $problems = 0;

    public function handle(): int
    {
        if ($this->option('routes-only')) {
            return $this->routesOnly();
        }

        $this->check('APP_KEY definida', (bool) config('app.key'), 'Rode: php artisan key:generate');

        $dbOk = false;
        try {
            DB::connection()->getPdo();
            $dbOk = true;
        } catch (\Throwable $e) {
            $this->check('Conexão com o banco', false, 'Confira DB_* no .env ('.substr($e->getMessage(), 0, 120).')');
        }
        if ($dbOk) {
            $this->check('Conexão com o banco ('.config('database.default').')', true);

            $tables = ['users', 'personal_access_tokens', 'stores', 'products', 'orders', 'order_items', 'notifications', 'product_variants', 'payments', 'invoices'];
            foreach ($tables as $t) {
                $hint = $t === 'personal_access_tokens'
                    ? 'Rode: composer require laravel/sanctum e depois php artisan migrate'
                    : 'Rode: php artisan migrate';
                $this->check("Tabela {$t}", Schema::hasTable($t), $hint);
            }
            if (Schema::hasTable('users')) {
                foreach (['role', 'phone', 'notify_email'] as $c) {
                    $this->check("users.{$c}", Schema::hasColumn('users', $c), 'Rode: php artisan migrate');
                }
            }
        }

        $this->check('Pacote Sanctum instalado', class_exists(\Laravel\Sanctum\Sanctum::class), 'Rode: composer require laravel/sanctum');
        $this->check('Model User usa HasApiTokens', in_array(\Laravel\Sanctum\HasApiTokens::class, class_uses_recursive(\App\Models\User::class)), 'Use o User.php do projeto (backend/app/Models/User.php)');

        $registered = $this->routesRegistered();
        if (! $registered && $this->option('fix') && $this->fixRouting()) {
            $this->line('  <info>✔</info> Corrigi o bootstrap/app.php (backup em bootstrap/app.php.bak). Reinicie o servidor.');
            $registered = true;
        }
        $this->check('Rotas /api registradas', $registered, $this->routeHint());

        $this->check('Extensões PHP (pdo, mbstring, openssl, fileinfo)', ! array_diff(['pdo', 'mbstring', 'openssl', 'fileinfo'], array_map('strtolower', get_loaded_extensions())), 'Ative no php.ini');

        $this->newLine();
        $this->line($this->problems === 0 ? '<info>Tudo certo.</info>' : "<error>{$this->problems} problema(s) acima.</error>");

        return $this->problems === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function routesRegistered(): bool
    {
        $uris = collect(Route::getRoutes()->getRoutes())->map->uri()->all();

        return in_array('api/register', $uris) && in_array('api/login', $uris);
    }

    private function routeHint(): string
    {
        $api = base_path('routes/api.php');
        if (! is_file($api) || ! str_contains((string) file_get_contents($api), 'AuthController')) {
            return 'O routes/api.php não é o do projeto: copie backend/routes/api.php do pacote por cima do seu.';
        }

        return 'O bootstrap/app.php não registra routes/api.php. Rode: php artisan lnr:doctor --fix';
    }

    /** Acrescenta "api: routes/api.php" ao withRouting() do bootstrap/app.php (Laravel 11+). */
    private function fixRouting(): bool
    {
        $path = base_path('bootstrap/app.php');
        if (! is_file($path)) {
            return false;
        }
        $code = file_get_contents($path);
        if (str_contains($code, 'routes/api.php')) {
            return false; // já registra; o problema é outro (veja a dica)
        }
        $new = preg_replace("~(web:\s*__DIR__\s*\.\s*'/\.\./routes/web\.php',)~", "$1\n        api: __DIR__.'/../routes/api.php',", $code, 1, $count);
        if (! $count) {
            return false;
        }
        copy($path, $path.'.bak');
        file_put_contents($path, $new);
        $this->callSilent('route:clear');

        return true;
    }

    private function routesOnly(): int
    {
        if ($this->routesRegistered()) {
            return self::SUCCESS;
        }
        $this->warn('As rotas /api (login, cadastro…) não estão registradas.');
        if ($this->option('fix') && $this->fixRouting()) {
            $this->info('Corrigi o bootstrap/app.php (backup em bootstrap/app.php.bak). Reinicie o servidor para valer.');

            return self::SUCCESS;
        }
        $this->error($this->routeHint());

        return self::FAILURE;
    }

    private function check(string $label, bool $ok, string $hint = ''): void
    {
        if ($ok) {
            $this->line("  <info>✔</info> {$label}");

            return;
        }
        $this->problems++;
        $this->line("  <error>✘</error> {$label}".($hint ? "\n      → {$hint}" : ''));
    }
}
