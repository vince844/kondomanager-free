<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services;

use App\Enums\NotificationType;
use App\Enums\Permission;
use App\Models\Commento;
use App\Models\Comunicazione;
use App\Models\Segnalazione;
use App\Models\User;
use App\Support\Commenti\RegoleCommenti;
use App\Support\Notifiche\PreferenzeDegliAvvisi;
use App\Support\Segnalazioni\AssegnazioneSegnalazioni;
use Illuminate\Support\Collection;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;

class CommentoNotificationService
{
    /** Per ogni avviso sui commenti, la preferenza delle segnalazioni e quella delle comunicazioni (decisione 269: separate). */
    private const PREFERENZE = [
        'nuovo'                => [NotificationType::NEW_COMMENT, NotificationType::NEW_COMMUNICATION_COMMENT],
        'in_attesa'            => [NotificationType::COMMENT_UNDER_MODERATION, NotificationType::COMMUNICATION_COMMENT_UNDER_MODERATION],
        'modificato_in_attesa' => [NotificationType::COMMENT_EDITED_UNDER_MODERATION, NotificationType::COMMUNICATION_COMMENT_EDITED_UNDER_MODERATION],
        'approvato'            => [NotificationType::COMMENT_APPROVED, NotificationType::COMMUNICATION_COMMENT_APPROVED],
        'nascosto'             => [NotificationType::COMMENT_HIDDEN, NotificationType::COMMUNICATION_COMMENT_HIDDEN],
        'eliminato'            => [NotificationType::COMMENT_REMOVED, NotificationType::COMMUNICATION_COMMENT_REMOVED],
    ];

    /**
     * Il tipo di preferenza di un avviso sui commenti. Lo usano chi sceglie i destinatari, prima di mettere in coda, e ogni notifica
     * quando la coda la manda (Coda 667).
     */
    public static function tipoDellaPreferenza(string $avviso, bool $comunicazione): string
    {
        return self::PREFERENZE[$avviso][$comunicazione ? 1 : 0]->value;
    }

    /**
     * Il tipo della preferenza per chi riceve (1.13.0-beta.5, tappa 11, decisioni 1478 e 1479): un commento nuovo su una segnalazione scritto da chi
     * ha il pannello, a chi non ce l'ha, è «Lo studio risponde» della pagina «Avvisi per email» del portale, una voce dell'essenziale accesa di
     * serie; il commento di un vicino resta «nuovo commento». Chi ha il pannello riceve come prima.
     */
    public static function tipoPerChiRiceve(string $avviso, bool $comunicazione, User $chi, ?User $autore): string
    {
        if ($avviso === 'nuovo' && ! $comunicazione && $autore !== null && RegoleCommenti::haPannello($autore) && ! RegoleCommenti::haPannello($chi)) {
            return NotificationType::NEW_COMMENT_FROM_STUDIO->value;
        }

        return self::tipoDellaPreferenza($avviso, $comunicazione);
    }

    /**
     * Calcola i destinatari della notifica per un commento pubblicato (alla nascita o all'approvazione).
     *
     * A chi:
     * - l'autore dell'elemento commentabile;
     * - chi ha il pannello e apre la scheda, con o senza un'anagrafica nel palazzo (decisione 834);
     * - chi ha già commentato nella stessa discussione (nella discussione unica, di qualunque palazzo, con un commento che ci resta:
     *   decisione 459);
     * - la persona della discussione (se discussione per persona);
     *
     * Filtri:
     * - nessuno, se il commento è scritto da un palazzo che è stato tolto dai destinatari (decisione 459): non si vede;
     * - solo chi vede quella discussione;
     * - mai l'autore del commento né chi l'ha approvato;
     * - preferenza «nuovo commento» del tipo (segnalazione o comunicazione).
     *
     * @param  array<int, int>  $escludiUserIds
     * @return Collection<int, User>
     */
    public function destinatariPubblicato(Commento $commento, array $escludiUserIds = []): Collection
    {
        $commentable = $commento->commentable;
        if (! $commentable || ! RegoleCommenti::restaFraIDestinatari($commento, $commentable)) {
            return collect();
        }

        $prefTipo = self::tipoDellaPreferenza('nuovo', $commentable instanceof Comunicazione);

        $candidateIds = collect();

        // 1. L'autore dell'elemento
        if ($commentable->created_by !== null) {
            $candidateIds->push((int) $commentable->created_by);
        }

        // 1b. Chi segue la segnalazione (purché possa ricevere)
        if ($commentable instanceof Segnalazione && $commentable->assigned_to !== null) {
            $assignedUser = $commentable->assignedTo;
            if ($assignedUser && AssegnazioneSegnalazioni::puoRicevere($assignedUser)) {
                $candidateIds->push((int) $assignedUser->id);
            }
        }

        // 2. Chi ha il pannello: lo studio, con o senza un'anagrafica nel palazzo, non i sospesi. Chi non apre la scheda, non vede
        //    quella discussione o non ha acceso la voce esce nel filtro in fondo.
        try {
            $candidateIds = $candidateIds->merge(
                User::query()->permission(Permission::ACCESS_ADMIN_PANEL->value)->whereNull('suspended_at')->pluck('id')
            );
        } catch (PermissionDoesNotExist) {
        }

        // 3. Chi ha già commentato nella stessa discussione
        $queryCommenti = Commento::query()
            ->where('commentable_type', $commentable->getMorphClass())
            ->where('commentable_id', $commentable->getKey())
            ->where('id', '!=', $commento->id)
            ->whereNull('deleted_at');

        if ($commentable instanceof Segnalazione) {
            // Unica discussione per la segnalazione
        } else {
            if ($commento->discussione_user_id !== null) {
                $queryCommenti->where('discussione_user_id', $commento->discussione_user_id);
            } else {
                // La discussione unica dei palazzi: chi ha commentato da qualunque palazzo (decisione 458), con un commento che ci resta
                // (decisione 459): chi aveva scritto solo da un palazzo poi tolto non partecipa più.
                $queryCommenti->whereNull('discussione_user_id');
                RegoleCommenti::soloQuelliCheRestanoFraIDestinatari($queryCommenti);
            }
        }

        $candidateIds = $candidateIds->merge($queryCommenti->pluck('user_id'));

        // 4. La persona della discussione
        if ($commento->discussione_user_id !== null) {
            $candidateIds->push((int) $commento->discussione_user_id);
        }

        $esclusioni = array_map('intval', array_merge([(int) $commento->user_id], $escludiUserIds));

        $filteredIds = $candidateIds
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->reject(fn (int $id) => in_array($id, $esclusioni, true))
            ->values();

        if ($filteredIds->isEmpty()) {
            return collect();
        }

        $utenti = User::query()
            ->whereIn('id', $filteredIds)
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->get();

        $chiaveDiscussione = RegoleCommenti::chiaveDelCommento($commento, $commentable);

        $autore = $commento->autore;

        return $utenti->filter(function (User $user) use ($commentable, $chiaveDiscussione, $autore) {
            if (! $this->preferenzaAttiva($user, self::tipoPerChiRiceve('nuovo', $commentable instanceof Comunicazione, $user, $autore))) {
                return false;
            }

            $porta = RegoleCommenti::haPannello($user) ? 'admin' : 'user';
            $visibili = RegoleCommenti::discussioniVisibili($user, $commentable, $porta);

            return $visibili->pluck('chiave')->contains($chiaveDiscussione);
        })->values();
    }

