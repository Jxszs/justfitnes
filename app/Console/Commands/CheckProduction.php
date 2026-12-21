<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Foundation\Vite;
use Throwable;

class CheckProduction extends Command
{
    protected $signature = 'justfit:production-check';

    protected $description = 'Verifica la configuración y las migraciones antes de publicar JustFit';

    public function handle(Migrator $migrator, Vite $vite): int
    {
        $url = config('app.url');
        $from = config('mail.from.address');
        $mailer = config('mail.default');
        $smtpConfigured = $mailer !== 'smtp' || filled(config('mail.mailers.smtp.url')) || filled(config('mail.mailers.smtp.host'));
        $checks = [
            'APP_ENV debe ser production y APP_DEBUG debe estar desactivado' => $this->laravel->isProduction() && config('app.debug') === false,
            'APP_URL debe ser una URL HTTPS válida' => is_string($url) && filter_var($url, FILTER_VALIDATE_URL) !== false && parse_url($url, PHP_URL_SCHEME) === 'https',
            'APP_KEY debe estar configurada' => filled(config('app.key')),
            'La cookie de sesión requiere Secure, HttpOnly y SameSite=Lax' => config('session.secure') === true && config('session.http_only') === true && config('session.same_site') === 'lax',
            'El correo requiere un transporte y remitente configurados' => is_string($mailer) && ! in_array($mailer, ['log', 'array'], true)
                && $smtpConfigured && is_array(config("mail.mailers.$mailer")) && is_string($from) && filter_var($from, FILTER_VALIDATE_EMAIL) !== false,
            'La compilación debe existir y Vite debe usar los recursos compilados' => is_file(public_path('build/manifest.json')) && ! $vite->isRunningHot(),
        ];

        if (in_array(false, $checks, true)) {
            foreach (array_keys($checks, false, true) as $problem) {
                $this->error($problem);
            }

            return self::FAILURE;
        }

        try {
            $paths = [...$migrator->paths(), database_path('migrations')];
            $pending = ! $migrator->repositoryExists()
                || array_diff(array_keys($migrator->getMigrationFiles($paths)), $migrator->getRepository()->getRan()) !== [];
        } catch (Throwable) {
            $this->error('No se pudieron consultar las migraciones de la base configurada.');

            return self::FAILURE;
        }
        if ($pending) {
            $this->error('Hay migraciones pendientes.');

            return self::FAILURE;
        }

        $this->info('Configuración y migraciones verificadas. Comprueba la entrega de correo y el acceso HTTPS en el hosting.');

        return self::SUCCESS;
    }
}
