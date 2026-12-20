<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Coda;

use App\Listeners;
use App\Notifications;

/**
 * Le classi che passano dalla coda, in due elenchi: quelle che portano un'email e **si trattengono** dopo 72 ore di attesa ({@see TRATTENUTE}, con la famiglia
 * che dice chi decide), e quelle che **girano sempre**, anche vecchie ({@see MAI_TRATTENUTE}, con la ragione).
 *
 * L'elenco è al contrario: si trattiene solo ciò che è in {@see TRATTENUTE}. Una classe che non è in nessuno dei due (di un plugin, o nuova) parte come prima.
 * Una prova della suite (`tests/Feature/Coda/ClassiInCodaTest.php`) pretende che ogni classe `ShouldQueue` di `app/` sia in uno dei due: una classe nuova non
 * nasce senza che qualcuno scelga.
 *
 * Le famiglie ({@see \App\Services\Coda\EmailFerme::puoDecidere()}):
 * - `gestionale`: ricevute, lettere, fogli di conguaglio, avvisi di compensazione, i messaggi delle assemblee; decide chi ha il pannello;
 * - `comunicazioni`, `documenti`, `segnalazioni`: gli avvisi del portale; decide chi può pubblicare quel contenuto;
 * - `commenti`, `allegati`: decide chi li modera;
 * - `utenti`: l'invito; decide chi crea gli utenti.
 */
final class ClassiInCoda
{
    /** @var array<class-string, string> classe => famiglia */
    public const TRATTENUTE = [
        // Le email del gestionale, una per destinatario, con le righe del registro degli invii.
        Notifications\Gestionale\RicevutaIncassoNotification::class => 'gestionale',
        Notifications\Gestionale\LetteraNotification::class => 'gestionale',
        Notifications\Gestionale\FoglioConguaglioNotification::class => 'gestionale',
        Notifications\Gestionale\StampaDelRiportoNotification::class => 'gestionale',
        Notifications\Gestionale\AvvisoCompensazioneNotification::class => 'gestionale',
        // Le assemblee: il promemoria a chi prepara la convocazione e quello della seconda data. Le convocazioni vere (PEC, lettere) non passano dalla coda.
        Notifications\Assemblee\ConvocazioneDaSpedireNotification::class => 'gestionale',
        Notifications\Assemblee\PromemoriaDellAssembleaNotification::class => 'gestionale',
        // Le due email del portale sulle assemblee (decisione 1554 (3)): «Nuova assemblea nel portale» e «Verbale pubblicato». Decide chi ha il pannello,
        // come per gli altri messaggi delle assemblee; a portale spento non partono comunque (lo rilegge la notifica quando la coda la manda).
        Notifications\Assemblee\AssembleaNelPortaleNotification::class => 'gestionale',
        Notifications\Assemblee\VerbalePubblicatoNotification::class => 'gestionale',
        // L'invito a un utente.
        Notifications\InviteUserNotification::class => 'utenti',
        // Gli ascoltatori del portale: calcolano i destinatari quando girano e accodano gli avvisi.
        Listeners\Comunicazioni\SendApprovedComunicazioneNotificationToUser::class => 'comunicazioni',
        Listeners\Comunicazioni\SendNewComunicazioneNotificationToAdmin::class => 'comunicazioni',
        Listeners\Comunicazioni\SendNewComunicazioneNotificationToUser::class => 'comunicazioni',
        Listeners\Documenti\SendApprovedDocumentoNotificationToUser::class => 'documenti',
        Listeners\Documenti\SendNewDocumentoNotificationToAdmin::class => 'documenti',
        Listeners\Documenti\SendNewDocumentoNotificationToUser::class => 'documenti',
        Listeners\Segnalazioni\SendApprovedSegnalazioneNotificationToUser::class => 'segnalazioni',
        Listeners\Segnalazioni\SendNewSegnalazioneNotificationToAdmin::class => 'segnalazioni',
        Listeners\Segnalazioni\SendNewSegnalazioneNotificationToUser::class => 'segnalazioni',
        Listeners\Notifiche\AvvisaIDestinatari::class => 'portale',
        // Gli avvisi del portale, già divisi per destinatario.
        Notifications\Comunicazioni\ApproveComunicazioneNotification::class => 'comunicazioni',
        Notifications\Comunicazioni\ApprovedComunicazioneNotification::class => 'comunicazioni',
        Notifications\Comunicazioni\ComunicazioneProgrammataPubblicataNotification::class => 'comunicazioni',
        Notifications\Comunicazioni\ComunicazioneDaConfermareNotification::class => 'comunicazioni',
        Notifications\Comunicazioni\NewComunicazioneNotification::class => 'comunicazioni',
        Notifications\Comunicazioni\UpdatedComunicazioneNotification::class => 'comunicazioni',
        Notifications\Documenti\ApproveDocumentoNotification::class => 'documenti',
        Notifications\Documenti\ApprovedDocumentoNotification::class => 'documenti',
        Notifications\Documenti\NewDocumentoNotification::class => 'documenti',
        Notifications\Documenti\UpdatedDocumentoNotification::class => 'documenti',
        Notifications\Segnalazioni\ApproveSegnalazioneNotification::class => 'segnalazioni',
        Notifications\Segnalazioni\ApprovedSegnalazioneNotification::class => 'segnalazioni',
        Notifications\Segnalazioni\NewSegnalazioneNotification::class => 'segnalazioni',
        Notifications\Segnalazioni\SegnalazioneAssegnataNotification::class => 'segnalazioni',
        Notifications\Segnalazioni\SegnalazioneNonPiuAssegnataNotification::class => 'segnalazioni',
        Notifications\Segnalazioni\SegnalazioneResaPubblicaNotification::class => 'segnalazioni',
        Notifications\Segnalazioni\UpdatedSegnalazioneNotification::class => 'segnalazioni',
        Notifications\Commenti\CommentoApprovatoNotification::class => 'commenti',
        Notifications\Commenti\CommentoEliminatoNotification::class => 'commenti',
        Notifications\Commenti\CommentoInAttesaNotification::class => 'commenti',
        Notifications\Commenti\CommentoModificatoInAttesaNotification::class => 'commenti',
        Notifications\Commenti\CommentoNascostoNotification::class => 'commenti',
        Notifications\Commenti\NuovoCommentoNotification::class => 'commenti',
        Notifications\Allegati\AllegatiComunicazioneNotification::class => 'allegati',
        Notifications\Allegati\AllegatoApprovatoNotification::class => 'allegati',
        Notifications\Allegati\AllegatoEliminatoNotification::class => 'allegati',
        Notifications\Allegati\AllegatoInAttesaNotification::class => 'allegati',
        Notifications\Allegati\NuovoAllegatoNotification::class => 'allegati',
    ];

