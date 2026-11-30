<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Providers;

use App\Services\Posta\TrasportoPostaDellHosting;
use App\Settings\MailSettings;
use App\Support\FunzioniInstallazione;
use App\Support\SegretoCifrato;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;

/**
 * MailConfigServiceProvider
 *
 * Centralizza la configurazione del driver di posta a runtime.
 * Legge le impostazioni salvate nel database (tabella `settings` via Spatie)
 * e le applica alla configurazione Laravel prima di ogni richiesta HTTP
 * e prima di ogni job in coda che coinvolge l'invio email.
 *
 * Driver supportati: smtp, sendmail, phpmail (la posta dell'hosting, {@see TrasportoPostaDellHosting}).
 * Fallback automatico alla configurazione .env se il DB non è disponibile
 * o se la configurazione da database è disattivata dall'utente.
 * Dove la posta la prepara chi gestisce l'installazione (`posta_dell_installazione`)
 * la configurazione salvata dallo studio non si usa: vale quella letta all'avvio.
 */
class MailConfigServiceProvider extends ServiceProvider
{
    /**
     * Snapshot della configurazione mail originale letta dal .env al boot.
     * Usato come fallback quando la configurazione da DB è disattivata.
     * Statico per essere inizializzato una sola volta per ciclo di vita dell'app.
     */
    protected static ?array $defaultConfig = null;

    public function boot(): void
    {
        // Il trasporto della posta dell'hosting: la funzione mail() di PHP. Si registra sempre, anche prima del database: la prova lo sceglie da sé.
        Mail::extend('phpmail', fn () => $this->app->make(TrasportoPostaDellHosting::class));

        // Evita crash durante installazione o quando il DB non è raggiungibile
        if (!$this->isDatabaseReady()) return;

        // Evita crash durante le migrazioni, prima che la tabella esista
        if (!Schema::hasTable('settings')) return;

        // Salva la config .env originale una sola volta (smtp + from)
        if (static::$defaultConfig === null) {
            static::$defaultConfig = [
                'default' => config('mail.default'),
                'smtp' => config('mail.mailers.smtp'),
                'from' => config('mail.from'),
            ];
        }

        // Sincronizza la config per le richieste HTTP sincrone
        $this->syncMailConfig();

        // Sincronizza la config per i job in coda (asincroni)
        // I worker hanno un ciclo di vita lungo: senza questo hook
        // userebbero sempre la config del momento del boot, ignorando
        // eventuali modifiche salvate successivamente nel pannello.
        Queue::before(function (JobProcessing $event) {
            try {
                if ($this->isMailJob($event->job->resolveName())) {
                    $this->syncMailConfig($event->job->resolveName());
                }
            } catch (\Throwable $e) {
                Log::error('Mail queue sync error: ' . $e->getMessage());
            }
        });
    }

