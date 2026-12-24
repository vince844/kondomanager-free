<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Portale;

use App\Enums\EventoTipo;
use App\Helpers\DateHelper;
use App\Helpers\MoneyHelper;
use App\Http\Controllers\Controller;
use App\Http\Resources\Portale\PalazziDelCondomino;
use App\Models\Evento;
use App\Services\Gestionale\CreditoService;
use App\Services\Gestionale\InboxService;
use App\Support\Portale\BonificoSegnalabile;
use App\Support\Portale\PosizioneDelPortale;
use App\Traits\HandleFlashMessages;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * «Ho fatto il bonifico» della cifra unica (1.13.0-beta.6, Coda 1054, decisioni 1316, 1318 e 1611): il condòmino segnala **un** bonifico per le rate
 * che ha scelto nella finestra, e lo studio riceve **un** compito, con il collegamento all'incasso che porta tutte le rate. Una rata sola passa di qui
 * (una lista di uno); la rotta di prima, `user.eventi.report_payment`, resta per i promemoria di una rata e per le prove, senza il credito (lo toglie
 * solo questa rotta), e la pagina non la usa più.
 *
 * **Il server rifà tutto.** Il browser manda il palazzo, le chiavi dei promemoria scelti e la cifra che ha mostrato, in centesimi: la cifra non entra
 * nei conti, serve solo a sapere se la pagina mostrava le cifre di adesso. Sotto lock (prima le righe ponte della persona, poi i promemoria: l'ordine di
 * {@see \App\Http\Controllers\Eventi\Utenti\PaymentReportingController} e di `AnnullaPassaggioAction`) si rilegge la posizione con la stessa regola
 * della pagina ({@see PosizioneDelPortale::bonifici()}), e ogni promemoria deve essere della persona (la policy `reportPayment`, su ognuno), del
 * palazzo, segnalabile (emesso, con qualcosa da versare, né pagato né già in verifica, non coperto dal credito della sua gestione) e dello stesso
 * bonifico: tutte rate del palazzo, o tutte della stessa gestione che si paga a parte, mai mescolate. Se la cifra ricalcolata non è quella mostrata,
 * il rifiuto e niente scritto. Con l'interruttore della posizione spento, 404 come la ricevuta.
 *
 * Il caso: Mario Rossi il 20/01/2027 sceglie la rata 1 dell'ordinaria (€ 120,00) e la R3 del riscaldamento (€ 80,00) e manda € 200,00. Le due rate
 * vanno in verifica con la stessa `segnalazione_id`; lo studio legge «Verifica incasso: Mario Rossi, € 200,00 per 2 rate», e «Registra l'incasso»
 * apre il modulo con le due rate. Con € 50,00 di credito sull'ordinaria la cifra è € 150,00 e la rata 1 chiede € 50,00 del credito
 * (`credito_richiesto`), che non si offre di nuovo finché lo studio non registra (Coda 1051).
 */
class BonificoDelPortaleController extends Controller
{
    use AuthorizesRequests, HandleFlashMessages;

    public const CIFRE_CAMBIATE = 'Le cifre sono cambiate nel frattempo: ricarica la pagina.';

    public const MESCOLATE = 'Una gestione che si paga a parte ha un bonifico suo: segnala le sue rate da sole.';

    public const GIA_SEGNALATA = 'Una delle rate scelte è già segnalata o pagata: ricarica la pagina.';

    public const NON_EMESSA = 'Una delle rate scelte non è ancora emessa: la puoi segnalare quando lo studio la emette.';

    public const NIENTE_DA_VERSARE = 'Su una delle rate scelte non resta niente da versare. Ricarica la pagina.';

    public const COPERTA = 'Il credito che hai su questa gestione copre già una delle rate scelte: la compensa lo studio, non devi fare altro.';

    public const ALTRO_PALAZZO = 'Le rate scelte devono essere tutte di questo palazzo.';

