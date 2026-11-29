<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/** Cria (ou promove) o usuário Master: acesso total, como desenvolvedor. */
class CreateMasterUser extends Command
{
    protected $signature = 'master:create
        {email=elvis@luzicity.com.br : E-mail do Master}
        {--name=Elvis : Nome}
        {--password= : Senha (se omitida, será pedida; mín. 8 caracteres)}';

    protected $description = 'Cria ou promove um usuário Master (todas as permissões de desenvolvedor)';

    public function handle(): int
    {
        $email = strtolower(trim($this->argument('email')));
        $user = User::where('email', $email)->first();

        $password = $this->option('password');
        if (! $password && (! $user || $this->confirm('Usuário já existe. Definir uma nova senha?', false))) {
            $password = $this->secret('Senha do Master (mín. 8 caracteres)');
        }

        if ($password !== null && $password !== '' && strlen($password) < 8) {
            $this->error('A senha precisa ter ao menos 8 caracteres.');

            return self::FAILURE;
        }
        if (! $user && ! $password) {
            $this->error('Informe a senha para criar o usuário.');

            return self::FAILURE;
        }

        $user ??= new User(['email' => $email]);
        $user->forceFill(['name' => $user->name ?: $this->option('name'), 'role' => 'master', 'email_verified_at' => $user->email_verified_at ?? now()]);
        if ($password) {
            $user->password = $password; // cast 'hashed' do model faz o hash
        }
        $user->save();

        $this->info("Master pronto: {$user->email} (id {$user->id}).");

        return self::SUCCESS;
    }
}
