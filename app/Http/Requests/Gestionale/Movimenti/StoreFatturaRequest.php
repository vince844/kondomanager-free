<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Gestionale\Movimenti;

use App\Enums\Fiscale\MotivoEsclusioneRitenuta;
use App\Enums\Fiscale\NaturaRigaRitenuta;
use App\Enums\Fiscale\TipoRitenuta;
use App\Models\Fornitore;
use App\Http\Requests\Assemblee\LeDelibereDellaFattura;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Support\LimiteCaricamento;

class StoreFatturaRequest extends FormRequest
{
    // 1.12.0-beta.13 (§1.4 del progetto della tappa 2): la delibera della competenza e della spesa imprevista, risolte nel condominio.
    use LeDelibereDellaFattura;

    /** La causale di una riga: fino a 1000 caratteri, come `<Descrizione>` della fattura elettronica (Coda 1093); lo stesso numero di `causaleRiga.ts`. */
    public const CAUSALE_RIGA_MASSIMA = 1000;

    /** L'aliquota che non è un numero, nella registrazione e nella modifica (Coda 1307). */
    public const ALIQUOTA_NON_NUMERO = 'L\'aliquota IVA deve essere un numero, per esempio 10 o 10,5.';

    /**
     * La regola della causale di una riga, nella registrazione e nella modifica (Coda 1111, 1.13.0-beta.6): oltre i 1000 caratteri il rifiuto dice anche
     * quanti ne ha la riga, con la frase che il campo mostra già sotto (`fraseCausaleTroppoLunga` di `causaleRiga.ts`). Il caso: una riga venuta da un
     * XML con 1.254 caratteri si rifiuta con «La causale della riga può avere al massimo 1.000 caratteri: questa ne ha 1.254.», e si vede quanti toglierne.
     *
     * @return list<mixed>
     */
    public static function regolaCausaleRiga(): array
    {
        return ['required', 'string', function (string $attributo, mixed $valore, \Closure $fail) {
            if (is_string($valore) && mb_strlen($valore) > self::CAUSALE_RIGA_MASSIMA) {
                $fail(self::fraseCausaleTroppoLunga(mb_strlen($valore)));
            }
        }];
    }

