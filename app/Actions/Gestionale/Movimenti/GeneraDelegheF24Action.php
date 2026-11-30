<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Actions\Gestionale\Movimenti;

use App\Enums\Fiscale\NaturaPercipiente;
use App\Enums\Fiscale\StatoDelegaF24;
use App\Enums\Fiscale\TipoRitenuta;
use App\Enums\StatoPagamentoFornitore;
use App\Models\Condominio;
use App\Models\Gestionale\DelegaF24;
use App\Models\Gestionale\PagamentoFornitore;
use App\Models\Gestionale\RigaF24;
use App\Services\Gestionale\F24\PromemoriaDelleRitenute;
use App\Services\Gestionale\F24\RitenuteGiaVersateDelleFatture;
use App\Services\Gestionale\PlafondRitenuteService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Costruisce le deleghe F24 in bozza a partire dalle ritenute già operate e non ancora
 * versate.
 *
 * L'ordine dei passi non è arbitrario:
 *
 *  1. **Dai pagamenti**, non dalle fatture. È il pagamento il fatto generatore della
 *     ritenuta (art. 25-ter, *«all'atto del pagamento»*), quindi è la sua data a decidere
 *     il mese di riferimento in F24 e la scadenza del versamento. Che in contabilità il
 *     conto 2202 si accenda ancora alla registrazione della fattura è un'altra questione,
 *     ed è la Fase 2 del design: non cambia quale sia la data fiscalmente giusta.
 *  2. **Esclude ciò che è già in una delega**, tramite la pivot: rigenerare non deve mai
 *     produrre un secondo versamento delle stesse ritenute.
 *  3. **Raggruppa con `PlafondRitenuteService`**, che applica le soglie e le date di legge.
 *  4. **Spezza in righe** per codice tributo × mese × anno, e **splitta la delega** oltre
 *     le sei righe che il tracciato ammette.
 *
 * Le deleghe nascono in `bozza`: nessun effetto contabile finché non si conferma il
 * versamento. Rigenerare cancella le bozze precedenti e le ricostruisce — è il motivo per
 * cui il plafond è una funzione pura e non un contatore: si ricalcola da capo senza paura.
 */
class GeneraDelegheF24Action
{
    /**
     * Il tracciato F24 ammette sei righe di sezione Erario per modello.
     *
     * Pubblica da quando esiste la stampa: lo stesso sei vive anche in
     * `ModelloF24Service::RIGHE_SEZIONE_ERARIO`, perché di là è il numero di righe *stampate*
     * sul foglio e di qua è il punto in cui la delega si spezza. Sono due fatti distinti che
     * devono coincidere, e `ModelloF24StampaTest` li tiene agganciati: se divergessero, una
     * delega da sette righe perderebbe la settima **senza dirlo a nessuno**.
     */
    public const MAX_RIGHE_PER_DELEGA = 6;

    public function __construct(private PlafondRitenuteService $plafond) {}

    /**
     * @param  int  $esercizioId  l'esercizio in cui nascono le deleghe nuove (quello aperto): non filtra le ritenute
     * @return \Illuminate\Support\Collection<int,DelegaF24>
     */
    public function esegui(Condominio $condominio, int $esercizioId): \Illuminate\Support\Collection
    {
        $create = DB::transaction(function () use ($condominio, $esercizioId) {

            // Le bozze si rifanno da zero: non sono documenti, sono una proposta.
            //
            // ⚠️ **Tutte le bozze del condominio, non solo quelle dell'esercizio** (Coda 314). Il cumulo dei
            // € 500,00 è un monte unico del condominio, e le ritenute qui sotto vengono da tutti gli esercizi:
            // una bozza del vecchio esercizio lasciata in piedi terrebbe fuori dal ricalcolo le sue ritenute
            // (sono «già in una delega»), e il cumulo ripartirebbe da zero al confine dell'esercizio.
            //
            // ⚠️ **Un `foreach`, non `each()`** (Coda 212). Con `each(fn ($d) => $d->righe()->delete() && $d->delete())`
            // la funzione restituiva il risultato dell'espressione: per una bozza senza righe la cancellazione delle
            // righe vale 0, l'`&&` non cancellava la bozza e `each()`, che si ferma al primo falso, lasciava in piedi
            // anche le bozze dopo di lei, con le loro ritenute «già in una delega».
            foreach (DelegaF24::where('condominio_id', $condominio->id)->where('stato', StatoDelegaF24::BOZZA->value)->orderBy('id')->get() as $bozza) {
                RigaF24::where('delega_f24_id', $bozza->id)->delete();
                $bozza->delete();
            }

            $ritenute = $this->ritenuteDaVersare($condominio);

            if ($ritenute->isEmpty()) {
                return collect();
            }

            $this->bloccaSeLaNaturaNonSiSa($ritenute->all());

            $gruppi = $this->plafond->raggruppaPerScadenza($ritenute->all());

            $create = collect();

            foreach ($gruppi as $gruppo) {
                foreach ($this->spezzaInDeleghe($gruppo) as $righeDelega) {
                    $create->push($this->creaDelega($condominio, $esercizioId, $gruppo, $righeDelega));
                }
            }

            return $create;
        });

        // Dopo il commit: un promemoria per ogni delega nuova (il compito della bozza rifatta segue la delega che ne prende il posto), e
        // il «Prepara le deleghe F24» si chiude se non resta niente fuori (Coda 718).
        app(PromemoriaDelleRitenute::class)->allineaSenzaFermare($condominio);

        return $create;
    }

    /**
     * Le ritenute operate e non ancora coperte da una delega viva.
     *
     * Un pagamento stornato non ha più ritenuta da versare: lo storno l'ha annullata. Un pagamento rifatto dopo lo storno di uno con la ritenuta
     * già versata porta solo la parte che l'Erario non ha ancora: la ritenuta di una fattura si versa una volta.
     *
     * È **pubblica** perché serve a due chiamanti: qui, per costruire le deleghe, e allo
     * scadenzario, per sapere se il ricalcolo è necessario — cioè per rispondere alla
     * domanda «c'è qualcosa che non ho ancora messo in nessuna delega?» senza duplicare
     * la definizione di «scoperta», che è la parte delicata.
     *
     * ⚠️ **Di tutti gli esercizi del condominio** (Coda 314). Fino alla 1.11.0-beta.58 qui c'era il filtro
     * sull'esercizio della scrittura del pagamento, e il chiamante passava quello corrente: quando
     * l'amministratore chiudeva il vecchio esercizio per aprire il nuovo, le ritenute di dicembre — che si
     * versano entro il 16 gennaio — sparivano dallo scadenzario, dal pulsante «Aggiorna scadenze» e
     * dall'avviso dei fornitori da classificare, senza dirlo. Una ritenuta da versare è un debito verso
     * l'Erario finché non è versata, qualunque sia l'esercizio in cui è nata.
     *
     * @return \Illuminate\Support\Collection<int,array<string,mixed>>
     */
    public function ritenuteDaVersare(Condominio $condominio): \Illuminate\Support\Collection
    {
        // Solo le deleghe ANCORA IN PIEDI bloccano un pagamento. Dopo uno storno le
        // ritenute tornano da versare, e devono rientrare nel calcolo: escluderle
        // guardando solo la pivot le farebbe sparire per sempre dal plafond.
        $giaVersati = DB::table('riga_f24_pagamento')
            ->join('righe_f24', 'righe_f24.id', '=', 'riga_f24_pagamento.riga_f24_id')
            ->join('deleghe_f24', 'deleghe_f24.id', '=', 'righe_f24.delega_f24_id')
            ->whereNotIn('deleghe_f24.stato', [
                StatoDelegaF24::STORNATA->value,
                StatoDelegaF24::ANNULLATA->value,
            ])
            ->pluck('riga_f24_pagamento.pagamento_fornitore_id')
            ->all();

        // La ritenuta di una fattura si versa una volta: la parte già versata con un pagamento poi stornato della stessa fattura si riconosce
        // al pagamento rifatto, e non entra in una delega nuova ({@see RitenuteGiaVersateDelleFatture}).
        $riconosciute = app(RitenuteGiaVersateDelleFatture::class)->leggi((int) $condominio->id)['riconosciuta'];

        return PagamentoFornitore::query()
            ->with('fornitore')
            ->where('condominio_id', $condominio->id)
            // Resta la condizione di prima, che la scrittura del pagamento esista e non sia cancellata;
            // cade solo il filtro sul suo esercizio.
            ->whereHas('scrittura')
            ->where('importo_ritenuta', '>', 0)
            ->whereNull('pagamento_padre_id')
            ->where('stato', '!=', StatoPagamentoFornitore::STORNATO->value)
            ->whereNotIn('id', $giaVersati)
            ->orderBy('data_pagamento')
            ->get()
            ->map(fn (PagamentoFornitore $p) => [
                'data_pagamento' => $p->data_pagamento,
                'importo' => max(0, (int) $p->importo_ritenuta - (int) ($riconosciute[$p->id] ?? 0)),
                'tipo_ritenuta' => $this->tipoRitenuta($p),
                'pagamento' => $p,
            ])
            ->filter(fn (array $r) => $r['importo'] > 0)
            ->values();
    }

    /**
     * Il regime di ritenuta di un pagamento, dall'anagrafica del fornitore.
     *
     * Il fallback su `APPALTO_4` non è una scorciatoia: è il regime della stragrande
     * maggioranza dei fornitori di un condominio, ed è quello che la 1.9 applicava
     * implicitamente con `perc_ritenuta = 4`. Le anagrafiche precedenti alla Fase 1 hanno
     * `tipo_ritenuta` vuoto, e rifiutarsi di generare la delega le renderebbe invisibili —
     * peggio che classificarle nel regime che quasi certamente è il loro. La percentuale
     * registrata, quando c'è, ha comunque la precedenza sul default.
     */
    private function tipoRitenuta(PagamentoFornitore $pagamento): TipoRitenuta
    {
        // Lo SCATTO al momento del pagamento ha la precedenza sull'anagrafica viva: il
        // regime che conta è quello applicato allora. Correggere oggi l'anagrafica di un
        // fornitore non deve riclassificare versamenti già fatti — un F24 presentato non
        // si riscrive. Disponibile dallo `schema_version` 2 dello snapshot.
        $snapshot = $pagamento->fornitore_snapshot ?? [];

        if (! empty($snapshot['tipo_ritenuta']) || isset($snapshot['perc_ritenuta'])) {
            return TipoRitenuta::dedotto(
                $snapshot['tipo_ritenuta'] ?? null,
                $snapshot['perc_ritenuta'] ?? null,
            );
        }

        // Pagamenti registrati prima dello snapshot v2: si ricade sull'anagrafica.
        //
        // ⚠️ La deduzione sta nell'enum e non più qui: dal 03/09/2026 la usa anche la
        // validazione dell'anagrafica, che deve sapere se la natura del percipiente serve
        // — e la risposta dipende dal regime. Due copie della stessa deduzione sarebbero
        // la condizione perché un giorno il modulo accetti un fornitore che l'F24 rifiuta.
        $fornitore = $pagamento->fornitore;

        return TipoRitenuta::dedotto($fornitore?->tipo_ritenuta, $fornitore?->perc_ritenuta);
    }

    /**
     * Le righe di un gruppo, spezzate in blocchi da sei.
     *
     * Una riga è la combinazione codice tributo × mese × anno: due ritenute dello stesso
     * tributo operate nello stesso mese si sommano, di mesi diversi no. Oltre le sei righe
     * si emettono più modelli per la stessa scadenza, come l'Agenzia consente.
     *
     * @return array<int,array<int,array<string,mixed>>>
     */
    private function spezzaInDeleghe(array $gruppo): array
    {
        $perRiga = [];

        foreach ($gruppo['ritenute'] as $ritenuta) {
            $pagamento = $ritenuta['pagamento'];
            $tipo = $ritenuta['tipo_ritenuta'] instanceof TipoRitenuta
                ? $ritenuta['tipo_ritenuta']
                : TipoRitenuta::from($ritenuta['tipo_ritenuta']);

            $natura = $this->naturaPercipiente($pagamento);
            $data = $pagamento->data_pagamento;

            $chiave = sprintf('%s-%02d-%d', $tipo->codiceTributo($natura), $data->month, $data->year);

            $perRiga[$chiave] ??= [
                'codice_tributo' => $tipo->codiceTributo($natura),
                'rateazione_mese_rif' => sprintf('00%02d', $data->month),
                'anno_riferimento' => (string) $data->year,
                'importo_debito' => 0,
                'pagamenti' => [],
            ];

            $perRiga[$chiave]['importo_debito'] += (int) $ritenuta['importo'];
            $perRiga[$chiave]['pagamenti'][] = ['id' => $pagamento->id, 'importo' => (int) $ritenuta['importo']];
        }

        ksort($perRiga);

        return array_chunk(array_values($perRiga), self::MAX_RIGHE_PER_DELEGA);
    }

    /** IRPEF o IRES: decide 1019 contro 1020, e non si deduce dal tipo di spesa. */
    /**
     * I fornitori con ritenute da versare e **natura del percipiente sconosciuta**.
     *
     * ⚠️ **È pubblico perché la schermata lo chiede PRIMA che si prema il pulsante.**
     * Un blocco che si scopre solo fallendo è un blocco che si subisce: l'elenco dei
     * fornitori da sistemare va mostrato quando si arriva sulla pagina, con il
     * collegamento a ciascuna anagrafica, così il rimedio è un clic e non una caccia fra
     * tutti quelli pagati nel periodo. La guardia in `esegui()` resta l'ultima riga —
     * serve a chi arriva da fuori la schermata — non la prima.
     *
     * @param  array<int,array<string,mixed>>  $ritenute
     * @return array<int,array{id:int|null, ragione_sociale:string}>
     */
    public function fornitoriDaClassificare(array $ritenute): array
    {
        $trovati = [];

        foreach ($ritenute as $ritenuta) {
            $pagamento = $ritenuta['pagamento'];

            if ($this->naturaPercipiente($pagamento) !== null) {
                continue;
            }

            // ⚠️ **Si chiede la natura solo dove decide qualcosa.** Fuori dall'appalto il
            // codice tributo è fisso — 1040 o 1001 — e pretendere il campo fermerebbe la
            // delega di chi paga soltanto un professionista per un dato che sul suo modello
            // non cambia nulla. La prima stesura di questo blocco, la mattina del 03/09/2026,
            // non faceva questa distinzione: bloccava sempre, e nel farlo diceva anche una
            // cosa falsa, perché il messaggio parla di 1019 e 1020 che lì non c'entrano.
            if (! $this->tipoRitenuta($pagamento)->dipendeDallaNatura()) {
                continue;
            }

            $id = $pagamento->fornitore_id;
            $nome = $pagamento->fornitore?->ragione_sociale
                ?? ($pagamento->fornitore_snapshot['ragione_sociale'] ?? null)
                ?? "fornitore #{$id}";

            // Indicizzato per id: lo stesso fornitore con più pagamenti si nomina una volta.
            $trovati[$id ?? $nome] = ['id' => $id, 'ragione_sociale' => $nome];
        }

        return array_values($trovati);
    }

    /**
     * Le ritenute da versare, per chi ha bisogno di ispezionarle senza generare niente.
     *
     * @return array<int,array<string,mixed>>
     */
    public function ritenuteInAttesa(Condominio $condominio): array
    {
        return $this->ritenuteDaVersare($condominio)->all();
    }

    /**
     * Si ferma se anche **un solo** pagamento ha una natura del percipiente sconosciuta.
     *
     * ⚠️ **Non si genera una delega parziale.** L'alternativa — escludere i pagamenti non
     * classificabili e produrre il resto — lascerebbe fuori ritenute che restano dovute
     * alla stessa scadenza, e consegnerebbe un documento che sembra completo e non lo è:
     * «incompleta e dichiarata» è comunque una consegna a metà. O la delega è giusta
     * tutta, o non si fa e si dice perché.
     *
     * ⚠️ **È il passo che il design aveva già datato**: §2.4 M2 e §7 punto 7 — *«v1.10:
     * warning bloccante con override. v1.11: blocco duro»*. La 1.10 ha dato una release
     * di rodaggio con l'override alla registrazione della fattura
     * (`conferma_codice_tributo_mancante`); qui il rodaggio finisce.
     *
     * Il messaggio nomina i fornitori uno per uno, perché «completa l'anagrafica» senza
     * dire *quale* costringe a cercarli a mano fra tutti quelli pagati nel periodo.
     *
     * @param  array<int,array<string,mixed>>  $ritenute
     *
     * @throws \DomainException
     */
    private function bloccaSeLaNaturaNonSiSa(array $ritenute): void
    {
        $daClassificare = $this->fornitoriDaClassificare($ritenute);

        if ($daClassificare === []) {
            return;
        }

        $nomi = array_column($daClassificare, 'ragione_sociale');

        throw new \DomainException(sprintf(
            'Non posso preparare l\'F24: per %s manca la natura del percipiente, e senza quella '
            .'il codice tributo sarebbe 1019 o 1020 a caso. Completa l\'anagrafica di %s e riprova.',
            count($nomi) === 1 ? 'un fornitore' : count($nomi).' fornitori',
            implode(', ', $nomi),
        ));
    }

    /**
     * La natura del percipiente di questo pagamento, o `null` se **nessuno la sa**.
     *
     * ⚠️ **Fino al 03/09/2026 qui c'era un ripiego silenzioso su `PERSONA_FISICA_IRPEF`**,
     * e produceva il difetto peggiore di tutto il modulo: su una società senza natura
     * classificata stampava **1019** invece di 1020, cioè il denaro arrivava all'Erario
     * sotto un codice che non è il suo — senza nessun avviso, da nessuna parte. Si rimedia
     * con l'Agenzia, non con una scrittura.
     *
     * `TipoRitenuta::codiceTributo()` **rifiuta un `null`** per costruzione: l'enum non
     * accetta «non so». Era questo metodo a fabbricare un valore per superarlo — cioè a
     * sovvertire una guardia che il tipo stava già facendo rispettare. Adesso l'assenza si
     * propaga, e chi non sa si ferma: vedi `bloccaSeLaNaturaNonSiSa()`.
     *
     * ⚠️ Il **`codice_tributo` legacy dell'anagrafica non entra qui di proposito**, ed è
     * una differenza voluta rispetto a `RitenutaService::calcolaRegimeNuovo()`, che invece
     * lo usa come ripiego: là serve a non far fallire il calcolo di una fattura, qui
     * stamperebbe sull'F24 un codice che nessuno ha scelto per **questo** versamento.
     * Chiudere quella divergenza è la Coda 119; questo metodo non la anticipa.
     */
    private function naturaPercipiente(PagamentoFornitore $pagamento): ?NaturaPercipiente
    {
        $snapshot = $pagamento->fornitore_snapshot ?? [];

        if (! empty($snapshot['natura_percipiente'])) {
            return NaturaPercipiente::from($snapshot['natura_percipiente']);
        }

        $valore = $pagamento->fornitore?->natura_percipiente;

        if ($valore instanceof NaturaPercipiente) {
            return $valore;
        }

        return $valore ? NaturaPercipiente::from($valore) : null;
    }

    private function creaDelega(Condominio $condominio, int $esercizioId, array $gruppo, array $righe): DelegaF24
    {
        $totale = array_sum(array_column($righe, 'importo_debito'));

        $delega = DelegaF24::create([
            'uuid' => (string) Str::uuid(),
            'condominio_id' => $condominio->id,
            'esercizio_id' => $esercizioId,
            'stato' => StatoDelegaF24::BOZZA,
            'plafond' => $gruppo['plafond'],
            'data_scadenza' => $gruppo['scadenza']->toDateString(),
            'cf_contribuente' => $condominio->codice_fiscale,
            'denominazione_contribuente' => $condominio->nome,
            'totale_debito' => $totale,
            'saldo' => $totale,
            'motivo_codice' => $gruppo['motivo'],
        ]);

        foreach ($righe as $i => $riga) {
            $rigaF24 = RigaF24::create([
                'delega_f24_id' => $delega->id,
                'ordine' => $i + 1,
                'sezione' => 'erario',
                'codice_tributo' => $riga['codice_tributo'],
                'rateazione_mese_rif' => $riga['rateazione_mese_rif'],
                'anno_riferimento' => $riga['anno_riferimento'],
                'importo_debito' => $riga['importo_debito'],
            ]);

            foreach ($riga['pagamenti'] as $p) {
                $rigaF24->pagamenti()->attach($p['id'], ['importo' => $p['importo']]);
            }
        }

        return $delega->load('righe');
    }
}