    public const SPEDITA = 'Segnalazione inviata: lo studio verifica il bonifico sull\'estratto conto e lo registra.';

    /** La richiesta di usare il credito, senza bonifico (decisione 1614). */
    public const CREDITO_CHIESTO = 'Richiesta inviata: lo studio usa il tuo credito e chiude la rata.';

    public function store(Request $request): RedirectResponse
    {
        $dati = $request->validate([
            'condominio' => ['required', 'integer'],
            'promemoria' => ['required', 'array', 'min:1', 'max:60'],
            'promemoria.*' => ['required', 'integer', 'distinct'],
            'importo' => ['required', 'integer', 'min:0'],
        ], [
            'promemoria.required' => 'Scegli almeno una rata.', 'promemoria.min' => 'Scegli almeno una rata.', 'promemoria.max' => 'Troppe rate in un bonifico solo.',
            'importo.*' => self::CIFRE_CAMBIATE, 'condominio.*' => self::ALTRO_PALAZZO, 'promemoria.*.integer' => self::CIFRE_CAMBIATE,
            'promemoria.*.distinct' => self::CIFRE_CAMBIATE, 'promemoria.*.required' => self::CIFRE_CAMBIATE, 'promemoria.array' => 'Scegli almeno una rata.',
        ]);
        $anagrafica = $request->user()?->anagrafica;
        $condominioId = (int) $dati['condominio'];
        abort_unless($anagrafica !== null && in_array($condominioId, PalazziDelCondomino::ids($request), true), 404);
        // «I condòmini possono segnalare i bonifici» spento (decisione 1615): nessuna richiesta dal portale, né il bonifico né il credito. Prima di
        // leggere i promemoria, e senza scrivere niente.
        if (! PosizioneDelPortale::segnalazioniAccese($condominioId)) {
            return back()->withErrors(['bonifico' => __('portale.bonifico.segnalazioni_spente')]);
        }
        $ids = array_values(array_unique(array_map('intval', $dati['promemoria'])));
        $eventi = Evento::query()->whereKey($ids)->with(['condomini', 'anagrafiche'])->get();
        // Un promemoria che non c'è è come uno che non si vede: 404, senza dire quale.
        abort_if($eventi->count() !== count($ids), 404);
        foreach ($eventi as $e) {
            $this->authorize('reportPayment', $e);
            // Con «I condòmini vedono la loro posizione» spento il bonifico non si segnala (1505), nemmeno con una richiesta scritta a mano.
            abort_if(BonificoSegnalabile::spento($e), 404);
            if (! $e->condomini->contains('id', $condominioId)) {
                return back()->withErrors(['bonifico' => self::ALTRO_PALAZZO]);
            }
        }

        $senzaBonifico = false;
        $esito = DB::transaction(function () use ($request, $anagrafica, $condominioId, $ids, $dati, &$senzaBonifico) {
            DB::table('anagrafica_evento')->where('anagrafica_id', $anagrafica->id)->lockForUpdate()->pluck('id');
            $sotto = Evento::query()->whereKey($ids)->lockForUpdate()->get()->keyBy('id');
            if ($sotto->count() !== count($ids)) {
                return self::CIFRE_CAMBIATE;
            }
            foreach ($sotto as $e) {
                $meta = is_array($e->meta) ? $e->meta : [];
                if (($meta['status'] ?? 'pending') === 'paid') {
                    return self::GIA_SEGNALATA;
                }
                if (BonificoSegnalabile::nienteDaVersare($meta)) {
                    return self::NIENTE_DA_VERSARE;
                }
                if (BonificoSegnalabile::nonEmessa($meta)) {
                    return self::NON_EMESSA;
                }
            }
            // La posizione riletta adesso, sotto lock e senza la memoria della richiesta: il credito già chiesto da altre segnalazioni compreso.
            app()->forgetInstance(CreditoService::class);
            $request->attributes->remove('portale.gestioni_a_parte.' . $condominioId);
            $request->attributes->remove('portale.posizione.lettura.' . $condominioId . '.' . $anagrafica->id);
            $lettura = PosizioneDelPortale::leggi($condominioId, $anagrafica, $request);
            // Una rata già segnalata si segnala di nuovo solo se il suo bonifico non la paga più, tutta o in parte (Coda 1244).
            $liberate = array_column(array_filter($lettura['insieme'], fn (array $r) => $r['e_liberata'] ?? false), 'evento_id');
            foreach ($sotto as $e) {
                if (($e->meta['status'] ?? null) === 'reported' && ! in_array((int) $e->id, array_map('intval', $liberate), true)) {
                    return self::GIA_SEGNALATA;
                }
            }
            [$bonifico, $scelte, $rifiuto] = $this->scelteNelBonifico(PosizioneDelPortale::bonifici($lettura), $ids);
            if ($rifiuto !== null) {
                return $rifiuto;
            }
            $daVersare = array_sum(array_column($scelte, 'da_versare'));
            if ($daVersare !== (int) $dati['importo']) {
                return self::CIFRE_CAMBIATE;
            }
            // Niente bonifico da € 0,00 (rilievo U1 della tappa 5, decisione 1614): a zero si passa solo se il credito paga ogni rata scelta, con il credito
            // acceso, e allora è la richiesta di usarlo, non un bonifico.
            if ($daVersare === 0 && (! ($lettura['usa_credito'] ?? true)
                || collect($scelte)->contains(fn (array $r) => (int) $r['dal_credito_ora'] <= 0))) {
                return self::NIENTE_DA_VERSARE;
            }
            $senzaBonifico = $daVersare === 0;

            $compito = $this->compito($lettura, $bonifico, $scelte, $daVersare, $sotto->get($scelte[0]['chiave']), $condominioId);
            foreach ($scelte as $r) {
                /** @var Evento $e */
                $e = $sotto->get($r['chiave']);
                $meta = $e->meta;
                $meta['status'] = 'reported';
                $meta['reported_at'] = now()->toIso8601String();
                // La segnalazione comune: il compito dello studio, che ritrova le sorelle; la cifra del bonifico per «Il bonifico di € 200,00 del 20/01 è
                // in verifica».
                $meta['segnalazione_id'] = (int) $compito->id;
                $meta['importo_segnalato'] = $daVersare;
                if ((int) $r['dal_credito_ora'] > 0) {
                    $meta['intent_usa_credito'] = true;
                    $meta['credito_richiesto'] = (int) $r['dal_credito_ora'];
                } elseif (isset($meta['intent_usa_credito'])) {
                    // Questa segnalazione non chiede credito su questa rata: quella di prima non tiene più impegnato niente.
                    $meta['intent_usa_credito'] = false;
                }
                unset($meta['rejection_reason'], $meta['rejected_at'], $meta['esito_segnalazione'], $meta['segnalazione_chiusa_il']);
                // Senza bonifico la segnalazione è la richiesta «Usa il credito» (rilievo V1): il segno la fa dire così alla pagina, alla Casa e all'email.
                $meta = BonificoSegnalabile::conLaRichiesta($meta, $senzaBonifico);
                $e->update(['meta' => $meta]);
            }

            return null;
        });
        // La memoria del credito già chiesto (`CreditoService`, una per richiesta) è quella di prima della segnalazione: chi legge dopo, nello stesso
        // processo, rilegge.
        app()->forgetInstance(CreditoService::class);

        return $esito !== null ? back()->withErrors(['bonifico' => $esito]) : back()->with($this->flashSuccess($senzaBonifico ? self::CREDITO_CHIESTO : self::SPEDITA));
    }

