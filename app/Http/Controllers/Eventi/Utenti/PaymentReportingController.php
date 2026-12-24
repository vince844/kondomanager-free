<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Eventi\Utenti;

use App\Http\Controllers\Controller;
use App\Models\Evento;
use App\Enums\EventoTipo;
use App\Services\Gestionale\InboxService;
use App\Support\Portale\BonificoSegnalabile;
use App\Traits\HandleFlashMessages;
use App\Helpers\MoneyHelper; 
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

class PaymentReportingController extends Controller
{
    use AuthorizesRequests, HandleFlashMessages;

    public function __invoke(Request $request, Evento $evento)
    {
        $this->authorize('reportPayment', $evento);
        // Con «I condòmini vedono la loro posizione» spento il bonifico non si segnala (1505), nemmeno con una richiesta scritta a mano: niente compito
        // per lo studio. Come la ricevuta e l'estratto conto del portale, 404.
        abort_if(BonificoSegnalabile::spento($evento), 404);
        // «I condòmini possono segnalare i bonifici» spento (decisione 1615): nemmeno da qui, con una richiesta scritta a mano. Le segnalazioni già in
        // verifica restano, e lo studio le chiude come sempre.
        if (BonificoSegnalabile::segnalazioniSpente($evento)) {
            return back()->withErrors(['evento' => __('portale.bonifico.segnalazioni_spente')]);
        }
        // Dalla cifra unica (1.13.0-beta.6, decisione 1611 (2)) il credito lo calcola solo il server, già tolto gestione per gestione dalla cifra di «La
        // mia posizione» ({@see \App\Http\Controllers\Portale\BonificoDelPortaleController}): questa rotta non lo prende più, né come scelta né come
        // cifra. Prima le due regole non si vedevano: Anna Rossi segnalava dalla cifra unica la rata A1 con € 50,00 del suo credito, poi da qui la rata 1
        // con gli stessi € 50,00, e lo studio riceveva due compiti per lo stesso credito. Il rifiuto viene prima di scrivere qualsiasi cosa.
        if ($this->chiedeIlCredito($request)) {
            return back()->withErrors(['evento' => __('portale.bonifico.credito_dalla_posizione')]);
        }

        $currentStatus = $evento->meta['status'] ?? 'pending';

        // Blocchi di sicurezza
        if ($currentStatus === 'paid') return $this->detto('error', $this->giaAPosto($evento->meta ?? []));
        // Già segnalata, a meno che il suo bonifico non la paghi più (Coda 1244). Sotto lock si ricontrolla che la segnalazione sia ancora quella.
        $diNuovo = $currentStatus === 'reported' && BonificoSegnalabile::daSegnalareDiNuovo($request, $evento) ? ($evento->meta['segnalazione_id'] ?? 0) : null;
        if ($currentStatus === 'reported' && $diNuovo === null) return $this->detto('info', 'Già segnalato.');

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

        // Un bonifico già segnalato e non ancora registrato copre la rata, anche se il suo promemoria non lo dice (1.13.0-beta.6, Coda 1219): non se ne
        // segnala un altro. Se ne copre una parte, questo è del resto.
        $giaSegnalato = BonificoSegnalabile::giaSegnalato($request, $evento);
        if ($giaSegnalato === null) {
            return $this->detto('info', 'Già segnalato.');
        }

        $persona = $evento->anagrafiche->first()?->id;
        $rifiuto = null;

        $esito = DB::transaction(function () use ($evento, $persona, $giaSegnalato, $diNuovo, &$rifiuto) {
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
            if ($statoAdesso === 'paid' || ($statoAdesso === 'reported' && ($diNuovo === null || (int) ($evento->meta['segnalazione_id'] ?? 0) !== (int) $diNuovo))) {
                return $statoAdesso;
            }
            // Fra l'apertura della richiesta e il lock l'emissione può essere stata annullata, o un incasso può aver già portato il restante a zero.
            if (($rifiuto = $this->nienteDaVersare($evento->meta ?? []) ?? $this->nonEmessa($evento->meta ?? [])) !== null) {
                return 'non_segnalabile';
            }

            // 1. Aggiorna stato evento utente (RESETTA RIFIUTO)
            $meta = $evento->meta;
            $meta['status'] = 'reported'; 
            $meta['reported_at'] = now()->toIso8601String();
            
            if (isset($meta['intent_usa_credito'])) {
                // Questa segnalazione non chiede credito: quella di prima non tiene più impegnato niente (la cifra resta, dice che cosa era stato chiesto).
                $meta['intent_usa_credito'] = false;
            }

            // PULIZIA: Se era stato rifiutato, rimuoviamo la motivazione
            if (isset($meta['rejection_reason'])) {
                unset($meta['rejection_reason']);
                unset($meta['rejected_at']);
            }
            // E la frase della segnalazione di prima (dove era andato il versamento): questa è una segnalazione nuova. Se quella era la richiesta «Usa il
            // credito», questa è un bonifico, e il segno va via.
            unset($meta['esito_segnalazione'], $meta['segnalazione_chiusa_il']);
            $meta = BonificoSegnalabile::conLaRichiesta($meta, false);

            $evento->update(['meta' => $meta]);

            // 2. Prepara dati e calcoli per il Task Admin
            $anagrafica = $evento->anagrafiche->first();
            $nomeAnagrafica = $anagrafica ? $anagrafica->nome : 'Condòmino';
            $condominioId = $evento->condomini->first()?->id;
            
            // Il bonifico atteso è il restante della rata, senza la parte già segnalata: il credito, da qui, non si chiede più.
            $importoBancaCentesimi = max(0, (int) ($meta['importo_restante'] ?? 0) - $giaSegnalato);
            $importoFormat = MoneyHelper::format($importoBancaCentesimi);

            // 3. Il messaggio per la Inbox
            $descrizioneTask = "Il condòmino {$nomeAnagrafica} ha segnalato di aver pagato l'intero importo di {$importoFormat}.\n\nVerifica l'estratto conto bancario e registra l'incasso.";

            // 4. Crea Task Admin tramite Builder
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
                    'intent_usa_credito' => false,
                    'condominio_nome'    => $meta['condominio_nome'] ?? '',
                    'importo_dichiarato' => $importoBancaCentesimi, // Quello atteso in banca
                ],
                eventableType: $evento->eventable_type,
                eventableId: $evento->eventable_id
            );

            if ($anagrafica) $adminEvent->anagrafiche()->attach($anagrafica->id);

            // La segnalazione di questa rata è il compito nuovo, con la cifra di questo bonifico (come la cifra unica): senza, la rata teneva la
            // `segnalazione_id` e l'`importo_segnalato` di una segnalazione di prima, e «La mia posizione» diceva «Il bonifico di € 200,00 è in verifica»
            // per un bonifico di € 100,00, appeso a un compito già chiuso.
            $meta['segnalazione_id'] = (int) $adminEvent->id;
            $meta['importo_segnalato'] = $importoBancaCentesimi;
            $evento->update(['meta' => $meta]);

            // 5. Genera Link Operativo per aprire IncassoRateNew.vue
            if ($condominioId) {
                $actionUrlParams = [
                    'condominio'            => $condominioId,
                    'prefill_rata_id'       => $meta['context']['rata_id'] ?? null,
                    'prefill_anagrafica_id' => $anagrafica?->id,
                    // REFACTOR: Utilizzo del MoneyHelper per convertire in float (es. 124.57) per l'URL
                    'prefill_importo'       => MoneyHelper::fromCents($importoBancaCentesimi),
                    'prefill_descrizione'   => "Saldo rata condominiale",
                    'related_task_id'       => $adminEvent->id 
                ];

                $adminMeta = $adminEvent->meta;
                // Il percorso, non l'indirizzo intero: il collegamento non dipende dall'indirizzo del sito.
                $adminMeta['action_url'] = route('admin.gestionale.movimenti-rate.create', $actionUrlParams, false);
                $adminEvent->update(['meta' => $adminMeta]);
            }

            return null;
        });

        return match ($esito) {
            'non_segnalabile' => back()->withErrors(['evento' => $rifiuto]),
            'paid' => $this->detto('error', $this->giaAPosto($evento->fresh()?->meta ?? [])),
            'reported' => $this->detto('info', 'Già segnalato.'),
            'sparito' => $this->detto('error', 'Questa rata è cambiata nel frattempo: ricarica la pagina.'),
            default => $this->detto('success', 'Segnalazione inviata con successo.'),
        };
    }

    /** L'esito, anche nella chiave `message`: è la sola che la pagina legge, e senza la finestra si chiudeva in silenzio. */
    private function detto(string $tipo, string $testo): \Illuminate\Http\RedirectResponse
    {
        return back()->with($tipo, $testo)->with($this->flashMessage($tipo, $testo));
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
     * La richiesta chiede di usare il credito: la scelta («usa il credito») o una cifra di credito diversa da zero, anche scritta a mano.
     */
    private function chiedeIlCredito(Request $request): bool
    {
        if ($request->boolean('intent_usa_credito')) {
            return true;
        }
        $cifra = $request->input('credito_richiesto');

        return $cifra !== null && $cifra !== '' && ! (is_numeric($cifra) && (float) $cifra == 0.0);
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
