<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Actions\Gestionale\Movimenti;

use App\Helpers\DateHelper;
use App\Exceptions\Gestionale\ContoPassateGestioniMancanteException;
use App\Exceptions\Gestionale\CreditoDiAltroSoggettoException;
use App\Exceptions\Gestionale\CreditoInsufficienteException;
use App\Exceptions\Gestionale\CreditoFraGestioniDaScegliereException;
use App\Exceptions\Gestionale\CreditoNonPiuDisponibileException;
use App\Exceptions\Gestionale\GestioneIncassoDaScegliereException;
use App\Exceptions\Gestionale\GestioneParteInPiuDaScegliereException;
use App\Exceptions\Gestionale\GestioneParteInPiuNonValidaException;
use App\Exceptions\Gestionale\DebitoNonDelPaganteException;
use App\Exceptions\Gestionale\ParteInPiuSenzaRateException;
use App\Exceptions\Gestionale\RataDellaParteInPiuDaScegliereException;
use App\Exceptions\Gestionale\TotaleIncassoNonCorrispondenteException;
use App\Models\Condominio;
use App\Models\Gestionale\RataQuote;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\ScritturaContabile;
use App\Models\Anagrafica;
use App\Helpers\MoneyHelper;
use App\Models\Esercizio;
use App\Services\Gestionale\Esercizi\EsercizioDellaData;
use App\Services\Gestionale\DoubleEntryValidator;
use App\Services\Gestionale\Incassi\OrdineImputazione;
use App\Services\Gestionale\PianoCreditoIncasso;
use App\Services\Subentro\FrasiObbligati;
use Illuminate\Support\Facades\DB;

class StoreIncassoRateAction
{
    /**
     * Non si alloca su un debito che non è del pagante.
     *
     * Cercando **per immobile** la situazione debitoria aggrega le quote di tutti i
     * comproprietari (`SituazioneDebitoriaController:39-45`): una riga può portare il debito di
     * Verdi mentre chi paga è Bianchi. Il motore però tocca solo le quote del pagante, e prima
     * della beta.48 allocare su una riga altrui non produceva un errore ma un **giro a vuoto**:
     *
     * - con il credito, il DARE prelevava e l'AVERE non trovava niente da chiudere, così il
     *   blocco del riaccredito restituiva tutto — due scritture che si annullano, un protocollo
     *   consumato, il debito intatto;
     * - con il contante, quello che non trovava dove andare diventava **anticipo del pagante**,
     *   lasciando aperto il debito che l'amministratore credeva di saldare.
     *
     * In entrambi i casi l'operazione riusciva senza fare quello che diceva.
     *
     * ## Perché sta qui e non dentro i due cicli
     *
     * È la lezione della beta.47: **il gate dei prerequisiti appartiene all'orchestratore, non
     * al passo.** Controllando prima di aprire la transazione, nessun ramo può scavalcarlo — e
     * soprattutto non resta niente a database di un'operazione rifiutata, nemmeno per il tempo
     * di un rollback.
     *
     * ## Cosa NON blocca, deliberatamente
     *
     * Se il pagante ha una quota su quella rata ma è **già saldata**, si passa: è la corsa fra
     * il caricamento della pagina e il salvataggio, non c'è niente da pagare ed è benigno.
     * Trasformarlo in errore sostituirebbe un difetto con un altro.
     *
     * E non riguarda **di chi è il credito**: quella domanda l'ha chiusa la beta.46
     * (`:281-297`), che permette al credito di un comproprietario di pagare il debito del
     * pagante quando i due condividono l'unità. Qui si guarda solo chi ha il **debito**.
     *
     * Con l'unità cercata si guarda solo quella: il debito del pagante su un'altra sua unità della stessa rata non è il debito della riga.
     *
     * @param  array<int,array{rata_id:int,importo:float}>  $pagamentiOrdinari
     *
     * @throws DebitoNonDelPaganteException
     */
    private function guardiaDebitoDelPagante(array $pagamentiOrdinari, int $paganteId, ?int $unitaCercata = null): void
    {
        foreach ($pagamentiOrdinari as $pagamento) {
            $quotaFaro = RataQuote::find($pagamento['rata_id']);

            if (! $quotaFaro) {
                continue; // Rata inesistente: la segnala il ciclo che scrive, con il suo errore.
            }


            $paganteHaDebito = self::quoteDelPagante((int) $quotaFaro->rata_id, $paganteId, $unitaCercata)
                ->where('importo', '>', 0)
                ->exists();

            if ($paganteHaDebito) {
                continue;
            }

            // Coda 1088: il pagante non ha un debito sulla rata e la quota della riga è proprio sua, a € 0,00. Un piano non crea quote a zero
            // (`GenerateRateQuotesAction` le salta): ci è arrivata dopo, con il piano cambiato mentre la pagina era aperta (ridiviso, per esempio). La frase
            // lo dice, invece di mandare a cambiare il pagante come quella del debito di un altro. Una quota a credito (sotto zero) resta alla frase di prima:
            // l'id della riga è quello della prima quota del gruppo, e può essere un credito (scettico della tappa).
            if ((int) $quotaFaro->anagrafica_id === $paganteId && (int) $quotaFaro->importo === 0) {
                throw new \App\Exceptions\Gestionale\QuotaNonPiuDaPagareException((string) ($quotaFaro->rata?->numero_rata ?? '?'),
                    (string) ($quotaFaro->anagrafica?->nome ?? ''));
            }

            // Il messaggio nomina chi ha davvero il debito: senza, l'amministratore vede un
            // rifiuto su una riga che sullo schermo sembra sua e non capisce di chi sia.
            $intestatari = RataQuote::with('anagrafica')
                ->where('rata_id', $quotaFaro->rata_id)
                ->when($unitaCercata !== null, fn ($q) => $q->where('immobile_id', $unitaCercata))
                ->where('importo', '>', 0)
                ->get()
                // `anagrafiche` non ha una colonna `cognome`: `nome` porta il nome intero
                // («Aurora Bassi»). È la stessa lettura che fa il resto dell'azione a `:332`.
                ->map(fn ($q) => $q->anagrafica?->nome)
                ->filter()
                ->unique()
                ->implode(', ');

            // Decisione 529: il pagante è un erede dell'intestatario, con la successione e l'arretrato agli eredi: il suo versamento si registra a nome suo,
            // sul debito ereditato, non sulla rata del defunto.
            $ereditatoDa = null;
            $defunti = RataQuote::where('rata_id', $quotaFaro->rata_id)->when($unitaCercata !== null, fn ($q) => $q->where('immobile_id', $unitaCercata))
                ->where('importo', '>', 0)->pluck('anagrafica_id')->map(fn ($id) => (int) $id)->all();
            foreach ((new \App\Services\Gestionale\Accessori\DebitoEreditato())->successioni((int) ($quotaFaro->rata?->pianoRate?->condominio_id ?? 0)) as $s) {
                if (in_array((int) $s->anagrafica_uscente_id, $defunti, true)
                    && collect($s->registro['eredi'] ?? [])->contains(fn ($e) => (int) ($e['anagrafica_id'] ?? 0) === $paganteId)) {
                    $ereditatoDa = (string) ($s->registro['nomi']['uscente'] ?? '');
                    break;
                }
            }

            // Eccezione dedicata e non `RuntimeException`: il controller cattura per tipo, e un
            // tipo generico uscirebbe come pagina 500 buttando via la distribuzione fatta a mano.
            // Vedi la classe per il resto della storia.
            throw new DebitoNonDelPaganteException(
                $quotaFaro->rata->numero_rata ?? '?',
                $intestatari,
                $ereditatoDa
            );
        }
    }

    /**
     * La quota di chi ha versato per un altro su cui va la parte in più (Coda 167, decisioni 30.3 e 30.8).
     *
     * La sceglie l'amministratore (`quota_parte_in_piu_id`, già validata: sua, emessa, di questo condominio). Senza la
     * sua scelta — il modulo gliela propone già fatta, ma il server non conta sul modulo — vale la stessa proposta: la
     * **prima ancora da pagare** nella gestione dell'incasso, che la parte in più riduce; se lì sono tutte pagate,
     * l'**ultima**, su cui diventa credito spendibile con «Usa credito». In un'altra gestione non si va da soli: è un
     * trasferimento fra gestioni, e lo decide l'amministratore scegliendo la rata.
     * Solo rate **emesse**: un pagamento su una quota in bozza fa scattare `PianoRate::haIncassiRegistrati()` e blocca
     * il ricalcolo di quel piano (precisazione della decisione 30.3).
     *
     * La regola della Fase 1 (stessa rata del debitore, poi la più recente della gestione, poi del condominio) è
     * sostituita: «la più recente» era la scadenza più lontana, e il terzo passo attraversava le gestioni senza conferma.
     *
     * @throws ParteInPiuSenzaRateException se chi ha versato non ha rate emesse nel condominio
     * @throws RataDellaParteInPiuDaScegliereException se ne ha, ma nessuna nella gestione dell'incasso, e la scelta manca
     */
    private function quotaDiChiHaVersato(int $versatoDaId, string $nome, ?int $sceltaId, int $gestioneId, int $condominioId, int $parteInPiuCents, int $debitoCents): RataQuote
    {
        $sue = fn () => RataQuote::where('anagrafica_id', $versatoDaId)
            ->where('importo', '>', 0)
            ->whereHas('rata', fn ($r) => $r->where('stato', 'emessa'))
            ->whereHas('rata.pianoRate', fn ($p) => $p->where('condominio_id', $condominioId));

        if ($sceltaId) {
            // La scelta dell'amministratore, o niente: ripiegare sulla proposta sostituirebbe in silenzio la sua decisione.
            return $sue()->whereKey($sceltaId)->lockForUpdate()->first()
                ?? throw new RataDellaParteInPiuDaScegliereException($nome, $parteInPiuCents, sceltaNonPiuValida: true);
        }

        $nellaGestione = fn () => $sue()->whereHas('rata.pianoRate', fn ($p) => $p->where('gestione_id', $gestioneId));

        $proposta = $nellaGestione()->whereColumn('importo_pagato', '<', 'importo')
                ->orderBy('data_scadenza')->orderBy('id')->lockForUpdate()->first()
            ?? $nellaGestione()->orderByDesc('data_scadenza')->orderByDesc('id')->lockForUpdate()->first();

        if ($proposta) {
            return $proposta;
        }

        if ($sue()->exists()) {
            throw new RataDellaParteInPiuDaScegliereException($nome, $parteInPiuCents);
        }

        throw new ParteInPiuSenzaRateException($nome, $parteInPiuCents, $debitoCents);
    }

