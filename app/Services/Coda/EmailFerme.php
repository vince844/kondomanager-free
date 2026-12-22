<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Coda;

use App\Enums\EventoTipo;
use App\Enums\Permission;
use App\Enums\Role;
use App\Helpers\DateHelper;
use App\Models\Comunicazione;
use App\Models\Condominio;
use App\Models\Documento;
use App\Models\EmailFerma;
use App\Models\Evento;
use App\Models\Gestionale\RegistroInvio;
use App\Models\Segnalazione;
use App\Models\User;
use App\Services\Gestionale\InboxService;
use App\Services\Notifiche\DestinatariNotifica;
use App\Services\RegistroModifiche\RegistroModifiche;
use App\Support\Coda\ClassiInCoda;
use App\Support\PortaleCondomini;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Queue\Jobs\DatabaseJob;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

/**
 * Le email ferme da più di 72 ore: niente si scarta da solo, decide chi lavora.
 *
 * - {@see trattieni()}: l'ascoltatore di `JobProcessing` ({@see \App\Listeners\Coda\TrattieniLeEmailFerme}) copia qui il lavoro di una classe di
 *   {@see ClassiInCoda::TRATTENUTE} più vecchio di 72 ore e lo toglie dalla coda prima che parta; nasce (o si aggiorna) il compito «N email ferme dal …» nel
 *   condominio. Vale per ogni worker: il contenitore, il cron, il pianificatore, il webhook, il pianificatore alle richieste.
 * - {@see elenco()}: le righe per la finestra, una per messaggio (le email del gestionale) o per argomento (gli avvisi del portale), con chi può decidere.
 * - {@see manda()}: il payload torna in coda, intatto, con la chiave `decisione` a `manda`: l'ascoltatore non lo ritrattiene; la lettera ricontrolla le cifre
 *   prima di partire, come sempre. Le non spuntate dello stesso elenco si danno a {@see manda()} come «non mandare»: un gesto solo nel registro delle modifiche.
 * - {@see nonMandare()}: la riga se ne va; le righe del registro degli invii vanno a «non partita» con chi l'ha deciso e quando.
 *
 * Finché nessuno decide non parte niente: la tabella non ha scadenza e nessun lavoro pianificato la svuota.
 */
final class EmailFerme
{
    /** La chiave che «Manda» aggiunge al payload, e il suo valore. */
    public const CHIAVE = 'decisione';

    public const MANDA = 'manda';

    /** Il tipo del compito nell'Action inbox. */
    public const TIPO = 'email_ferme';

    /** Il compito si chiude da solo, quando le email sono decise: «Fatto» e «Non serve» non lo chiudono. */
    public const FRASE_SOLO_RICORDAMELO = 'Il compito si chiude quando le email sono decise: aprilo e scegli quali mandare. Qui puoi solo fartelo ricordare.';

    /** Che cosa è il messaggio, per classe: la prima parola della riga. */
    private const ETICHETTE = [
        \App\Notifications\Gestionale\RicevutaIncassoNotification::class => 'Ricevuta',
        \App\Notifications\Gestionale\LetteraNotification::class => 'Lettera',
        \App\Notifications\Gestionale\FoglioConguaglioNotification::class => 'Foglio di conguaglio',
        \App\Notifications\Gestionale\StampaDelRiportoNotification::class => 'Stampa del riporto',
        \App\Notifications\Gestionale\AvvisoCompensazioneNotification::class => 'Avviso di compensazione',
        \App\Notifications\Assemblee\ConvocazioneDaSpedireNotification::class => 'Promemoria della convocazione da spedire',
        \App\Notifications\Assemblee\PromemoriaDellAssembleaNotification::class => 'Promemoria dell\'assemblea',
        // Le due email del portale sulle assemblee (decisione 1554 (3)): il nome della voce della pagina «Avvisi per email».
        \App\Notifications\Assemblee\AssembleaNelPortaleNotification::class => 'Nuova assemblea nel portale',
        \App\Notifications\Assemblee\VerbalePubblicatoNotification::class => 'Verbale pubblicato',
        \App\Notifications\InviteUserNotification::class => 'Invito',
    ];

    /** Il tipo della lettera, dopo «Lettera di». */
    private const TIPI_DI_LETTERA = ['promemoria' => 'promemoria', 'sollecito' => 'sollecito', 'diffida' => 'diffida', 'messa_in_mora' => 'messa in mora'];

    /** Chi decide, per famiglia: la frase della riga per chi non può. */
    public const CHI_DECIDE = [
        'gestionale' => 'Decide chi accede al gestionale',
        'comunicazioni' => 'Decide chi può pubblicare le comunicazioni',
        'documenti' => 'Decide chi può pubblicare i documenti',
        'segnalazioni' => 'Decide chi può pubblicare le segnalazioni',
        'commenti' => 'Decide chi modera i commenti',
        'allegati' => 'Decide chi modera gli allegati',
        'utenti' => 'Decide chi crea gli utenti',
    ];

    /** La nota della lettera: si ricontrollano le cifre e il termine prima di partire. */
    public const NOTA_LETTERA = 'Prima di partire si ricontrollano le cifre e il termine: se le cifre sono cambiate o il termine è passato, non parte e la riga lo dice.';