    public static function fraseCausaleTroppoLunga(int $caratteri): string
    {
        return 'La causale della riga può avere al massimo ' . number_format(self::CAUSALE_RIGA_MASSIMA, 0, ',', '.') . ' caratteri: questa ne ha '
            . number_format($caratteri, 0, ',', '.') . '.';
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $isPregresso = filter_var($this->input('is_pregresso', false), FILTER_VALIDATE_BOOLEAN);
        $condominioId = (int) $this->route('condominio')->id;

        // ⚠️ Vedi la nota estesa in UpdateFatturaRequest: il `min:0` sull'imponibile di riga
        // vale **solo** per la nota di credito, dove il segno lo porta già il moltiplicatore
        // −1 del servizio e una riga negativa lo annullerebbe, rimettendo `netto_a_pagare` in
        // positivo e facendo cadere la guardia «Non puoi stornare una Nota di Credito».
        // Sulla fattura ordinaria la riga negativa è legittima — lo storno «Oneri di sistema»
        // di una bolletta — e il motore la registra come AVERE sul capitolo.
        $isNotaCredito = $this->input('tipo_documento') === 'nota_credito';

        $rules = [
            'fornitore_id'    => 'required|exists:fornitori,id',

            // Scopato per condominio E per stato: senza il primo vincolo si poteva
            // registrare una fattura nell'esercizio di un altro condominio, senza il
            // secondo direttamente in un esercizio chiuso — scavalcando il muro
            // contabile che destroy() e motivoBloccoModifica() presidiano a valle.
            'esercizio_id'    => [
                'required',
                // In corso o terminato (1.13.0-beta.2, G18, decisioni 1081 e 1097): la fattura tardiva del terminato si registra lì; approvato e
                // bloccato non ricevono più niente (1096).
                Rule::exists('esercizi', 'id')
                    ->where('condominio_id', $this->route('condominio')->id)
                    ->whereIn('stato', \App\Models\Esercizio::SCRIVIBILI),
            ],
            'is_pregresso'    => 'nullable',
            
            // ── CAMPI COMUNI ──
            'gestione_id' => [
                'required',
                Rule::exists('gestioni', 'id')->where('condominio_id', $this->route('condominio')->id),
            ],
            
            'tipo_documento'     => 'required|in:fattura,nota_credito',
            // Coda 165 (1.11.0-beta.36): la fattura che la nota del fornitore rettifica. Facoltativa, solo sulla nota,
            // verso una fattura dello stesso fornitore e condominio di QUALUNQUE esercizio (su un file vero il legame
            // attraversa l'esercizio). La scala dei piani la applica `guardiaFatturaRettificata()` qui sotto.
            'fattura_rettificata_id' => [
                'nullable', 'integer', 'prohibited_unless:tipo_documento,nota_credito',
                Rule::exists('fatture_passive', 'id')
                    ->where('condominio_id', $this->route('condominio')->id)
                    ->where('fornitore_id', $this->input('fornitore_id'))
                    ->where('tipo_documento', 'fattura'),
            ],
            // La conferma dell'avviso quando la fattura sta in un piano che ha già incassato: la chiede il servizio, che
            // conosce le righe vere; il modulo la manda con la spunta sotto il campo (R3, R7 della Fase 1-bis).
            'conferma_avviso_nota' => 'nullable|boolean',
            'numero_documento'   => 'required|string|max:50',
            'data_documento'     => 'required|date',
            'data_scadenza'      => 'required|date',
            // La competenza (B2, S6): entrambi gli estremi o nessuno. Il motore con uno solo scende al
            // gradino successivo in silenzio (`RisolutoreCompetenza::dichiarata()` vuole tutti e due),
            // quindi la metà si rifiuta qui, non si tollera. `dal = al` è la delibera puntuale (D2).
            'competenza_dal'     => 'nullable|date|required_with:competenza_al',
            'competenza_al'      => 'nullable|date|required_with:competenza_dal|after_or_equal:competenza_dal',
            'conto_corrente_id'  => PerimetroFattura::regolaContoDiAddebito($condominioId),
            'modalita_pagamento' => 'required|string',
            'stato_approvazione' => 'required|in:da_approvare,approvata,contestata,sforo_motivato',
            
            'iban_fornitore'     => 'nullable|string',
            'dati_extra'         => 'nullable|array',

            // ⚠️ **Non è un campo della fattura: è la risposta a una domanda sul FORNITORE**
            // (Coda 116), chiesta una volta sola quando nessuno si è mai pronunciato sulla sua
            // ritenuta. Viaggia con la fattura perché è lì che la domanda viene fatta — nel
            // momento in cui serve — ma il controller la scrive sull'anagrafica, non qui.
            'posizione_ritenuta'        => 'nullable|array',
            'posizione_ritenuta.soggetto' => 'nullable|boolean',
            'posizione_ritenuta.tipo'   => ['nullable', Rule::in(array_column(TipoRitenuta::cases(), 'value'))],
            // ⚠️ `extensions:`, non `mimes:` — stessa correzione di StoreFatturaDocumentoRequest,
            // dalla revisione avversariale della beta.12 (Coda 102). `mimes:` guarda il
            // contenuto: una busta .p7m è ASN.1 generico, `finfo` la vede
            // `application/octet-stream` e la rifiuta SEMPRE, qualunque file .p7m reale.
            // Correggerla solo nella rotta nuova e non qui avrebbe lasciato la
            // registrazione a rifiutare lo stesso file dall'altra porta.
            'file'               => ['nullable', 'file', 'extensions:pdf,xml,p7m,jpg,jpeg,png',
                // Il tetto di questa porta resta **10 MB, il suo**: un allegato di fattura è un
                // documento singolo, non un archivio. Quello che cambia è che adesso non promette
                // mai più di quanto il server accetti davvero.
                'max:'.LimiteCaricamento::regolaMax(10.0)],

            // ── REGOLE RITENUTA D'ACCONTO (Fase 1) ──
            // Difetto corretto (design §8 punto 1): la chiave non era validata,
            // quindi FatturaPassivaController::store() la scartava con
            // $request->validated() e vinceva sempre il default "applica".
            'applica_ritenuta' => 'nullable|boolean',
            'dati_extra.fiscal.motivo_esclusione_ritenuta' => [
                'nullable', 'string', Rule::in(array_column(MotivoEsclusioneRitenuta::cases(), 'value')),
                'required_if:applica_ritenuta,false',
            ],
            'dati_extra.fiscal.motivo_esclusione_ritenuta_note' => [
                'nullable', 'string', 'max:500',
                'required_if:dati_extra.fiscal.motivo_esclusione_ritenuta,'.MotivoEsclusioneRitenuta::OVERRIDE_MANUALE->value,
            ],
            'dati_extra.fiscal.conferma_codice_tributo_mancante' => 'nullable|boolean',

            // ── REGOLE SCUDO LEGALE E BUDGET (INTATTE E PROTETTE) ──
            'dati_extra.override_budget'                       => 'nullable|array',
            // Coda 1014 (decisione 1264 (2)): lo sforo ha due strade. I lavori urgenti (art. 1135 c.c.; senza `strada` è questa, come prima) vogliono la
            // motivazione; la spesa ordinaria oltre il preventivo, che si approva con il rendiconto, la vuole come nota facoltativa.
            'dati_extra.override_budget.strada'                => 'nullable|in:urgente,rendiconto',
            'dati_extra.override_budget.motivazione'           => $this->input('dati_extra.override_budget.strada') === 'rendiconto'
                ? 'nullable|string|max:2000'
                : 'required_with:dati_extra.override_budget|string|min:10',
            // `min:0` perché questo numero arriva dal client e viene usato verbatim per la
            // scrittura di copertura da fondo di riserva: un valore negativo girerebbe il segno
            // del giroconto. Entrambi i produttori lato form sono non negativi per costruzione,
            // quindi la regola non ha falsi positivi — è la rete sotto, non un cambio di flusso.
            'dati_extra.override_budget.importo_sforo'         => 'required_with:dati_extra.override_budget|integer|min:0',
            'dati_extra.override_budget.strategia_rientro'     => 'required_with:dati_extra.override_budget|in:conguaglio_fine_anno,rata_integrativa,fondo_riserva',
            'dati_extra.override_budget.fondo_patrimoniale_id' => PerimetroFattura::regolaFondo($condominioId),
            // Decisione 1274 (1): la fattura mista. La spesa urgente fuori preventivo resta nello sforo (motivazione, strategia, cifra da ratificare); la parte
            // oltre il preventivo di una voce ordinaria, che si approva con il rendiconto, ha la sua chiave, in centesimi. Il servizio la accetta solo con
            // l'imprevisto urgente nella stessa fattura.
            'dati_extra.override_budget.parte_con_il_rendiconto'                           => 'nullable|array',
            'dati_extra.override_budget.parte_con_il_rendiconto.importo'                   => 'required_with:dati_extra.override_budget.parte_con_il_rendiconto|integer|min:1',
            'dati_extra.override_budget.parte_con_il_rendiconto.nota'                      => 'nullable|string|max:2000',
            'dati_extra.override_budget.parte_con_il_rendiconto.budget_residuo_al_momento' => 'nullable|integer',

            'dati_extra.log_legale_sopravvenienza'                           => 'nullable|array',
            'dati_extra.log_legale_sopravvenienza.nome_voce'                 => 'required_with:dati_extra.log_legale_sopravvenienza|string|min:5',
            'dati_extra.log_legale_sopravvenienza.origine_decisionale'       => 'required_with:dati_extra.log_legale_sopravvenienza|in:gestione_corrente,delibera_assembleare',
            'dati_extra.log_legale_sopravvenienza.data_assemblea'            => 'nullable|date',
            'dati_extra.log_legale_sopravvenienza.tipo_ripartizione'         => 'required_with:dati_extra.log_legale_sopravvenienza|in:millesimale,ad_personam',
            'dati_extra.log_legale_sopravvenienza.is_ordinario'              => 'required_with:dati_extra.log_legale_sopravvenienza|boolean',
            'dati_extra.log_legale_sopravvenienza.richiede_copertura'        => 'required_with:dati_extra.log_legale_sopravvenienza|boolean',
            'dati_extra.log_legale_sopravvenienza.motivazione_sforo'         => 'nullable|string',
            'dati_extra.log_legale_sopravvenienza.tabella_millesimale_id'    => PerimetroFattura::regolaTabella($condominioId, 'required_if:dati_extra.log_legale_sopravvenienza.tipo_ripartizione,millesimale'),
            'dati_extra.log_legale_sopravvenienza.percentuale_proprietario'  => 'nullable|numeric|required_if:dati_extra.log_legale_sopravvenienza.tipo_ripartizione,millesimale',
            'dati_extra.log_legale_sopravvenienza.percentuale_inquilino'     => 'nullable|numeric|required_if:dati_extra.log_legale_sopravvenienza.tipo_ripartizione,millesimale',
            'dati_extra.log_legale_sopravvenienza.percentuale_usufruttuario' => 'nullable|numeric|required_if:dati_extra.log_legale_sopravvenienza.tipo_ripartizione,millesimale',
            // Coda 693 (b), decisione 532: la strategia scelta nella finestra «Fuori preventivo», il fondo e il giustificativo dell'urgenza. Senza le regole
            // `validated()` li toglieva: con la delibera la strategia si perdeva, e il fondo scelto non si usava.
            'dati_extra.log_legale_sopravvenienza.strategia_rientro'         => 'nullable|in:conguaglio_fine_anno,rata_integrativa,fondo_riserva',
            'dati_extra.log_legale_sopravvenienza.fondo_patrimoniale_id'     => array_merge(PerimetroFattura::regolaFondo($condominioId),
                ['required_if:dati_extra.log_legale_sopravvenienza.strategia_rientro,fondo_riserva']),
            'dati_extra.log_legale_sopravvenienza.motivazione_urgenza'       => 'nullable|string|max:2000',
        ];

        // ── LOGICA BIVIO CONDIZIONALE ──
        if ($isPregresso) {
            // Se è PREGRESSO: Controlliamo le coperture e l'eccedenza
            $rules['imponibile_pregresso']       = 'required|numeric|min:0';
            // ⚠️ **Obbligatoria come il suo imponibile, non `nullable`.**
            // Il servizio ripiegava su `?? 22` e l'anteprima su `Number('') || 0`: svuotare il
            // campo faceva vedere zero IVA e salvarne il 22 %, cioè € 220,00 di debito su
            // € 1.000,00 che nessuno aveva digitato. Le due strade non si allineano inventando
            // un valore — né 22 né 0 sono quello che l'amministratore ha detto: si chiede.
            // Il modulo parte da 22, quindi obbligarla non costa nulla a chi non la tocca.
            // Trovato dalla Fase 1-bis della beta.19, lente «parità PHP/TS».
            $rules['aliquota_iva_pregressa']     = 'required|numeric|min:0|max:100';
            // L'imposta che il documento dichiara di sé. Quando c'è vince sull'aliquota, che
            // sul pannello pregresso è una media arrotondata a due decimali e su un documento
            // a più aliquote non ricostruisce il numero vero.
            $rules['imposta_pregressa']          = 'nullable|numeric|min:0';
            $rules['data_competenza_originaria'] = 'nullable|date';
            $rules['saldo_patrimoniale_id']      = PerimetroFattura::regolaDebito($condominioId);
            
            $rules['coperture']                       = 'nullable|array';
            $rules['coperture.*.tipo_copertura']      = 'required_with:coperture|in:rata_0,sopravvenienza,fondo_riserva,saldo_patrimoniale';
            $rules['coperture.*.importo']             = 'required_with:coperture|numeric|min:0';
            // Il perimetro della fonte dipende dal tipo della sua riga: si controlla in `withValidator`.
            $rules['coperture.*.fonte_id']            = 'nullable|integer';
            $rules['coperture.*.nota_amministratore'] = 'nullable|string|max:500';

        } else {
            // Se è CORRENTE: Controlliamo le righe e il preventivo
            $rules['righe']                      = 'required|array|min:1';
            // Fino a 1000 caratteri, come la riga della fattura elettronica (Coda 1093); oltre, il rifiuto dice quanti ne ha (Coda 1111).
            $rules['righe.*.descrizione']        = self::regolaCausaleRiga();
            $rules['righe.*.importo_imponibile'] = 'required|numeric';
            $rules['righe.*.aliquota_iva']       = 'required|numeric|min:0|max:100';
            // Scopati per condominio: FatturaPassivaService risolve il capitolo con
            // Conto::find() e ne usa il conto_contabile_id per la riga DARE. Un id di
            // un altro condominio avrebbe agganciato la scrittura al mastro altrui,
            // inquinandone i saldi senza che nulla lo segnalasse.
            $rules['righe.*.conto_id'] = PerimetroFattura::regolaVoce($condominioId);
            $rules['righe.*.immobile_id'] = PerimetroFattura::regolaUnita($condominioId);
            $rules['righe.*.is_sopravvenienza']  = 'nullable|boolean';

            // Design §8 punto 9: la base ritenuta non coincide con l'imponibile IVA
            // (cassa professionale esclusa, rivalsa INPS GS inclusa, posa accessoria
            // esclusa). Il flag è per riga, default true se assente.
            $rules['righe.*.concorre_base_ritenuta'] = 'nullable|boolean';
            $rules['righe.*.natura_riga_ritenuta'] = [
                'nullable', 'string', Rule::in(array_column(NaturaRigaRitenuta::cases(), 'value')),
            ];
        }

        // ⚠️ **I riepiloghi IVA del documento, se ce li porta un file.**
        // È l'unico dato nuovo che il form può mandare dalla beta.19, e da qui esce il numero
        // che finisce nella riga di testata della scrittura contabile: va tipizzato, non
        // accettato per fiducia. `natura` è nullable perché la maggior parte dei blocchi non
        // ne ha una, ma quando c'è fa parte della CHIAVE del gruppo insieme all'aliquota.
        $rules['riepiloghi']                 = 'nullable|array|max:50';
        $rules['riepiloghi.*.aliquota_iva']  = 'required_with:riepiloghi|numeric|min:0|max:100';
        $rules['riepiloghi.*.natura']        = 'nullable|string|max:10';
        $rules['riepiloghi.*.imponibile']    = 'required_with:riepiloghi|numeric';
        // ⚠️ Erano gli unici campi di denaro del blocco senza limite inferiore, e finiscono
        // verbatim in `importo_iva` e `netto_a_pagare`. Un'imposta negativa non esiste in una
        // fattura: il segno lo mette il tipo di documento, non l'importo.
        $rules['riepiloghi.*.imposta']       = 'required_with:riepiloghi|numeric|min:0';

        // La natura viaggia anche sulla riga: è ciò che la lega al suo gruppo.
        $rules['righe.*.natura']             = 'nullable|string|max:10';

        return $rules + $this->regoleDelleDelibere();
    }