    /**
     * Il piano del credito per le righe della richiesta (decisioni 30.7 e 30.11): quanto credito va su quale riga e quanto della
     * riga paga il denaro, con la regola di `PianoCreditoIncasso`. Lo usa anche la rotta che dice al modulo, prima di salvare, a che
     * cosa andrà il versamento (`OrdineImputazione::perRichiesta`): le due risposte vengono dallo stesso calcolo.
     *
     * @param  array<string, mixed>  $validated
     * @param  \Closure(array): ?int  $gestioneDi  la gestione della rata di una riga
     * @return array{credito: array<int|string, array<int|string, int>>, contante: array<int|string, int>, usato: int, serve_scelta: bool}
     */
    /**
     * Se una quota del pagante sta nel perimetro dell'ordine: senza la scelta, ha una parte fuori dall'accordo di rientro in corso; con «Versamento
     * dell'accordo», ha una parte dentro. Senza un accordo, ogni quota.
     *
     * @return \Closure(RataQuote): bool
     */
    /**
     * La gestione dell'incasso che non ha righe a importo positivo (solo la parte in più, o rate senza gestione): l'ordinaria dell'esercizio che
     * contiene la data del versamento, se è una sola; altrimenti la gestione dell'esercizio che comincia prima, e a parità quella creata prima.
     * Mai l'ordine in cui il database restituisce le righe: con due ordinarie nello stesso esercizio l'incasso finiva su una a caso.
     */
    public static function gestioneSenzaRighe(Esercizio $esercizio, string $dataPagamento): int
    {
        $gestioni = $esercizio->gestioni()->get(['gestioni.id', 'gestioni.tipo', 'gestioni.data_inizio', 'gestioni.data_fine']);
        $giorno = substr($dataPagamento, 0, 10);
        $data = fn ($d) => $d === null ? null : substr((string) ($d instanceof \DateTimeInterface ? $d->format('Y-m-d') : $d), 0, 10);

        $conLaData = $gestioni->filter(fn ($g) => $g->tipo === 'ordinaria'
            && $data($g->data_inizio) !== null && $data($g->data_fine) !== null
            && $data($g->data_inizio) <= $giorno && $giorno <= $data($g->data_fine));
        if ($conLaData->count() === 1) {
            return (int) $conLaData->first()->id;
        }

        $prima = $gestioni->sortBy(fn ($g) => [$data($g->data_inizio) ?? '9999-12-31', (int) $g->id])->first();
        if ($prima === null) {
            throw new \Illuminate\Database\Eloquent\ModelNotFoundException("L'esercizio «{$esercizio->nome}» non ha gestioni: l'incasso non ha dove andare.");
        }

        return (int) $prima->id;
    }

    /**
     * La gestione che intesta l'incasso quando l'amministratore non ha scelto il filtro: quella che riceve di più, in centesimi (il denaro e la parte
     * coperta dal credito, cioè le righe a importo positivo); a parità l'ordinaria, poi la gestione con l'id più basso. La regola è una sola: la pagina
     * la ripete (`resources/js/lib/gestionale/incassi/incassoPiuGestioni.ts`) per proporre la rata della parte in più.
     *
     * @param  array<int, int>  $centesimiPerGestione  per id di gestione, quanto riceve
     * @param  array<int, string|null>  $tipi  per id di gestione, il tipo («ordinaria», «straordinaria»...)
     */
    public static function gestioneDellIntestazione(array $centesimiPerGestione, array $tipi): ?int
    {
        if ($centesimiPerGestione === []) {
            return null;
        }

        $ids = array_keys($centesimiPerGestione);
        usort($ids, fn ($a, $b) => [-$centesimiPerGestione[$a], ($tipi[$a] ?? null) === 'ordinaria' ? 0 : 1, (int) $a]
            <=> [-$centesimiPerGestione[$b], ($tipi[$b] ?? null) === 'ordinaria' ? 0 : 1, (int) $b]);

        return (int) $ids[0];
    }

    /**
     * Le quote del pagante su una rata: tutte le sue unità, o la sola unità con cui la pagina ha cercato (`unita_cercata_id`).
     *
     * Cercando per persona la riga somma le sue unità, e il versamento le paga tutte. Cercando per unità la riga è di quell'unità: con € 243,99 di Marco e
     * € 16,10 di Anna sull'interno 1, i € 16,10 finivano sul box di Marco, che sta nella stessa rata, e Anna restava debitrice.
     *
     * @return \Illuminate\Database\Eloquent\Builder<RataQuote>
     */
    private static function quoteDelPagante(int $rataId, int $paganteId, ?int $unitaCercata): \Illuminate\Database\Eloquent\Builder
    {
        return RataQuote::where('rata_id', $rataId)->where('anagrafica_id', $paganteId)
            ->when($unitaCercata !== null, fn ($q) => $q->where('immobile_id', $unitaCercata));
    }

    /** La quota più grande del pagante su una rata (le sue unità sono più d'una: il motore paga la più grande per prima). */
    private function quotaPiuGrandeDelPagante(int $rataId, int $paganteId, ?int $unitaCercata): ?RataQuote
    {
        return self::quoteDelPagante($rataId, $paganteId, $unitaCercata)->where('importo', '>', 0)->orderByDesc('importo')->first();
    }

    private static function perimetroDelPagante(int $condominioId, int $paganteId, bool $versamentoAccordo): \Closure
    {
        $parti = app(\App\Services\Gestionale\Debiti\AccordiRientro::class)->partiInCorso($condominioId, [$paganteId], \App\Helpers\DateHelper::oggiUtente())[$paganteId] ?? [];

        return function (RataQuote $q) use ($parti, $versamentoAccordo): bool {
            $residuo = max(0, (int) $q->importo - (int) $q->importo_pagato);
            $dentro = min($residuo, $parti[\App\Services\Gestionale\Debiti\AccordiRientro::chiave($q->rata_id, $q->immobile_id)] ?? 0);

            return $versamentoAccordo ? $dentro > 0 : $residuo - $dentro > 0;
        };
    }

    public static function pianoDelCredito(array $validated, \Closure $gestioneDi, int $ereditatoCents = 0): array
    {
        $paganteId = (int) $validated['pagante_id'];
        $versatoDa = ! empty($validated['versato_da_id']) && (int) $validated['versato_da_id'] !== $paganteId;
        $fraGestioni = array_key_exists('credito_fra_gestioni', $validated) && $validated['credito_fra_gestioni'] !== null
            ? (bool) $validated['credito_fra_gestioni']
            : null;

        return PianoCreditoIncasso::pianifica(
            collect($validated['dettaglio_pagamenti'])->filter(fn ($p) => $p['importo'] > 0)
                ->map(fn ($p, $k) => ['chiave' => $k, 'importo' => MoneyHelper::toCents($p['importo']), 'gestione' => $gestioneDi($p)])->values()->all(),
            collect($validated['dettaglio_pagamenti'])->filter(fn ($p) => $p['importo'] < 0)
                ->map(fn ($p, $c) => ['chiave' => $c, 'importo' => MoneyHelper::toCents(abs($p['importo'])), 'gestione' => $gestioneDi($p)])->values()->all(),
            // Il denaro delle rate, senza la parte sul debito ereditato (decisione 529), già in centesimi: come il modulo, che pianifica il credito con
            // `importoNumerico`. Con dentro quella parte lo scoperto era più piccolo, e con «prima i soldi» il credito che il modulo mostrava non si usava.
            // La rotta dell'ordine (`OrdineImputazione::perRichiesta`) riceve dal modulo il versamento già senza: lì resta 0.
            max(0, MoneyHelper::toCents($validated['importo_totale']) - $ereditatoCents),
            // Decisione 30.7: «Si usa adesso» vale solo con «Versato da».
            $versatoDa && ! empty($validated['credito_prima']),
            $fraGestioni,
        );
    }