    /** Il motivo delle righe del registro degli invii rimaste «in coda» dopo un ripristino: la coda e le email ferme sono azzerate. */
    public const AZZERATA_DAL_RIPRISTINO = 'Non partita: il ripristino ha azzerato la coda. Se serve ancora, mandala di nuovo con «Riprova».';

    /** La riga di un oggetto che non c'è più. */
    public const NON_C_E_PIU = 'Non c\'è più: non parte';

    // ------------------------------------------------------------------
    // Il fermo
    // ------------------------------------------------------------------

    /**
     * Vero se il lavoro va trattenuto: una classe dell'elenco, più vecchia di 72 ore, non già mandata da chi lavora.
     *
     * @param array<string, mixed> $payload
     */
    public static function vaTrattenuto(array $payload, ?int $natoIl): bool
    {
        if (($payload[self::CHIAVE] ?? null) === self::MANDA) {
            return false;
        }
        if (! ClassiInCoda::siTrattiene(is_string($payload['displayName'] ?? null) ? $payload['displayName'] : null)) {
            return false;
        }

        return $natoIl !== null && now()->getTimestamp() - $natoIl > ClassiInCoda::ORE * 3600;
    }

    /** Quando è nato il lavoro: il `createdAt` del payload, o la colonna di `jobs`. */
    public static function natoIl(Job $job): ?int
    {
        $payload = $job->payload();
        if (isset($payload['createdAt']) && is_numeric($payload['createdAt'])) {
            return (int) $payload['createdAt'];
        }
        if ($job instanceof DatabaseJob) {
            $creato = $job->getJobRecord()->created_at ?? null;

            return is_numeric($creato) ? (int) $creato : null;
        }

        return null;
    }

    /** Copia il lavoro in `email_ferme` e lo toglie dalla coda, nella stessa transazione; poi il compito del condominio. */
    public function trattieni(Job $job, int $natoIl): EmailFerma
    {
        $payload = $job->payload();
        $classe = (string) $payload['displayName'];
        $descrizione = $this->descrivi($payload, $classe);

        $riga = DB::transaction(function () use ($job, $classe, $natoIl, $descrizione) {
            $riga = EmailFerma::create([
                'condominio_id' => $descrizione['condominio_id'],
                'classe' => $classe,
                'connessione' => (string) $job->getConnectionName(),
                'coda' => (string) $job->getQueue(),
                'payload' => $job->getRawBody(),
                'accodata_il' => Carbon::createFromTimestamp($natoIl),
                'ferma_dal' => now(),
                'righe_registro' => $descrizione['righe_registro'] ?: null,
                'argomento' => $descrizione['argomento'],
                'destinatari' => $descrizione['destinatari'],
            ]);
            $job->delete();

            return $riga;
        });

        $this->aggiornaIlCompito($riga->condominio_id);

        return $riga;
    }

    // ------------------------------------------------------------------
    // Che cosa dice una riga
    // ------------------------------------------------------------------

    /**
     * Ciò che si sa del messaggio leggendo il payload: il condominio, la riga dell'elenco, quante persone, le righe del registro degli invii. Se l'oggetto del
     * messaggio non c'è più (la comunicazione cancellata nel frattempo), `esiste` è falso.
     *
     * @param array<string, mixed> $payload
     * @return array{condominio_id: ?int, argomento: string, destinatari: ?int, righe_registro: list<int>, esiste: bool, oggetto: ?Model}
     */
    public function descrivi(array $payload, string $classe): array
    {
        $etichetta = self::ETICHETTE[$classe] ?? null;
        $vuoto = ['condominio_id' => null, 'argomento' => $etichetta ?? self::etichettaDellaClasse($classe), 'destinatari' => null, 'righe_registro' => [],
            'esiste' => true, 'oggetto' => null];

        try {
            $comando = self::comando($payload);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            return ['esiste' => false] + $vuoto;
        } catch (\Throwable $e) {
            Log::warning('Email ferma: il payload non si legge', ['classe' => $classe, 'errore' => $e->getMessage()]);

            return $vuoto;
        }

        // Un avviso già diviso per destinatario: la notifica e le persone.
        if ($comando instanceof \Illuminate\Notifications\SendQueuedNotifications) {
            $notifica = $comando->notification;
            $quante = $comando->notifiables instanceof Collection ? $comando->notifiables->count() : count((array) $comando->notifiables);
            $righe = self::righeDelRegistro($notifica);
            if ($righe !== []) {
                return $this->dalRegistro($righe, $etichetta ?? self::etichettaDellaClasse($classe), $quante);
            }
            $oggetto = self::oggettoIn($notifica);

            return $this->dallOggetto($oggetto, $etichetta, $quante) + ['righe_registro' => []];
        }

        // Un ascoltatore: l'evento che porta l'oggetto; le persone si contano come le conterebbe lui, adesso.
        if ($comando instanceof \Illuminate\Events\CallQueuedListener) {
            $evento = collect($comando->data)->first(fn ($v) => is_object($v));
            $oggetto = $evento !== null ? self::oggettoIn($evento) : null;

            return $this->dallOggetto($oggetto, null, $oggetto !== null ? self::personeCheLoVedono($comando->class, $evento, $oggetto) : null) + ['righe_registro' => []];
        }

        return $vuoto;
    }