    /** I nomi dei campi delle delibere come li dice la pagina (gli altri messaggi hanno già le loro frasi). @return array<string, string> */
    public function attributes(): array
    {
        return $this->nomiDelleDelibere();
    }

    public function messages(): array
    {
        return array_merge(PerimetroFattura::messaggi(), [
            'fattura_rettificata_id.exists' => 'La fattura che la nota rettifica dev\'essere una fattura dello stesso fornitore, registrata in questo condominio.',
            'fattura_rettificata_id.prohibited_unless' => 'Solo una nota di credito rettifica una fattura.',
            'dati_extra.override_budget.motivazione.min' => 'La motivazione dello sforamento deve essere di almeno 10 caratteri.',
            'dati_extra.override_budget.motivazione.required_with' => 'La motivazione è obbligatoria quando si supera il budget.',
            'dati_extra.override_budget.strada.in' => 'Scegli come si approva lo sforo: lavori urgenti, oppure spesa ordinaria oltre il preventivo.',
            'dati_extra.override_budget.strategia_rientro.required_with' => 'Devi selezionare una strategia di rientro per lo sforo.',
            'dati_extra.log_legale_sopravvenienza.strategia_rientro.in' => 'Scegli come coprire la spesa fuori preventivo: attesa conguaglio, rata integrativa o fondo di riserva.',
            'dati_extra.log_legale_sopravvenienza.fondo_patrimoniale_id.required_if' => 'Scegli il fondo di riserva che copre la spesa fuori preventivo.',
            'dati_extra.log_legale_sopravvenienza.fondo_patrimoniale_id.integer' => 'Il fondo di riserva scelto non è valido.',
            'dati_extra.log_legale_sopravvenienza.fondo_patrimoniale_id.exists' => 'Il fondo di riserva scelto non appartiene a questo condominio.',
            'data_competenza_originaria.required_if' => 'La data di origine è obbligatoria per i debiti pregressi (verifica prescrizione).',
            'coperture.required_if' => 'Devi specificare come coprire questo debito pregresso.',
            'imponibile_pregresso.required_if' => 'L\'importo della fattura pregressa è obbligatorio.',
            'righe.required_unless' => 'Devi inserire almeno una voce di spesa.',
            'numero_documento.required' => 'Il numero documento è obbligatorio.',
            'competenza_dal.required_with' => 'La competenza vuole entrambe le date: manca l\'inizio.',
            'competenza_al.required_with' => 'La competenza vuole entrambe le date: manca la fine.',
            'competenza_al.after_or_equal' => 'La fine della competenza non può precedere l\'inizio.',
            // Le regole delle righe sono `required` (la causale, `regolaCausaleRiga`) e `required|numeric` (l'importo): con la chiave `required_with`
            // la frase non si leggeva, e il campo vuoto diceva «Il campo righe.0.descrizione è richiesto» (scettico della tappa 2 della 1.13.0-beta.6).
            'righe.*.descrizione.required' => 'La causale della riga è obbligatoria.',
            'righe.*.conto_id.required_with' => 'Il capitolo di spesa è obbligatorio.',
            'righe.*.importo_imponibile.required' => 'L\'importo è obbligatorio.',
            // Coda 1307: un'aliquota che non è un numero arriva com'è scritta, e si rifiuta con una frase; prima il modulo ci metteva 22.
            'righe.*.aliquota_iva.numeric' => self::ALIQUOTA_NON_NUMERO,
            'aliquota_iva_pregressa.numeric' => self::ALIQUOTA_NON_NUMERO,
            'righe.*.importo_imponibile.min'          => "Su una nota di credito l'importo di riga non può essere negativo: "
                .'il segno lo mette già il tipo di documento. Scrivi la cifra da accreditare.',
        ]);
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            
            $isPregresso = filter_var($this->input('is_pregresso', false), FILTER_VALIDATE_BOOLEAN);

            $condominioId = (int) $this->route('condominio')->id;

            PerimetroFattura::rifiutaGestioneDiUnAltroEsercizio($validator, $this->input('gestione_id'), $this->input('esercizio_id'));

            // Coda 1014: la strada «si approva con il rendiconto» è della spesa ordinaria di una fattura corrente. Una pregressa ha la sua finestra
            // (la parte non coperta dai saldi iniziali), e la nota di credito non sfora mai.
            if ($this->input('dati_extra.override_budget.strada') === 'rendiconto'
                && ($isPregresso || $this->input('tipo_documento') === 'nota_credito')) {
                $validator->errors()->add(
                    'dati_extra.override_budget.strada',
                    'La spesa oltre il preventivo che si approva con il rendiconto è solo di una fattura corrente: una fattura pregressa e una nota di credito non la usano.'
                );
            }

            // FIX: Se è un debito pregresso, ignoriamo del tutto l'analisi delle righe
            if (!$isPregresso) {
                $righe = $this->input('righe', []);
                $haLavoriPrivati = false;

                // Il capitolo di una fattura è una voce di spesa. La nota di credito del fornitore è il documento che disfa una fattura
                // sbagliata: resta com'è.
                if ($this->input('tipo_documento') === 'fattura') {
                    PerimetroFattura::rifiutaLeEntrate($validator, $righe, $condominioId);
                }

                // Coda 687 (decisione 507): le voci delle righe sono della gestione scelta, che la fattura ricorda con la sua scrittura.
                PerimetroFattura::rifiutaVociDiUnAltraGestione($validator, $righe, $this->input('gestione_id'), $condominioId, true);

                // ⚠️ **Una nota di credito deve restare un credito — il vincolo è sul documento.**
                // Ha sostituito il `min:0` per riga: le singole righe di una nota possono essere
                // negative, perché la nota che storna una fattura con una riga in diminuzione
                // porta quella riga col segno opposto. Quello che non può succedere è che la
                // SOMMA si ribalti: il moltiplicatore −1 del servizio produrrebbe un documento di
                // segno positivo che continua a chiamarsi nota di credito.
                if ($this->input('tipo_documento') === 'nota_credito') {
                    $sommaRighe = 0.0;
                    foreach ($righe as $riga) {
                        $sommaRighe += (float) ($riga['importo_imponibile'] ?? 0);
                    }

                    if ($sommaRighe <= 0) {
                        $validator->errors()->add(
                            'righe',
                            'Una nota di credito deve accreditare qualcosa: la somma delle righe è '
                            .number_format($sommaRighe, 2, ',', '.').'. Le singole righe possono '
                            .'essere negative — è il caso dello storno di una riga in diminuzione — '
                            .'ma il totale no.'
                        );
                    }
                }

                foreach ($righe as $idx => $riga) {
                    if (!empty($riga['immobile_id'])) {
                        $haLavoriPrivati = true;
                    }

                    $isSopravvenienza = filter_var($riga['is_sopravvenienza'] ?? false, FILTER_VALIDATE_BOOLEAN);

                    // ⚠️ **Una riga da € 0,00 non chiede nessun capitolo, e non è un caso di
                    // confine.** Cinque degli undici XML veri del collaudo portano righe
                    // puramente descrittive — «PROTOCOLLO 10000-2025», «Riga ausiliaria
                    // contenente informazioni tecniche» — con importo nullo: sono contenuto
                    // del documento, non spese, e pretendere che l'amministratore le collochi
                    // a budget è un attrito senza motivo, per giunta spiegato con un messaggio
                    // che parla di capitolo obbligatorio senza dire perché lo chieda per zero
                    // euro (Fase 1-bis, reperto 3).
                    //
                    // ⚠️ La guardia gemella di `UpdateFatturaRequest` chiede una cosa
                    // **diversa** (esenta le righe con `immobile_id`, non le sopravvenienze):
                    // le due non vanno unificate, va aggiunta a ognuna la sua esenzione.
                    $importoNullo = (float) ($riga['importo_imponibile'] ?? 0) === 0.0;

                    if (!$isSopravvenienza && !$importoNullo && empty($riga['conto_id'])) {
                        // ⚠️ «Fuori preventivo» e non «imprevista»: è la parola che l'amministratore
                        // ha davanti sul pulsante che attiva questo stato (FatturaRegisterNew.vue,
                        // riquadro della riga). Il campo si chiama `is_sopravvenienza` e il messaggio
                        // ne ricalcava il nome tecnico, mandando a cercare una spunta «imprevista»
                        // che sullo schermo non esiste — segnalato da Vincenzo il 03/09/2026.
                        // Sulla riga di un'unità la voce decide chi paga: la frase lo dice, perché in modifica la stessa riga si salva senza.
                        $validator->errors()->add(
                            "righe.{$idx}.conto_id",
                            empty($riga['immobile_id'])
                                ? 'Il capitolo di spesa è obbligatorio, oppure segna la riga come «fuori preventivo».'
                                : 'Scegli la voce: per la riga di un\'unità decide chi paga fra proprietario e inquilino, oppure segna la riga come «fuori preventivo».'
                        );
                    }
                }

                // Controllo Scudo Patrimoniale
                $strategia = $this->input('dati_extra.override_budget.strategia_rientro');
                $usaFondo = ($strategia === 'fondo_riserva');

                if ($usaFondo && $haLavoriPrivati) {
                    $validator->errors()->add(
                        'dati_extra.override_budget.strategia_rientro',
                        'SCUDO PATRIMONIALE: Non puoi utilizzare il Fondo Riserva condominiale per coprire spese private.'
                    );
                }

                // Coda 693 (b): con la delibera il fondo scelto nella finestra «Fuori preventivo» ora si usa davvero (la copertura nasce dai dati della
                // finestra), e vale la stessa regola dell'urgenza, che la giustificazione dello sforo porta già qui sopra.
                $fondoDellaFinestra = $this->input('dati_extra.log_legale_sopravvenienza.strategia_rientro') === 'fondo_riserva';
                if ($fondoDellaFinestra && $haLavoriPrivati && ! $usaFondo) {
                    $validator->errors()->add(
                        'dati_extra.log_legale_sopravvenienza.strategia_rientro',
                        'Il fondo di riserva copre solo spese comuni, e questa fattura ha una riga addebitata a un\'unità: scegli un\'altra copertura '
                        .'per la spesa fuori preventivo, oppure registra a parte la spesa dell\'unità.'
                    );
                }
            }

            if ($isPregresso) {
                PerimetroFattura::controllaLeFonti($validator, $this->input('coperture'), $condominioId);
            }

            $this->guardiaNaturaPercipienteMancante($validator);
            $this->guardiaPosizioneRitenutaMaiDecisa($validator);
            $this->guardiaPeriodoPregressaScoperta($validator);
            $this->guardiaFatturaRettificata($validator);
        });
    }

    /**
     * Coda 165 (1.11.0-beta.36; decisione 26, punto 6): la nota collegata a una fattura che sta in un piano che non ha
     * incassato niente non si registra finché il piano non è tolto — la stessa scala dello storno. Il motivo è quello del
     * modello (`FatturaPassiva::motivoBloccoNotaCollegata`), che il modulo mostra prima dell'invio: una riga di codice sola
     * per decidere e per spiegare. Il servizio lo ricontrolla dentro la transazione (terza porta).
     */
    private function guardiaFatturaRettificata($validator): void
    {
        if (blank($this->input('fattura_rettificata_id')) || $this->input('tipo_documento') !== 'nota_credito') {
            return;
        }
        if ($validator->errors()->hasAny(['fattura_rettificata_id', 'righe', 'righe.*', 'imponibile_pregresso', 'aliquota_iva_pregressa', 'imposta_pregressa', 'riepiloghi', 'riepiloghi.*'])) {
            return;
        }
        $fattura = \App\Models\Gestionale\FatturaPassiva::with(['pianiRate', 'noteCollegate', 'righe', 'coperture'])
            ->find((int) $this->input('fattura_rettificata_id'));
        if ($fattura === null) {
            return;
        }
        if ($motivo = $fattura->motivoBloccoNotaCollegata($this->importoLordoNotaCents(), 'registra la nota', null, $this->input('stato_approvazione') === 'contestata')) {
            $validator->errors()->add('fattura_rettificata_id', $motivo);
        }
    }

    /**
     * La magnitudine lorda della nota in richiesta, in centesimi: quella che il servizio scriverà, con la sua formula
     * (`FatturaPassivaService::totaleLordoCents`) — l'imposta dichiarata dall'XML, distribuita, vince sul calcolo per riga.
     * Ricalcolata qui a parte, la nota che annulla una fattura importata veniva rifiutata per un centesimo (V2); la nota
     * pregressa valeva 0 (R1).
     */
    private function importoLordoNotaCents(): int
    {
        // Gli stessi dati che il servizio riceve: `importo_iva_dichiarata` per riga non ha una regola, quindi non arriva
        // al servizio dalla richiesta, e qui non deve contare (W4 del terzo giro).
        $dati = $this->all();
        if (is_array($dati['righe'] ?? null)) {
            $dati['righe'] = array_map(fn ($r) => is_array($r) ? \Illuminate\Support\Arr::except($r, ['importo_iva_dichiarata']) : $r, $dati['righe']);
        }

        return \App\Services\Gestionale\FatturaPassivaService::totaleLordoCents($dati);
    }

    /**
     * Decisione 26 (1.11.0-beta.35): una pregressa con una parte **non coperta** dai saldi iniziali — la copertura
     * «sopravvenienza», l'unica che finisce in un piano — non si registra senza il periodo in cui il costo è maturato,
     * e quel periodo si chiude **prima dell'esercizio** in cui la fattura si registra. Una pregressa non si modifica dopo
     * (si storna) e il periodo lo conosce solo chi registra: dopo, il piano lo dovrebbe indovinare, e dopo una vendita
     * lo pagherebbe chi è entrato. Tutta coperta dai saldi, non va in nessun piano e il periodo resta facoltativo.
     *
     * Sta qui e non nel servizio: lo storno e i test chiamano il servizio direttamente, con pregresse di prima.
     */
    private function guardiaPeriodoPregressaScoperta($validator): void
    {
        if (! filter_var($this->input('is_pregresso', false), FILTER_VALIDATE_BOOLEAN) || $this->input('tipo_documento') === 'nota_credito') {
            return;
        }
        // Gli `after` girano anche quando le regole sono già fallite: con un campo che la regola legge già in errore, la
        // regola tace — prima un `coperture` che non era una lista dava un 500 (R8 della Fase 1-bis).
        if ($validator->errors()->hasAny(['coperture', 'coperture.*', 'competenza_dal', 'competenza_al', 'imponibile_pregresso', 'aliquota_iva_pregressa', 'imposta_pregressa'])) {
            return;
        }
        // Le due porte della sopravvenienza: l'eccedenza con la voce legale (il modulo), o una copertura scritta a mano.
        $eccedenza = \App\Services\Gestionale\FatturaPassivaService::eccedenzaPregressaCents($this->all());
        $scoperta = ($eccedenza > 0 && $this->filled('dati_extra.log_legale_sopravvenienza'))
            || collect($this->input('coperture', []))->contains(fn ($c) => ($c['tipo_copertura'] ?? null) === 'sopravvenienza');
        if (! $scoperta) {
            return;
        }

        $dal = $this->input('competenza_dal');
        $al = $this->input('competenza_al');
        if (blank($dal) || blank($al)) {
            // Coda 754 (4), 1.12.0-beta.14: con «Usa fondo riserva» nella finestra quella parte non va in un piano rate, la copre il fondo (la copertura che
            // `FatturaPassivaService::registraFattura` prepara). Il periodo resta obbligatorio; la frase dice il vero.
            $fondo = $this->fondoDellaPregressa();
            $perche = $fondo !== null
                ? 'Quella parte la copre il fondo «'.$fondo.'».'
                : 'Quella parte finisce in un piano rate, e senza il periodo, dopo una vendita, la pagherebbe chi è entrato per un costo di quando l\'unità era di chi è uscito.';
            $validator->errors()->add('competenza_dal', 'Fattura pregressa con una parte non coperta dai saldi iniziali: dichiara il periodo in cui il costo è maturato. '
                .$perche.' Dopo non si potrà più aggiungere: una pregressa si storna, non si modifica.');

            return;
        }
        $inizioEsercizio = \Illuminate\Support\Facades\DB::table('esercizi')->where('id', $this->input('esercizio_id'))->value('data_inizio');
        if (\App\Services\Gestionale\FatturaPassivaService::periodoChiusoPrimaDellEsercizio($al, $inizioEsercizio) === false) {
            $validator->errors()->add('competenza_al', sprintf(
                'Il periodo di una fattura pregressa si chiude prima dell\'esercizio in cui la registri (inizia il %s): è un costo di un esercizio passato.',
                \Carbon\Carbon::parse($inizioEsercizio)->format('d/m/Y'),
            ));
        }
    }

    /**
     * Coda 754 (4), 1.12.0-beta.14: il nome del fondo che copre la parte non coperta di una pregressa, quando la finestra ha scelto «Usa fondo riserva»
     * con un fondo di questo condominio; `null` altrimenti (allora quella parte va in un piano rate). Lo legge la frase del periodo, qui sopra.
     */
    private function fondoDellaPregressa(): ?string
    {
        if ($this->input('dati_extra.log_legale_sopravvenienza.strategia_rientro') !== 'fondo_riserva') {
            return null;
        }
        $id = $this->input('dati_extra.log_legale_sopravvenienza.fondo_patrimoniale_id');
        if (! is_numeric($id)) {
            return null;
        }
        $nome = \App\Models\Gestionale\Cassa::query()->where('condominio_id', (int) $this->route('condominio')->id)->where('tipo', 'fondo')
            ->where('conto_contabile_id', (int) $id)->value('nome');

        return $nome !== null ? (string) $nome : null;
    }

    /**
     * Un fornitore su cui **nessuno si è mai pronunciato** non passa senza una risposta.
     *
     * ## Perché è un obbligo e non un avviso
     *
     * ⚠️ **L'assenza del blocco `<DatiRitenuta>` non significa «nessuna ritenuta».** L'obbligo
     * è del condominio come sostituto d'imposta, non del fornitore che lo scrive in fattura:
     * sei degli undici XML veri non hanno quel blocco, e uno dei sei è un geometra su cui il
     * 20% è dovuto. Oggi quel documento si registrava a netto pieno, in silenzio — il
     * condominio pagava tutto al fornitore e all'Erario non versava niente, restandone
     * responsabile.
     *
     * Un avviso ignorabile non basta, e la ragione è misurabile: ciò che si perde ignorandolo
     * è denaro dovuto all'Erario, e il rimedio è più caro del gesto. Ma **non è nemmeno un
     * blocco duro**, perché la risposta arriva già proposta dal documento: nel caso comune è
     * una conferma, ed è chiesta **una volta sola nella vita del fornitore** — la data in
     * `fornitori.ritenuta_decisa_il` è ciò che impedisce alla domanda di tornare.
     *
     * ⛔ **Non si applica ai fornitori già classificati**, che sono la stragrande maggioranza:
     * chi ha già una posizione dichiarata non viene interrotto, mai.
     */
    private function guardiaPosizioneRitenutaMaiDecisa($validator): void
    {
        $fornitore = Fornitore::find($this->input('fornitore_id'));

        if (! $fornitore || ! $fornitore->posizioneRitenutaMaiDecisa()) {
            return;
        }

        // La risposta è arrivata: la validazione è soddisfatta. Ad applicarla al fornitore è
        // il controller, non questa classe — una FormRequest che scrive a database sarebbe
        // una sorpresa dentro un oggetto che tutti leggono come «controlla e basta».
        if ($this->has('posizione_ritenuta.soggetto')) {
            return;
        }

        $validator->errors()->add(
            'posizione_ritenuta.soggetto',
            sprintf(
                'Su %s nessuno si è ancora pronunciato: dì se è soggetto a ritenuta d\'acconto. '
                .'La fattura non lo dichiara mai — l\'obbligo è del condominio, non del fornitore — '
                .'e la domanda ti viene fatta una volta sola.',
                $fornitore->ragione_sociale
            )
        );
    }

    /**
     * Design §2.4 M2: natura_percipiente mancante non blocca subito (i dati
     * reali hanno codici tributo misti), ma senza natura né override manuale
     * legacy il codice tributo (1019 vs 1020) è indeterminabile — warning
     * bloccante con conferma esplicita in v1.10, blocco duro rimandato a v1.11.
     */
    private function guardiaNaturaPercipienteMancante($validator): void
    {
        $fornitore = Fornitore::find($this->input('fornitore_id'));
        if (! $fornitore || ! $fornitore->soggetto_ritenuta || $fornitore->regime_forfetario || ! $fornitore->tipo_ritenuta) {
            return;
        }

        // La natura del percipiente decide il codice tributo solo per l'appalto (1019 o 1020): per il lavoro autonomo e gli altri regimi il codice
        // non dipende da lei, e la conferma non si chiede (issue 60).
        if (! \App\Enums\Fiscale\TipoRitenuta::dedotto($fornitore->tipo_ritenuta, $fornitore->perc_ritenuta)->dipendeDallaNatura()) {
            return;
        }

        if ($fornitore->natura_percipiente || $fornitore->codice_tributo) {
            return; // il regime nuovo la risolve da sé, o c'è un override legacy esplicito
        }

        $richiestaApplicazione = $this->input('applica_ritenuta') ?? ($this->input('tipo_documento') !== 'nota_credito');
        if (! filter_var($richiestaApplicazione, FILTER_VALIDATE_BOOLEAN)) {
            return; // ritenuta non applicata su questo documento: il codice tributo non serve
        }

        if (filter_var($this->input('dati_extra.fiscal.conferma_codice_tributo_mancante', false), FILTER_VALIDATE_BOOLEAN)) {
            return; // confermato esplicitamente dall'utente
        }

        $validator->errors()->add(
            'dati_extra.fiscal.conferma_codice_tributo_mancante',
            "Impossibile determinare il codice tributo (1019 o 1020): sull'anagrafica di {$fornitore->ragione_sociale} manca la natura del percipiente. Completala nell'anagrafica fornitore oppure conferma di voler procedere comunque."
        );
    }
}