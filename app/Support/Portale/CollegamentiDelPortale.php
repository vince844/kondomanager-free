<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Portale;

use App\Models\CategoriaDocumento;
use App\Models\Comunicazione;
use App\Models\Documento;
use App\Models\Evento;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;

/**
 * I collegamenti del portale alle pagine dei moduli del condòmino che non si raggiungevano (1.13.0-beta.5, tappa 16, 19/12/2026): «Modifica» di una
 * comunicazione, «Carica documento» e «Modifica» di un documento, «Modifica» di un evento. Come «Nuova comunicazione» e «Nuovo evento»
 * (`nuova_href`) e «Modifica» della segnalazione (`modifica_href`), l'indirizzo arriva **solo** a chi la pagina la può aprire, con la regola che
 * il controller applica quando la pagina si apre; a chi non può arriva `null` e il pulsante non c'è. Mai un pulsante che porta a un 403.
 *
 * - **Modifica comunicazione** (`Comunicazioni\Utenti\ComunicazioneController::edit`): `ComunicazionePolicy::update`, cioè «Modifica comunicazioni»
 *   nel perimetro della persona, o «Modifica proprie comunicazioni» se l'ha scritta lei.
 * - **Carica documento** (`Documenti\Utenti\DocumentoController::create`): `DocumentoPolicy::create`, cioè «Crea documenti archivio». Dalla cartella
 *   l'indirizzo porta la cartella (`?categoria=`), che il modulo sceglie già; dalla pagina dei documenti nessuna, e il modulo chiede di sceglierla.
 *   Senza nessuna cartella nello studio l'indirizzo non c'è: il modulo ne vuole almeno una e non si potrebbe salvare.
 * - **Modifica documento** (`DocumentoController::edit`): `DocumentoPolicy::update` («Modifica documenti archivio» nel perimetro, o «Modifica propri
 *   documenti archivio» se l'ha caricato lei), e solo un documento dell'archivio (`documentable_type` vuoto), come `soloDellArchivio()`.
 * - **Modifica evento** (`Eventi\Utenti\EventoController::edit`): `EventoPolicy::sposta`, cioè `update` («Modifica scadenza in agenda» nel
 *   perimetro, o «Modifica proprie scadenze in agenda» se l'ha scritta lei) e solo per una data scritta da una persona: la rata viene dal piano
 *   rate e la seduta dall'assemblea, e si cambiano là, anche per chi ha il pannello. Una data che si ripete ha due indirizzi, come nello studio
 *   (`FinestraSerieEvento.vue`, decisione 935): «Solo quella di …» (`mode=only_this` con la data della ripetizione, {@see indirizzoDellaData()}) e
 *   «Tutta la serie» (`mode=all`, {@see indirizzoDellaSerie()}); la scheda dell'agenda chiede quale prima di aprire il modulo (scelta di Vincenzo
 *   del 19/12/2026; prima si apriva sempre la serie).
 *
 * I moduli della comunicazione, dell'evento e del nuovo documento leggono i palazzi dall'anagrafica della persona (`HasAnagrafica::getUserAnagrafica()`)
 * e senza anagrafica rispondono 403: lì l'indirizzo non c'è ({@see conAnagrafica()}). Il modulo di modifica del documento non la chiede.
 *
 * Un permesso senza la sua riga nel database (un'installazione prima del seeder dei ruoli) fa lanciare la policy: lì il controller cadrebbe, quindi
 * l'indirizzo non c'è ({@see puo()}), come in `RegoleCommenti::haPermesso()`.
 */
final class CollegamentiDelPortale
{
    /** La policy, come la chiede il controller; un permesso che nel database non c'è è un «no». */
    public static function puo(User $user, string $azione, mixed $oggetto): bool
    {
        try {
            return Gate::forUser($user)->allows($azione, $oggetto);
        } catch (PermissionDoesNotExist) {
            return false;
        }
    }

    /** Come `getUserAnagrafica()` nei controller del condòmino: senza anagrafica il modulo risponde 403. */
    private static function conAnagrafica(User $user): bool
    {
        return $user->anagrafica !== null;
    }

    /**
     * «Nuova comunicazione» della bacheca e «Nuovo evento» dell'agenda (`nuova_href`), con la stessa regola dei collegamenti qui sopra: c'erano già
     * con la sola policy, allineati qui il 19/12/2026 (anagrafica e permesso mancante nel database).
     */
    public static function nuovaComunicazione(User $user): ?string
    {
        return self::conAnagrafica($user) && self::puo($user, 'create', Comunicazione::class) ? route('user.comunicazioni.create') : null;
    }

    public static function nuovoEvento(User $user): ?string
    {
        return self::conAnagrafica($user) && self::puo($user, 'create', Evento::class) ? route('user.eventi.create') : null;
    }

    public static function modificaComunicazione(User $user, Comunicazione $comunicazione): ?string
    {
        return self::conAnagrafica($user) && self::puo($user, 'update', $comunicazione) ? route('user.comunicazioni.edit', $comunicazione->id) : null;
    }

    /** «Carica documento», dalla cartella data o, senza, dalla pagina dei documenti. */
    public static function caricaDocumento(User $user, ?int $cartella = null): ?string
    {
        if (! self::conAnagrafica($user) || ! self::puo($user, 'create', Documento::class)) {
            return null;
        }
        if ($cartella === null && ! CategoriaDocumento::query()->exists()) {
            return null;
        }

        return route('user.documenti.create', $cartella !== null ? ['categoria' => $cartella] : []);
    }

    public static function modificaDocumento(User $user, Documento $documento): ?string
    {
        return $documento->documentable_type === null && self::puo($user, 'update', $documento) ? route('user.documenti.edit', $documento->id) : null;
    }

    /** «Modifica» di una data: per una data che si ripete, solo quella ripetizione ({@see indirizzoDellaData()}). */
    public static function modificaEvento(User $user, Evento $evento): ?string
    {
        return self::puoModificareEvento($user, $evento) ? self::indirizzoDellaData($evento) : null;
    }

    /** «Tutta la serie» di una data che si ripete; `null` per una data sola. */
    public static function modificaSerie(User $user, Evento $evento): ?string
    {
        return self::puoModificareEvento($user, $evento) ? self::indirizzoDellaSerie($evento) : null;
    }

    /** La regola di «Modifica» per una data, senza l'indirizzo: le ripetizioni di una serie sono copie dello stesso evento e la chiedono una volta. */
    public static function puoModificareEvento(User $user, Evento $evento): bool
    {
        return self::conAnagrafica($user) && self::puo($user, 'sposta', $evento);
    }

    /**
     * Il modulo sulla data: una data sola com'è; una ripetizione con `mode=only_this` e la sua data e ora, nella forma che manda lo studio
     * (`occurs` di `EventoResource`, ISO in UTC), che `EventoService::apriSullaDataScelta()` mette nel modulo e il salvataggio rende un'eccezione.
     */
    public static function indirizzoDellaData(Evento $evento): string
    {
        if ($evento->recurrence_id === null) {
            return route('user.eventi.edit', ['evento' => $evento->id]);
        }

        return route('user.eventi.edit', [
            'evento' => $evento->id,
            'mode' => 'only_this',
            'occurrence_date' => Carbon::parse($evento->occurs_at ?? $evento->start_time)->toJSON(),
        ]);
    }

    /** Il modulo su tutta la serie (`mode=all`); `null` per una data sola. */
    public static function indirizzoDellaSerie(Evento $evento): ?string
    {
        return $evento->recurrence_id !== null ? route('user.eventi.edit', ['evento' => $evento->id, 'mode' => 'all']) : null;
    }
}