    /** @param list<int> $righe */
    private function dalRegistro(array $righe, string $etichetta, int $quante): array
    {
        $registro = RegistroInvio::with('anagrafica')->whereIn('id', $righe)->orderBy('id')->get();
        $prima = $registro->first();
        // Una lettera dice che lettera è (promemoria, sollecito, diffida, messa in mora): per chi decide non sono la stessa cosa.
        $lettera = $prima !== null && in_array($prima->tipo, RegistroInvio::TIPI_LETTERE, true);
        if ($lettera) {
            $etichetta = 'Lettera di '.self::TIPI_DI_LETTERA[$prima->tipo];
        }
        $numero = $lettera ? '' : $registro->pluck('numero')->filter()->unique()->implode(', ');
        $persona = $prima?->anagrafica?->nome ?? $prima?->destinatario;
        $argomento = $etichetta.($numero !== '' ? ' n. '.$numero : '').($persona ? ' — '.$persona : '');

        return [
            'condominio_id' => $prima?->condominio_id !== null ? (int) $prima->condominio_id : null,
            'argomento' => Str::limit($argomento, 250, '…'),
            'destinatari' => $quante,
            'righe_registro' => array_values(array_map('intval', $righe)),
            'esiste' => true,
            'oggetto' => null,
        ];
    }

    private function dallOggetto(?Model $oggetto, ?string $etichetta, ?int $quante): array
    {
        if ($oggetto === null) {
            return ['condominio_id' => null, 'argomento' => $etichetta ?? 'Avviso del portale', 'destinatari' => $quante, 'esiste' => true, 'oggetto' => null];
        }
        $nome = self::titoloDi($oggetto);
        $argomento = ($etichetta ?? self::etichettaDelModello($oggetto)).($nome !== '' ? ' «'.$nome.'»' : '');

        return [
            'condominio_id' => self::condominioDi($oggetto),
            'argomento' => Str::limit($argomento, 250, '…'),
            'destinatari' => $quante,
            'esiste' => true,
            'oggetto' => $oggetto,
        ];
    }

    /** Il comando del payload, ricostruito come lo ricostruisce il worker (i modelli si rileggono dal database). */
    private static function comando(array $payload): mixed
    {
        $testo = (string) ($payload['data']['command'] ?? '');
        if ($testo === '') {
            return null;
        }
        if (! str_starts_with($testo, 'O:')) {
            $testo = app('encrypter')->decrypt($testo);
        }

        return unserialize($testo);
    }

    /** @return list<int> */
    private static function righeDelRegistro(object $notifica): array
    {
        if (property_exists($notifica, 'invii') && is_array($notifica->invii)) {
            return array_values(array_map('intval', $notifica->invii));
        }
        if (property_exists($notifica, 'invio') && is_numeric($notifica->invio)) {
            return [(int) $notifica->invio];
        }

        return [];
    }

    /** Il primo modello che l'oggetto porta fra le sue proprietà: la comunicazione, il documento, la segnalazione, il commento, l'allegato. */
    private static function oggettoIn(object $contenitore): ?Model
    {
        foreach (get_object_vars($contenitore) as $valore) {
            if ($valore instanceof Model && ! $valore instanceof User) {
                return $valore;
            }
        }

        return null;
    }

    private static function titoloDi(Model $oggetto): string
    {
        foreach (['subject', 'title', 'name', 'nome', 'oggetto'] as $campo) {
            $valore = $oggetto->getAttribute($campo);
            if (is_string($valore) && trim($valore) !== '') {
                return Str::limit(trim($valore), 120, '…');
            }
        }

        return '';
    }

    private static function etichettaDelModello(Model $oggetto): string
    {
        return match (true) {
            $oggetto instanceof Comunicazione => 'Comunicazione',
            $oggetto instanceof Documento => 'Documento',
            $oggetto instanceof Segnalazione => 'Segnalazione',
            $oggetto instanceof \App\Models\Commento => 'Commento',
            default => 'Avviso del portale',
        };
    }

    private static function etichettaDellaClasse(string $classe): string
    {
        return match (ClassiInCoda::famiglia($classe)) {
            'comunicazioni' => 'Comunicazione',
            'documenti' => 'Documento',
            'segnalazioni' => 'Segnalazione',
            'commenti' => 'Commento',
            'allegati' => 'Allegato',
            'utenti' => 'Invito',
            default => 'Email',
        };
    }

    /** Il condominio dell'oggetto: la sua colonna, o il solo condominio a cui è legato; con più condomini, nessuno (è dello studio). */
    private static function condominioDi(Model $oggetto): ?int
    {
        $diretto = $oggetto->getAttribute('condominio_id');
        if (is_numeric($diretto)) {
            return (int) $diretto;
        }
        if (method_exists($oggetto, 'condomini')) {
            $ids = rescue(fn () => $oggetto->condomini()->pluck('condomini.id')->all(), [], false);

            return count($ids) === 1 ? (int) $ids[0] : null;
        }

        return null;
    }

