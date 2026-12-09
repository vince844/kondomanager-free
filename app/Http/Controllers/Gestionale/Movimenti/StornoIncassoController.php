<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\Movimenti;

use App\Enums\NaturaStorno;
use App\Enums\TipoMovimentoContabile;
use App\Http\Controllers\Controller;
use App\Models\Condominio;
use App\Models\Gestionale\ScritturaContabile;
use App\Models\Gestionale\Rata;
use App\Models\Evento;
use App\Actions\Gestionale\Movimenti\StornoIncassoRateAction;
use App\Services\Gestionale\AvvisoStornoIncasso;
use App\Services\Gestionale\InboxService;
use App\Traits\HandleFlashMessages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Controller responsible for handling the reversal (storno) of an installment collection (incasso rata).
 * 
 * This controller prepares the necessary data and delegates the actual accounting reversal 
 * to the StornoIncassoRateAction. It also handles the restoration of the users' installment schedule 
 * (scadenziario) and resurrects any related global control tasks for the administrator.
 */
class StornoIncassoController extends Controller
{
    use HandleFlashMessages;

    /**
     * Handle the incoming request to reverse an installment collection.
     *
     * @param \Illuminate\Http\Request $request The incoming HTTP request.
     * @param \App\Models\Condominio $condominio The condominium context.
     * @param string|int $scrittura The ID of the accounting entry (ScritturaContabile) to reverse.
     * @param \App\Actions\Gestionale\Movimenti\StornoIncassoRateAction $action The action that performs the ledger reversal.
     * @return \Illuminate\Http\RedirectResponse
     *
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException If the entry does not belong to the condominium.
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException If the accounting entry cannot be found.
     */
    public function __invoke(Request $request, Condominio $condominio, string|int $scrittura, StornoIncassoRateAction $action) 
    {
        $scrittura = ScritturaContabile::findOrFail($scrittura);

        // 1. Sicurezza: verifichiamo che la scrittura appartenga al condominio corrente
        if ((int) $scrittura->condominio_id !== (int) $condominio->id) {
            abort(403, 'Azione non autorizzata su questo condominio.');
        }

        // {scrittura} arriva grezzo dalla rotta (nessun binding per tipo_movimento):
        // senza questo controllo, l'id di una scrittura di QUALSIASI altro tipo
        // (es. un giroconto) verrebbe accettato e stornato come se fosse un incasso.
        // Dalla 1.11.0-beta.31 (B2, S6) anche il rimborso di un credito passa da qui: la stessa `rettifica`
        // rovescia le righe e la pivot, e il credito torna disponibile sulla quota.
        if (! in_array($scrittura->tipo_movimento, [TipoMovimentoContabile::INCASSO_RATA, TipoMovimentoContabile::RIMBORSO_CONDOMINO], true)) {
            abort(403, 'Questa scrittura non è un incasso rata né un rimborso di credito: lo storno non è applicabile.');
        }

        // Già stornata: «annullata», o con la sua rettifica quando sta in un esercizio approvato o bloccato, dove l'originale non si tocca (decisione 1081).
        // Il secondo «Storna» dice perché non fa niente (A5, K85), invece di tornare indietro muto.
        if (StornoIncassoRateAction::giaStornata((int) $scrittura->id)) {
            $rettifica = ScritturaContabile::where('scrittura_padre_id', $scrittura->id)->where('tipo_movimento', TipoMovimentoContabile::RETTIFICA->value)
                ->orderBy('id')->first();
            $il = $rettifica?->created_at?->copy()->setTimezone(config('app.user_timezone', 'Europe/Rome'))->format('d/m/Y');

            return back()->with($this->flashError($il !== null ? "L'incasso è già stornato il {$il}." : "L'incasso è già stornato."));
        }

        // La natura dello storno di un incasso la dice chi storna (decisione 217, D1), senza una risposta già scelta: senza, lo storno
        // non si fa. Lo storno di un rimborso, che passa da qui dall'estratto conto, non la chiede (decisione 218, punto 5).
        $natura = null;
        if ($scrittura->tipo_movimento === TipoMovimentoContabile::INCASSO_RATA) {
            // Le parole della decisione 219; per un incasso fatto solo di credito, quelle della compensazione.
            $domanda = NaturaStorno::domanda(NaturaStorno::soloCredito($scrittura));
            $natura = NaturaStorno::from($request->validate(
                ['natura_storno' => ['required', 'string', \Illuminate\Validation\Rule::enum(NaturaStorno::class)]],
                ['natura_storno.required' => $domanda, 'natura_storno.string' => $domanda, 'natura_storno.enum' => $domanda],
            )['natura_storno']);
        }

        // 2. EAGER LOAD COMPLETO: Il controller prepara tutti i dati necessari per la vista e per l'Action
        $scrittura->load(['figlie.righe', 'figlie.quotePagate', 'righe', 'quotePagate']);

        // 3. Le coppie (rata, persona) che l'incasso aveva toccato, lette PRIMA dello storno: dopo, le quote sono di nuovo
        // quelle di prima, e lo storno deve riallineare i promemoria di quelle persone e di nessun'altra. Prima si
        // prendevano tutte le rate per tutte le persone, e con «Versato da» (1.11.0-beta.40) si ricalcolava anche il
        // promemoria di chi l'incasso non aveva toccato, sovrascrivendo uno «reported» (reperto S8 della Fase 1-bis).
        $eventiRata = app(\App\Services\Gestionale\EventiRataCondomino::class);
        $coppie = $eventiRata->coppieToccate($scrittura);
        $rateIds = $coppie->pluck(0)->unique()->values()->all();

        // 4. ESEGUIAMO L'AZIONE DI STORNO (Che inverte sia padre che figlie). Con l'incasso in un esercizio approvato o bloccato la rettifica va
        // nell'in corso (decisione 1096): senza l'in corso, o con oggi oltre la sua fine, la frase che lo dice.
        try {
            $action->execute($scrittura, $condominio, $natura);
        } catch (\App\Exceptions\Gestionale\EsercizioDaAprireException|\App\Exceptions\Gestionale\NessunEsercizioInCorsoException $e) {
            throw $e->perLaPagina();
        }

        // 5. AGGIORNIAMO LO SCADENZIARIO UTENTI
        $eventiRata->allineaPagato($coppie);

        // 6. SMART TASK REVIVER: la «verifica incassi» di una rata si riapre solo se dopo lo storno la rata non è più
        // saldata, quota per quota — la stessa regola che la chiude (S7, S8).
        if (!empty($rateIds)) {
            foreach (Rata::whereIn('id', $rateIds)->get() as $rata) {
                if ($eventiRata->rataSaldata($rata)) {
                    continue;
                }

                Evento::where('meta->type', 'controllo_incassi')
                    ->where(function($q) use ($rata) {
                        $q->where('meta->context->rata_id', (int) $rata->id)
                          ->orWhere('meta->context->rata_id', (string) $rata->id);
                    })
                    ->where('is_completed', true) // Solo se era già stato completato
                    // Un modello alla volta: la riapertura passa dal modello, che la segna come una cosa nuova per l'Inbox.
                    ->get()->each(fn (Evento $compito) => $compito->update([
                        'is_completed' => false,
                        'completed_at' => null,
                    ]));
            }
            // Puliamo la cache della inbox dell'amministratore per far ricomparire il badge rosso
            InboxService::clearAdminCache();
        }

        return back()->with($this->flashSuccess('Storno completato e scadenziario utenti aggiornato.'));
    }

