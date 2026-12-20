<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Eventi\Utenti;

use App\Http\Controllers\Controller;
use App\Models\Evento;
use App\Enums\EventoTipo;
use App\Models\Gestionale\RataQuote;
use App\Services\Gestionale\CreditoService;
use App\Services\Gestionale\InboxService;
use App\Support\Portale\BonificoSegnalabile;
use App\Helpers\MoneyHelper; 
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

class PaymentReportingController extends Controller
{
    use AuthorizesRequests;

    public function __invoke(Request $request, Evento $evento)
    {
        $this->authorize('reportPayment', $evento);
        // Con «I condòmini vedono la loro posizione» spento il bonifico non si segnala (1505), nemmeno con una richiesta scritta a mano: niente compito
        // per lo studio. Come la ricevuta e l'estratto conto del portale, 404.
        abort_if(BonificoSegnalabile::spento($evento), 404);

        $currentStatus = $evento->meta['status'] ?? 'pending';

        // Blocchi di sicurezza
        if ($currentStatus === 'paid') return back()->with('error', $this->giaAPosto($evento->meta ?? []));
        if ($currentStatus === 'reported') return back()->with('info', 'Già segnalato.');

        // Su una rata senza niente da versare, o che lo studio non ha ancora emesso, la segnalazione non ha oggetto: si rifiuta prima di scrivere
        // qualsiasi cosa. «Niente da versare» viene prima: quella rata non si segnala nemmeno dopo l'emissione.
        if (($rifiuto = $this->nienteDaVersare($evento->meta ?? []) ?? $this->nonEmessa($evento->meta ?? [])) !== null) {
            return back()->withErrors(['evento' => $rifiuto]);
        }
        // Il credito della gestione della rata la copre per intero (decisioni 1536 e 1554 (4)): la pagina non mostra «Ho fatto il bonifico», e una
        // richiesta scritta a mano non scrive un compito per lo studio. Anche con «usa il credito»: lo studio la compensa da sé.
        if (BonificoSegnalabile::copertaDalCredito($request, $evento)) {
            return back()->withErrors(['evento' => 'Il credito che hai su questa gestione copre già questa rata: la compensa lo studio, non devi fare altro.']);
        }

        $persona = $evento->anagrafiche->first()?->id;
        $rifiuto = null;

        $esito = DB::transaction(function () use ($request, $evento, $persona, &$rifiuto) {
            // Il promemoria riletto sotto lock (giro di verifica della 1.11.0-beta.37, C-R5): la registrazione di un
            // passaggio o il suo annullamento possono averne appena riscritto importi e stato, o averlo tolto. La
            // segnalazione parte da quelli, non dalla copia letta all'apertura della richiesta. Prima le righe ponte della
            // persona, poi il promemoria: lo stesso ordine di `AnnullaPassaggioAction`, che altrimenti si incrocerebbe con
            // l'aggancio del compito qui sotto.
            if ($persona !== null) {
                DB::table('anagrafica_evento')->where('anagrafica_id', $persona)->lockForUpdate()->pluck('id');
            }
            $evento = Evento::whereKey($evento->id)->lockForUpdate()->first();
            if ($evento === null) {
                return 'sparito';
            }
            $statoAdesso = $evento->meta['status'] ?? 'pending';
            if ($statoAdesso === 'paid' || $statoAdesso === 'reported') {
                return $statoAdesso;
            }
            // Fra l'apertura della richiesta e il lock l'emissione può essere stata annullata, o un incasso può aver già portato il restante a zero.
            if (($rifiuto = $this->nienteDaVersare($evento->meta ?? []) ?? $this->nonEmessa($evento->meta ?? [])) !== null) {
                return 'non_segnalabile';
            }

            // 1. Rileva intento credito dal frontend
            $intentUsaCredito = $request->boolean('intent_usa_credito');
            // Nota: I valori dal frontend arrivano in centesimi
            $creditoRichiestoCentesimi = $intentUsaCredito ? (int) $request->input('credito_richiesto', 0) : 0;
            // Il credito dichiarato ha un tetto: il credito della Rata 0 ancora spendibile, riletto sotto lock, e il restante della rata.
            if ($intentUsaCredito && ($rifiuto = $this->creditoFuoriMisura($evento, $persona, $creditoRichiestoCentesimi)) !== null) {
                return 'credito_fuori_misura';
            }

            // 2. Aggiorna stato evento utente (RESETTA RIFIUTO)
            $meta = $evento->meta;
            $meta['status'] = 'reported'; 
            $meta['reported_at'] = now()->toIso8601String();
            
            if ($intentUsaCredito) {
                $meta['intent_usa_credito'] = true;
                $meta['credito_richiesto'] = $creditoRichiestoCentesimi;
            } elseif (isset($meta['intent_usa_credito'])) {
                // Questa segnalazione non chiede credito: quella di prima non tiene più impegnato niente (la cifra resta, dice che cosa era stato chiesto).
                $meta['intent_usa_credito'] = false;
            }

            // PULIZIA: Se era stato rifiutato, rimuoviamo la motivazione
            if (isset($meta['rejection_reason'])) {
                unset($meta['rejection_reason']);
                unset($meta['rejected_at']);
            }
            // E la frase della segnalazione di prima (dove era andato il versamento): questa è una segnalazione nuova.
            unset($meta['esito_segnalazione'], $meta['segnalazione_chiusa_il']);

            $evento->update(['meta' => $meta]);

            // 3. Prepara dati e calcoli per il Task Admin
            $anagrafica = $evento->anagrafiche->first();
            $nomeAnagrafica = $anagrafica ? $anagrafica->nome : 'Condòmino';
            $condominioId = $evento->condomini->first()?->id;
            
            $totaleRataCentesimi = $meta['importo_restante'] ?? 0;
            
            // La matematica pura: Bonifico atteso = Totale Rata - Credito prelevato
            $importoBancaCentesimi = max(0, $totaleRataCentesimi - $creditoRichiestoCentesimi);
            
            // REFACTOR: Utilizzo del MoneyHelper per la formattazione testuale
            $importoFormat = MoneyHelper::format($importoBancaCentesimi);
            $creditoFormat = MoneyHelper::format($creditoRichiestoCentesimi);

            // 4. Costruisci il messaggio perfetto per la Inbox
            if ($intentUsaCredito) {
                if ($importoBancaCentesimi > 0) {
                    // Scenario A: Credito parziale + Bonifico differenza
                    $descrizioneTask = "Il condòmino {$nomeAnagrafica} ha richiesto di usare {$creditoFormat} del suo salvadanaio e ha segnalato di aver pagato la differenza di {$importoFormat} in banca.\n\nVerifica l'estratto conto e registra l'incasso compensando il credito.";
                } else {
                    // Scenario B: Credito capiente (Nessun bonifico)
                    $descrizioneTask = "Il condòmino {$nomeAnagrafica} ha richiesto di usare {$creditoFormat} del suo salvadanaio per saldare interamente questa rata.\n\nNessun incasso bancario previsto (" . MoneyHelper::format(0) . "). Clicca per confermare la compensazione.";
                }
            } else {
                // Scenario C: Pagamento standard
                $descrizioneTask = "Il condòmino {$nomeAnagrafica} ha segnalato di aver pagato l'intero importo di {$importoFormat}.\n\nVerifica l'estratto conto bancario e registra l'incasso.";
            }

            // 5. Crea Task Admin tramite Builder
            $adminEvent = InboxService::createTask(
                tipo: EventoTipo::VERIFICA_PAGAMENTO,
                title: "Verifica Incasso: {$evento->title}",
                description: $descrizioneTask,
                // Il giorno di Roma della segnalazione («segnalato il»), scritto come l'agenda scrive le ore.
                scadenza: \App\Helpers\DateHelper::adessoComeSiLegge(),
                createdByUserId: Auth::id(),
                condominioId: $condominioId,
                context: [
                    'related_event_id' => $evento->id,
                    'rata_id'          => $meta['context']['rata_id'] ?? null,
                    'piano_rate_id'    => $meta['context']['piano_rate_id'] ?? null,
                    'anagrafica_id'    => $anagrafica?->id
                ],
                actionUrl: null, // Assegnato dopo
                extraMeta: [
                    'intent_usa_credito' => $intentUsaCredito,
                    'condominio_nome'    => $meta['condominio_nome'] ?? '',
                    'importo_dichiarato' => $importoBancaCentesimi, // Quello atteso in banca
                ],
                eventableType: $evento->eventable_type,
                eventableId: $evento->eventable_id
            );

            if ($anagrafica) $adminEvent->anagrafiche()->attach($anagrafica->id);

            // 6. Genera Link Operativo per aprire IncassoRateNew.vue
            if ($condominioId) {
                $actionUrlParams = [
                    'condominio'            => $condominioId,
                    'prefill_rata_id'       => $meta['context']['rata_id'] ?? null,
                    'prefill_anagrafica_id' => $anagrafica?->id,
                    // REFACTOR: Utilizzo del MoneyHelper per convertire in float (es. 124.57) per l'URL
                    'prefill_importo'       => MoneyHelper::fromCents($importoBancaCentesimi),
                    'prefill_descrizione'   => $intentUsaCredito ? "Compensazione rata e saldo" : "Saldo rata condominiale",
                    'related_task_id'       => $adminEvent->id 
                ];

                // Passiamo l'intento via URL così Vue sa cosa fare!
                if ($intentUsaCredito) {
                    $actionUrlParams['intent_usa_credito'] = 'true';
                }

                $adminMeta = $adminEvent->meta;
                // Il percorso, non l'indirizzo intero: il collegamento non dipende dall'indirizzo del sito.
                $adminMeta['action_url'] = route('admin.gestionale.movimenti-rate.create', $actionUrlParams, false);
                $adminEvent->update(['meta' => $adminMeta]);
            }

            return null;
        });

        return match ($esito) {
            'non_segnalabile', 'credito_fuori_misura' => back()->withErrors(['evento' => $rifiuto]),
            'paid' => back()->with('error', $this->giaAPosto($evento->fresh()?->meta ?? [])),
            'reported' => back()->with('info', 'Già segnalato.'),
            'sparito' => back()->with('error', 'Questa rata è cambiata nel frattempo: ricarica la pagina.'),
            default => back()->with('success', 'Segnalazione inviata con successo.'),
        };
    }