    /**
     * Le persone a cui l'ascoltatore manderebbe l'avviso se partisse adesso, contate come le conta lui: per i «nuovo» e gli «approvato» la platea del
     * portale con le preferenze e i permessi, tolto l'autore e i doppioni di email; per {@see \App\Listeners\Notifiche\AvvisaIDestinatari} le sole
     * persone dell'evento. Per gli altri ascoltatori (quelli verso lo studio) la platea, come prima.
     */
    private static function personeCheLoVedono(string $ascoltatore, ?object $evento, Model $oggetto): ?int
    {
        if (! ($oggetto instanceof Comunicazione || $oggetto instanceof Documento || $oggetto instanceof Segnalazione)) {
            return null;
        }
        $filtro = new class
        {
            use \App\Traits\FilterByNotificationPreference;
        };
        $nuovo = match (true) {
            $oggetto instanceof Comunicazione => \App\Support\Comunicazioni\AvvisoDellaComunicazioneNuova::tipo($oggetto),
            $oggetto instanceof Documento => \App\Enums\NotificationType::NEW_ARCHIVE_DOCUMENT->value,
            default => \App\Enums\NotificationType::NEW_TICKET->value,
        };
        $aggiornato = match (true) {
            $oggetto instanceof Comunicazione => \App\Enums\NotificationType::UPDATED_COMMUNICATION->value,
            $oggetto instanceof Documento => \App\Enums\NotificationType::UPDATED_ARCHIVE_DOCUMENT->value,
            default => \App\Enums\NotificationType::UPDATED_TICKET->value,
        };

        return rescue(function () use ($ascoltatore, $evento, $oggetto, $filtro, $nuovo, $aggiornato) {
            if ($ascoltatore === \App\Listeners\Notifiche\AvvisaIDestinatari::class && $evento instanceof \App\Events\Notifiche\DestinatariDaAvvisare) {
                if ($evento->anagraficaIds === []) {
                    return 0;
                }
                if ($evento->motivo === 'da_confermare' && ! \App\Support\Comunicazioni\AvvisoDellaComunicazioneNuova::laConfermaSiChiede($oggetto)) {
                    return 0;
                }

                $ids = $evento->motivo === 'da_confermare' ? \App\Support\Comunicazioni\ConfermaChiestaDopo::chiLaRiceveAdesso($oggetto, $evento->anagraficaIds) : $evento->anagraficaIds;

                return $filtro->filterByNotificationPreference(\App\Models\Anagrafica::whereIn('id', $ids),
                    $evento->motivo === 'aggiornato' ? $aggiornato : $nuovo)->get()->unique('email')->count();
            }
            $platea = \App\Events\Comunicazioni\NotifyUserOfCreatedComunicazione::soloDiAllora($evento, app(DestinatariNotifica::class)->perModello($oggetto));
            if (! str_contains($ascoltatore, 'NotificationToUser')) {
                return $platea->count();
            }
            if ($platea->isEmpty()) {
                return 0;
            }
            $creatore = $oggetto->getAttribute('created_by');

            return $filtro->filterByNotificationPreference(\App\Models\Anagrafica::whereIn('id', $platea), $nuovo)->get()
                ->reject(fn ($a) => $creatore !== null && (int) $a->user_id === (int) $creatore)
                ->unique('email')->count();
        }, null, false);
    }

    /** La famiglia di chi decide: quella della classe; per l'ascoltatore che avvisa i destinatari, quella del suo oggetto. */
    private function famigliaDi(EmailFerma $riga, ?Model $oggetto): string
    {
        $famiglia = ClassiInCoda::famiglia($riga->classe) ?? 'gestionale';
        if ($famiglia !== 'portale') {
            return $famiglia;
        }

        return match (true) {
            $oggetto instanceof Documento => 'documenti',
            $oggetto instanceof Segnalazione => 'segnalazioni',
            default => 'comunicazioni',
        };
    }

    // ------------------------------------------------------------------
    // Chi decide
    // ------------------------------------------------------------------

    /** Chi può mandare quel tipo di email: l'amministratore sempre; per le altre famiglie il permesso di pubblicarle o di moderarle. */
    public static function puoDecidere(User $utente, string $famiglia): bool
    {
        if (rescue(fn () => $utente->hasRole(Role::AMMINISTRATORE->value), false, false)) {
            return true;
        }
        $ha = fn (Permission ...$permessi) => collect($permessi)->contains(fn (Permission $p) => (bool) rescue(fn () => $utente->checkPermissionTo($p->value), false, false));

        return match ($famiglia) {
            'gestionale' => $ha(Permission::ACCESS_ADMIN_PANEL) || rescue(fn () => $utente->hasRole(Role::COLLABORATORE->value), false, false),
            'comunicazioni' => $ha(Permission::PUBLISH_COMUNICAZIONI),
            'documenti' => $ha(Permission::PUBLISH_ARCHIVE_DOCUMENTS),
            'segnalazioni' => $ha(Permission::PUBLISH_SEGNALAZIONI),
            'commenti' => $ha(Permission::APPROVE_COMMENTS_COMUNICAZIONI, Permission::APPROVE_COMMENTS_SEGNALAZIONI),
            'allegati' => $ha(Permission::APPROVE_ATTACHMENTS_COMUNICAZIONI, Permission::APPROVE_ATTACHMENTS_SEGNALAZIONI),
            'utenti' => $ha(Permission::CREATE_USERS),
            default => false,
        };
    }