    /**
     * Il bonifico che ha tutte le rate scelte, le rate scelte nell'ordine del bonifico (dalla scadenza più vecchia), e il rifiuto se una rata non c'è,
     * non si segnala, o le rate stanno in due bonifici diversi.
     *
     * @param  list<array<string, mixed>>  $bonifici
     * @param  list<int>  $ids
     * @return array{0: array<string, mixed>|null, 1: list<array<string, mixed>>, 2: string|null}
     */
    private function scelteNelBonifico(array $bonifici, array $ids): array
    {
        $dove = [];
        foreach ($bonifici as $i => $b) {
            foreach ($b['rate'] as $r) {
                if ($r['chiave'] !== null && in_array((int) $r['chiave'], $ids, true)) {
                    $dove[(int) $r['chiave']] = $i;
                }
            }
        }
        if (count($dove) !== count($ids)) {
            return [null, [], self::CIFRE_CAMBIATE];
        }
        if (count(array_unique($dove)) > 1) {
            return [null, [], self::MESCOLATE];
        }
        $bonifico = $bonifici[reset($dove)];
        $scelte = array_values(array_filter($bonifico['rate'], fn (array $r) => isset($dove[(int) ($r['chiave'] ?? 0)])));
        foreach ($scelte as $r) {
            if ($r['coperta']) {
                return [null, [], self::COPERTA];
            }
            if (! $r['segnalabile']) {
                return [null, [], $r['segnalazione'] === 'in_verifica' ? self::GIA_SEGNALATA : self::CIFRE_CAMBIATE];
            }
        }

        return [$bonifico, $scelte, null];
    }

