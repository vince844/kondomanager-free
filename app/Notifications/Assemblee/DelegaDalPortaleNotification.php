<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Notifications\Assemblee;

use App\Enums\Assemblee\StatoDelega;
use App\Enums\Assemblee\TipoAssemblea;
use App\Models\Assemblee\DelegaDellAssemblea;
use App\Notifications\Concerns\TestoScrittoDaAltri;
use App\Notifications\LocalizedNotification;
use App\Services\Assemblee\Convocazione\ConvocatiDellAssemblea;
use App\Services\Assemblee\Sala\DelegaInPdf;
use App\Services\Gestionale\Lettere\TestiLettere;
use App\Support\Portale\AssembleeDelPortale;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * L'email della delega data dal portale (1.13.0-beta.5, tappa 15, decisione 1541), **al delegato** o **allo studio**, quando la delega nasce (`data`) o
 * quando non vale più (`revocata`: revocata da chi l'ha data, o sostituita da una delega a un'altra persona). Quando nasce porta la delega allegata: il PDF
 * della firma con l'accesso, o il file caricato di quella firmata a mano.
 *
 * Al delegato: chi gliel'ha data, per quale assemblea e quali punti, e che la porti in sala; il condòmino delegato con l'account trova il pulsante per la
 * sua pagina dell'assemblea. Allo studio: chi a chi, come è firmata, com'è andata col quinto e se il delegato ha ricevuto l'email.
 *
 * A chi parte lo sceglie {@see AssembleeDelPortale}, e questa classe non rilegge le preferenze. Allo studio e all'indirizzo scritto a mano da chi delega
 * parte sempre; al condòmino delegato con l'account solo se ha accesa la voce «Aggiornamento delega» (`MEETING_PROXY`, accesa di serie): decisione 1554 (2),
 * che cambia la 1541 (5), dove era un'email di sistema. Quando Gallo l'ha spenta, l'email dello studio dice che la trova nel portale.
 */
class DelegaDalPortaleNotification extends LocalizedNotification
{
    use Queueable;
    use TestoScrittoDaAltri;

    public const AL_DELEGATO = 'delegato';

    public const ALLO_STUDIO = 'studio';

    public const DATA = 'data';

    public const REVOCATA = 'revocata';

    public function __construct(public DelegaDellAssemblea $delega, public string $per, public string $tipo = self::DATA, public ?string $pagina = null)
    {
        parent::__construct();
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $d = $this->delega;
        $chiave = 'notifications.delega_portale.' . $this->per . '.';
        $nomi = ['delegante' => self::nomeComeTesto($d->delegante_nome), 'delegato' => self::nomeComeTesto($d->delegato_nome),
            'assemblea' => self::assemblea($d), 'punti' => self::punti($d)];
        $revocata = $this->tipo === self::REVOCATA;

        $mail = (new MailMessage)->subject(__($chiave . ($revocata ? 'subject_revocata' : 'subject'), $nomi));
        if ($this->per === self::AL_DELEGATO) {
            $mail->greeting(__($chiave . 'greeting', ['nome' => self::nomeComeTesto($d->delegato_nome)]));
            if ($revocata) {
                $mail->line(__($chiave . 'line_revocata', $nomi));
            } else {
                $mail->line(__($chiave . 'line_data', $nomi))->line(__($chiave . 'line_allegata'))->line(__($chiave . 'line_cambia'));
            }
        } elseif ($revocata) {
            $mail->line(__($chiave . 'line_revocata', $nomi));
        } else {
            $firma = ($d->dati['firma'] ?? null) === 'accesso' ? 'firma_accesso' : 'firma_mano';
            $mail->line(__($chiave . 'line_data', $nomi + ['firma' => __($chiave . $firma)]));
            $mail->line(match (true) {
                $d->stato === StatoDelega::RIFIUTATA => __($chiave . 'line_rifiutata', ['motivo' => self::testoComeTesto((string) $d->motivo)]),
                (bool) ($d->dati['da_decidere'] ?? false) => __($chiave . 'line_da_decidere'),
                default => __($chiave . 'line_valida'),
            });
            if ($d->stato !== StatoDelega::RIFIUTATA) {
                // Il delegato con l'account che ha spento «Aggiornamento delega» (1554 (2)): non l'ha ricevuta per email, e la trova nel portale. La delega che
                // nasce da decidere dal presidente non parte al delegato e non tiene il suo indirizzo (tappa 16, dopo la 1554): la riga lo dice, con il
                // perché. Prima si guarda l'indirizzo: quella diventata da decidere all'apertura era partita.
                $mail->line(__($chiave . match (true) {
                    filled($d->dati['email_al_delegato'] ?? null) => 'line_email_si',
                    (bool) ($d->dati['da_decidere'] ?? false) => 'line_email_da_decidere',
                    filled($d->dati['account_del_delegato'] ?? null) && AssembleeDelPortale::laTrovaNelPortale($d->assemblea, $d) => 'line_email_portale',
                    default => 'line_email_no',
                }, $nomi));
            }
        }
        if ($this->pagina !== null) {
            $mail->action(__($chiave . 'action'), $this->pagina);
        }
        if (! $revocata) {
            $file = app(DelegaInPdf::class)->fileDi($d);
            if ($file !== null) {
                $mail->attachData($file['contenuto'], $file['nome'], ['mime' => $file['mime']]);
            }
        }

        return $mail;
    }

    /**
     * «l'assemblea ordinaria del Condominio Via Roma del 13/01/2027», «the extraordinary meeting of …». Il tipo viene dalle chiavi di lingua, non dalla
     * parola italiana dell'enum: in inglese era «the ordinaria meeting» (tappa 16, dopo la decisione 1554).
     */
    private static function assemblea(DelegaDellAssemblea $d): string
    {
        $a = $d->assemblea()->with('condominio')->firstOrFail();

        return __('notifications.delega_portale.assemblea', [
            'tipo' => __('notifications.delega_portale.tipi.' . ($a->tipo ?? TipoAssemblea::ORDINARIA)->value),
            'condominio' => self::testoComeTesto(TestiLettere::condominioConNome((string) $a->condominio?->nome)),
            'giorno' => $a->data?->format('d/m/Y') ?? '',
        ]);
    }

    /** «per tutti i punti», «per il punto 3», «per i punti 1 e 3». */
    private static function punti(DelegaDellAssemblea $d): string
    {
        $numeri = $d->assemblea->punti()->whereIn('id', (array) ($d->punti ?? []))->orderBy('numero')->pluck('numero')->map(fn ($n) => (string) $n)->all();
        if ($numeri === []) {
            return __('notifications.delega_portale.tutti_i_punti');
        }

        return __(count($numeri) === 1 ? 'notifications.delega_portale.il_punto' : 'notifications.delega_portale.i_punti',
            ['punti' => ConvocatiDellAssemblea::elenco($numeri)]);
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [];
    }
}