    public function execute(array $validated, Condominio $condominio, ?Esercizio $esercizioDelChiamante = null): ScritturaContabile
    {
        // L'esercizio e il giorno del giornale li dice la data del versamento, non chi chiama (1.13.0-beta.2, la regola dei punti che scrivono): il
        // terminato se cade lì (1081, il bonifico del 30/12), l'in corso al suo primo giorno se cade in un anno approvato o bloccato (1096), il rifiuto
        // oltre la fine dell'in corso (1095). La data del versamento resta sulle quote: è la data del documento.
        $dove = EsercizioDellaData::per((int) $condominio->id, (string) $validated['data_pagamento']);
        $esercizio = $dove->esercizio;
        $giornoNelGiornale = $dove->dataNelGiornale;

        // Decisione 529: un incasso dell'erede può avere solo il debito ereditato, senza righe sulle sue quote.
        $validated['dettaglio_pagamenti'] = $validated['dettaglio_pagamenti'] ?? [];

        $pagamentiOrdinari = array_filter(
            $validated['dettaglio_pagamenti'],
            fn($item) => $item['importo'] > 0
        );

        $pagamentiCredito = array_filter(
            $validated['dettaglio_pagamenti'],
            fn($item) => $item['importo'] < 0
        );

        $sommaAlgebricaCents = array_reduce(
            $validated['dettaglio_pagamenti'],
            fn($carry, $item) => $carry + MoneyHelper::toCents($item['importo']),
            0
        );

        $eccedenzaInizialeCents = MoneyHelper::toCents($validated['eccedenza'] ?? 0);
        $importoTotaleCents     = MoneyHelper::toCents($validated['importo_totale']);

        // Decisione 529: il versamento dell'erede sul suo debito ereditato (`debito_ereditato`, per successione), fuori da `dettaglio_pagamenti`: la guardia del
        // pagante e il motore delle quote non lo vedono. Euro → centesimi qui, una volta sola, come il resto della richiesta.
        $ereditato = collect($validated['debito_ereditato'] ?? [])
            ->map(fn ($d) => ['subentro_id' => (int) $d['subentro_id'], 'gestione_id' => isset($d['gestione_id']) ? (int) $d['gestione_id'] : null, 'importo' => MoneyHelper::toCents($d['importo'])])
            ->filter(fn ($d) => $d['importo'] > 0)->values();
        $ereditatoCents = (int) $ereditato->sum('importo');

        if ($importoTotaleCents !== ($sommaAlgebricaCents + $eccedenzaInizialeCents + $ereditatoCents)) {
            // Eccezione dedicata dalla beta.43: prima era un `RuntimeException` generico che
            // il controller non catturava, e una guardia di dominio finiva addosso
            // all'amministratore come pagina 500. Vedi la classe per il resto della storia.
            throw new TotaleIncassoNonCorrispondenteException(
                $importoTotaleCents,
                $sommaAlgebricaCents + $ereditatoCents,
                $eccedenzaInizialeCents
            );
        }

        // Cercando per unità la riga è di quell'unità sola: si pagano le quote del pagante lì, e non quelle delle sue altre unità sulla stessa rata.
        $unitaCercata = ! empty($validated['unita_cercata_id']) ? (int) $validated['unita_cercata_id'] : null;

        $this->guardiaDebitoDelPagante($pagamentiOrdinari, (int) $validated['pagante_id'], $unitaCercata);

        // Coda 167, 1.11.0-beta.40 (decisione 30): il pagante è la **posizione**, cioè il debitore, e il motore
        // continua a saldare le sue quote; `versato_da_id` dice chi ha versato davvero, se è un'altra persona. Non
        // cambia chi deve né dove va il denaro del debito: cambiano le note, il legame nel campo `riferimento` delle
        // righe che chiudono il debito, e dove va la parte in più (a chi ha versato, non al debitore).
        $paganteId  = (int) $validated['pagante_id'];
        $versatoDaId = ! empty($validated['versato_da_id']) && (int) $validated['versato_da_id'] !== $paganteId
            ? (int) $validated['versato_da_id']
            : null;

        // Decisione 30.7: con «Versato da» e un credito della posizione l'amministratore sceglie se il credito si usa
        // adesso, **prima** dei soldi versati («Si usa adesso»), o resta suo («Resta a X»: prima i soldi, il credito solo
        // sullo scoperto — il motore di sempre). Senza «Versato da» l'ordine è sempre quello di sempre (`pianoDelCredito`).

        // La gestione di ogni riga, per il credito fra gestioni (30.11) e per l'intestazione dell'incasso. Si legge una volta, prima della transazione.
        $quoteRighe = RataQuote::with('rata.pianoRate.gestione:id,nome,tipo')
            ->whereIn('id', collect($validated['dettaglio_pagamenti'])->pluck('rata_id'))
            ->get()
            ->keyBy('id');
        // L'id come il numero che `integer` ha validato: «+5» o « 5» passano la regola, e non sono una chiave della raccolta.
        $gestioneDi = fn (array $p) => ($quoteRighe[(int) $p['rata_id']] ?? null)?->rata?->pianoRate?->gestione_id;

        // Decisione 41 (1.11.0-beta.42): un piano che deve ancora seguire un passaggio di titolarità, anche annullato dopo il ricalcolo
        // (beta.51), non riceve incassi né compensazioni finché non si ricalcola. L'incasso lo fermerebbe (34.1), il ricalcolo si
        // rifiuterebbe, e le quote resterebbero con la titolarità sbagliata. Prima della transazione: niente da disfare.
        foreach ($quoteRighe->map(fn ($q) => $q->rata?->pianoRate)->filter()->unique('id') as $piano) {
            // Testo T3: con righe a credito nella richiesta è anche un credito usato, non solo un incasso.
            if (($frase = $piano->fraseRicalcolaPrima($pagamentiCredito !== [] ? ['un incasso o un credito usato', 'l\'incasso'] : ['un incasso', 'l\'incasso'])) !== null) {
                throw new \App\Exceptions\Gestionale\PianoDaRicalcolareException($frase);
            }
        }
        $nomeScelto = fn (int $id): string => (string) (\App\Models\Gestione::find($id)?->nome ?? "gestione #{$id}");
        $nomiGestioni = fn ($ids) => collect($ids)->map(fn ($g) => $quoteRighe->first(fn ($q) => $q->rata?->pianoRate?->gestione_id === $g)?->rata?->pianoRate?->gestione?->nome ?? "gestione #{$g}")->unique()->values()->all();

        // La gestione dell'incasso, che intesta la scrittura dell'incasso e la compensazione. Con il filtro «Gestione» il modulo la manda, e deve essere una
        // di quelle delle rate pagate. Senza, la sceglie il programma, e non si chiede niente: vale la gestione che riceve di più, col denaro e con la parte
        // coperta dal credito (le righe a importo positivo, in centesimi); a parità l'ordinaria, poi la gestione con l'id più basso (`gestioneDellIntestazione`).
        // Non resta mai vuota: il saldo per gestione, i debiti e le scritture di chiusura la leggono per le righe che non hanno una rata. Quanto va a ogni
        // gestione lo dicono le righe, che portano la loro rata: il registro e l'estratto conto lo leggono da lì.
        // Decisione 529: il debito ereditato che l'erede versa, letto prima della transazione: per ogni successione chiesta, le righe ancora aperte e non in un
        // piano (`VersamentoDegliEredi::apertiDi`), al più la sua parte. Le sue gestioni contano come quelle delle rate pagate.
        $versamentoDegliEredi = app(\App\Services\Gestionale\Accessori\VersamentoDegliEredi::class);
        $ereditatoDaScrivere = [];
        if ($ereditato->isNotEmpty()) {
            $aperti = collect($versamentoDegliEredi->apertiDi($condominio->id, $paganteId));
            $nomeErede = (string) (Anagrafica::find($paganteId)?->nome ?? '');
            foreach ($ereditato as $d) {
                $voci = $aperti->where('subentro_id', $d['subentro_id'])->when($d['gestione_id'] !== null, fn ($c) => $c->where('gestione_id', $d['gestione_id']))->values();
                if ($voci->isEmpty()) {
                    throw new \App\Exceptions\Gestionale\DebitoEreditatoNonIncassabileException("{$nomeErede} non ha un debito ereditato da incassare con questa successione: se è già nella sua rata nuova, incassalo da lì.");
                }
                $aperto = (int) $voci->sum('aperto');
                if ($d['importo'] > $aperto) {
                    throw new \App\Exceptions\Gestionale\DebitoEreditatoNonIncassabileException(sprintf('Il debito ereditato di %s da %s è %s: più di così non si registra qui. '
                        . 'Il resto mettilo sulle sue rate, o come parte in più.', $nomeErede, $voci->first()['da'], MoneyHelper::format($aperto)));
                }
                $resta = $d['importo'];
                foreach ($voci as $voce) {
                    $y = min($resta, (int) $voce['aperto']);
                    if ($y > 0) {
                        $ereditatoDaScrivere[] = [$voce, $y];
                        $resta -= $y;
                    }
                }
            }
        }

        $gestioniRighe = collect($pagamentiOrdinari)->map($gestioneDi)->merge(array_map(fn ($x) => (int) $x[0]['gestione_id'], $ereditatoDaScrivere))->filter()->unique()->values();
        $gestioneId = ! empty($validated['gestione_id']) ? (int) $validated['gestione_id'] : null;
        if ($gestioneId !== null && $gestioniRighe->isNotEmpty() && ! $gestioniRighe->contains($gestioneId)) {
            throw new GestioneIncassoDaScegliereException($nomiGestioni($gestioniRighe), $nomeScelto($gestioneId));
        }
        // La parte in più senza «Versato da»: la gestione su cui va, se l'amministratore l'ha scelta. Resta credito del pagante su una sua quota che l'incasso
        // ha pagato, quindi vale solo una gestione delle sue rate pagate: quella del debito ereditato (che non ha una sua rata dove far nascere il credito) e una
        // gestione che l'incasso non paga non valgono, e non si scrive niente.
        $gestioneParteInPiuId = ! empty($validated['gestione_parte_in_piu_id']) ? (int) $validated['gestione_parte_in_piu_id'] : null;
        $gestioniRatePagante = collect($pagamentiOrdinari)->map($gestioneDi)->filter()->unique()->values();
        if ($gestioneParteInPiuId !== null && ! $gestioniRatePagante->contains($gestioneParteInPiuId)) {
            throw new GestioneParteInPiuNonValidaException($nomiGestioni($gestioniRatePagante), $nomeScelto($gestioneParteInPiuId));
        }
        if ($gestioneId === null && $gestioniRighe->isNotEmpty()) {
            $centesimiPerGestione = [];
            foreach ($pagamentiOrdinari as $p) {
                if (($g = $gestioneDi($p)) !== null) {
                    $centesimiPerGestione[(int) $g] = ($centesimiPerGestione[(int) $g] ?? 0) + MoneyHelper::toCents($p['importo']);
                }
            }
            foreach ($ereditatoDaScrivere as [$voce, $y]) {
                $centesimiPerGestione[(int) $voce['gestione_id']] = ($centesimiPerGestione[(int) $voce['gestione_id']] ?? 0) + $y;
            }
            $tipi = \App\Models\Gestione::whereIn('id', array_keys($centesimiPerGestione))->pluck('tipo', 'id')->all();
            $gestioneId = self::gestioneDellIntestazione($centesimiPerGestione, $tipi);
        }

        // Decisione 529: un versamento in denaro sulle rate del defunto, sulle unità di una successione con l'arretrato agli eredi non ancora in un piano. Il
        // debito non è più suo: il programma chiede se copre quello degli eredi (`agli_eredi`), e decide l'amministratore.
        $agliEredi = array_key_exists('agli_eredi', $validated) && $validated['agli_eredi'] !== null ? filter_var($validated['agli_eredi'], FILTER_VALIDATE_BOOLEAN) : null;
        $rateDelDenaro = $quoteRighe->only(collect($pagamentiOrdinari)->pluck('rata_id')->map(fn ($id) => (int) $id)->all())->pluck('rata_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $successioniDelDefunto = $importoTotaleCents - $ereditatoCents > 0 ? $versamentoDegliEredi->delDefunto($condominio->id, (int) $validated['pagante_id'], $rateDelDenaro) : [];
        // Dopo il piano (seconda passata del giro A): il debito è già nella rata nuova degli eredi. Il programma dice dov'è e che si incassa da lì; registrarlo
        // comunque al defunto («Resta a …», `agli_eredi` falso) lo decide l'amministratore, con le conseguenze. «Per il debito degli eredi» qui non c'è più.
        $nelPiano = $importoTotaleCents - $ereditatoCents > 0 ? $versamentoDegliEredi->nelPianoDegliEredi($condominio->id, (int) $validated['pagante_id'], $rateDelDenaro) : [];
        if ($nelPiano !== [] && $agliEredi !== false) {
            $x = $nelPiano[0];
            throw new \App\Exceptions\Gestionale\VersamentoDelDefuntoNelPianoException($x['defunto'], $x['nomi'], $x['decesso'], $x['dove'], $x['emessa']);
        }
        // Q5 della quarta prova (decisione 530): «Versato da» l'erede di un erede morto a sua volta, sulla rata del primo defunto. Il suo debito è nella sua riga
        // «Debito ereditato da …», con la seconda successione: lì si registra, a nome suo.
        if ($versatoDaId !== null && $agliEredi !== false) {
            foreach ($successioniDelDefunto as $x) {
                if (isset($x['catena'][$versatoDaId])) {
                    throw new \App\Exceptions\Gestionale\VersamentoDellaCatenaException((string) (Anagrafica::find($versatoDaId)?->nome ?? ''), $x['catena'][$versatoDaId]['da'], $x['defunto']);
                }
            }
        }
        if ($successioniDelDefunto !== [] && $agliEredi === null) {
            $x = $successioniDelDefunto[0];
            $versante = ! empty($validated['versato_da_id']) && isset($x['eredi'][(int) $validated['versato_da_id']]) ? Anagrafica::find((int) $validated['versato_da_id'])?->nome : null;
            throw new \App\Exceptions\Gestionale\VersamentoDelDefuntoDaScegliereException($x['defunto'], $x['nomi'], $x['decesso'], $versante);
        }
        // Le parti aperte degli eredi, lette prima che l'incasso le cambi.
        $aperteAgliEredi = [];
        if ($agliEredi === true) {
            foreach ($successioniDelDefunto as $x) {
                $aperteAgliEredi[(int) $x['successione']->id] = $versamentoDegliEredi->partiAperte($condominio->id, $x['successione']);
            }
        }

        // Decisioni 30.7 e 30.11: quanto credito va su quale riga, e quanto della riga paga il denaro. Il credito di una
        // gestione copre da sé solo le righe della sua gestione; su un'altra solo con la scelta dell'amministratore, che
        // si pretende quando cambierebbe il risultato. La regola è una sola, qui e nel modulo: `PianoCreditoIncasso`.
        $fraGestioni = array_key_exists('credito_fra_gestioni', $validated) && $validated['credito_fra_gestioni'] !== null
            ? (bool) $validated['credito_fra_gestioni']
            : null;
        $piano = self::pianoDelCredito($validated, $gestioneDi, $ereditatoCents);
        if ($piano['serve_scelta'] && $fraGestioni === null) {
            $gestioniCredito = collect($pagamentiCredito)->map($gestioneDi)->filter()->unique()->values();
            throw new CreditoFraGestioniDaScegliereException(
                $nomiGestioni($gestioniCredito),
                $nomiGestioni($gestioniRighe->diff($gestioniCredito)),
            );
        }
        // Coda 1088: un versamento di € 0,00 che nessun credito rende utile non paga niente. Passava la quadratura e lasciava due scritture vuote; dal modulo
        // non si raggiunge (senza righe «Conferma incasso» è spento), quindi è una difesa in profondità, come la quadratura. Prima dell'imputazione e della
        // transazione: non resta scritto niente.
        if (MoneyHelper::toCents($validated['importo_totale']) === 0 && (int) $piano['usato'] === 0) {
            $gestioniCredito = collect($pagamentiCredito)->map($gestioneDi)->filter()->unique()->values();
            throw new \App\Exceptions\Gestionale\IncassoAVuotoException(
                $fraGestioni === false ? $nomiGestioni($gestioniCredito) : [],
                $fraGestioni === false ? $nomiGestioni($gestioniRighe->diff($gestioniCredito)) : [],
            );
        }

        // L'imputazione (decisioni 217 e 218): il server rifà il calcolo dell'ordine sulle quote di prima dell'incasso e scrive che cosa
        // ha visto, con la dichiarazione del modulo se la distribuzione si discosta. Non rifiuta: un incasso fuori ordine senza una
        // dichiarazione resta «fuori ordine, non dichiarata». Qui, nell'azione, perché è l'unica porta del motore: anche chi la chiama senza la richiesta lo vede.
        // Coda 713: il contante senza la parte sul debito ereditato, come lo manda il modulo alla rotta dell'ordine; con dentro, quella parte era «in più» e
        // l'incasso dell'erede con una sua rata aperta finiva «fuori ordine». Un incasso tutto sul debito ereditato ha il suo esito.
        // Coda 1092 (decisione 1377): l'ordine è quello del giorno del versamento, non di oggi: le rate aperte quel giorno, con ciò che hanno pagato i
        // versamenti della persona registrati prima ma con una data dopo (`OrdineDelleDate::pagatoDopo`).
        [$imputazione, $imputazioneNota] = OrdineImputazione::daScrivere(
            app(OrdineImputazione::class)->esito($condominio->id, $paganteId, $pagamentiOrdinari, $piano['contante'], $importoTotaleCents - $ereditatoCents,
                filter_var($validated['versamento_accordo'] ?? false, FILTER_VALIDATE_BOOLEAN), $ereditatoCents, (string) $validated['data_pagamento']),
            $validated['imputazione_scelta'] ?? null,
            $validated['imputazione_nota'] ?? null,
        );

        return DB::transaction(function () use (
            $nomeScelto,
            $giornoNelGiornale,
            $versamentoDegliEredi,
            $ereditatoDaScrivere,
            $ereditatoCents,
            $agliEredi,
            $successioniDelDefunto,
            $aperteAgliEredi,
            $imputazione,
            $imputazioneNota,
            $validated,
            $condominio,
            $esercizio,
            $importoTotaleCents,
            $eccedenzaInizialeCents,
            $pagamentiOrdinari,
            $pagamentiCredito,
            $paganteId,
            $unitaCercata,
            $versatoDaId,
            $piano,
            $gestioneId,
            $gestioniRighe,
            $gestioneParteInPiuId,
            $quoteRighe,
            $nomiGestioni,
            $gestioniRatePagante
        ) {
            $nomePagante   = Anagrafica::find($paganteId)->nome;
            $nomeVersatoDa = $versatoDaId !== null ? Anagrafica::find($versatoDaId)->nome : null;
            // Con un accordo di rientro in corso, dentro una rata il denaro va prima alle quote del perimetro dell'ordine: quelle con una parte fuori
            // dall'accordo, o con «Versamento dell'accordo» quelle con una parte dentro. Lo stesso perimetro di `OrdineImputazione`, per unità.
            $nelPerimetro = self::perimetroDelPagante($condominio->id, $paganteId, filter_var($validated['versamento_accordo'] ?? false, FILTER_VALIDATE_BOOLEAN));
            // Senza denaro (tutto a credito) la cassa non serve, e la richiesta può non averla: nessuna riga di cassa la legge.
            $cassa        = $importoTotaleCents > 0 ? Cassa::with('contoContabile')->findOrFail($validated['cassa_id']) : null;
            $contoCrediti = ContoContabile::where('condominio_id', $condominio->id)
                                ->where('ruolo', 'crediti_condomini')
                                ->firstOrFail();
            $contoAnticipi = ContoContabile::where('condominio_id', $condominio->id)
                                ->where('ruolo', 'anticipi_condomini')
                                ->first() ?? $contoCrediti;
            // DC1 (1.11.0-beta.49, decisione 76.3): il credito di una quota esce dal conto in cui sta, e il non usato torna da dove
            // è uscito. Il riporto a credito di una quota ancora senza scrittura sta fra le «Passate gestioni», come nel rimborso
            // (`RimborsaCreditoAction`); la 1.9 e la 1.10 lo prelevavano da «Crediti verso condomini», dove l'emissione non l'aveva
            // mai scritto. Il resto del credito — la spesa negativa delle entrate dell'anno, una quota già a giornale, una quota
            // strapagata — sta fra i crediti verso condomini (`RataQuote::creditoSuPassate()`, rilievo K2 della Fase 1-bis: il conto
            // si decide dal riporto, non dal segno). Senza il conto la compensazione di un credito riportato si rifiuta: ricadere su
            // «Crediti» sarebbe lo stesso difetto.
            $contoPassate = ContoContabile::where('condominio_id', $condominio->id)
                                ->where('ruolo', 'passate_gestioni')
                                ->whereNull('deleted_at')
                                ->first();

            // La gestione è stata stabilita prima della transazione (il filtro, o quella che riceve di più); senza nessuna riga a importo positivo (solo
            // parte in più, o rate senza gestione), quella che `gestioneSenzaRighe` sceglie con una regola scritta.
            if (!$gestioneId) {
                $gestioneId = self::gestioneSenzaRighe($esercizio, (string) $validated['data_pagamento']);
            }

            // VARIABILI DI CONTROLLO CASSA. Il denaro per il debito ereditato (decisione 529) ha la sua strada, più sotto: le quote del pagante non lo vedono.
            $budgetCashCents      = $importoTotaleCents - $ereditatoCents;
            $eccedenzaFinaleCents = $eccedenzaInizialeCents;

            // ---------------------------------------------------------
            // SCRITTURA 1 — INCASSO REALE (CONTANTI)
            // ---------------------------------------------------------
            $scritturaIncasso = ScritturaContabile::create([
                'condominio_id'      => $condominio->id,
                'esercizio_id'       => $esercizio->id,
                'gestione_id'        => $gestioneId,
                'data_registrazione' => DateHelper::oggiUtente(),
                'data_competenza'    => $giornoNelGiornale,
                'causale'            => $validated['descrizione'] ?: 'Incasso rate',
                'tipo_movimento'     => 'incasso_rata',
                'stato'              => 'registrata',
                'imputazione'        => $imputazione,
                'imputazione_nota'   => $imputazioneNota,
                // Chi l'ha registrato: «Registrato da» sulla pagina dell'incasso.
                'created_by'         => auth()->id(),
                // Coda 1092 (decisione 1380 (3)): l'incasso che questo sostituisce, quando lo registra di nuovo «Rimetti in ordine» (`OrdineDelleDate`). Non
                // arriva dal modulo: la richiesta non ha la regola, e solo il servizio lo mette.
                'sostituisce_id'     => isset($validated['sostituisce_id']) ? (int) $validated['sostituisce_id'] : null,
            ]);

            $rigaCassa = null;
            if ($importoTotaleCents > 0) {
                $rigaCassa = $scritturaIncasso->righe()->create([
                    'conto_contabile_id' => $cassa->contoContabile->id,
                    'cassa_id'           => $cassa->id,
                    'tipo_riga'          => 'dare',
                    'importo'            => $importoTotaleCents,
                    // Il denaro è entrato da chi ha versato: la riga di cassa lo nomina, e dice per conto di chi.
                    'note'               => $versatoDaId !== null
                        ? "Versamento rate {$nomeVersatoDa} per conto di {$nomePagante}"
                        : ($pagamentiOrdinari === [] && $ereditatoCents > 0 ? "Versamento di {$nomePagante} sul debito ereditato" : 'Versamento rate ' . $nomePagante),
                ]);
            }

            // Quota di appoggio per l'eventuale eccedenza: l'ultima quota del
            // pagante toccata dall'incasso (vedi blocco eccedenza più sotto).
            $quotaPerEccedenza = null;
            // L'ultima quota toccata in ogni gestione: dove va la parte in più quando l'amministratore sceglie la gestione.
            $ultimaQuotaPerGestione = [];
            $ultimaQuotaFaro   = null;
            $versatoAlDebitoCents = 0;

            foreach ($pagamentiOrdinari as $k => $pagamento) {
                if ($budgetCashCents <= 0) break;

                // Il denaro paga della riga quello che il credito non copre (`PianoCreditoIncasso`, 30.7 e 30.11).
                $targetRataCents = $piano['contante'][$k] ?? MoneyHelper::toCents($pagamento['importo']);
                $importoDaDistribuireCents = min($targetRataCents, $budgetCashCents);

                if ($importoDaDistribuireCents <= 0) continue;

                $quotaFaro = RataQuote::findOrFail($pagamento['rata_id']);
                $ultimaQuotaFaro = $quotaFaro;

                $quoteDaSaldare = self::quoteDelPagante((int) $quotaFaro->rata_id, $paganteId, $unitaCercata)
                    ->where('importo', '>', 0)
                    ->lockForUpdate()
                    ->get();

                $quoteOrdinate = $quoteDaSaldare->sortBy(function ($quota) use ($nelPerimetro) {
                    $quotaPura = $quota->importo;
                    $regole    = $quota->regole_calcolo;
                    if (!empty($regole)) {
                        $jsonArr  = is_string($regole) ? json_decode($regole, true) : (array) $regole;
                        $quotaPura = $jsonArr['importi']['quota_pura_gestione'] ?? ($jsonArr['audit']['quota_pura'] ?? $quota->importo);
                    }
                    // Prima il perimetro dell'ordine; poi, come sempre, la quota più grande.
                    return [$nelPerimetro($quota) ? 0 : 1, -(($quotaPura * 1000000) - $quota->id)];
                })->values();

                foreach ($quoteOrdinate as $quota) {
                    if ($importoDaDistribuireCents <= 0) break;

                    $debitoResiduoQuota = $quota->importo - $quota->importo_pagato;

                    if ($debitoResiduoQuota > 0) {
                        $importoDaVersareQui = min($importoDaDistribuireCents, $debitoResiduoQuota);

                        // 1. Attach alla pivot
                        $quota->pagamenti()->attach($scritturaIncasso->id, [
                            'importo_pagato' => $importoDaVersareQui,
                            'data_pagamento' => $validated['data_pagamento'],
                        ]);

                        // 2. Crea riga contabile
                        $scritturaIncasso->righe()->create([
                            'conto_contabile_id' => $contoCrediti->id,
                            'anagrafica_id'      => $quota->anagrafica_id,
                            'rata_id'            => $quota->rata_id,
                            'immobile_id'        => $quota->immobile_id,
                            'tipo_riga'          => 'avere',
                            'importo'            => $importoDaVersareQui,
                            // Coda 167: la riga che chiude il debito è quella che l'estratto conto del debitore
                            // mostra, e dice chi ha pagato al posto suo; il `riferimento` lega la riga a chi ha
                            // versato, ed è da lì che si ricostruisce il suo riquadro (`VersamentiPerContoDiAltri`).
                            'note'               => 'Incasso rata n.' . ($quota->rata->numero_rata ?? '')
                                . ($versatoDaId !== null ? ", versato da {$nomeVersatoDa}" : ''),
                            'riferimento_type'   => $versatoDaId !== null ? Anagrafica::class : null,
                            'riferimento_id'     => $versatoDaId,
                        ]);

                        // 3. Ricalcola lo stato e salva automaticamente
                        $quota->ricalcolaStato();

                        $quotaPerEccedenza = $quota;
                        if (($gestioneDellaQuota = $quota->rata?->pianoRate?->gestione_id) !== null) {
                            $ultimaQuotaPerGestione[(int) $gestioneDellaQuota] = $quota;
                        }

                        $importoDaDistribuireCents -= $importoDaVersareQui;
                        $budgetCashCents -= $importoDaVersareQui;
                        $versatoAlDebitoCents += $importoDaVersareQui;
                    }
                }

                if ($importoDaDistribuireCents > 0) {
                    // Coda 754 (7): la riga porta più di quanto il pagante deve su questa rata (cercando per unità, anche le quote degli altri). Quella
                    // parte non ha dove andare: contata come eccedenza si perdeva, e la scrittura usciva sbilanciata (una pagina 500). Ci si ferma qui,
                    // dentro la transazione, con la frase che dice di chi è il resto.
                    throw $this->oltreLaQuota($scritturaIncasso, $quotaFaro, $quoteOrdinate, $nomePagante, (int) $validated['pagante_id'],
                        MoneyHelper::toCents($pagamento['importo']), $nomeVersatoDa, (string) $validated['data_pagamento'], $unitaCercata);
                }
            }

            // 30.7 b, caso limite: il credito del debitore ha coperto da solo tutto il debito, e del denaro versato niente
            // è andato a lui — finisce intero sulla rata di chi l'ha versato. Allora non è un versamento «per conto di»:
            // la riga di cassa lo dice, e nessuna riga porta il legame (riquadro, elenco e registro lo leggono da lì).
            if ($versatoDaId !== null && $versatoAlDebitoCents === 0 && $rigaCassa) {
                $rigaCassa->update(['note' => 'Versamento rate ' . $nomeVersatoDa]);
            }

            // Solo la parte di eccedenza effettivamente finanziata dai CONTANTI
            // appartiene a questa scrittura, che in DARE porta i soli contanti.
            // Quando l'incasso combina denaro e credito pregresso (es. debito 100,
            // credito 40, contanti 90 → eccedenza 30), l'eccedenza è finanziata dal
            // credito: contabilizzarla qui sbilanciava il giornale di quell'importo.
            // La parte residua viene restituita al credito nella scrittura 2.
            $eccedenzaCassaCents = min($eccedenzaFinaleCents, $budgetCashCents);
            $eccedenzaDaCreditoCents = $eccedenzaFinaleCents - $eccedenzaCassaCents;

            if ($eccedenzaCassaCents > 0) {
                // L'eccedenza viene registrata come STRAPAGAMENTO sull'ultima quota
                // del pagante toccata dall'incasso: così resta visibile nella
                // situazione debitoria come credito (residuo negativo) ed è
                // spendibile in seguito tramite "Usa credito" (compensazione).
                $noteEccedenza = 'Anticipo / Eccedenza';

                if ($versatoDaId !== null) {
                    // Coda 167, decisioni 30.3 e 30.8: la parte in più è di chi ha versato, non del debitore — e le
                    // quote toccate qui sopra sono tutte del debitore. Se chi ha versato non ha rate nel condominio, o
                    // le ha solo in un'altra gestione e l'amministratore non ne ha scelta una, l'incasso si ferma, e la
                    // transazione non lascia niente.
                    $quotaAccredito = $this->quotaDiChiHaVersato(
                        $versatoDaId,
                        $nomeVersatoDa,
                        ! empty($validated['quota_parte_in_piu_id']) ? (int) $validated['quota_parte_in_piu_id'] : null,
                        (int) $gestioneId,
                        $condominio->id,
                        $eccedenzaCassaCents,
                        $importoTotaleCents - $eccedenzaCassaCents,
                    );

                    // «Per conto di» solo se del denaro è andato davvero al debitore: quando il suo credito ha coperto
                    // tutto (30.7 b), il versamento è di chi l'ha fatto e basta (S14).
                    $noteEccedenza = $versatoAlDebitoCents > 0
                        ? "Anticipo / Eccedenza, dal versamento per conto di {$nomePagante}"
                        : 'Anticipo / Eccedenza';

                    // In una gestione che l'incasso non paga ci si arriva solo scegliendo la rata: la riga lo dice, come la compensazione
                    // fra gestioni dice di essere stata confermata. In una delle gestioni pagate, anche se non è quella che intesta l'incasso, è il
                    // risultato di un incasso che le paga tutte, e la nota non c'è.
                    $gestioneAccredito = $quotaAccredito->rata?->pianoRate?->gestione;
                    $gestioniDelPagamento = $gestioniRighe->isNotEmpty() ? $gestioniRighe : collect([(int) $gestioneId]);
                    if ($gestioneAccredito && ! $gestioniDelPagamento->contains((int) $gestioneAccredito->id)) {
                        $noteEccedenza .= ' — ' . FrasiObbligati::gestione($gestioneAccredito->nome) . ", scelta dall'amministratore";
                    }
                } else {
                    // Senza «Versato da» la parte in più va sull'ultima quota del pagante toccata nella gestione scelta (`gestione_parte_in_piu_id`);
                    // con una gestione sola, sull'ultima quota toccata. La scelta o va lì o è un errore: mai un ripiego su un'altra gestione.
                    if ($gestioneParteInPiuId !== null) {
                        $quotaAccredito = $ultimaQuotaPerGestione[$gestioneParteInPiuId] ?? null;

                        // Se del denaro avanza, ogni riga ne ha ricevuto: una gestione scelta senza una quota toccata non si presenta, e se succedesse l'incasso si ferma.
                        if (! $quotaAccredito) {
                            throw new GestioneParteInPiuNonValidaException($nomiGestioni($gestioniRatePagante), $nomeScelto($gestioneParteInPiuId), fraLePagate: true);
                        }
                    } else {
                        // Con le rate di più gestioni la gestione della parte in più la sceglie l'amministratore (decisione 1317 (2)): la pagina
                        // fa la domanda e manda la scelta, e il server non sceglie al suo posto. Senza (una richiesta che non viene dalla pagina, o
                        // una pagina che non ha visto la parte in più) l'incasso si ferma, e la transazione non lascia niente (lente «decide», R1).
                        if (count($ultimaQuotaPerGestione) > 1) {
                            throw new GestioneParteInPiuDaScegliereException($eccedenzaCassaCents, $nomiGestioni(collect(array_keys($ultimaQuotaPerGestione))->sort()->values()));
                        }
                        $quotaAccredito = $quotaPerEccedenza;

                        if (! $quotaAccredito && $ultimaQuotaFaro) {
                            $quotaAccredito = $this->quotaPiuGrandeDelPagante((int) $ultimaQuotaFaro->rata_id, $paganteId, $unitaCercata);
                        }
                    }
                }

                if ($quotaAccredito) {
                    $quotaAccredito->pagamenti()->attach($scritturaIncasso->id, [
                        'importo_pagato' => $eccedenzaCassaCents,
                        'data_pagamento' => $validated['data_pagamento'],
                    ]);

                    $scritturaIncasso->righe()->create([
                        'conto_contabile_id' => $contoCrediti->id,
                        'anagrafica_id'      => $quotaAccredito->anagrafica_id,
                        'rata_id'            => $quotaAccredito->rata_id,
                        'immobile_id'        => $quotaAccredito->immobile_id,
                        'tipo_riga'          => 'avere',
                        'importo'            => $eccedenzaCassaCents,
                        'note'               => $noteEccedenza,
                    ]);

                    $quotaAccredito->ricalcolaStato();
                } else {
                    // Fallback legacy: nessuna quota di appoggio disponibile,
                    // l'eccedenza resta una pura scrittura contabile sugli anticipi.
                    $scritturaIncasso->righe()->create([
                        'conto_contabile_id' => $contoAnticipi->id,
                        'anagrafica_id'      => $validated['pagante_id'],
                        'tipo_riga'          => 'avere',
                        'importo'            => $eccedenzaCassaCents,
                        'note'               => 'Anticipo / Eccedenza',
                    ]);
                }
            }

            // Decisione 529: l'erede pagante, sul suo debito ereditato: la rata del defunto con il legame all'erede, e la coppia nel Wallet. Decisione 539: con
            // il versamento resta a chi è intestata la ricevuta, se l'amministratore non l'ha lasciata all'erede.
            foreach ($ereditatoDaScrivere as [$voce, $centesimi]) {
                $versamentoDegliEredi->registraDellErede($scritturaIncasso, $paganteId, $voce, $centesimi, (string) $validated['data_pagamento'], (int) $contoCrediti->id,
                    $validated['intestatario_ricevuta'] ?? null);
            }
            // Decisione 529: il defunto pagante, con la scelta «per il debito degli eredi».
            if ($agliEredi === true) {
                foreach ($successioniDelDefunto as $x) {
                    $versamentoDegliEredi->registraAgliEredi($scritturaIncasso, $x['successione'], $aperteAgliEredi[(int) $x['successione']->id] ?? [], $versatoDaId,
                        (string) $validated['data_pagamento']);
                }
            }

            // ---------------------------------------------------------
            // SCRITTURA 2 — COMPENSAZIONE CREDITO
            // ---------------------------------------------------------
            if (!empty($pagamentiCredito)) {
                $scritturaStorno = ScritturaContabile::create([
                    'condominio_id'      => $condominio->id,
                    'esercizio_id'       => $esercizio->id,
                    'gestione_id'        => $gestioneId,
                    'scrittura_padre_id' => $scritturaIncasso->id, // 🟢 IL LINK DI SANGUE!
                    'data_registrazione' => DateHelper::oggiUtente(),
                    'data_competenza'    => $giornoNelGiornale, // la figlia segue l'incasso (G08)
                    // Nei 255 della causale del giornale, come lo storno (lente sicurezza della chiusura della 1.13.0-beta.4, R1).
                    'causale'            => mb_substr('Compensazione con il credito - ' . ($validated['descrizione'] ?: 'Incasso rate'), 0, 255),
                    'tipo_movimento'     => 'storno_credito',
                    'stato'              => 'registrata',
                    'created_by'         => auth()->id(),
                ]);

                foreach ($pagamentiCredito as $c => $pagamentoCredito) {
                    $creditoDaConsumareCents = MoneyHelper::toCents(abs($pagamentoCredito['importo']));

                    // La quota passata dal frontend identifica la RATA di origine del
                    // credito. Su quella rata raccogliamo TUTTE le quote del pagante
                    // (cercando per unità, quelle dell'unità) che portano credito, in
                    // entrambe le forme supportate:
                    // - saldo iniziale / anticipo (importo negativo non consumato)
                    // - strapagamento (importo_pagato > importo)
                    $quotaRef = RataQuote::with('rata.pianoRate.gestione:id,nome')
                        ->lockForUpdate()
                        ->findOrFail($pagamentoCredito['rata_id']);

                    $quoteCredito = self::quoteDelPagante((int) $quotaRef->rata_id, $paganteId, $unitaCercata)
                        ->with('rata.pianoRate.gestione:id,nome')
                        ->lockForUpdate()
                        ->get()
                        ->filter(fn($q) => $q->credito_disponibile > 0)
                        ->values();

                    // Il credito è intestato a un'altra persona? Succede nella ricerca
                    // per immobile, fra comproprietari della stessa unità, ed è
                    // legittimo — ma sposta denaro fra due soggetti diversi, che è
                    // cosa più delicata della compensazione fra gestioni (per la quale
                    // il sistema chiede già una conferma esplicita a schermo).
                    // Si accetta solo se i due condividono davvero quell'unità.
                    $creditoDaAltroSoggetto = false;

                    if ($quoteCredito->isEmpty() && $quotaRef->credito_disponibile > 0) {
                        // Senza filtro su `attivo` e di proposito (inventario B1, progetto sul
                        // subentro §4.3): «hanno condiviso l'unità» vale anche per una titolarità
                        // cessata, e `exists()` è indifferente all'ordine. Non passa dal risolutore.
                        $condividonoUnita = $quotaRef->immobile_id && DB::table('anagrafica_immobile')
                            ->where('immobile_id', $quotaRef->immobile_id)
                            ->where('anagrafica_id', $validated['pagante_id'])
                            ->exists();

                        if (! $condividonoUnita) {
                            throw new CreditoDiAltroSoggettoException;
                        }

                        $creditoDaAltroSoggetto = true;
                        $quoteCredito = collect([$quotaRef]);
                    }

                    if ($quoteCredito->isEmpty()) {
                        throw new CreditoNonPiuDisponibileException($pagamentoCredito['rata_id']);
                    }

                    // Tutte le quote di $quoteCredito condividono la stessa rata,
                    // quindi la stessa gestione: la leggiamo una sola volta per
                    // sapere se questa compensazione attraversa gestioni diverse.
                    $gestioneCredito = $quoteCredito->first()->rata->pianoRate->gestione ?? null;

                    $creditoResiduo = $quoteCredito->sum(fn($q) => $q->credito_disponibile);

                    if ($creditoDaConsumareCents > $creditoResiduo) {
                        throw new CreditoInsufficienteException($creditoResiduo, $creditoDaConsumareCents);
                    }

                    // --- LATO DARE (Svuotiamo il Salvadanaio / lo strapagamento) ---
                    $daPrelevareCents = $creditoDaConsumareCents;
                    // Quanto del prelievo di ogni quota è uscito da ciascun conto: il riaccredito qui sotto torna sugli stessi
                    // conti (rilievo K2), non sul conto che la quota avrebbe dopo il prelievo.
                    $prelieviPerConto = [];

                    foreach ($quoteCredito as $quotaCredito) {
                        if ($daPrelevareCents <= 0) break;

                        $prelievoCents = min($daPrelevareCents, $quotaCredito->credito_disponibile);

                        // Prima il riporto ancora fra le «Passate gestioni», poi il resto fra i crediti verso condomini.
                        $suPassateCents = min($prelievoCents, $quotaCredito->creditoSuPassate($contoPassate?->id));
                        if ($suPassateCents > 0 && $contoPassate === null) {
                            throw new ContoPassateGestioniMancanteException();
                        }
                        $prelieviPerConto[$quotaCredito->id] = ['passate' => $suPassateCents, 'crediti' => $prelievoCents - $suPassateCents];

                        // Se il credito viene da un altro soggetto la riga lo dichiara:
                        // in estratto conto deve restare leggibile di chi era quel denaro.
                        $notaPrelievo = $creditoDaAltroSoggetto
                            ? 'Utilizzo del credito di ' . ($quotaCredito->anagrafica?->nome ?? "anagrafica #{$quotaCredito->anagrafica_id}")
                                . ' (comproprietario della stessa unità)'
                            : 'Utilizzo del credito';

                        foreach ([[$contoPassate, $suPassateCents], [$contoCrediti, $prelievoCents - $suPassateCents]] as [$contoRiga, $importoRiga]) {
                            if ($importoRiga <= 0) continue;

                            $scritturaStorno->righe()->create([
                                'conto_contabile_id' => $contoRiga->id,
                                'anagrafica_id'      => $quotaCredito->anagrafica_id,
                                'rata_id'            => $quotaCredito->rata_id,
                                'immobile_id'        => $quotaCredito->immobile_id,
                                'tipo_riga'          => 'dare',
                                'importo'            => $importoRiga,
                                'note'               => $notaPrelievo,
                            ]);
                        }

                        // 1. Attach alla pivot (con importo negativo per ridurre il credito)
                        $quotaCredito->pagamenti()->attach($scritturaStorno->id, [
                            'importo_pagato' => -$prelievoCents,
                            'data_pagamento' => $validated['data_pagamento'],
                        ]);

                        // 2. Ricalcola (senza update manuale ridondante)
                        $quotaCredito->ricalcolaStato();

                        $daPrelevareCents -= $prelievoCents;
                    }

                    // --- LATO AVERE (Chiudiamo il debito sulla rata) ---
                    $budgetCreditoCents = $creditoDaConsumareCents;

                    foreach ($pagamentiOrdinari as $k => $pagOrd) {
                        if ($budgetCreditoCents <= 0) break;

                        // Quanto di questo credito va su questa riga lo dice il piano: solo righe della sua gestione,
                        // salvo la scelta dell'amministratore (30.11); il resto del credito si riaccredita qui sotto.
                        $tettoRigaCents = $piano['credito'][$c][$k] ?? 0;
                        if ($tettoRigaCents <= 0) continue;

                        $quotaFaroOrd = RataQuote::find($pagOrd['rata_id']);
                        if (!$quotaFaroOrd) continue;

                        $quoteOrdConResiduo = self::quoteDelPagante((int) $quotaFaroOrd->rata_id, $paganteId, $unitaCercata)
                            ->where('importo', '>', 0)
                            ->with('rata.pianoRate.gestione:id,nome')
                            ->lockForUpdate()
                            ->get()
                            ->filter(fn($q) => ($q->importo - $q->importo_pagato) > 0)
                            // Prima il perimetro dell'ordine (l'accordo di rientro), poi come erano.
                            ->sortBy(fn ($q) => [$nelPerimetro($q) ? 0 : 1, (int) $q->id])->values();

                        foreach ($quoteOrdConResiduo as $quotaOrd) {
                            if ($budgetCreditoCents <= 0 || $tettoRigaCents <= 0) break;

                            $residuoOrd = $quotaOrd->importo - $quotaOrd->importo_pagato;
                            $daApplicare = min($budgetCreditoCents, $residuoOrd, $tettoRigaCents);

                            $gestioneRata = $quotaOrd->rata->pianoRate->gestione ?? null;

                            // Compensazione tra gestioni diverse (es. credito ordinaria usato su rata
                            // straordinaria): arriva qui solo se l'amministratore l'ha scelta
                            // (`credito_fra_gestioni`, decisione 30.11), perché senza la scelta il
                            // pianificatore non mette il credito su un'altra gestione e, quando
                            // cambierebbe il risultato, l'incasso si ferma prima della transazione
                            // (CreditoFraGestioniDaScegliereException). La nota lo dice.
                            $noteCompensazione = ($gestioneCredito && $gestioneRata && $gestioneCredito->id !== $gestioneRata->id)
                                ? "Compensazione cross-gestione confermata dall'amministratore: {$gestioneCredito->nome} → {$gestioneRata->nome} — rata n." . ($quotaOrd->rata->numero_rata ?? '')
                                : 'Compensazione credito su rata n.' . ($quotaOrd->rata->numero_rata ?? '');

                            $scritturaStorno->righe()->create([
                                'conto_contabile_id' => $contoCrediti->id,
                                'anagrafica_id'      => $quotaOrd->anagrafica_id,
                                'rata_id'            => $quotaOrd->rata_id,
                                'immobile_id'        => $quotaOrd->immobile_id,
                                'tipo_riga'          => 'avere',
                                'importo'            => $daApplicare,
                                'note'               => $noteCompensazione,
                            ]);

                            // 1. Attach alla pivot
                            $quotaOrd->pagamenti()->attach($scritturaStorno->id, [
                                'importo_pagato' => $daApplicare,
                                'data_pagamento' => $validated['data_pagamento'],
                            ]);

                            // 2. Ricalcola (senza update manuale ridondante)
                            $quotaOrd->ricalcolaStato();

                            $budgetCreditoCents -= $daApplicare;
                            $tettoRigaCents -= $daApplicare;
                        }
                    }

                    // Il credito prelevato in DARE può eccedere il debito residuo:
                    // succede ogni volta che contanti + credito superano il dovuto
                    // (debito 100, credito 40, contanti 90 → 30 in eccesso). Quella
                    // parte non è stata usata e va RESTITUITA al credito, altrimenti
                    // la scrittura resta sbilanciata e il condòmino perde credito che
                    // non ha speso. La restituzione va sulle stesse quote da cui il
                    // credito è stato prelevato: effetto netto = solo quanto servito.
                    // E sugli stessi conti (rilievo K2 della Fase 1-bis della 1.11.0-beta.49): prima su
                    // «Crediti verso condomini», l'ultimo da cui il prelievo ha preso, poi su «Passate
                    // gestioni». Riletto dal conto della quota dopo il prelievo, il riaccredito tornava su
                    // un conto da cui quella scrittura non aveva preso niente.
                    if ($budgetCreditoCents > 0) {
                        foreach ($quoteCredito as $quotaCredito) {
                            if ($budgetCreditoCents <= 0) break;

                            $giaPrelevato = abs((int) DB::table('quota_scrittura')
                                ->where('rate_quota_id', $quotaCredito->id)
                                ->where('scrittura_contabile_id', $scritturaStorno->id)
                                ->sum('importo_pagato'));

                            $daRestituire = min($budgetCreditoCents, $giaPrelevato);
                            if ($daRestituire <= 0) continue;

                            $dalPrelievo = $prelieviPerConto[$quotaCredito->id]
                                ?? ($quotaCredito->ruoloDelCredito() === 'passate_gestioni' ? ['passate' => $daRestituire, 'crediti' => 0] : ['passate' => 0, 'crediti' => $daRestituire]);
                            $aCrediti = min($daRestituire, $dalPrelievo['crediti']);

                            foreach ([[$contoCrediti, $aCrediti], [$contoPassate, $daRestituire - $aCrediti]] as [$contoRiga, $importoRiga]) {
                                if ($importoRiga <= 0) continue;

                                $scritturaStorno->righe()->create([
                                    'conto_contabile_id' => ($contoRiga ?? throw new ContoPassateGestioniMancanteException())->id,
                                    'anagrafica_id' => $quotaCredito->anagrafica_id,
                                    'rata_id' => $quotaCredito->rata_id,
                                    'immobile_id' => $quotaCredito->immobile_id,
                                    'tipo_riga' => 'avere',
                                    'importo' => $importoRiga,
                                    'note' => 'Credito non utilizzato, riaccreditato',
                                ]);
                            }

                            $quotaCredito->pagamenti()->attach($scritturaStorno->id, [
                                'importo_pagato' => $daRestituire,
                                'data_pagamento' => $validated['data_pagamento'],
                            ]);

                            $quotaCredito->ricalcolaStato();

                            $budgetCreditoCents -= $daRestituire;
                        }
                    }
                }
            }

            // Gli interessi e le spese senza fattura che questo incasso ha coperto passano da «Accessori da incassare» alla loro voce: sono del
            // condominio da quando sono versati.
            app(\App\Services\Gestionale\Accessori\AccessoriDaIncassare::class)->scriviIlVersamento($scritturaIncasso,
                array_values(array_filter([$scritturaIncasso->id, isset($scritturaStorno) ? $scritturaStorno->id : null])));

            // Quadratura verificata anche qui: fino alla v1.10 il DoubleEntryValidator
            // era chiamato solo dal ciclo passivo (fatture e pagamenti), mentre incassi,
            // storni incassi ed emissioni rate scrivevano nel giornale senza alcun
            // controllo. Il check a monte (riga 38) valida l'INPUT dell'utente, non il
            // ledger prodotto: sono due cose diverse.
            DoubleEntryValidator::validateOrFail($scritturaIncasso->id);

            if (isset($scritturaStorno) && $scritturaStorno->righe()->exists()) {
                DoubleEntryValidator::validateOrFail($scritturaStorno->id);
            }

            return $scritturaIncasso;
        });
    }

    /**
     * Coda 754 (7): il rifiuto della riga che va oltre la quota del pagante, con le cifre per la frase. Quanto doveva il pagante è quanto questo incasso
     * ha appena messo sulle sue quote della rata (tutte saldate, se avanza qualcosa); gli altri sono chi ha ancora una quota da pagare sulla stessa rata,
     * sulla stessa unità della riga; con «Versato da», la frase nomina chi ha versato. Importi in centesimi; la riga arriva in euro dal modulo e si
     * converte qui, una volta. Se la rata l'ha pagata un versamento con una data dopo `$dataPagamento` che sta in un esercizio approvato o bloccato, la
     * frase dice quanto ha pagato e che resta dov'è anche con «Rimetti in ordine» (Coda 1120); se il modulo non l'ha proposto lo aggiunge il controller.
     * Cercando per unità la frase nomina l'unità: sulla stessa rata il pagante può dovere altro per un'altra sua.
     *
     * @param  \Illuminate\Support\Collection<int, RataQuote>  $quoteDelPagante
     */
    private function oltreLaQuota(ScritturaContabile $incasso, RataQuote $quotaFaro, \Illuminate\Support\Collection $quoteDelPagante, string $nomePagante,
        int $paganteId, int $rigaCents, ?string $nomeVersatoDa, string $dataPagamento, ?int $unitaCercata = null): \App\Exceptions\Gestionale\IncassoOltreLaQuotaException
    {
        $deveCents = (int) DB::table('quota_scrittura')->where('scrittura_contabile_id', $incasso->id)
            ->whereIn('rate_quota_id', $quoteDelPagante->pluck('id'))->sum('importo_pagato');
        $altre = RataQuote::with('anagrafica')->where('rata_id', $quotaFaro->rata_id)->where('anagrafica_id', '!=', $paganteId)
            ->where('importo', '>', 0)->whereColumn('importo_pagato', '<', 'importo')
            ->when($unitaCercata ?? $quotaFaro->immobile_id, fn ($q, $unita) => $q->where('immobile_id', $unita))
            ->orderBy('id')->get();

        // La rata del pagante portata nel nuovo esercizio dalla chiusura (1.13.0-beta.3): la frase lo dice, invece di «non deve più niente».
        $riportata = RataQuote::with('chiusura.nuovoEsercizio')->where('rata_id', $quotaFaro->rata_id)->where('anagrafica_id', $paganteId)->whereNotNull('chiusura_id')->first();

        // Coda 1120: chi ha pagato la rata con una data dopo e sta in un anno approvato o bloccato resta dov'è anche con «Rimetti in ordine» (1380 (2)).
        $inUnAnnoChiuso = array_map(fn (array $v) => ['data' => \Carbon\Carbon::parse($v['data'])->format('d/m/Y'), 'importo' => (int) $v['importo'],
            'esercizio' => (string) $v['esercizio']->nome, 'stato' => \App\Models\Esercizio::statoInParole($v['esercizio']->stato)],
            app(\App\Services\Gestionale\Incassi\OrdineDelleDate::class)->inUnAnnoChiusoDopo((int) $incasso->condominio_id, $paganteId,
                \App\Services\Gestionale\Debiti\Scadenza::giorno($dataPagamento), $quoteDelPagante->pluck('id')->map(fn ($id) => (int) $id)->all()));

        return new \App\Exceptions\Gestionale\IncassoOltreLaQuotaException(
            $nomePagante,
            $quotaFaro->rata->numero_rata ?? '?',
            $deveCents,
            $rigaCents,
            $altre->map(fn ($q) => $q->anagrafica?->nome)->filter()->unique()->values()->all(),
            (int) $altre->sum(fn ($q) => (int) $q->importo - (int) $q->importo_pagato),
            $nomeVersatoDa,
            $riportata === null ? null : (string) $riportata->riportataNel(),
            $inUnAnnoChiuso,
            $unitaCercata === null ? null : \App\Models\Immobile::find($unitaCercata)?->etichetta,
        );
    }
}