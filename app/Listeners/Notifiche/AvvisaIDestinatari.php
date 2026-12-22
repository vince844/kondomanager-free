<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Listeners\Notifiche;

use App\Support\Comunicazioni\AvvisoDellaComunicazioneNuova;
use App\Support\Comunicazioni\ConfermaChiestaDopo;
use App\Support\Notifiche\DestinatariDelPortale;
use App\Enums\NotificationType;
use App\Events\Notifiche\DestinatariDaAvvisare;
use App\Models\Anagrafica;
use App\Models\Comunicazione;
use App\Models\Documento;
use App\Models\Segnalazione;
use App\Notifications\Comunicazioni\NewComunicazioneNotification;
use App\Notifications\Comunicazioni\UpdatedComunicazioneNotification;
use App\Notifications\Documenti\NewDocumentoNotification;
use App\Notifications\Documenti\UpdatedDocumentoNotification;
use App\Notifications\Segnalazioni\NewSegnalazioneNotification;
use App\Notifications\Segnalazioni\UpdatedSegnalazioneNotification;
use App\Traits\FilterByNotificationPreference;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Manda l'avviso giusto al gruppo giusto.
 *
 * ⚠️ **Il filtro delle preferenze resta qui**, come nei listener di creazione: chi ha spento quel
 * tipo di notifica non la riceve, e la stessa persona resta comunque «destinataria» agli occhi di
 * `DestinatariNotifica`. Se il filtro stesse là, chi ha le notifiche spente risulterebbe *nuovo* a
 * ogni modifica, per sempre.
 */
class AvvisaIDestinatari implements ShouldQueue
{
    use FilterByNotificationPreference;

    /**
     * Per ogni entità: la preferenza da rispettare, e le due notifiche.
     *
     * ⚠️ **Un modello che non è qui dentro fa sollevare**, non passare oltre. È la lezione che
     * questa beta sta chiudendo: un ramo mancante che restituisce «nessuno» è indistinguibile da
     * «nessuno da avvisare», quindi nessun test diventa rosso e il difetto vive per mesi.
     *
     * ⚠️ **Le due preferenze sono distinte, e non è un dettaglio.** Nella prima stesura l'avviso di
     * modifica viaggiava sulla preferenza di «nuova comunicazione»: chi voleva sapere delle nuove
     * si sarebbe trovato anche gli aggiornamenti, senza nessun modo di distinguerli. Sono due cose
     * diverse — una è un fatto nuovo, l'altra una correzione a qualcosa che hai già letto — e chi
     * riceve deve poter spegnere la seconda tenendo la prima.
     *
     * @return array{0: string, 1: class-string, 2: string, 3: class-string}
     */
    private function mappaturaPer(object $oggetto): array
    {
        return match (true) {
            $oggetto instanceof Comunicazione => [
                NotificationType::NEW_COMMUNICATION->value,
                NewComunicazioneNotification::class,
                NotificationType::UPDATED_COMMUNICATION->value,
                UpdatedComunicazioneNotification::class,
            ],
            $oggetto instanceof Segnalazione => [
                NotificationType::NEW_TICKET->value,
                NewSegnalazioneNotification::class,
                NotificationType::UPDATED_TICKET->value,
                UpdatedSegnalazioneNotification::class,
            ],
            $oggetto instanceof Documento => [
                NotificationType::NEW_ARCHIVE_DOCUMENT->value,
                NewDocumentoNotification::class,
                NotificationType::UPDATED_ARCHIVE_DOCUMENT->value,
                UpdatedDocumentoNotification::class,
            ],
            default => throw new \InvalidArgumentException(
                'AvvisaIDestinatari non conosce '.$oggetto::class.
                ': aggiungere la riga qui, non lasciare che l\'avviso sparisca in silenzio.'
            ),
        };
    }

    public function handle(DestinatariDaAvvisare $event): void
    {
        if ($event->anagraficaIds === []) {
            return;
        }

        try {
            [$prefNuovo, $classeNuovo, $prefAggiornato, $classeAggiornato] = $this->mappaturaPer($event->oggetto);

            $aggiornamento = $event->motivo === 'aggiornato';
            // Coda 1251: la conferma chiesta su una comunicazione già in bacheca. Se prima dell'invio lo studio l'ha tolta, o la comunicazione non è più in
            // bacheca, non parte niente.
            $confermaChiestaDopo = $event->motivo === 'da_confermare';
            if ($confermaChiestaDopo && ! AvvisoDellaComunicazioneNuova::laConfermaSiChiede($event->oggetto)) {
                return;
            }

            // La comunicazione nuova che chiede la conferma di lettura: «Comunicazione da confermare» al posto di «Nuova comunicazione», uno dei due.
            if (! $aggiornamento && $event->oggetto instanceof Comunicazione) {
                $prefNuovo = AvvisoDellaComunicazioneNuova::tipo($event->oggetto);
                $classeNuovo = AvvisoDellaComunicazioneNuova::classe($event->oggetto);
            }

            $anagrafiche = $this->filterByNotificationPreference(
                Anagrafica::whereIn('id', $confermaChiestaDopo ? ConfermaChiestaDopo::chiLaRiceveAdesso($event->oggetto, $event->anagraficaIds) : $event->anagraficaIds),
                $aggiornamento ? $prefAggiornato : $prefNuovo
            )->get()->values();

            if ($anagrafiche->isEmpty()) {
                return;
            }

            $classe = $aggiornamento ? $classeAggiornato : $classeNuovo;

            // All'email dell'account di chi ce l'ha, non a quella dell'anagrafica (decisione 1477, `DestinatariDelPortale`).
            Notification::send(
                DestinatariDelPortale::degliAccount($anagrafiche),
                $confermaChiestaDopo ? AvvisoDellaComunicazioneNuova::giaInBacheca($event->oggetto) : new $classe($event->oggetto)
            );

        } catch (\Exception $e) {
            // Stesso trattamento dei listener di creazione: l'avviso non deve far fallire la
            // richiesta che l'ha originato. La differenza è che qui il log dice anche il motivo,
            // perché i motivi hanno cause di guasto diverse.
            Log::error(sprintf(
                'AvvisaIDestinatari (%s, motivo %s) id %s: %s',
                $event->oggetto::class,
                $event->motivo,
                $event->oggetto->id ?? '?',
                $e->getMessage()
            ));
        }
    }
}