    // ------------------------------------------------------------------
    // L'elenco
    // ------------------------------------------------------------------

    /**
     * Le righe della finestra, per chi guarda: una per messaggio (le email del gestionale e l'invito), una per argomento (gli avvisi del portale: le copie
     * già divise per destinatario si raccolgono sotto lo stesso argomento). Le persone di un ascoltatore si contano adesso, come le conterebbe lui partendo.
     *
     * @return array{righe: list<array<string, mixed>>, puo_decidere: bool, totale: int}
     */
    public function elenco(User $utente, ?int $condominioId = null, bool $soloSenzaCondominio = false): array
    {
        $query = EmailFerma::query()->with('condominio:id,nome')->orderBy('accodata_il')->orderBy('id');
        if ($condominioId !== null) {
            $query->where('condominio_id', $condominioId);
        } elseif ($soloSenzaCondominio) {
            $query->whereNull('condominio_id');
        }

        $gruppi = [];
        foreach ($query->get() as $riga) {
            $famigliaDellaClasse = ClassiInCoda::famiglia($riga->classe) ?? 'gestionale';
            $ascoltatore = ClassiInCoda::eUnAscoltatore($riga->classe);
            $portale = ! in_array($famigliaDellaClasse, ['gestionale', 'utenti'], true);

            // Il payload si apre solo dove serve: le persone di un ascoltatore si contano adesso; e si guarda se l'oggetto c'è ancora.
            $oggetto = null;
            $esiste = true;
            $destinatari = $riga->destinatari;
            $argomento = $riga->argomento;
            if ($ascoltatore || $argomento === null || $portale) {
                $descrizione = $this->descrivi((array) json_decode($riga->payload, true), $riga->classe);
                $esiste = $descrizione['esiste'];
                $oggetto = $descrizione['oggetto'];
                $argomento ??= $descrizione['argomento'];
                if ($ascoltatore) {
                    $destinatari = $descrizione['destinatari'];
                }
            }
            $famiglia = $this->famigliaDi($riga, $oggetto);

            $chiave = $portale
                ? 'argomento:'.($riga->condominio_id ?? '-').':'.$famiglia.':'.($oggetto !== null ? $oggetto::class.'#'.$oggetto->getKey() : $argomento)
                : 'messaggio:'.$riga->id;

            if (! isset($gruppi[$chiave])) {
                $puo = self::puoDecidere($utente, $famiglia);
                // A portale spento nessuna email esce verso i condòmini: la riga non ha la casella, e «Non mandare» la toglie con le altre.
                $spenta = self::fermaDalPortale($famiglia);
                $gruppi[$chiave] = [
                    'chiave' => $chiave,
                    'ids' => [],
                    'famiglia' => $famiglia,
                    'argomento' => $esiste ? (string) $argomento : (string) $argomento.' — '.self::NON_C_E_PIU,
                    'destinatari' => 0,
                    'a_chi_la_vede_oggi' => $ascoltatore,
                    'condominio' => $riga->condominio ? ['id' => (int) $riga->condominio->id, 'nome' => (string) $riga->condominio->nome] : null,
                    'accodata_il' => $riga->accodata_il?->toIso8601String(),
                    'ferma_dal' => $riga->ferma_dal?->toIso8601String(),
                    'righe_registro' => [],
                    'esiste' => $esiste,
                    // Una riga che non c'è più non ha la casella: «Non mandare» la toglie con le altre.
                    'puo_decidere' => $puo,
                    'si_puo_mandare' => $puo && $esiste && ! $spenta,
                    'non_parte' => $spenta ? PortaleCondomini::AVVISO_FERMO_SPENTO : null,
                    'chi_decide' => $puo ? null : (self::CHI_DECIDE[$famiglia] ?? null),
                    'nota' => $riga->classe === \App\Notifications\Gestionale\LetteraNotification::class ? self::NOTA_LETTERA : null,
                ];
            }
            $gruppi[$chiave]['ids'][] = (int) $riga->id;
            $gruppi[$chiave]['righe_registro'] = array_values(array_unique([...$gruppi[$chiave]['righe_registro'], ...((array) $riga->righe_registro)]));
            $gruppi[$chiave]['destinatari'] = $ascoltatore ? ($destinatari ?? 0) : $gruppi[$chiave]['destinatari'] + ($destinatari ?? 1);
        }

        $righe = array_values($gruppi);
        $importi = self::importiDelRegistro(array_merge(...array_map(fn ($r) => $r['righe_registro'], $righe ?: [['righe_registro' => []]])));
        foreach ($righe as $i => $r) {
            $suoi = array_intersect_key($importi, array_flip($r['righe_registro']));
            // Un documento a due indirizzi conta una volta: per documento, non per riga.
            $righe[$i]['importo'] = $suoi === [] ? null : (int) array_sum(array_column(array_values(array_column($suoi, null, 'documento')), 'importo'));
        }

        return [
            'righe' => $righe,
            'puo_decidere' => collect($righe)->contains(fn ($r) => $r['puo_decidere']),
            'totale' => array_sum(array_map(fn ($r) => count($r['ids']), $righe)),
        ];
    }

