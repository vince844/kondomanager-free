<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Gestionale\Movimenti;

use App\Enums\Fiscale\MotivoEsclusioneRitenuta;
use App\Enums\Fiscale\NaturaRigaRitenuta;
use App\Services\Gestionale\Duplicati\RicercaFattureSimili;
use App\Http\Requests\Assemblee\LeDelibereDellaFattura;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida i dati per la modifica di una fattura passiva aperta.
 *
 * Differenze rispetto a StoreFatturaRequest:
 *  - fornitore_id e tipo_documento sono immutabili: non accettati né validati
 *  - is_pregresso non accettato (fatture pregresse non modificabili)
 *  - stato_approvazione non accettato (non modificabile con update)
 *  - dati_extra.override_budget non accettato (sforo_motivato blocca a monte; Coda 1014: le due strade dello sforo, urgente e «si approva con il
 *    rendiconto», si scelgono solo alla registrazione, e una fattura con uno sforo si cambia con lo storno)
 *  - Le coperture sopravvenienza non sono accettate (bloccate a monte)
 *  - Obbligatoria la gestione_id per ricostruire la scrittura contabile
 */
class UpdateFatturaRequest extends FormRequest
{
    // 1.12.0-beta.13 (§1.4 del progetto della tappa 2): la delibera della competenza e della spesa imprevista, risolte nel condominio.
    use LeDelibereDellaFattura;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // ⚠️ **Il `min:0` vale solo per la nota di credito, e la distinzione è sostanziale.**
        // Su una fattura ordinaria una riga negativa è legittima e frequente: è lo storno
        // «Oneri di sistema» che ogni bolletta gas porta dentro il documento, e il motore
        // contabile ora la registra correttamente come AVERE sul capitolo. Vietarla qui
        // richiuderebbe con la validazione la porta appena aperta nel servizio.
        //
        // ⚠️ **Su una nota di credito il vincolo è sul DOCUMENTO, non sulla singola riga —
        // corretto il 06/09/2026, beta.19.** Fin qui era `min:0` per riga, e la ragione scritta
        // qui sotto era difendere la guardia `if ($fattura->netto_a_pagare < 0)` di
        // `StornoFatturaController`. Quella guardia **non esiste più**: la beta.19 l'ha
        // sostituita con `tipo_documento === 'nota_credito'`, perché leggeva il segno del netto
        // e dava della nota di credito a una fattura ordinaria a credito. Tolta la premessa,
        // il `min:0` è rimasto in piedi senza il motivo per cui era stato scritto — e ha
        // cominciato a sparare su un valore legittimo.
        //
        // **Il valore legittimo è questo**: la nota che storna una fattura contenente una riga
        // NEGATIVA porta quella riga POSITIVA a database (−1 × −1,80 = +1,80), e il modulo di
        // modifica la rimanda come magnitudine, cioè **−1,80**. Con `min:0` quella nota non era
        // più salvabile: nemmeno una data. E il messaggio diceva all'amministratore di scrivere
        // 1,80 positivo — obbedendo, la nota si gonfiava da −€ 100,15 a −€ 104,54, cioè proprio
        // il difetto che la stessa beta aveva appena chiuso.
        //
        // Quello che va difeso resta vero e si difende dove vive: **una nota di credito deve
        // restare un credito**. Il controllo è sulla somma delle righe, in `withValidator()`.
        $isNotaCredito = $this->route('fattura')?->tipo_documento === 'nota_credito';
        $condominioId = (int) $this->route('condominio')->id;

