<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Inbox;

use App\Enums\EventoTipo;
use App\Enums\Permission;
use App\Helpers\DateHelper;
use App\Models\Evento;
use App\Models\Portale\RichiestaDalPortale;
use App\Models\User;
use App\Services\Gestionale\InboxService;
use App\Services\Portale\RichiesteDalPortale;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Str;

/**
 * I compiti «Richieste di eliminare un account» e «Richieste di correzione dei dati» della Action inbox (1.13.0-beta.5; decisioni 709 e
 * 1480): un condòmino ha mandato una richiesta dal suo profilo nel portale. Uno per richiesta, con la richiesta come `eventable`.
 *
 * - Il titolo non ha il nome della persona: lo copia il registro delle modifiche, che legge anche chi non vede il compito. Il nome, il giorno e, per la
 *   correzione, i dati nuovi stanno nella descrizione.
 * - **Lo legge, lo conta e lo chiude solo chi decide**: l'eliminazione chi ha «Elimina utenti», la correzione chi ha «Modifica anagrafiche»
 *   ({@see chiVede()}, {@see aggiungiLaRegola()}): la regola entra in `CompitoDellaSegnalazione::soloQuelliCheVede()`, che vale per le due Inbox, il
 *   numero del menu e le risposte. Mai un condòmino.
 * - I gesti: l'eliminazione si fa dall'elenco utenti già filtrato sulla persona («Elimina», `utenti.destroy`), che chiude la richiesta; «Non serve»
 *   con il motivo risponde senza eliminare, con l'email alla persona; «Fatto» non c'è. La correzione: «Apri l'anagrafica», poi «Fatto» (la richiesta è
 *   eseguita) o «Non serve» con il motivo; nessuna email alla persona. La risposta arriva qui da {@see \App\Services\Gestionale\RispostePromemoria}.
 */
final class CompitoDellaRichiestaDelPortale
{
    public const TIPO_ELIMINAZIONE = 'richiesta_eliminazione_account';

    public const TIPO_CORREZIONE = 'richiesta_correzione_dati';

    public const TIPI = [self::TIPO_ELIMINAZIONE, self::TIPO_CORREZIONE];

    /** «Fatto» spento nel menu del compito dell'eliminazione, con il perché ({@see \App\Services\Gestionale\RispostePromemoria::perLeRighe()}). */
    public const FATTO_SPENTO = 'L\'account si elimina dall\'elenco utenti; per rispondere senza eliminarlo, «Non serve» con il motivo.';

    /** @return array{eliminazione: bool, correzione: bool} */
    public static function chiVede(?User $utente): array
    {
        $puo = fn (Permission $p) => $utente !== null && (bool) rescue(fn () => $utente->checkPermissionTo($p->value), false, false);

        return ['eliminazione' => $puo(Permission::DELETE_USERS), 'correzione' => $puo(Permission::EDIT_ANAGRAFICHE)];
    }

    /** Il compito di questo tipo lo vede chi risponde? `true` per i compiti degli altri tipi. */
    public static function loVede(?User $utente, ?string $tipo): bool
    {
        $vede = self::chiVede($utente);

        return match ($tipo) {
            self::TIPO_ELIMINAZIONE => $vede['eliminazione'],
            self::TIPO_CORREZIONE => $vede['correzione'],
            default => true,
        };
    }

    /** @param array<string, mixed>|null $vede la regola di chi legge ({@see CompitoDaModerare::chiVede()}, la chiave `richieste`) */
    public static function aggiungiLaRegola(Builder $q, ?array $vede): void
    {
        $tipoSql = FasceDeiCompiti::sqlTipo();
        foreach (['eliminazione' => self::TIPO_ELIMINAZIONE, 'correzione' => self::TIPO_CORREZIONE] as $chiave => $tipo) {
            if ($vede['richieste'][$chiave] ?? false) {
                $q->orWhere(fn (Builder $suo) => $suo->whereRaw("COALESCE({$tipoSql}, '') = ?", [$tipo]));
            }
        }
    }

    /** Il compito della richiesta appena nata. */
    public static function crea(RichiestaDalPortale $r): Evento
    {
        $eliminazione = $r->tipo === RichiestaDalPortale::ELIMINAZIONE;
        $chi = Str::limit(trim((string) $r->nome_persona), 200, '…') . ' (' . $r->email_persona . ')';
        $giorno = RichiesteDalPortale::giorno($r);
        if ($eliminazione) {
            $descrizione = $chi . ' ha chiesto il ' . $giorno . ' di eliminare il suo account del portale. Elimina l\'account dall\'elenco utenti, o rispondi'
                . ' con «Non serve» e il motivo: la persona riceve la risposta per email.';
            $indirizzo = route('utenti.index', ['name' => (string) $r->nome_persona], false);
        } else {
            $riepilogo = RichiesteDalPortale::riepilogo($r);
            $descrizione = $chi . ' ha chiesto il ' . $giorno . ' di correggere: ' . RichiesteDalPortale::campiComeTesto($r) . '.'
                . ($r->condominio !== null ? ' Condominio: ' . $r->condominio->nome . '.' : '')
                . ($riepilogo !== null ? ' ' . Str::limit($riepilogo, 600, '…') : '');
            $indirizzo = $r->anagrafica_id !== null
                ? route('admin.anagrafiche.edit', ['anagrafica' => $r->anagrafica_id], false)
                : route('utenti.index', ['name' => (string) $r->nome_persona], false);
        }

        return InboxService::createTask(
            tipo: $eliminazione ? EventoTipo::RICHIESTA_ELIMINAZIONE_ACCOUNT : EventoTipo::RICHIESTA_CORREZIONE_DATI,
            title: $eliminazione ? 'Richiesta di eliminare un account' : 'Richiesta di correzione dei dati',
            description: $descrizione,
            scadenza: DateHelper::adessoComeSiLegge(),
            createdByUserId: $r->user_id !== null ? (int) $r->user_id : null,
            condominioId: $r->condominio_id !== null ? (int) $r->condominio_id : self::primoPalazzo($r),
            context: ['richiesta_id' => (int) $r->id],
            actionUrl: $indirizzo,
            eventableType: $r->getMorphClass(),
            eventableId: (int) $r->id,
        );
    }

    /** Il primo palazzo della persona, per l'Inbox del condominio; nessuno se non ne ha. */
    private static function primoPalazzo(RichiestaDalPortale $r): ?int
    {
        $id = rescue(fn () => $r->anagrafica?->condomini()->orderBy('condomini.id')->value('condomini.id'), null, false);

        return $id !== null ? (int) $id : null;
    }
}
