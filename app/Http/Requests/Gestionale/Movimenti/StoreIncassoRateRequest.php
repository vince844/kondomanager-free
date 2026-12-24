<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Gestionale\Movimenti;

use App\Helpers\DateHelper;
use Illuminate\Foundation\Http\FormRequest;

class StoreIncassoRateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // È condòmino di questo stabile chi è **nel pivot** `anagrafica_condominio`
            // **oppure** chi **possiede un'unità** qui. Servono entrambi i criteri, e
            // nessuno dei due basta da solo.
            //
            // ## Perché il solo pivot non bastava
            //
            // La schermata **propone** i paganti con l'altro criterio
            // (`IncassoRateController:125`, `whereHas('immobili')`): il modulo offriva una
            // persona che poi il server rifiutava, con un messaggio incomprensibile a chi
            // aveva scelto un nome dall'elenco che il gestionale stesso gli aveva dato.
            //
            // Sull'**importato** le due divergevano sempre, perché l'importatore popola le
            // unità e non il pivot: misurato l'11/08/2026 su «Le Terrazze», 16 anagrafiche con
            // unità e 0 nel pivot. Un amministratore importava lo stabile e **non poteva
            // registrare un solo incasso** — vedi la coda ⑫ in roadmap.
            //
            // ## Perché le sole unità non bastano
            //
            // Il pivot copre un caso che le unità non danno: una persona associata al
            // condominio che **non possiede niente** — accesso al portale, consiglieri. A
            // database esiste davvero. Toglierlo le leverebbe un diritto che aveva.
            //
            // ⚠️ **Quello che la regola continua a impedire, ed è la ragione per cui esiste:**
            // intestare un incasso a un'anagrafica di un **altro** condominio. Allargare il
            // criterio non apre quella porta — è blindato da
            // `tests/Feature/Gestionale/PaganteDelCondominioTest.php`, dove il test
            // sull'estraneo conta quanto quelli sui casi ammessi.
            //
            // `integer` davanti, dalla Fase 1-bis della beta.40 (reperto R5): `exists` su un **array** controlla ogni
            // elemento e passa, e poi `(int)` di un array non vuoto vale 1 — l'incasso si legava alla prima anagrafica
            // del database, anche di un altro palazzo.
            'pagante_id' => ['required', 'integer', $this->personaDelCondominio()],

            // L'unità con cui la pagina ha cercato, se la ricerca era per unità: la riga è di quell'unità, e l'incasso paga solo le quote del pagante lì.
            // Senza, la riga è della persona, con tutte le sue unità.
            'unita_cercata_id' => [
                'nullable', 'integer',
                \Illuminate\Validation\Rule::exists('immobili', 'id')->where('condominio_id', $this->route('condominio')?->id),
            ],

            // Coda 167, 1.11.0-beta.40 (decisione 30): chi ha versato davvero, se non è la posizione — il compratore che
            // salda l'arretrato del venditore, il figlio che paga per la madre. La stessa regola del pagante, e non
            // «qualunque anagrafica»: le anagrafiche sono comuni a tutti i condomìni, e un id qualunque legherebbe un
            // incasso di questo condominio a una persona di un altro. Il figlio senza unità si associa prima al
            // condominio dall'anagrafica, ed entra dal pivot.
            'versato_da_id' => ['nullable', 'integer', $this->personaDelCondominio()],

            // Decisione 30.7 (Fase 1-bis della beta.40): con «Versato da», del denaro versato e un credito della posizione
            // in gioco, le strade legittime sono due — il credito resta al debitore (prima i soldi versati) o si usa
            // adesso (e la parte in più va a chi ha versato). Dipende da un accordo fra le due persone che il programma
            // non conosce: sceglie l'amministratore, e senza la sua scelta l'incasso non parte. Senza «Versato da», o
            // senza denaro, le due strade coincidono e la domanda non si pone.
            'credito_prima' => [
                'nullable', 'boolean',
                \Illuminate\Validation\Rule::requiredIf(fn () => $this->sceltaSulCreditoNecessaria()),
            ],

            // Decisione 30.8: la rata di chi ha versato su cui va la parte in più, scelta dall'amministratore. Deve essere
            // **sua**, di una rata **emessa** (una bozza bloccherebbe il ricalcolo del piano, precisazione 30.3) e di
            // **questo** condominio. Senza «Versato da» non c'è nessuna quota che la regola accetti.
            'quota_parte_in_piu_id' => [
                'nullable', 'integer',
                \Illuminate\Validation\Rule::exists('rate_quote', 'id')
                    ->where('anagrafica_id', is_scalar($this->input('versato_da_id')) ? (int) $this->input('versato_da_id') : 0)
                    ->where(fn ($q) => $q->where('importo', '>', 0))
                    ->whereIn('rata_id', fn ($q) => $q->select('rate.id')->from('rate')
                        ->join('piani_rate', 'rate.piano_rate_id', '=', 'piani_rate.id')
                        ->where('piani_rate.condominio_id', $this->route('condominio')?->id)
                        ->where('rate.stato', 'emessa')),
            ],

            // Decisione 30.11: il credito di una gestione può coprire rate di un'altra? Lo sceglie l'amministratore; il
            // motore lo pretende quando cambierebbe il risultato (`PianoCreditoIncasso`, `serve_scelta`).
            'credito_fra_gestioni' => ['nullable', 'boolean'],

            // L'imputazione dichiarata (decisioni 217 e 218): quando la distribuzione non segue l'ordine delle scadenze, chi ha scelto a che
            // cosa va il versamento. «Indicata da chi ha versato» o «scelta da te», tutte e due con la nota facoltativa (decisione 219: chi
            // registra cento incassi fuori ordine non scrive cento volte la stessa frase). Il server rifà il calcolo (`OrdineImputazione`) e
            // usa la scelta solo se la distribuzione si discosta: senza, l'incasso si registra lo stesso, «fuori ordine, non dichiarata».
            'imputazione_scelta' => ['nullable', 'string', \Illuminate\Validation\Rule::in(\App\Services\Gestionale\Incassi\OrdineImputazione::SCELTE)],
            'imputazione_nota' => ['nullable', 'string', 'max:255'],
            // «Versamento dell'accordo»: la persona ha un accordo di rientro in corso e il versamento va alle rate che l'accordo copre, prima gli
            // interessi e le spese, poi il capitale più vecchio. Senza, un versamento va alle rate correnti: le parti coperte escono dall'ordine.
            'versamento_accordo' => ['nullable', 'boolean'],
            // Coda 1092 (decisione 1377): «Rimetti in ordine». Il versamento ha una data prima di altri della stessa persona già registrati: con il sì
            // dell'amministratore il server annulla quelli che cambiano rata e li registra di nuovo, con la stessa data e la stessa cifra, nella stessa
            // transazione. L'impronta è quella della proposta che la finestra ha mostrato: se nel frattempo è cambiata, il server non scrive e lo dice.
            'rimetti_in_ordine' => ['nullable', 'boolean'],
            // Obbligatoria per scrivere; la finestra che la calcola (la stessa richiesta, sulla rotta dell'anteprima) non ce l'ha ancora.
            'impronta_ordine' => ['nullable', \Illuminate\Validation\Rule::requiredIf(fn () => $this->boolean('rimetti_in_ordine')
                && ! $this->routeIs('*movimenti-rate.rimetti-in-ordine.anteprima-incasso')), 'string', 'regex:/^[0-9a-f]{64}$/'],

            // L'attività della posta in arrivo che l'incasso chiude (arrivo da una segnalazione). Il perimetro del
            // condominio lo applica `IncassoRateController::store()` cercandola fra le attività di questo condominio:
            // un'attività sparita nel frattempo non deve impedire di registrare l'incasso.
            'related_task_id' => ['nullable', 'integer'],
            // Il compito da cui si è aperta la pagina, se chi registra ha poi cambiato persona: `store()` lo chiude solo se il versamento lo riguarda.
            'dal_compito_id' => ['nullable', 'integer'],
            // I bonifici segnalati che lo studio ha detto diversi da questo incasso (Coda 1244): come sopra, li cerca `store()` fra i compiti del condominio.
            'altro_versamento_di' => ['nullable', 'array', 'max:60'],
            'altro_versamento_di.*' => ['integer'],

            // Scopati per condominio: StoreIncassoRateAction fa Cassa::findOrFail e
            // RataQuote::whereIn senza filtro di appartenenza, quindi un id altrui
            // arrivava fino alla scrittura contabile.
            // `integer` su ogni id che arriva dal browser (Coda 208, chiusa nella 1.11.0-beta.40, decisione 30.17): un elenco
            // passava `exists` elemento per elemento, e poi `(int)` di un elenco vale 1 — la gestione n.1 di un altro
            // palazzo, o una pagina d'errore. Lo stesso schema del reperto R5 su `pagante_id`.
            // Un incasso tutto a credito («Usa credito», nessun denaro) non passa da una cassa: la risorsa si chiede solo con un importo.
            'cassa_id' => [
                \Illuminate\Validation\Rule::requiredIf(fn () => is_numeric($this->input('importo_totale')) && (float) $this->input('importo_totale') > 0),
                'nullable',
                'integer',
                // Il tipo è vincolato: un fondo è una partizione contabile del c/c,
                // non una cassa su cui incassare. Il form espone solo banca/contanti,
                // ma senza questo whereIn il vincolo via API non esisteva (beta.19).
                \Illuminate\Validation\Rule::exists('casse', 'id')
                    ->where('condominio_id', $this->route('condominio')?->id)
                    ->whereIn('tipo', ['banca', 'contanti', 'virtuale']),
            ],
            // L'acconto sta in una gestione: la scelta si chiede, e la gestione la dice la pagina.
            'gestione_id' => [
                \Illuminate\Validation\Rule::requiredIf(fn () => $this->boolean('acconto')),
                'nullable',
                'integer',
                \Illuminate\Validation\Rule::exists('gestioni', 'id')
                    ->where('condominio_id', $this->route('condominio')?->id),
            ],
            // La gestione su cui va la parte in più senza «Versato da», quando l'incasso paga rate di più gestioni. Che sia una delle gestioni pagate lo
            // controlla l'azione, sulle righe: qui basta che sia una gestione di questo condominio.
            'gestione_parte_in_piu_id' => [
                'nullable',
                'integer',
                \Illuminate\Validation\Rule::exists('gestioni', 'id')
                    ->where('condominio_id', $this->route('condominio')?->id),
            ],
            'data_pagamento' => 'required|date|before_or_equal:'.DateHelper::oggiUtente(),
            
            // MODIFICA 1: Permettiamo importo_totale a 0. 
            // Se una rata è coperta al 100% dal credito, in cassa entrano 0 contanti!
            // L'acconto è denaro che entra: più di zero.
            'importo_totale' => $this->boolean('acconto') ? 'required|numeric|gt:0' : 'required|numeric|min:0', 
            
            'descrizione' => 'nullable|string|max:255',
            'eccedenza' => 'nullable|numeric|min:0',
            // Decisione 529: un incasso dell'erede può avere solo il debito ereditato (`debito_ereditato`), senza righe sulle sue quote.
            // Decisione 1311: il versamento di chi non ha nessuna rata nella gestione si registra come acconto (`acconto`), senza righe. Che la persona non abbia
            // rate lo ricontrolla l'azione sul database: il flag da solo non basta.
            'acconto' => ['nullable', 'boolean'],
            // Tappa 7, decisione 1352 (2): il versamento «in anticipo, per le rate dell'esercizio dopo»: un acconto sull'ordinaria anche con rate dell'esercizio in corso.
            'acconto_anno_dopo' => ['nullable', 'boolean'],
            'dettaglio_pagamenti' => $this->boolean('acconto') ? ['nullable', 'array', 'max:0'] : ['array', 'required_without:debito_ereditato'],

            // Decisione 529: il versamento dell'erede sul suo debito ereditato, per successione (e gestione), in euro come gli altri importi: l'azione lo
            // porta in centesimi una volta sola (`MoneyHelper::toCents`). Fuori da `dettaglio_pagamenti`, perché il debito ereditato non è una quota dell'erede.
            // Che la successione sia sua e che l'importo stia nella sua parte lo controlla l'azione, sulla lettura del debito ereditato.
            'debito_ereditato' => ['nullable', 'array'],
            'debito_ereditato.*.subentro_id' => [
                'required', 'integer',
                \Illuminate\Validation\Rule::exists('subentri', 'id')->where('condominio_id', $this->route('condominio')?->id)->where('tipo_passaggio', 'successione'),
            ],
            'debito_ereditato.*.gestione_id' => ['nullable', 'integer'],
            'debito_ereditato.*.importo' => ['required', 'numeric', 'gt:0'],
            // Decisione 529: un versamento sulla rata del defunto dopo la successione copre il debito degli eredi (sì) o resta al defunto (no). Decide
            // l'amministratore: l'azione la chiede quando serve.
            'agli_eredi' => ['nullable', 'boolean'],
            // Decisione 539: a chi è intestata la ricevuta del versamento dell'erede sul debito ereditato: l'erede (di serie), gli eredi del defunto o il
            // defunto. Vale solo con `debito_ereditato`: l'azione la scrive con il versamento.
            'intestatario_ricevuta' => ['nullable', 'string', \Illuminate\Validation\Rule::in(\App\Services\Gestionale\Accessori\VersamentoDegliEredi::INTESTATARI_DELLA_RICEVUTA)],
            // La quota risale al condominio attraverso rate → piani_rate.
            // StoreIncassoRateAction fa RataQuote::findOrFail senza alcun filtro:
            // una quota altrui sarebbe stata incassata sulla cassa di questo condominio.
            'dettaglio_pagamenti.*.rata_id' => [
                'required',
                'integer',
                \Illuminate\Validation\Rule::exists('rate_quote', 'id')->whereIn(
                    'rata_id',
                    fn ($q) => $q->select('rate.id')->from('rate')
                        ->join('piani_rate', 'rate.piano_rate_id', '=', 'piani_rate.id')
                        ->where('piani_rate.condominio_id', $this->route('condominio')?->id)
                ),
            ],
            
            // MODIFICA 2: Accettiamo numeri positivi (pagamenti) e negativi (prelievo credito)
            // L'unico valore che non ha senso è lo zero netto.
            'dettaglio_pagamenti.*.importo' => 'required|numeric|not_in:0',
        ];
    }

    public function messages(): array
    {
        return [
            'impronta_ordine.*' => 'Non riesco a rimettere in ordine: chiudi la finestra e riprova.',
            // La data dopo oggi, con oggi in gg/mm/aaaa e il nome del campo della pagina («Data versamento»), non la frase generica (1.13.0-beta.2).
            'data_pagamento.before_or_equal' => 'La data del versamento non può essere dopo oggi, ' . \Carbon\Carbon::parse(DateHelper::oggiUtente())->format('d/m/Y') . '.',
            'credito_prima.required' => 'Il pagante ha un credito e il versamento è di un\'altra persona: scegli se il credito si usa adesso o resta suo.',
            'quota_parte_in_piu_id.exists' => 'La rata scelta per la parte in più deve essere di chi ha versato, emessa e di questo condominio.',
            'imputazione_nota.max' => 'La nota sull\'imputazione sta in 255 caratteri.',
            'dettaglio_pagamenti.max' => 'Un acconto non ha righe da pagare: se ci sono rate da pagare, registra un incasso.',
            'importo_totale.gt' => 'Per l\'acconto scrivi una cifra più grande di zero.',
            'gestione_id.required' => 'Scegli la gestione dell\'acconto.',
            'dettaglio_pagamenti.required_without' => 'Scegli almeno una rata da pagare, o il debito ereditato da coprire.',
            'debito_ereditato.*.importo.gt' => 'Per il debito ereditato scrivi una cifra più grande di zero.',
            'debito_ereditato.*.subentro_id.exists' => 'La successione del debito ereditato non è di questo condominio.',
            'intestatario_ricevuta.in' => 'Scegli a chi è intestata la ricevuta: chi ha pagato, gli eredi o il defunto.',
        ];
    }

    /**
     * La scelta della decisione 30.7 serve quando c'è «Versato da» (diverso dal pagante), del denaro versato e almeno
     * una riga di credito.
     */
    private function sceltaSulCreditoNecessaria(): bool
    {
        $versatoDa = $this->input('versato_da_id');
        $pagante = $this->input('pagante_id');

        if (! is_scalar($versatoDa) || (int) $versatoDa === 0 || (is_scalar($pagante) && (int) $versatoDa === (int) $pagante)) {
            return false;
        }

        if (! is_numeric($this->input('importo_totale')) || (float) $this->input('importo_totale') <= 0) {
            return false;
        }

        return collect((array) $this->input('dettaglio_pagamenti', []))
            ->contains(fn ($riga) => is_array($riga) && is_numeric($riga['importo'] ?? null) && (float) $riga['importo'] < 0);
    }

    /**
     * Una persona di questo condominio: nel pivot `anagrafica_condominio`, titolare (anche cessato) di un'unità qui, oppure con quote nelle rate di
     * un piano di qui, anche se è stata tolta dal condominio o dissociata dall'unità. La regola è `Anagrafica::delCondominio`, la stessa della scelta
     * del pagante nella pagina e dell'estratto conto.
     */
    private function personaDelCondominio(): \Illuminate\Validation\Rules\Exists
    {
        $condominioId = (int) $this->route('condominio')?->id;

        return \Illuminate\Validation\Rule::exists('anagrafiche', 'id')
            ->where(fn ($q) => $q->whereIn('id', \App\Models\Anagrafica::delCondominio($condominioId)->select('anagrafiche.id')));
    }
}