    /**
     * L'importo in centesimi che il messaggio porta, letto da ciò che è già scritto, all'apertura dell'elenco: per la ricevuta quanto è entrato in cassa con
     * l'incasso (le righe in dare con la cassa, come l'elenco delle ricevute), per la lettera il totale chiesto, per l'avviso di compensazione il suo importo.
     * Chiave: la riga del registro. Più righe dello stesso documento (una ricevuta a due indirizzi) danno lo stesso valore, contato una volta.
     *
     * @param list<int> $righe
     * @return array<int, array{documento: string, importo: int}>
     */
    private static function importiDelRegistro(array $righe): array
    {
        if ($righe === []) {
            return [];
        }
        $registro = RegistroInvio::query()->whereIn('id', array_values(array_unique($righe)))->get(['id', 'tipo', 'documentabile_type', 'documentabile_id', 'dati']);
        $incassi = $registro->where('tipo', RegistroInvio::TIPO_RICEVUTA)->where('documentabile_type', \App\Models\Gestionale\ScritturaContabile::class)
            ->pluck('documentabile_id')->unique()->values()->all();
        $inCassa = $incassi === [] ? collect() : DB::table('righe_scritture')->whereIn('scrittura_id', $incassi)->where('tipo_riga', 'dare')->whereNotNull('cassa_id')
            ->groupBy('scrittura_id')->selectRaw('scrittura_id, SUM(importo) as importo')->pluck('importo', 'scrittura_id');

        $esito = [];
        foreach ($registro as $r) {
            $dati = (array) $r->dati;
            $importo = match (true) {
                $r->tipo === RegistroInvio::TIPO_RICEVUTA => $inCassa[$r->documentabile_id] ?? null,
                in_array($r->tipo, RegistroInvio::TIPI_LETTERE, true) => $dati['totale'] ?? null,
                $r->tipo === RegistroInvio::TIPO_AVVISO_COMPENSAZIONE => $dati['importo'] ?? null,
                default => null,
            };
            if (is_numeric($importo)) {
                $documento = $r->tipo.':'.($dati['lettera'] ?? $dati['avviso'] ?? $r->documentabile_id ?? $r->id);
                $esito[(int) $r->id] = ['documento' => $documento, 'importo' => (int) $importo];
            }
        }

        return $esito;
    }

    /**
     * Le righe del registro degli invii che sono ferme: per le schermate che oggi dicono «in coda da più di un'ora». Id della riga del registro => da quando,
     * e il collegamento al compito.
     *
     * @param list<int> $righe
     * @return array<int, array{ferma_dal: ?string, accodata_il: ?string, compito_url: ?string}>
     */
    public static function righeDelRegistroFerme(array $righe): array
    {
        if ($righe === []) {
            return [];
        }
        $esito = [];
        foreach (EmailFerma::query()->whereNotNull('righe_registro')->get(['id', 'condominio_id', 'righe_registro', 'accodata_il', 'ferma_dal']) as $ferma) {
            foreach (array_intersect(array_map('intval', (array) $ferma->righe_registro), $righe) as $id) {
                $esito[(int) $id] = [
                    'ferma_dal' => $ferma->ferma_dal?->toIso8601String(),
                    'accodata_il' => $ferma->accodata_il?->toIso8601String(),
                    'compito_url' => $ferma->condominio_id !== null
                        ? route('admin.inbox', ['condominio_id' => $ferma->condominio_id, 'email_ferme' => $ferma->condominio_id], false)
                        : route('admin.inbox', ['email_ferme' => 'studio'], false),
                ];
            }
        }

        return $esito;
    }

    // ------------------------------------------------------------------
    // Decidere
    // ------------------------------------------------------------------

    /** Vero per una famiglia di avvisi verso i condòmini (il portale, gli inviti) quando il portale è spento. */
    public static function fermaDalPortale(string $famiglia): bool
    {
        return $famiglia !== 'gestionale' && PortaleCondomini::spento();
    }

    /**
     * Le righe, fra quelle chieste, che a portale spento non partono: «Manda» le rifiuta (422), «Non mandare» no.
     *
     * @param list<int> $ids
     * @return list<int>
     */
    public function fermeDalPortale(array $ids): array
    {
        if ($ids === [] || PortaleCondomini::acceso()) {
            return [];
        }

        return EmailFerma::query()->whereIn('id', $ids)->get(['id', 'classe'])
            ->filter(fn (EmailFerma $r) => self::fermaDalPortale(ClassiInCoda::famiglia($r->classe) ?? 'gestionale'))
            ->map(fn (EmailFerma $r) => (int) $r->id)->values()->all();
    }

    /**
     * Le righe che l'utente non può decidere, fra quelle chieste: per il 403 per riga. Una riga che non c'è più (già decisa da un altro) non conta.
     *
     * @param list<int> $ids
     * @return list<int>
     */
    public function nonSue(User $utente, array $ids): array
    {
        $no = [];
        foreach (EmailFerma::query()->whereIn('id', $ids)->get() as $riga) {
            $oggetto = ClassiInCoda::famiglia($riga->classe) === 'portale'
                ? $this->descrivi((array) json_decode($riga->payload, true), $riga->classe)['oggetto']
                : null;
            if (! self::puoDecidere($utente, $this->famigliaDi($riga, $oggetto))) {
                $no[] = (int) $riga->id;
            }
        }

        return $no;
    }

