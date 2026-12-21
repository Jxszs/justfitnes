import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { copyFileSync } from 'node:fs';
import { join } from 'node:path';
import { test } from 'node:test';
import { application } from './application.mjs';

await test(
    'production boots with cached config and restores a workout',
    { timeout: 120000 },
    async (t) => {
        const { baseURL, env, php, dir } = await application(t, {
            production: true,
        });
        const artisan = (args, variables = env) =>
            execFileSync(php, ['artisan', ...args, '--no-interaction'], {
                env: variables,
                encoding: 'utf8',
            });
        const phpCode = (source, variables = env) =>
            execFileSync(php, ['-r', source], {
                env: variables,
                encoding: 'utf8',
            });
        const check = ['justfit:production-check'];
        assert.throws(
            () => artisan(check, { ...env, APP_DEBUG: 'true' }),
            (error) => error.status === 1 && /APP_DEBUG/.test(error.stdout),
        );
        assert.throws(
            () => artisan(check, { ...env, MAIL_MAILER: 'log' }),
            (error) => error.status === 1 && /correo/.test(error.stdout),
        );
        assert.match(artisan(check), /Configuración y migraciones verificadas/);
        const bootstrap =
            "require 'vendor/autoload.php'; $app = require 'bootstrap/app.php'; $app->make(Illuminate\\Foundation\\Console\\Kernel::class)->bootstrap(); ";
        phpCode(
            bootstrap +
                "$user = App\\Models\\User::where('email', 'test@example.test')->sole();" +
                '$service = app(App\\Actions\\WorkoutLog::class);' +
                "$id = $service->start($user, null, 'America/Santiago', (string) Illuminate\\Support\\Str::uuid());" +
                "$service->apply($user->id, $id, ['operation' => (string) Illuminate\\Support\\Str::uuid(), 'version' => 1, 'action' => 'completed']);" +
                '$pdo = Illuminate\\Support\\Facades\\DB::connection()->getPdo();' +
                "$pdo->exec('VACUUM INTO '.$pdo->quote(getenv('JF_BACKUP_FILE')));",
            { ...env, JF_BACKUP_FILE: join(dir, 'backup.sqlite') },
        );
        const restored = join(dir, 'restored.sqlite');
        copyFileSync(join(dir, 'backup.sqlite'), restored);
        const restoredEnv = { ...env, DB_DATABASE: restored };
        assert.match(
            artisan(['migrate', '--force'], restoredEnv),
            /Nothing to migrate/,
        );
        const counts = phpCode(
            bootstrap +
                '$db = Illuminate\\Support\\Facades\\DB::connection();' +
                "echo json_encode([$db->table('users')->where('email', 'test@example.test')->count()," +
                "$db->table('workout_sessions')->where('status', 'completed')->count()," +
                "$db->table('attendance_records')->where('attendance_status', 'present_no_detail')->count()," +
                "$db->getPdo()->query('PRAGMA integrity_check')->fetchColumn()], JSON_THROW_ON_ERROR);",
            restoredEnv,
        );
        assert.deepEqual(JSON.parse(counts), [1, 1, 1, 'ok']);

        artisan(['config:cache']);
        artisan(['route:cache']);
        artisan(['view:cache']);
        const schedule = artisan(['schedule:list']);
        assert.match(schedule, /routines:expire/);
        assert.match(schedule, /workouts:purge-expired/);
        assert.match(artisan(check), /Configuración y migraciones verificadas/);
        assert.equal((await fetch(baseURL + '/up')).status, 200);
        assert.equal(
            (await fetch(baseURL + '/dashboard', { redirect: 'manual' }))
                .status,
            302,
        );
        const login = await fetch(baseURL + '/login');
        assert.equal(login.status, 200);
        const cookie = login.headers
            .getSetCookie()
            .find((item) => item.startsWith('justfit-release-session='));
        assert.match(cookie ?? '', /;\s*secure\b/i);
        assert.match(cookie ?? '', /;\s*httponly\b/i);
        assert.match(cookie ?? '', /;\s*samesite=lax\b/i);
        const html = await login.text();
        const asset = html.match(
            /(?:src|href)="[^"]*(\/build\/assets\/[^"]+\.js)"/,
        );
        assert.ok(asset, 'Login debe cargar JavaScript compilado');
        assert.equal((await fetch(baseURL + asset[1])).status, 200);
    },
);