    /** La rata non ha niente da versare: è pagata, o la chiusura dell'esercizio l'ha portata nel nuovo (1.13.0-beta.3). */
    private function giaAPosto(array $meta): string
    {
        if ((int) ($meta['importo_riportato'] ?? 0) === 0) {
            return 'Già pagata.';
        }

        return 'Questa rata è stata riportata ' . (filled($meta['riportata_nel'] ?? null) ? 'nel ' . $meta['riportata_nel'] : 'nel nuovo esercizio') . ': qui non c\'è niente da versare.';
    }

    /**
     * Il rifiuto del credito dichiarato, o `null` se sta nel tetto. Il tetto è il credito della Rata 0 del piano della rata ancora spendibile
     * ({@see CreditoService::nettoSpendibile()}, sulle quote rilette con il lock), meno quello che la stessa persona ha già chiesto in segnalazioni ancora in
     * verifica sullo stesso piano ({@see CreditoService::creditoGiaDichiarato()}), e il restante della rata. Si rifiuta con la cifra, non si taglia:
     * il condòmino deve sapere che cosa ha segnalato.
     */
    private function creditoFuoriMisura(Evento $evento, ?int $persona, int $credito): ?string
    {
        if ($credito < 1) {
            return 'Il credito da usare deve essere più di zero.';
        }
        $pianoId = $evento->meta['context']['piano_rate_id'] ?? null;
        $spendibile = 0;
        $dichiarato = 0;
        if ($pianoId !== null && $persona !== null) {
            $quote = RataQuote::whereHas('rata', fn ($r) => $r->where('piano_rate_id', (int) $pianoId)->where('numero_rata', 0))
                ->where('anagrafica_id', $persona)->lockForUpdate()->get();
            $spendibile = CreditoService::nettoSpendibile($quote);
            $dichiarato = app(CreditoService::class)->creditoGiaDichiarato((int) $pianoId, $persona, (int) $evento->id, conBlocco: true);
        }
        $tetto = min(max(0, $spendibile - $dichiarato), max(0, (int) ($evento->meta['importo_restante'] ?? 0)));
        if ($tetto < 1) {
            return $spendibile > 0 && $dichiarato >= $spendibile
                ? "Il tuo credito è già dichiarato su un'altra rata. Ricarica la pagina."
                : 'Su questa rata il credito non si può usare.';
        }

        return $credito > $tetto ? 'Puoi usare al massimo ' . MoneyHelper::format($tetto) . ' di credito su questa rata. Ricarica la pagina.' : null;
    }