    /**
     * «Manda le spuntate»: ogni payload torna in coda con la chiave {@see CHIAVE} a {@see MANDA}; le righe in `$nonMandare` (le non spuntate dello stesso
     * elenco) se ne vanno come da {@see nonMandare()}. Una riga per condominio nel registro delle modifiche: «Email ferme: 3 mandate, 1 non mandata».
     *
     * @param list<int> $ids
     * @param list<int> $nonMandare
     * @return array{mandate: int, non_mandate: int}
     */
    public function manda(array $ids, User $chi, array $nonMandare = []): array
    {
        $nonMandare = array_values(array_diff($nonMandare, $ids));
        $conti = [];
        // La coda passata a `sync` dopo il fermo: nessun worker prenderebbe un lavoro rimesso sul database, quindi parte qui, dopo la transazione.
        $subito = [];
        $sync = config('queue.default') === 'sync';

        DB::transaction(function () use ($ids, $nonMandare, $chi, &$conti, &$subito, $sync) {
            foreach (EmailFerma::query()->whereIn('id', $ids)->lockForUpdate()->get() as $riga) {
                $payload = (array) json_decode($riga->payload, true);
                $payload[self::CHIAVE] = self::MANDA;
                $coda = $riga->coda !== '' ? $riga->coda : null;
                if ($sync && $riga->connessione !== 'sync') {
                    $subito[] = [(string) json_encode($payload), $coda];
                } else {
                    Queue::connection($riga->connessione)->pushRaw((string) json_encode($payload), $coda);
                }
                $riga->delete();
                $conti[$riga->condominio_id ?? 0]['mandate'] = ($conti[$riga->condominio_id ?? 0]['mandate'] ?? 0) + 1;
            }
            foreach ($this->togli($nonMandare, $chi) as $condominio => $quante) {
                $conti[$condominio]['non_mandate'] = ($conti[$condominio]['non_mandate'] ?? 0) + $quante;
            }
            $this->scriviNelRegistro($conti);
        });

        foreach ($subito as [$corpo, $coda]) {
            $lavoro = new \Illuminate\Queue\Jobs\SyncJob(app(), $corpo, 'sync', (string) ($coda ?? 'default'));
            try {
                $lavoro->fire();
            } catch (\Throwable $e) {
                // Come la coda `sync`: il lavoro fallito chiama il suo `failed()`, che porta la riga del registro a «non partita».
                report($e);
                rescue(fn () => $lavoro->fail($e), null, false);
            }
        }

        foreach (array_keys($conti) as $condominio) {
            $this->aggiornaIlCompito($condominio === 0 ? null : (int) $condominio);
        }

        return [
            'mandate' => array_sum(array_column($conti, 'mandate')),
            'non_mandate' => array_sum(array_column($conti, 'non_mandate')),
        ];
    }

    /**
     * «Non mandare»: le righe se ne vanno; le righe del registro degli invii ancora «in coda» vanno a «non partita» con chi l'ha deciso e quando.
     *
     * @param list<int> $ids
     * @return array{mandate: int, non_mandate: int}
     */
    public function nonMandare(array $ids, User $chi): array
    {
        $conti = [];
        DB::transaction(function () use ($ids, $chi, &$conti) {
            foreach ($this->togli($ids, $chi) as $condominio => $quante) {
                $conti[$condominio]['non_mandate'] = $quante;
            }
            $this->scriviNelRegistro($conti);
        });
        foreach (array_keys($conti) as $condominio) {
            $this->aggiornaIlCompito($condominio === 0 ? null : (int) $condominio);
        }

        return ['mandate' => 0, 'non_mandate' => array_sum(array_column($conti, 'non_mandate'))];
    }

    /** Il motivo scritto sulle righe del registro degli invii di un'email non mandata. */
    public static function motivo(User $chi, ?Carbon $quando = null): string
    {
        return 'Non mandata: deciso da '.trim((string) $chi->name).' il '.DateHelper::adessoComeSiLegge()->format('d/m/Y');
    }

    /**
     * @param list<int> $ids
     * @return array<int, int> condominio (0 senza) => quante
     */
    private function togli(array $ids, User $chi): array
    {
        $conti = [];
        foreach (EmailFerma::query()->whereIn('id', $ids)->lockForUpdate()->get() as $riga) {
            $registro = array_map('intval', (array) $riga->righe_registro);
            if ($registro !== []) {
                RegistroInvio::whereIn('id', $registro)->where('stato', RegistroInvio::STATO_IN_CODA)->update([
                    'stato' => RegistroInvio::STATO_NON_PARTITA,
                    'errore' => self::motivo($chi),
                ]);
            }
            $riga->delete();
            $conti[$riga->condominio_id ?? 0] = ($conti[$riga->condominio_id ?? 0] ?? 0) + 1;
        }

        return $conti;
    }