    /**
     * L'anteprima della conferma dello storno (Coda 209, decisione 75.5): se la parte in più dell'incasso è già stata usata o
     * rimborsata, la frase che lo dice, con le voci che la compongono (`AvvisoStornoIncasso`). Sola lettura, in JSON: la conferma
     * la chiede quando si apre. Solo per un incasso rate di questo condominio; un'altra scrittura, o una di un altro condominio,
     * non esiste per questa rotta.
     */
    public function anteprima(Condominio $condominio, string|int $scrittura, AvvisoStornoIncasso $avviso): JsonResponse
    {
        $scrittura = ScritturaContabile::findOrFail($scrittura);
        if ((int) $scrittura->condominio_id !== (int) $condominio->id || $scrittura->tipo_movimento !== TipoMovimentoContabile::INCASSO_RATA) {
            abort(404);
        }
        $scrittura->load(['quotePagate', 'figlie.quotePagate']);

        return response()->json($avviso->perIncasso($scrittura) + [
            'ricevuta' => self::fraseDellaRicevuta($scrittura),
            // Da quale data vale ognuna delle due nature, nel giorno dell'amministratore: la conferma lo scrive accanto alla scelta, e dice
            // prima di confermare se l'errore, in un esercizio chiuso, vale da oggi (decisione 217, D1).
            'natura'   => self::dateDelloStorno($condominio, $scrittura),
        ]);
    }