        return [
            // Coda 165: la conferma dell'avviso quando la nota modificata rettifica una fattura in un piano che ha già
            // incassato. Il servizio la chiede con un secondo invio (R5 della Fase 1-bis).
            'conferma_avviso_nota' => 'nullable|boolean',
            // L'esercizio della fattura si cambia nella modifica (decisione 1097): l'in corso o il terminato del condominio, come nella
            // registrazione. Senza la chiave resta il suo; se cambia, la fattura si sposta solo senza pagamenti e fuori dai piani (`withValidator`).
            'esercizio_id' => [
                'sometimes', 'nullable', 'integer',
                Rule::exists('esercizi', 'id')
                    ->where('condominio_id', $this->route('condominio')->id)
                    ->whereIn('stato', \App\Models\Esercizio::SCRIVIBILI),
            ],
            'gestione_id' => [
                'required',
                Rule::exists('gestioni', 'id')->where('condominio_id', $this->route('condominio')->id),
            ],

            'numero_documento'   => 'required|string|max:50',
            'data_documento'     => 'required|date',
            'data_scadenza'      => 'required|date',
            // La competenza (B2, S6): entrambi gli estremi o nessuno, come in `StoreFatturaRequest`.
            'competenza_dal'     => 'nullable|date|required_with:competenza_al',
            'competenza_al'      => 'nullable|date|required_with:competenza_dal|after_or_equal:competenza_dal',
            'modalita_pagamento' => 'required|string',
            'iban_fornitore'     => 'nullable|string',
            'conto_corrente_id'  => PerimetroFattura::regolaContoDiAddebito($condominioId),
            'applica_ritenuta'   => 'nullable|boolean',
            'dati_extra.fiscal.motivo_esclusione_ritenuta' => [
                'nullable', 'string', Rule::in(array_column(MotivoEsclusioneRitenuta::cases(), 'value')),
                'required_if:applica_ritenuta,false',
            ],
            'dati_extra.fiscal.motivo_esclusione_ritenuta_note' => [
                'nullable', 'string', 'max:500',
                'required_if:dati_extra.fiscal.motivo_esclusione_ritenuta,'.MotivoEsclusioneRitenuta::OVERRIDE_MANUALE->value,
            ],
            'dati_extra.fiscal.conferma_codice_tributo_mancante' => 'nullable|boolean',

            'righe'                      => 'required|array|min:1',
            // Fino a 1000 caratteri, come la riga della fattura elettronica (Coda 1093); oltre, il rifiuto dice quanti ne ha (Coda 1111).
            'righe.*.descrizione'        => StoreFatturaRequest::regolaCausaleRiga(),
            'righe.*.importo_imponibile' => 'required|numeric',
            'righe.*.aliquota_iva'       => 'required|numeric|min:0|max:100',
            'righe.*.conto_id'           => PerimetroFattura::regolaVoce($condominioId),
            'righe.*.immobile_id'        => PerimetroFattura::regolaUnita($condominioId),
            'righe.*.concorre_base_ritenuta' => 'nullable|boolean',
            'righe.*.natura_riga_ritenuta' => [
                'nullable', 'string', Rule::in(array_column(NaturaRigaRitenuta::cases(), 'value')),
            ],

            // ⚠️ Niente più 'file' salvato qui (Coda 102, 1.11.0-beta.12): allegare passava da
            // aggiornaFattura(), che riscrive la contabilità per un file e cancellava ogni
            // allegato esistente. L'upload vive ora in StoreFatturaDocumentoRequest, su una
            // rotta a sé che non tocca le scritture.
            //
            // ⚠️ **'prohibited', non l'assenza della chiave.** Senza validazione un file
            // inviato comunque — un bundle vecchio ancora aperto in una scheda durante un
            // aggiornamento dell'applicazione, o un'integrazione ferma al contratto
            // precedente — veniva ignorato in silenzio: nessun errore, nessun salvataggio,
            // e la risposta restava «Fattura aggiornata con successo». Trovato dalla
            // revisione avversariale della beta.12. Ora fallisce con un messaggio che dice
            // dove allegare davvero, invece di far sparire un file sotto una conferma.
            'file' => ['prohibited'],
        ] + $this->regoleDelleDelibere();
    }

    /** L'esercizio in cui la fattura va dopo la modifica: quello scelto, o il suo se la pagina non lo manda (decisione 1097). */
    private function esercizioScelto(): int
    {
        $scelto = $this->input('esercizio_id');

        return $scelto === null || $scelto === '' ? (int) $this->route('fattura')?->esercizio_id : (int) $scelto;
    }

    /** I nomi dei campi delle delibere come li dice la pagina (gli altri messaggi hanno già le loro frasi). @return array<string, string> */
    public function attributes(): array
    {
        return $this->nomiDelleDelibere();
    }

    public function messages(): array
    {
        return array_merge(PerimetroFattura::messaggi(), [
            'file.prohibited' => 'Non è più possibile allegare un documento da qui: usa il pulsante «Allega» nella pagina di dettaglio della fattura.',
            'esercizio_id.exists' => 'La fattura si sposta solo nell\'esercizio in corso o in quello terminato: un esercizio approvato o bloccato non riceve più fatture.',
            'esercizio_id.integer' => 'La fattura si sposta solo nell\'esercizio in corso o in quello terminato: un esercizio approvato o bloccato non riceve più fatture.',
            'righe.required'                          => 'Devi inserire almeno una voce di spesa.',
            'righe.*.descrizione.required'            => 'La causale della riga è obbligatoria.',
            'righe.*.importo_imponibile.required'     => "L'importo è obbligatorio.",
            'righe.*.importo_imponibile.numeric'      => "L'importo deve essere un numero.",
            'righe.*.aliquota_iva.numeric'            => StoreFatturaRequest::ALIQUOTA_NON_NUMERO,
            'righe.*.importo_imponibile.min'          => "Su una nota di credito l'importo di riga non può essere negativo: "
                .'il segno lo mette già il tipo di documento. Scrivi la cifra da accreditare.',
            'gestione_id.required'                    => 'La gestione contabile è obbligatoria.',
            'competenza_dal.required_with'            => 'La competenza vuole entrambe le date: manca l\'inizio.',
            'competenza_al.required_with'             => 'La competenza vuole entrambe le date: manca la fine.',
            'competenza_al.after_or_equal'            => 'La fine della competenza non può precedere l\'inizio.',
        ]);
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $righe = $this->input('righe', []);
            $isNotaCreditoGuardia = $this->route('fattura')?->tipo_documento === 'nota_credito';

            // La gestione scelta deve essere dell'esercizio della fattura: quello scelto nella modifica, o il suo (decisione 1097).
            PerimetroFattura::rifiutaGestioneDiUnAltroEsercizio($validator, $this->input('gestione_id'), $this->esercizioScelto());

            // Una fattura con pagamenti o in un piano rate non cambia esercizio: la frase dice che cosa fare prima.
            $fatturaDaSpostare = $this->route('fattura');
            if ($fatturaDaSpostare !== null && ! $validator->errors()->has('esercizio_id')
                && $this->esercizioScelto() !== (int) $fatturaDaSpostare->esercizio_id
                && ($motivo = \App\Services\Gestionale\FatturaPassivaService::motivoBloccoSpostamento($fatturaDaSpostare)) !== null) {
                $validator->errors()->add('esercizio_id', $motivo);
            }

            // ⚠️ **Una nota di credito deve restare un credito — il vincolo è sul documento.**
            // Ha sostituito il `min:0` per riga (vedi il docblock di `rules()`): le singole righe
            // di una nota possono essere negative, perché la nota che storna una fattura con una
            // riga in diminuzione porta quella riga col segno opposto. Quello che non può
            // succedere è che la SOMMA si ribalti: a quel punto il moltiplicatore −1 del servizio
            // produrrebbe un documento di segno positivo che continua a chiamarsi nota di credito.
            $sommaRighe = 0.0;
            foreach ($righe as $riga) {
                $sommaRighe += (float) ($riga['importo_imponibile'] ?? 0);
            }

            if ($isNotaCreditoGuardia && $sommaRighe <= 0) {
                $validator->errors()->add(
                    'righe',
                    'Una nota di credito deve accreditare qualcosa: la somma delle righe è '
                    .number_format($sommaRighe, 2, ',', '.').'. Le singole righe possono essere '
                    .'negative — è il caso dello storno di una riga in diminuzione — ma il totale no.'
                );
            }

            // Coda 687 (decisione 507): una riga «Fuori preventivo» resta tale nella modifica (la pagina la rimanda con il segno, e il servizio lo tiene sulla
            // stessa voce tecnica o sulla stessa unità). Il segno acceso su una riga che non lo aveva non si accetta: «Fuori preventivo» nasce con la
            // registrazione, che crea la voce tecnica e il riparto della spesa.
            $segnate = [];
            foreach ($this->route('fattura')?->righe ?? [] as $rigaPrima) {
                if ($rigaPrima->is_sopravvenienza) {
                    $segnate[\App\Services\Gestionale\FatturaPassivaService::chiaveRigaFuoriPreventivo($rigaPrima->conto_id, $rigaPrima->immobile_id)] = true;
                }
            }

            foreach ($righe as $idx => $riga) {
                $isSopravvenienza = filter_var($riga['is_sopravvenienza'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $chiave = \App\Services\Gestionale\FatturaPassivaService::chiaveRigaFuoriPreventivo(
                    empty($riga['immobile_id']) ? ($riga['conto_id'] ?? null) : null, $riga['immobile_id'] ?? null);
                if ($isSopravvenienza && ! isset($segnate[$chiave])) {
                    $validator->errors()->add(
                        "righe.{$idx}.is_sopravvenienza",
                        'Una riga «Fuori preventivo» non si aggiunge modificando la fattura: nasce con la registrazione, che crea la sua voce e il suo riparto. '
                        . 'Togli il segno da questa riga, oppure storna la fattura e registrala di nuovo con la riga «Fuori preventivo».'
                    );
                }

                // ⚠️ Stessa esenzione della registrazione: una riga da € 0,00 è contenuto
                // del documento, non una spesa da collocare a budget. Senza, una fattura
                // importata da XML con una riga descrittiva diventava **non modificabile** —
                // ogni salvataggio veniva rifiutato su un capitolo che non ha senso chiedere.
                // La condizione qui è diversa da quella di `StoreFatturaRequest` di proposito:
                // là si esentano le sopravvenienze, qui le righe assegnate a un immobile.
                $importoNullo = (float) ($riga['importo_imponibile'] ?? 0) === 0.0;

                if (!$importoNullo && empty($riga['immobile_id']) && empty($riga['conto_id'])) {
                    $validator->errors()->add(
                        "righe.{$idx}.conto_id",
                        'Il capitolo di spesa è obbligatorio per righe non assegnate a un immobile.'
                    );
                }
            }

            // Il capitolo di una fattura è una voce di spesa; la nota di credito, che disfa una fattura sbagliata, resta com'è. Le voci che la
            // fattura ha già sulle righe cambiano la frase: la riga è già lì, e va portata su una voce di spesa.
            $fattura = $this->route('fattura');
            if ($fattura?->tipo_documento === 'fattura') {
                PerimetroFattura::rifiutaLeEntrate(
                    $validator,
                    $righe,
                    (int) $this->route('condominio')->id,
                    $fattura->righe()->whereNotNull('conto_id')->pluck('conto_id')->map(fn ($id) => (int) $id)->all(),
                );
            }

            // Coda 687 (decisione 507): le voci delle righe sono della gestione scelta.
            PerimetroFattura::rifiutaVociDiUnAltraGestione($validator, $righe, $this->input('gestione_id'), (int) $this->route('condominio')->id);

            $this->guardiaNaturaPercipienteMancante($validator);
            $this->guardiaNumeroDocumentoCollidente($validator);
        });
    }

    /**
     * ⚠️ **Questo blocco, ed è deliberato**: non contraddice la decisione D4 («due livelli,
     * mai bloccanti»), perché non è quella domanda. D4 riguarda l'incertezza — «questa nuova
     * fattura *potrebbe* somigliare a un'altra, decidi tu» — ed è per questo che resta un
     * avviso: il sistema non è sicuro, e un falso positivo è normale.
     *
     * Qui la domanda è diversa. `fornitore_id` e `numero_documento` sono **read-only a
     * video** in questa schermata (vedi il blocco «Fornitore (Read-Only in Edit)» del
     * template, e `numero_documento` reso come testo, non input): l'interfaccia non offre
     * mai un modo di *cambiarli*. Se il numero arriva **cambiato** e per giunta uguale a
     * quello di un'altra fattura viva dello stesso fornitore nello stesso esercizio, non è
     * un'ambiguità da segnalare — è una richiesta che aggira un vincolo che il client
     * dichiara di rispettare da solo: o è un bug del client, o è un tentativo di far
     * combaciare due identità che non possono esserlo.
     *
     * ⛔ **Rettifica dopo la revisione avversariale della beta.13.** Questo docblock diceva
     * «se `numero_documento` arriva uguale a quello di un'altra fattura», senza la parola
     * *cambiato*, e la guardia faceva letteralmente quello: bloccava ogni salvataggio in cui
     * il numero collideva, anche quando nessuno l'aveva toccato. Era il ragionamento a essere
     * rovesciato — proprio *perché* il campo è read-only, il modulo rispedisce **sempre** il
     * numero identico, quindi la collisione preesiste al salvataggio invece di essere prodotta
     * da esso. Con due fatture gemelle (stesso numero, date diverse: uno stato che D4
     * permette apposta) diventavano entrambe non salvabili, e bastava cambiare l'importo.
     * Sorvegliare il numero **cambiato**, non il numero collidente.
     *
     * ⚠️ **Misurato, non teorico**: `numero_documento` qui è validato solo con
     * `required|string|max:50`, senza `unique`, e `FatturaPassivaService::aggiornaFattura()`
     * lo riscrive davvero. L'indice `unique_ft_condominio` non basta a coprirlo: include
     * `data_documento`, che D4-forte non richiede — una data diversa lo bypassa.
     */
    private function guardiaNumeroDocumentoCollidente($validator): void
    {
        $fattura = $this->route('fattura');
        $numero = trim((string) $this->input('numero_documento'));

        if ($fattura === null || $numero === '') {
            return;
        }

        // ⚠️ **Se il numero non è cambiato non c'è niente da sorvegliare, e ometterlo era un
        // blocco vero.** D4 non è bloccante in registrazione, quindi il prodotto permette
        // deliberatamente due fatture dello stesso fornitore, stesso esercizio, stesso numero e
        // **date diverse** (`unique_ft_condominio` include `data_documento`, quindi non le ferma).
        // Senza questa uscita anticipata la guardia trovava la gemella a ogni salvataggio di
        // *entrambe*, e rifiutava anche una modifica che il numero non lo tocca nemmeno — cambiare
        // il solo importo bastava. Il campo è read-only a video, quindi il modulo rispedisce
        // sempre lo stesso valore: dall'interfaccia il blocco non era aggirabile in alcun modo.
        //
        // Il docblock qui sopra sbagliava la premessa: proprio *perché* è read-only il client
        // manda sempre il numero identico, e la collisione preesiste al salvataggio invece di
        // essere prodotta da esso. Quello che va sorvegliato è il numero **cambiato**, non il
        // numero collidente. Trovato dalla revisione avversariale della beta.13, riprodotto da
        // sei revisori indipendenti sulle sole rotte HTTP.
        //
        // Il confronto ricalca `RicercaFattureSimili::forte()` (`LOWER(TRIM(...))`, riga 112):
        // se differissero, un numero con spazi o maiuscole diverse sfuggirebbe a questa uscita e
        // verrebbe poi intercettato dalla ricerca, tornando esattamente al blocco di prima.
        if (mb_strtolower($numero) === mb_strtolower(trim((string) $fattura->numero_documento))) {
            return;
        }

        $collide = app(RicercaFattureSimili::class)
            ->cerca(
                condominioId: $fattura->condominio_id,
                esercizioId: $this->esercizioScelto(),
                fornitoreId: $fattura->fornitore_id,
                numeroDocumento: $numero,
                totaleDocumentoCents: null,
                dataDocumento: null,
                tipoDocumento: $fattura->tipo_documento,
                escludiFatturaId: $fattura->id,
            )
            ->contains(fn ($f) => $f->motivo === RicercaFattureSimili::FORTE);

        if ($collide) {
            $validator->errors()->add(
                'numero_documento',
                'Esiste già un\'altra fattura di questo fornitore con lo stesso numero documento in questo esercizio. Fornitore e numero non sono modificabili da qui: se il numero è cambiato davvero, storna e registra di nuovo.'
            );
        }
    }

    /**
     * Design §2.4 M2: stessa guardia di StoreFatturaRequest. Fornitore e
     * tipo_documento sono immutabili in modifica: si leggono dalla fattura
     * legata alla rotta, non dall'input.
     */
    private function guardiaNaturaPercipienteMancante($validator): void
    {
        $fattura = $this->route('fattura');
        $fornitore = $fattura?->fornitore;
        if (! $fornitore || ! $fornitore->soggetto_ritenuta || $fornitore->regime_forfetario || ! $fornitore->tipo_ritenuta) {
            return;
        }

        // La natura del percipiente decide il codice tributo solo per l'appalto (1019 o 1020): per il lavoro autonomo e gli altri regimi il codice
        // non dipende da lei, e la conferma non si chiede (issue 60).
        if (! \App\Enums\Fiscale\TipoRitenuta::dedotto($fornitore->tipo_ritenuta, $fornitore->perc_ritenuta)->dipendeDallaNatura()) {
            return;
        }

        if ($fornitore->natura_percipiente || $fornitore->codice_tributo) {
            return;
        }

        $richiestaApplicazione = $this->input('applica_ritenuta') ?? ($fattura->tipo_documento !== 'nota_credito');
        if (! filter_var($richiestaApplicazione, FILTER_VALIDATE_BOOLEAN)) {
            return;
        }

        if (filter_var($this->input('dati_extra.fiscal.conferma_codice_tributo_mancante', false), FILTER_VALIDATE_BOOLEAN)) {
            return;
        }

        $validator->errors()->add(
            'dati_extra.fiscal.conferma_codice_tributo_mancante',
            "Impossibile determinare il codice tributo (1019 o 1020): sull'anagrafica di {$fornitore->ragione_sociale} manca la natura del percipiente. Completala nell'anagrafica fornitore oppure conferma di voler procedere comunque."
        );
    }
}
