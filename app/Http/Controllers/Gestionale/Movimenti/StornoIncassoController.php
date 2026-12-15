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
        // Dalla Coda 1078 (1.13.0-beta.3) anche lo spostamento di un acconto: per le rate (2a) toglie i pagamenti delle quote, per «resta acconto» (2b) rovescia
        // S_out e la sua figlia S_in insieme. La figlia da sola non si storna: lo storno parte da S_out.
        if (! in_array($scrittura->tipo_movimento, [TipoMovimentoContabile::INCASSO_RATA, TipoMovimentoContabile::RIMBORSO_CONDOMINO, TipoMovimentoContabile::SPOSTAMENTO_ACCONTO], true)
            || ($scrittura->tipo_movimento === TipoMovimentoContabile::SPOSTAMENTO_ACCONTO && $scrittura->scrittura_padre_id !== null)) {
            abort(403, 'Questa scrittura non è un incasso rata, un rimborso di credito né uno spostamento di acconto: lo storno non è applicabile.');
        }

        // Già stornata: «annullata», o con la sua rettifica quando sta in un esercizio approvato o bloccato, dove l'originale non si tocca (decisione 1081).
        // Il secondo «Storna» dice perché non fa niente (A5, K85), invece di tornare indietro muto.
        if (StornoIncassoRateAction::giaStornata((int) $scrittura->id)) {
            $rettifica = ScritturaContabile::where('scrittura_padre_id', $scrittura->id)->where('tipo_movimento', TipoMovimentoContabile::RETTIFICA->value)
                ->orderBy('id')->first();
            $il = $rettifica?->created_at?->copy()->setTimezone(config('app.user_timezone', 'Europe/Rome'))->format('d/m/Y');

            return back()->with($this->flashError($il !== null ? "L'incasso è già stornato il {$il}." : "L'incasso è già stornato."));
        }

        $eUnoSpostamento = $scrittura->tipo_movimento === TipoMovimentoContabile::SPOSTAMENTO_ACCONTO;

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

        // Coda 1092 (decisione 1377 (3)): «Rimetti in ordine anche i versamenti dopo», con l'impronta della proposta che la conferma ha mostrato. Solo per
        // l'incasso di una persona: quello di più persone si storna come sempre.
        $ordine = $request->validate([
            'rimetti_in_ordine' => ['nullable', 'boolean'],
            'impronta_ordine'   => ['nullable', 'required_if_accepted:rimetti_in_ordine', 'string', 'regex:/^[0-9a-f]{64}$/'],
        ], ['impronta_ordine.*' => 'Non riesco a rimettere in ordine: chiudi la finestra e riprova.']);
        $persona = $natura !== null && $request->boolean('rimetti_in_ordine') ? self::personaDellIncasso($scrittura) : null;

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
        // Con «Rimetti in ordine» lo storno e i versamenti registrati di nuovo stanno in una transazione: se la proposta è cambiata, niente è scritto.
        $rimesso = null;
        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($action, $scrittura, $condominio, $natura, $persona, $ordine, &$rimesso) {
                $action->execute($scrittura, $condominio, $natura);
                if ($persona !== null) {
                    $rimesso = app(\App\Services\Gestionale\Incassi\OrdineDelleDate::class)
                        ->esegui($condominio, $persona, null, $scrittura->fresh(), $ordine['impronta_ordine'] ?? null);
                }
            });
        } catch (\App\Exceptions\Gestionale\EsercizioDaAprireException|\App\Exceptions\Gestionale\NessunEsercizioInCorsoException $e) {
            throw $e->perLaPagina();
        } catch (\DomainException|\App\Exceptions\Gestionale\IncassoNonRegistrabileException $e) {
            // Niente è scritto: lo storno e i versamenti registrati di nuovo stanno nella stessa transazione.
            return back()->with($this->flashError($e->getMessage()));
        }

        // Decisione 1311: l'acconto stornato era già scalato da una rata; lo scalo è tolto e la rata torna da pagare. Le rate toccate si riallineano come le altre.
        foreach ($action->scaliTolti as $t) {
            $coppie->push([$t['rata_id'], $t['persona_id'], false]);
            $rateIds[] = $t['rata_id'];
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

        if ($eUnoSpostamento) {
            return back()->with($this->flashSuccess('Spostamento annullato: l\'acconto è tornato dov\'era' . ($rateIds === [] ? '.' : ' e le rate tornano da pagare.')));
        }

        if ($action->scaliTolti !== []) {
            $dove = collect($action->scaliTolti)->map(fn ($t) => 'la rata ' . $t['numero_rata'] . ' del ' . \Carbon\CarbonImmutable::parse($t['data'])->format('d/m/Y')
                . ' per ' . \App\Helpers\MoneyHelper::format($t['importo']))->implode(', ');

            return back()->with($this->flashSuccess('Storno completato. L\'acconto era già scalato: lo scalo è tolto e torna da pagare ' . $dove . '.'));
        }

        $frase = $rimesso === null ? null : \App\Services\Gestionale\Incassi\OrdineDelleDate::fraseDelRimesso($rimesso);

        return back()->with($this->flashSuccess('Storno completato e scadenziario utenti aggiornato.' . ($frase === null ? '' : ' ' . $frase)));
    }

    /** La persona dell'incasso, per rimettere in ordine i suoi versamenti dopo lo storno: null per l'incasso di più persone o senza una persona. */
    private static function personaDellIncasso(ScritturaContabile $incasso): ?int
    {
        $p = app(\App\Services\Gestionale\Ricevute\PersoneDegliIncassi::class)->di([(int) $incasso->id])[(int) $incasso->id] ?? [];

        return ($p['piu_persone'] ?? []) === [] && ($p['posizione'] ?? null) !== null ? (int) $p['posizione'] : null;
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
        $spostamento = $scrittura->tipo_movimento === TipoMovimentoContabile::SPOSTAMENTO_ACCONTO && $scrittura->scrittura_padre_id === null;
        if ((int) $scrittura->condominio_id !== (int) $condominio->id || ($scrittura->tipo_movimento !== TipoMovimentoContabile::INCASSO_RATA && ! $spostamento)) {
            abort(404);
        }
        $scrittura->load(['quotePagate', 'figlie.quotePagate', 'figlie.righe', 'righe']);

        // Lo spostamento di un acconto (Coda 1078): nessun avviso di crediti usati, ma la frase di che cosa fa lo storno, o perché si rifiuta.
        if ($spostamento) {
            $rifiuto = StornoIncassoRateAction::giaStornata((int) $scrittura->id) ? null : StornoIncassoRateAction::rifiutoDelloSpostamento($scrittura);

            return response()->json([
                'voci' => [], 'frase' => null, 'ricevuta' => null,
                'scalo' => ['frase' => $rifiuto ?? StornoIncassoRateAction::fraseDelloSpostamento($scrittura), 'blocca' => $rifiuto !== null],
                'natura' => self::dateDelloStorno($condominio, $scrittura),
            ]);
        }

        return response()->json($avviso->perIncasso($scrittura) + [
            'ricevuta' => self::fraseDellaRicevuta($scrittura),
            // Decisione 1311: l'acconto già scalato da una rata, e che cosa farà lo storno (o perché si rifiuta).
            'scalo'    => self::scaloDelloStorno($scrittura),
            // Coda 1092: i versamenti dopo questo che, stornato lui, cambiano rata; la casella «Rimetti in ordine anche i versamenti dopo» li mostra. Null se
            // nessuno, se l'incasso è già stornato o è di più persone.
            'ordine'   => self::ordineDopoLoStorno($condominio, $scrittura),
            // Da quale data vale ognuna delle due nature, nel giorno dell'amministratore: la conferma lo scrive accanto alla scelta, e dice
            // prima di confermare se l'errore, in un esercizio chiuso, vale da oggi (decisione 217, D1).
            'natura'   => self::dateDelloStorno($condominio, $scrittura),
        ]);
    }

    /**
     * Lo storno di un acconto già scalato da una rata toglie anche lo scalo, e la rata torna da pagare (decisione 1311): la frase che lo dice prima del
     * clic, con lo stesso calcolo dello storno (`ScaloDegliAcconti::cheCosaTogliereLoStorno`), in sola lettura. Se la quota è stata portata nel nuovo da
     * una chiusura, lo storno si rifiuta e la frase è quella del rifiuto, con `blocca` vero. Senza scali da toccare, o per un incasso già stornato, niente.
     *
     * @return array{frase: ?string, blocca: bool}
     */
    private static function scaloDelloStorno(ScritturaContabile $incasso): array
    {
        if (StornoIncassoRateAction::giaStornata((int) $incasso->id)) {
            return ['frase' => null, 'blocca' => false];
        }
        $r = app(\App\Services\Gestionale\ScaloDegliAcconti::class)->cheCosaTogliereLoStorno($incasso);
        if ($r['rifiuto'] !== null) {
            return ['frase' => $r['rifiuto'], 'blocca' => true];
        }
        if ($r['tolti'] === []) {
            return ['frase' => null, 'blocca' => false];
        }
        $frasi = collect($r['tolti'])->map(fn ($t) => 'L\'acconto di ' . $t['persona'] . ' è già scalato dalla rata ' . $t['numero_rata'] . ' del '
            . \Carbon\CarbonImmutable::parse($t['data'])->format('d/m/Y') . ': con lo storno lo scalo si toglie e la rata torna da pagare per '
            . \App\Helpers\MoneyHelper::format($t['importo']) . '.');

        return ['frase' => $frasi->implode(' '), 'blocca' => false];
    }

    /** @return array<string, mixed>|null la proposta di {@see \App\Services\Gestionale\Incassi\OrdineDelleDate::anteprima()} senza l'incasso */
    private static function ordineDopoLoStorno(Condominio $condominio, ScritturaContabile $incasso): ?array
    {
        if (StornoIncassoRateAction::giaStornata((int) $incasso->id) || ($persona = self::personaDellIncasso($incasso)) === null) {
            return null;
        }
        $p = app(\App\Services\Gestionale\Incassi\OrdineDelleDate::class)->anteprima($condominio, $persona, null, $incasso);

        return $p['spostati'] === [] ? null : $p;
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