    /** @return array{errore_registrazione: array{vale_dal: string, esercizio_chiuso: bool}, versamento_tornato: array{vale_dal: string}} */
    private static function dateDelloStorno(Condominio $condominio, ScritturaContabile $incasso): array
    {
        $data = $incasso->data_competenza?->format('Y-m-d') ?? \App\Helpers\DateHelper::oggiUtente();

        return [
            'errore_registrazione' => StornoIncassoRateAction::valeDal($condominio->id, NaturaStorno::ERRORE_REGISTRAZIONE, $data),
            'versamento_tornato'   => ['vale_dal' => StornoIncassoRateAction::valeDal($condominio->id, NaturaStorno::VERSAMENTO_TORNATO, $data)['vale_dal']],
        ];
    }

    /**
     * Se la ricevuta dell'incasso, o l'avviso di compensazione, è già uscito (stampato, scaricato o inviato), la conferma dello storno lo dice: la
     * persona ha in mano la carta di un fatto che non risulterà più. Nomina gli indirizzi a cui è partito, fino a tre, poi quanti sono. La ricevuta
     * e l'avviso stanno nello stesso registro e hanno ognuno la sua frase. Null se non è uscito niente.
     */
    private static function fraseDellaRicevuta(ScritturaContabile $incasso): ?string
    {
        $uscite = \App\Models\Gestionale\RegistroInvio::where('documentabile_type', ScritturaContabile::class)
            ->where('documentabile_id', $incasso->id)
            ->whereIn('tipo', [\App\Models\Gestionale\RegistroInvio::TIPO_RICEVUTA, \App\Models\Gestionale\RegistroInvio::TIPO_AVVISO_COMPENSAZIONE])
            ->whereIn('stato', \App\Models\Gestionale\RegistroInvio::STATI_USCITI)
            ->orderBy('id')
            ->get();
        [$ricevute, $avvisi] = $uscite->partition(fn ($r) => $r->tipo === \App\Models\Gestionale\RegistroInvio::TIPO_RICEVUTA);

        $frasi = [];
        if ($ricevute->isNotEmpty()) {
            $frasi[] = 'La ricevuta di questo incasso è stata ' . self::comeEUscito($ricevute, 'stampata o scaricata', 'inviata')
                . '. Dopo lo storno la ricevuta si può ristampare o, se era partita per email, rimandare: esce con «INCASSO ANNULLATO». Se e come dirlo alla persona lo decidi tu.';
        }
        if ($avvisi->isNotEmpty()) {
            $frasi[] = 'L\'avviso di compensazione di questo incasso è stato ' . self::comeEUscito($avvisi, 'stampato', 'inviato')
                . ': dopo lo storno non è più vero, e il programma non lo rifà.' . ($ricevute->isEmpty() ? ' Se dirlo alla persona lo decidi tu.' : '');
        }

        return $frasi === [] ? null : implode(' ', $frasi);
    }

    /**
     * «stampata o scaricata il 03/02/2026», oppure «inviata a a@… e b@… il 07/11/2026», oppure tutte e due unite da «e»: come è uscito il documento di
     * queste righe. La carta e l'email sono due copie che la persona può avere in mano.
     */
    private static function comeEUscito(\Illuminate\Support\Collection $righe, string $stampato, string $inviato): string
    {
        $giorno = fn ($e) => $e->emesso_il?->copy()->setTimezone(config('app.user_timezone', 'Europe/Rome'))->format('d/m/Y');
        [$inviate, $stampate] = $righe->partition(fn ($r) => $r->stato === \App\Models\Gestionale\RegistroInvio::STATO_INVIATA);
        $carta = $stampate->isEmpty() ? null : $stampato . ' il ' . $giorno($stampate->last());
        if ($inviate->isEmpty()) {
            return (string) $carta;
        }
        $indirizzi = $inviate->pluck('destinatario')->filter()->unique(fn (string $d) => mb_strtolower($d))->values()->all();
        $a = match (true) {
            count($indirizzi) > 3 => count($indirizzi) . ' indirizzi',
            count($indirizzi) > 1 => implode(', ', array_slice($indirizzi, 0, -1)) . ' e ' . end($indirizzi),
            default => (string) ($indirizzi[0] ?? ''),
        };
        // Partito in giorni diversi, il giorno detto è l'ultimo, e la frase lo dice.
        $quando = $inviate->map($giorno)->unique()->count() > 1 ? ', l\'ultima volta il ' : ' il ';

        return ($carta === null ? '' : $carta . ' e ') . $inviato . ' a ' . $a . $quando . $giorno($inviate->sortBy('emesso_il')->last());
    }
}
