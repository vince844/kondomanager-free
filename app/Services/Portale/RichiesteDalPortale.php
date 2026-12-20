<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Portale;

use App\Enums\Permission;
use App\Helpers\DateHelper;
use App\Models\Evento;
use App\Models\Portale\RichiestaDalPortale;
use App\Models\User;
use App\Notifications\Portale\DecisioneSullaRichiestaNotification;
use App\Notifications\Portale\RichiestaDalPortaleNotification;
use App\Services\Gestionale\Inbox\CompitoDellaRichiestaDelPortale;
use App\Services\Gestionale\RispostePromemoria;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Le richieste del condòmino allo studio dal suo profilo nel portale (1.13.0-beta.5, tappa 11; decisioni 709 e 1480): «Elimina l'account» e «Chiedi
 * una correzione». Il condòmino non elimina il suo account da solo: lo chiede, con la sua password, e lo studio decide.
 *
 * - **Una sola in attesa per persona e tipo** (l'indice unico di `attesa_chiave`: due clic veloci non fanno due richieste). Finché lo studio non
 *   decide, la persona la vede con il suo giorno e la può annullare.
 * - Nasce il compito in «Da fare» ({@see CompitoDellaRichiestaDelPortale}) e parte l'email **di sistema** a chi decide, fuori dalle preferenze e anche
 *   a portale spento. Un errore d'invio non ferma la richiesta: il compito c'è già.
 * - Le decisioni: l'eliminazione dall'elenco utenti ({@see eliminataDalloStudio()}); «Non serve più» con il motivo; per la correzione anche «Fatto».
 *   Alla persona l'email con la decisione, solo per l'eliminazione; parte dopo che la decisione è salvata, all'indirizzo scritto nella richiesta.
 */
final class RichiesteDalPortale
{
    /** I campi della correzione, come li manda la finestra di F. */
    public const CAMPI = ['convocazioni', 'rate', 'indirizzo', 'telefono', 'anagrafica', 'altro'];

    /** La richiesta in attesa della persona, di quel tipo. */
    public static function inAttesa(User $utente, string $tipo): ?RichiestaDalPortale
    {
        return RichiestaDalPortale::query()->inAttesa()->where('user_id', $utente->getKey())->where('tipo', $tipo)->latest('id')->first();
    }

    /** «Manda la richiesta» di «Elimina l'account»: la password l'ha già controllata chi chiama. */
    public function chiediDiEliminare(User $utente): RichiestaDalPortale
    {
        return $this->nasce($utente, RichiestaDalPortale::ELIMINAZIONE, null, null, 'password', __('richieste_portale.eliminazione.duplicata'));
    }

    /**
     * «Manda la richiesta» di «Chiedi una correzione».
     *
     * @param  array{campi: list<string>, nuova_pec?: ?string, nuova_email_rate?: ?string, nuovo_telefono?: ?string, nota?: ?string}  $dati
     */
    public function chiediUnaCorrezione(User $utente, array $dati, ?int $condominioId): RichiestaDalPortale
    {
        return $this->nasce($utente, RichiestaDalPortale::CORREZIONE, $dati, $condominioId, 'richiesta', __('portale.persona.correzione.errore_duplicata'));
    }

    /** «Annulla la richiesta»: solo la propria e solo in attesa, altrimenti 404. Il compito si chiude senza una riga di chi decide. */
    public function annulla(User $utente, string $tipo): void
    {
        $r = self::inAttesa($utente, $tipo);
        abort_if($r === null, 404);

        DB::transaction(function () use ($r) {
            $r->update(['stato' => RichiestaDalPortale::ANNULLATA, 'attesa_chiave' => null]);
            $this->chiudiIlCompito($r, 'La persona ha annullato la richiesta.');
        });
    }

    /**
     * L'account è eliminato dall'elenco utenti (`utenti.destroy`), dentro la sua transazione e prima del `delete`: la richiesta in attesa diventa
     * `eliminata`, con chi e quando, il compito si chiude, e l'email alla persona parte dopo il salvataggio, all'indirizzo della richiesta.
     *
     * La correzione ancora aperta non serve più: diventa `annullata`, con chi e quando, e il suo compito si chiude con «Non serve», senza email alla
     * persona. Anche quando l'account si elimina senza una richiesta di eliminazione. Il caso: Marta chiede di correggere il telefono, poi lo studio
     * elimina il suo account; in «Da fare» non resta il compito di una persona che non c'è più.
     */
    public function eliminataDalloStudio(User $utente, ?User $chi): void
    {
        $correzione = self::inAttesa($utente, RichiestaDalPortale::CORREZIONE);
        if ($correzione !== null) {
            $correzione->update(['stato' => RichiestaDalPortale::ANNULLATA, 'attesa_chiave' => null, 'deciso_da' => $chi?->getKey(), 'deciso_il' => now()]);
            $this->chiudiIlCompito($correzione, 'Account eliminato dall\'elenco utenti: la correzione non serve più.', $chi);
        }

        $r = self::inAttesa($utente, RichiestaDalPortale::ELIMINAZIONE);
        if ($r === null) {
            return;
        }
        $r->update(['stato' => RichiestaDalPortale::ELIMINATA, 'attesa_chiave' => null, 'deciso_da' => $chi?->getKey(), 'deciso_il' => now()]);
        $this->chiudiIlCompito($r, 'Account eliminato dall\'elenco utenti.', $chi, true);
        self::dopoIlSalvataggio(fn () => self::avvisaLaPersona($r->fresh()));
    }

    /**
     * La risposta dello studio dal compito ({@see RispostePromemoria}): «Non serve più» con il motivo chiude la richiesta (`risposta`) e, per
     * l'eliminazione, manda l'email alla persona; «Fatto» esegue la correzione. Una richiesta già chiusa (annullata, eliminata) non cambia.
     *
     * @param  array<string, mixed>  $dati
     */
    public static function dopoLaRispostaDelCompito(Evento $compito, string $stato, array $dati, ?User $utente): void
    {
        $tipo = ($compito->meta ?? [])['type'] ?? $compito->tipo?->value;
        if (! in_array($tipo, CompitoDellaRichiestaDelPortale::TIPI, true)) {
            return;
        }
        $r = RichiestaDalPortale::query()->where('evento_id', $compito->getKey())->first();
        if ($r === null || $r->stato !== RichiestaDalPortale::IN_ATTESA) {
            return;
        }
        $decisa = ['attesa_chiave' => null, 'deciso_da' => $utente?->getKey(), 'deciso_il' => now()];
        if ($stato === RispostePromemoria::NON_SERVE) {
            $r->update(['stato' => RichiestaDalPortale::RISPOSTA, 'motivo_risposta' => $dati['motivo'] ?? null] + $decisa);
            if ($r->tipo === RichiestaDalPortale::ELIMINAZIONE) {
                self::dopoIlSalvataggio(fn () => self::avvisaLaPersona($r->fresh()));
            }
        } elseif ($stato === RispostePromemoria::FATTO && $r->tipo === RichiestaDalPortale::CORREZIONE) {
            $r->update(['stato' => RichiestaDalPortale::ESEGUITA] + $decisa);
        }
    }

    /** Il giorno della richiesta, `gg/mm/aaaa` all'ora italiana. */
    public static function giorno(RichiestaDalPortale $r): string
    {
        return (string) DateHelper::istanteUtente($r->created_at, 'd/m/Y');
    }

    /** I campi della correzione in parole: «PEC o recapito convocazioni, Telefono o cellulare». */
    public static function campiComeTesto(RichiestaDalPortale $r): string
    {
        $campi = array_values(array_intersect(self::CAMPI, (array) ($r->dati['campi'] ?? [])));

        return implode(', ', array_map(fn (string $c) => __('richieste_portale.campi.' . $c), $campi));
    }

    /** I dati nuovi e la nota, su una riga: «Convocazioni: x · Email rate: y · Telefono: z · nota». `null` se non c'è niente. */
    public static function riepilogo(RichiestaDalPortale $r): ?string
    {
        $d = (array) ($r->dati ?? []);
        $parti = array_filter([
            filled($d['nuova_pec'] ?? null) ? __('richieste_portale.riepilogo.convocazioni', ['valore' => $d['nuova_pec']]) : null,
            filled($d['nuova_email_rate'] ?? null) ? __('richieste_portale.riepilogo.rate', ['valore' => $d['nuova_email_rate']]) : null,
            filled($d['nuovo_telefono'] ?? null) ? __('richieste_portale.riepilogo.telefono', ['valore' => $d['nuovo_telefono']]) : null,
            filled($d['nota'] ?? null) ? (string) $d['nota'] : null,
        ]);

        return $parti === [] ? null : implode(' · ', $parti);
    }

    /** @param array<string, mixed>|null $dati */
    private function nasce(User $utente, string $tipo, ?array $dati, ?int $condominioId, string $campo, string $duplicata): RichiestaDalPortale
    {
        if (self::inAttesa($utente, $tipo) !== null) {
            throw ValidationException::withMessages([$campo => $duplicata]);
        }

        try {
            $r = DB::transaction(function () use ($utente, $tipo, $dati, $condominioId) {
                $r = RichiestaDalPortale::query()->create([
                    'tipo' => $tipo,
                    'stato' => RichiestaDalPortale::IN_ATTESA,
                    'user_id' => $utente->getKey(),
                    'anagrafica_id' => $utente->anagrafica?->getKey(),
                    'condominio_id' => $condominioId,
                    'nome_persona' => (string) $utente->name,
                    'email_persona' => (string) $utente->email,
                    'dati' => $dati,
                    'attesa_chiave' => RichiestaDalPortale::chiaveDellAttesa((int) $utente->getKey(), $tipo),
                ]);
                $r->update(['evento_id' => CompitoDellaRichiestaDelPortale::crea($r)->getKey()]);

                return $r;
            });
        } catch (QueryException $e) {
            // Il secondo di due clic veloci: l'indice unico di `attesa_chiave` lo ferma.
            if (self::inAttesa($utente, $tipo) !== null) {
                throw ValidationException::withMessages([$campo => $duplicata]);
            }
            throw $e;
        }

        self::avvisaLoStudio($r);

        return $r;
    }

    /**
     * Chiude il compito della richiesta: «Fatto» quando l'account è eliminato, «Non serve» quando la persona annulla (senza chi decide) o quando la
     * correzione resta senza la persona.
     */
    private function chiudiIlCompito(RichiestaDalPortale $r, string $nota, ?User $chi = null, bool $fatto = false): void
    {
        $compito = $r->evento_id !== null ? Evento::query()->find($r->evento_id) : null;
        if ($compito === null || $compito->is_completed) {
            return;
        }
        // La richiesta è già chiusa: la risposta del compito non la tocca più ({@see dopoLaRispostaDelCompito()}).
        $fatto ? app(RispostePromemoria::class)->fattoDelCompito($compito, $nota, $chi) : app(RispostePromemoria::class)->nonServeDelCompito($compito, $nota, $chi);
    }

    /**
     * L'email di sistema a chi decide: non sospeso, con il permesso del tipo; senza le preferenze. Il permesso lo chiede la domanda al database: si
     * leggono solo gli account che ricevono, non tutti.
     */
    private static function avvisaLoStudio(RichiestaDalPortale $r): void
    {
        try {
            $permesso = $r->tipo === RichiestaDalPortale::ELIMINAZIONE ? Permission::DELETE_USERS : Permission::EDIT_ANAGRAFICHE;
            $chi = User::permission($permesso->value)->whereNull('suspended_at')->whereNotNull('email')->where('email', '!=', '')
                ->where('users.id', '!=', (int) $r->user_id)->get();
            if ($chi->isNotEmpty()) {
                Notification::send($chi, new RichiestaDalPortaleNotification($r));
            }
        } catch (\Throwable $e) {
            Log::error('RichiesteDalPortale: l\'email allo studio per la richiesta ' . $r->id . ' non è partita: ' . $e->getMessage());
        }
    }

    /** L'email alla persona con la decisione dello studio sull'eliminazione, all'indirizzo della richiesta. */
    private static function avvisaLaPersona(?RichiestaDalPortale $r): void
    {
        if ($r === null || blank($r->email_persona)) {
            return;
        }
        try {
            Notification::route('mail', (string) $r->email_persona)->notify(new DecisioneSullaRichiestaNotification($r));
        } catch (\Throwable $e) {
            Log::error('RichiesteDalPortale: l\'email alla persona per la richiesta ' . $r->id . ' non è partita: ' . $e->getMessage());
        }
    }

    /** Dopo il salvataggio, se c'è una transazione aperta; subito, altrimenti. */
    private static function dopoIlSalvataggio(\Closure $fai): void
    {
        DB::afterCommit($fai);
    }
}