    /**
     * Il compito dello studio (`VERIFICA_PAGAMENTO`), uno per la segnalazione: «Verifica incasso: Mario Rossi, € 200,00 per 2 rate», con l'elenco delle
     * rate e delle loro cifre e, se c'è credito, la frase per gestione (bozza, pannello E). Il contesto tiene `related_event_id` (la prima rata, per chi
     * legge una rata sola) e aggiunge `related_event_ids` e `rate`; il collegamento all'incasso porta tutte le rate (`prefill_rate_ids`, nell'ordine della
     * scadenza), l'importo da trovare in banca (in euro, come il modulo li vuole), la persona, il compito e la richiesta del credito.
     *
     * @param  array<string, mixed>  $bonifico
     * @param  list<array<string, mixed>>  $scelte
     */
    private function compito(array $lettura, array $bonifico, array $scelte, int $daVersare, Evento $prima, int $condominioId): Evento
    {
        $persona = $lettura['anagrafica'];
        $nome = (string) $persona->nome;
        $n = count($scelte);
        $quante = $n === 1 ? '1 rata' : $n . ' rate';
        $creditoPerGestione = [];
        foreach ($scelte as $r) {
            if ((int) $r['dal_credito_ora'] > 0) {
                $creditoPerGestione[(int) $r['gestione_id']] = ($creditoPerGestione[(int) $r['gestione_id']] ?? 0) + (int) $r['dal_credito_ora'];
            }
        }
        $credito = array_sum($creditoPerGestione);
        // Senza bonifico la richiesta è di usare il credito (decisione 1614): «Usa il credito: Anna Bianchi, rata 1», non «Verifica incasso».
        $titolo = $daVersare > 0
            ? 'Verifica incasso: ' . $nome . ', ' . MoneyHelper::format($daVersare) . ' per ' . $quante
            : 'Usa il credito: ' . $nome . ', ' . ($n === 1 ? mb_strtolower(mb_substr((string) $scelte[0]['nome'], 0, 1)) . mb_substr((string) $scelte[0]['nome'], 1) : $quante);
        $righe = array_map(fn (array $r) => '· ' . $r['nome'] . ($r['gestione'] !== '' ? ' di «' . $r['gestione'] . '»' : '') . ', ' . MoneyHelper::format((int) $r['residuo'])
            // Una parte era già in un altro bonifico segnalato (Coda 1219): lo studio legge perché le rate fanno più della cifra.
            . ((int) $r['gia_segnalato'] > 0 ? ' (' . MoneyHelper::format((int) $r['gia_segnalato']) . ' già segnalati)' : ''), $scelte);
        $frasiDelCredito = [];
        foreach ($creditoPerGestione as $g => $c) {
            $frasiDelCredito[] = 'Chiede di usare ' . MoneyHelper::format($c) . ' del suo credito sulla gestione «' . ($lettura['nomi_gestioni'][$g] ?? $bonifico['gestione'] ?? '') . '».';
        }
        $testa = $daVersare > 0
            ? $nome . ' ha segnalato dal portale un bonifico di ' . MoneyHelper::format($daVersare) . ' per ' . $quante . ':'
            : $nome . ' chiede dal portale di usare il suo credito per ' . ($n === 1 ? 'la rata' : 'le rate') . ', senza bonifico:';
        $descrizione = implode("\n", [$testa, ...$righe]) . ($frasiDelCredito !== [] ? "\n" . implode(' ', $frasiDelCredito) : '')
            . "\n" . ($daVersare > 0 ? 'Verifica l\'estratto conto e registra l\'incasso.' : 'Registra l\'incasso con il credito.');

        $compito = InboxService::createTask(
            tipo: EventoTipo::VERIFICA_PAGAMENTO,
            title: $titolo,
            description: $descrizione,
            // Il giorno di Roma della segnalazione («segnalato il»), scritto come l'agenda scrive le ore.
            scadenza: DateHelper::adessoComeSiLegge(),
            createdByUserId: Auth::id(),
            condominioId: $condominioId,
            context: [
                // La prima rata, come le segnalazioni di una rata: chi legge una rata sola trova quella.
                'related_event_id' => (int) $scelte[0]['chiave'],
                'rata_id' => (int) $scelte[0]['rata_id'],
                'piano_rate_id' => $prima->meta['context']['piano_rate_id'] ?? null,
                'anagrafica_id' => (int) $persona->id,
                // Tutte le rate della segnalazione, nell'ordine della scadenza: la chiusura e «Non serve» le riallineano tutte.
                'related_event_ids' => array_map(fn (array $r) => (int) $r['chiave'], $scelte),
                'rate' => array_map(fn (array $r) => ['rata_id' => (int) $r['rata_id'], 'evento_id' => (int) $r['chiave'], 'residuo' => (int) $r['residuo'],
                    'da_versare' => (int) $r['da_versare'], 'credito' => (int) $r['dal_credito_ora']], $scelte),
            ],
            actionUrl: null,
            extraMeta: [
                'intent_usa_credito' => $credito > 0,
                'condominio_nome' => (string) ($prima->meta['condominio_nome'] ?? ''),
                // Quello atteso in banca.
                'importo_dichiarato' => $daVersare,
                'credito_richiesto' => $credito,
            ],
            eventableType: $prima->eventable_type,
            eventableId: $prima->eventable_id,
        );
        $compito->anagrafiche()->attach($persona->id);

        $parametri = [
            'condominio' => $condominioId,
            'prefill_rata_id' => (int) $scelte[0]['rata_id'],
            'prefill_rate_ids' => implode(',', array_map(fn (array $r) => (int) $r['rata_id'], $scelte)),
            'prefill_anagrafica_id' => (int) $persona->id,
            // Il modulo vuole gli euro: la conversione dai centesimi, una volta sola.
            'prefill_importo' => MoneyHelper::fromCents($daVersare),
            'prefill_descrizione' => $credito > 0 ? ($n === 1 ? 'Compensazione rata e saldo' : 'Compensazione rate e saldo') : ($n === 1 ? 'Saldo rata condominiale' : 'Saldo rate condominiali'),
            'related_task_id' => (int) $compito->id,
        ];
        if ($credito > 0) {
            $parametri['intent_usa_credito'] = 'true';
        }
        $meta = $compito->meta;
        // Il percorso, non l'indirizzo intero: il collegamento non dipende dall'indirizzo del sito.
        $meta['action_url'] = route('admin.gestionale.movimenti-rate.create', $parametri, false);
        $compito->update(['meta' => $meta]);

        return $compito;
    }
}