    /** @var array<class-string, string> classe => perché gira sempre */
    public const MAI_TRATTENUTE = [
        Listeners\Gestionale\AggiornaScadenziarioCondomino::class => 'lo scadenziario: gira sempre, in ordine',
        Listeners\Gestionale\CompletaEventoScadenziario::class => 'lo scadenziario: gira sempre, in ordine',
        Listeners\Gestionale\SyncF24WithPagamento::class => 'i promemoria delle ritenute: girano sempre, in ordine',
        Listeners\Gestionale\SyncScadenziarioWithFattura::class => 'lo scadenziario: gira sempre, in ordine',
        Listeners\Gestionale\SyncScadenziarioWithPagamento::class => 'lo scadenziario: gira sempre, in ordine',
        Listeners\Gestionale\SyncScadenziarioWithPianoRate::class => 'l\'emissione e il controllo degli incassi: girano sempre, in ordine',
        // Un accesso sospetto si dice anche tardi: se aspettasse, chi è entrato potrebbe fermarlo togliendo la spunta.
        Notifications\Users\AvvisoDiSicurezzaNotification::class => 'l\'avviso di sicurezza: parte comunque, con la data dell\'accesso',
    ];

    /** Le ore oltre le quali un'email in attesa si trattiene. */
    public const ORE = 72;

    public static function siTrattiene(?string $classe): bool
    {
        return $classe !== null && isset(self::TRATTENUTE[$classe]);
    }

    public static function famiglia(string $classe): ?string
    {
        return self::TRATTENUTE[$classe] ?? null;
    }

    /** Un ascoltatore (un lavoro per evento, i destinatari si calcolano quando gira) o un avviso già diviso per destinatario. */
    public static function eUnAscoltatore(string $classe): bool
    {
        return str_starts_with($classe, 'App\\Listeners\\');
    }
}