    /** @param array<int, array{mandate?: int, non_mandate?: int}> $conti */
    private function scriviNelRegistro(array $conti): void
    {
        foreach ($conti as $condominio => $quante) {
            $mandate = (int) ($quante['mandate'] ?? 0);
            $nonMandate = (int) ($quante['non_mandate'] ?? 0);
            if ($mandate + $nonMandate === 0) {
                continue;
            }
            $parti = array_filter([
                $mandate > 0 ? $mandate.($mandate === 1 ? ' mandata' : ' mandate') : null,
                $nonMandate > 0 ? $nonMandate.($nonMandate === 1 ? ' non mandata' : ' non mandate') : null,
            ]);
            $nome = $condominio > 0 ? (string) Condominio::whereKey($condominio)->value('nome') : '';
            RegistroModifiche::scrivi([
                'area' => $condominio > 0 ? 'condominio' : 'impostazioni',
                'oggetto_tipo' => 'email_ferme',
                'oggetto_id' => null,
                'oggetto_nome' => 'Email ferme',
                'azione' => 'gesto',
                'riepilogo' => 'Email ferme: '.implode(', ', $parti),
                'condomini' => $condominio > 0 ? [$condominio => $nome] : [],
            ]);
        }
    }

    /**
     * Dopo un ripristino (la coda e `email_ferme` azzerate): i compiti «N email ferme» ancora aperti si chiudono, e le righe del registro degli invii rimaste
     * «in coda» vanno a «non partita» con il motivo: il loro lavoro non c'è più, e senza questo resterebbero «in coda» per sempre.
     */
    public static function dopoIlRipristino(): void
    {
        foreach (Evento::query()->compitiNonChiusi()->where('tipo', self::TIPO)->get() as $compito) {
            $meta = (array) $compito->meta;
            $meta['chiuso_dal_programma'] = true;
            $compito->forceFill(['is_completed' => true, 'completed_at' => now(), 'meta' => $meta])->save();
        }
        RegistroInvio::query()->where('stato', RegistroInvio::STATO_IN_CODA)->where('canale', RegistroInvio::CANALE_EMAIL)
            ->update(['stato' => RegistroInvio::STATO_NON_PARTITA, 'errore' => self::AZZERATA_DAL_RIPRISTINO]);
        InboxService::clearAdminCache();
    }

    // ------------------------------------------------------------------
    // Il compito
    // ------------------------------------------------------------------

    /**
     * Il compito «N email ferme dal …» del condominio (o dello studio, senza condominio): nasce alla prima, si aggiorna, non si duplica; si chiude da solo
     * quando l'elenco del condominio è vuoto.
     */
    public function aggiornaIlCompito(?int $condominioId): ?Evento
    {
        $righe = EmailFerma::query()->when($condominioId !== null, fn ($q) => $q->where('condominio_id', $condominioId), fn ($q) => $q->whereNull('condominio_id'));
        $quante = (clone $righe)->count();
        $dal = (clone $righe)->min('accodata_il');

        $compito = Evento::query()->compitiNonChiusi()
            ->where('tipo', self::TIPO)
            ->when($condominioId !== null,
                fn ($q) => $q->whereHas('condomini', fn ($c) => $c->where('condomini.id', $condominioId)),
                fn ($q) => $q->whereDoesntHave('condomini'))
            ->latest('id')
            ->first();

        if ($quante === 0) {
            if ($compito !== null) {
                $meta = (array) $compito->meta;
                $meta['chiuso_dal_programma'] = true;
                $compito->forceFill(['is_completed' => true, 'completed_at' => now(), 'meta' => $meta])->save();
                InboxService::clearAdminCache();
            }

            return $compito;
        }

        // Il giorno del compito è quello dell'email più vecchia, come nel titolo: la riga dell'Inbox dice «dal» lo stesso giorno.
        $dalComeSiLegge = DateHelper::comeSiLegge(Carbon::parse($dal));
        $giorno = $dalComeSiLegge->format('d/m');
        $titolo = $quante === 1 ? "1 email ferma dal {$giorno}" : "{$quante} email ferme dal {$giorno}";
        $descrizione = 'In attesa da più di '.ClassiInCoda::ORE.' ore: non partono finché non scegli quali mandare.';
        // L'Action inbox con la finestra aperta, da qualunque pagina si prema il compito (anche la dashboard del condominio).
        $indirizzo = $condominioId !== null
            ? route('admin.inbox', ['condominio_id' => $condominioId, 'email_ferme' => $condominioId], false)
            : route('admin.inbox', ['email_ferme' => 'studio'], false);

        if ($compito !== null) {
            $meta = (array) $compito->meta;
            $meta['quante'] = $quante;
            $compito->forceFill(['title' => $titolo, 'description' => $descrizione, 'meta' => $meta,
                'start_time' => $dalComeSiLegge, 'end_time' => $dalComeSiLegge->copy()->addHour()])->save();
            InboxService::clearAdminCache();

            return $compito;
        }

        return InboxService::createTask(
            tipo: EventoTipo::EMAIL_FERME,
            title: $titolo,
            description: $descrizione,
            scadenza: $dalComeSiLegge,
            createdByUserId: null,
            condominioId: $condominioId,
            context: ['email_ferme' => true, 'condominio_id' => $condominioId],
            actionUrl: $indirizzo,
            extraMeta: ['quante' => $quante],
        );
    }
}