    /**
     * Il rifiuto della segnalazione di una rata non emessa, o `null`. Il portale non la offre, e la lettura è la sua: `is_emitted` falso (anche 0, '0',
     * 'false'), salvo una segnalazione rifiutata, che il portale lascia rifare. Un promemoria scritto prima del campo non ce l'ha e passa come prima.
     */
    private function nonEmessa(array $meta): ?string
    {
        // La regola è quella di `segnalabile` nel portale: un posto solo (tappa 13, T-S2).
        if (! BonificoSegnalabile::nonEmessa($meta)) {
            return null;
        }

        return 'La rata non è ancora emessa: la puoi segnalare quando lo studio la emette.';
    }

    /**
     * Il rifiuto della segnalazione quando sulla rata non resta niente da versare, o `null` se la segnalazione ha un oggetto.
     *
     * Si guarda il valore solo se `importo_restante` c'è: un promemoria costruito a mano senza la chiave non si rifiuta. Il
     * rifiuto dice perché e che cosa fare (niente: la compensazione, se c'è, la registra l'amministratore).
     */
    private function nienteDaVersare(array $meta): ?string
    {
        if (! BonificoSegnalabile::nienteDaVersare($meta)) {
            return null;
        }

        $daCompensare = (int) ($meta['da_compensare'] ?? 0);

        return $daCompensare > 0
            ? 'Su questa rata non resta niente da versare: la compensazione di ' . MoneyHelper::format($daCompensare) . " la registra l'amministratore. Non devi fare altro."
            : 'Su questa rata non resta niente da versare. Non devi fare altro.';
    }
}