    /**
     * Calcola i destinatari della notifica per un commento in attesa di approvazione.
     *
     * A chi:
     * - chi ha il pannello e «Approva commenti» del tipo;
     * - apre la scheda dal pannello;
     * - non è l'autore del commento;
     * - preferenza «commento in attesa» del tipo attiva.
     *
     * @return Collection<int, User>
     */
    public function destinatariInAttesa(Commento $commento): Collection
    {
        $commentable = $commento->commentable;
        if (! $commentable) {
            return collect();
        }

        $permessoApprova = RegoleCommenti::permesso($commentable, 'approva');
        $prefTipo = self::tipoDellaPreferenza('in_attesa', $commentable instanceof Comunicazione);

        try {
            $candidati = User::query()
                ->whereKeyNot($commento->user_id)
                ->whereNotNull('email')
                ->where('email', '!=', '')
                ->permission(Permission::ACCESS_ADMIN_PANEL->value)
                ->permission($permessoApprova)
                ->get();
        } catch (PermissionDoesNotExist) {
            return collect();
        }

        return $candidati->filter(function (User $user) use ($commentable, $prefTipo) {
            if (! $this->preferenzaAttiva($user, $prefTipo)) {
                return false;
            }

            return RegoleCommenti::apreSchedaPannello($user, $commentable);
        })->values();
    }

    /**
     * Calcola i destinatari della notifica per un commento modificato che torna in attesa.
     *
     * A chi:
     * - chi ha il pannello e «Approva commenti» del tipo;
     * - apre la scheda dal pannello;
     * - non è l'autore del commento;
     * - preferenza «commento modificato in attesa» del tipo attiva.
     *
     * @return Collection<int, User>
     */
    public function destinatariModificatoInAttesa(Commento $commento): Collection
    {
        $commentable = $commento->commentable;
        if (! $commentable) {
            return collect();
        }

        $permessoApprova = RegoleCommenti::permesso($commentable, 'approva');
        $prefTipo = self::tipoDellaPreferenza('modificato_in_attesa', $commentable instanceof Comunicazione);

        try {
            $candidati = User::query()
                ->whereKeyNot($commento->user_id)
                ->whereNotNull('email')
                ->where('email', '!=', '')
                ->permission(Permission::ACCESS_ADMIN_PANEL->value)
                ->permission($permessoApprova)
                ->get();
        } catch (PermissionDoesNotExist) {
            return collect();
        }

        return $candidati->filter(function (User $user) use ($commentable, $prefTipo) {
            if (! $this->preferenzaAttiva($user, $prefTipo)) {
                return false;
            }

            return RegoleCommenti::apreSchedaPannello($user, $commentable);
        })->values();
    }

    /**
     * Metodo di comodo per retrocompatibilità.
     *
     * @return Collection<int, User>
     */
    public function destinatari(Commento $commento): Collection
    {
        return $this->destinatariPubblicato($commento, [(int) $commento->user_id]);
    }

    /**
     * Verifica se un utente ha abilitato la preferenza di notifica indicata.
     */
    public function preferenzaAttiva(User $user, string $tipo): bool
    {
        // La riga salvata, o il predefinito del tipo senza riga (decisione 1479), che a portale spento non vale (`PreferenzeDegliAvvisi::accesa`).
        return PreferenzeDegliAvvisi::accesa($user, $tipo);
    }
}