    /**
     * Verifica che il database sia raggiungibile prima di tentare
     * qualsiasi query. Previene errori fatali durante l'installazione
     * o in ambienti con DB non configurato.
     */
    protected function isDatabaseReady(): bool
    {
        try {
            DB::connection()->getPdo();
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Punto centrale di sincronizzazione.
     * Legge le impostazioni dal DB (bypass cache Spatie con ->refresh())
     * e delega al metodo corretto in base al driver scelto dall'utente.
     * In caso di errore imprevisto, fallback sicuro al driver log.
     *
     * @param string|null $jobName Nome del job (usato solo per il log in debug)
     */
    protected function syncMailConfig(?string $jobName = null): void
    {
        try {
            // La posta la prepara chi gestisce l'installazione (decisione 572): quella salvata dallo studio, anche di prima, non si usa.
            if (FunzioniInstallazione::postaDellInstallazione()) {
                $this->applyInstallazione();
                return;
            }

            $settings = app(MailSettings::class)->refresh();

            // Se la configurazione da DB è disattivata, usa il fallback .env
            if (!$settings->mail_enabled) {
                $this->applyEnvFallback();
                return;
            }

            // Seleziona il metodo di configurazione in base al driver scelto
            match ($settings->mail_driver ?? 'smtp') {
                'sendmail' => $this->applySendmailConfig($settings),
                'phpmail'  => $this->applyPostaDellHosting($settings),
                default    => $this->applySmtpConfig($settings, $jobName),
            };

            // Forza la ricreazione del mailer con la nuova configurazione.
            // Senza questo, Laravel riuserebbe l'istanza già in cache
            // con i parametri vecchi.
            if (app()->resolved('mail.manager')) {
                app('mail.manager')->forgetMailers();
            }

        } catch (\Exception $e) {
            Config::set('mail.default', 'log');
            Log::error('Mail Config Sync Error: ' . $e->getMessage());
        }
    }

    /**
     * Applica la configurazione SMTP letta dal database.
     * Se l'host è vuoto (configurazione incompleta), fa fallback al .env.
     * La password viene decriptata al volo — è salvata cifrata nel DB.
     *
     * @param string|null $jobName Usato solo per il log debug in coda
     */
    protected function applySmtpConfig(MailSettings $settings, ?string $jobName = null): void
    {
        if (empty($settings->mail_host)) {
            $this->applyEnvFallback();
            return;
        }

        Config::set('mail.default', 'smtp');
        Config::set('mail.mailers.smtp', [
            'transport'    => 'smtp',
            // 'smtps' forza la TLS implicita (tipicamente porta 465). Per 'tls'/nessuna
            // cifratura si lascia null: Laravel sceglie lo scheme in base alla porta e
            // tenta comunque STARTTLS in modo opportunistico se il server lo offre.
            'scheme'       => $settings->mail_encryption === 'ssl' ? 'smtps' : null,
            'host'         => $settings->mail_host,
            'port'         => (int) $settings->mail_port,
            'username'     => $settings->mail_username,
            'password'     => $this->decryptPassword($settings->mail_password),
            'encryption'   => $settings->mail_encryption === 'null' ? null : $settings->mail_encryption,
            'timeout'      => 30,
            // Senza questo, Symfony Mailer usa il fallback letterale "[127.0.0.1]" come
            // hostname EHLO/HELO: molti server SMTP (in particolare su hosting condivisi)
            // lo rifiutano come pattern tipico di relay malconfigurato, facendo fallire
            // l'invio in modo silenzioso agli occhi dell'utente.
            'local_domain' => static::$defaultConfig['smtp']['local_domain'] ?? null,
        ]);
        $this->applyFrom($settings);

        if (config('app.debug') && $jobName) {
            Log::info('Queue: SMTP caricato da DB', [
                'job'  => class_basename($jobName),
                'host' => $settings->mail_host,
            ]);
        }
    }

    /**
     * Applica la configurazione Sendmail.
     * Non richiede credenziali: usa il binario sendmail del server locale.
     * Ideale per hosting condivisi (es. Altervista) dove le porte SMTP
     * esterne (465, 587) sono bloccate dal firewall dell'hosting.
     */
    protected function applySendmailConfig(MailSettings $settings): void
    {
        Config::set('mail.default', 'sendmail');
        $this->applyFrom($settings);
    }

    /**
     * La posta dell'hosting: la funzione mail() di PHP, per gli hosting condivisi che chiudono i server di posta esterni. Solo il mittente.
     */
    protected function applyPostaDellHosting(MailSettings $settings): void
    {
        Config::set('mail.mailers.phpmail', ['transport' => 'phpmail']);
        Config::set('mail.default', 'phpmail');
        $this->applyFrom($settings);
    }

    /**
     * Ripristina la configurazione originale letta dal .env al boot.
     * Se il .env non ha un host SMTP valido (es. localhost o vuoto),
     * imposta il driver log per evitare errori silenziosi.
     */
    protected function applyEnvFallback(): void
    {
        $envHost = static::$defaultConfig['smtp']['host'] ?? null;

        if (empty($envHost) || in_array($envHost, ['127.0.0.1', 'localhost'])) {
            Config::set('mail.default', 'log');
        } else {
            Config::set('mail.default', 'smtp');
            Config::set('mail.mailers.smtp', static::$defaultConfig['smtp']);
            Config::set('mail.from', static::$defaultConfig['from']);
        }
    }

    /**
     * La posta dell'installazione: la configurazione letta all'avvio, così com'è (il mailer di serie, l'SMTP, il mittente), senza il fallback su «log»
     * dell'.env vuoto: chi gestisce l'installazione può aver scelto un altro mailer.
     */
    protected function applyInstallazione(): void
    {
        Config::set('mail.default', static::$defaultConfig['default'] ?? config('mail.default'));
        Config::set('mail.mailers.smtp', static::$defaultConfig['smtp'] ?? config('mail.mailers.smtp'));
        Config::set('mail.from', static::$defaultConfig['from'] ?? config('mail.from'));
        if (app()->resolved('mail.manager')) {
            app('mail.manager')->forgetMailers();
        }
    }

    /**
     * Imposta il mittente (from address e from name) dalla configurazione DB.
     * Estratto in metodo separato perché comune a tutti i driver.
     */
    protected function applyFrom(MailSettings $settings): void
    {
        Config::set('mail.from', [
            'address' => $settings->mail_from_address,
            'name'    => $settings->mail_from_name,
        ]);
    }

    /**
     * La password SMTP salvata cifrata nel database, in chiaro. Se non si legge più (la chiave dell'applicazione è cambiata) è `null`: il testo cifrato
     * non parte mai verso il server come password (Coda 760). Non è mai stata salvata in chiaro: nasce cifrata.
     */
    protected function decryptPassword(?string $encrypted): ?string
    {
        return SegretoCifrato::decifra($encrypted);
    }

    /**
     * Determina se un job in coda richiede la configurazione mail.
     * Usato dall'hook Queue::before per evitare di sincronizzare
     * inutilmente la config per job che non inviano email.
     */
    protected function isMailJob(string $jobName): bool
    {
        return str_contains($jobName, 'Mail')
            || str_contains($jobName, 'Notification')
            || str_contains($jobName, 'Illuminate\Notifications\SendQueuedNotifications')
            || str_contains($jobName, 'Illuminate\Mail\SendQueuedMailable');
    }
}