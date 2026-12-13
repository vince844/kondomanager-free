<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Import\Livelli;

use App\Helpers\MoneyHelper;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestione;
use App\Models\ImportBatchItem;
use App\Models\Saldo;
use App\Services\Gestionale\Esercizi\AperturaDellEsercizio;
use App\Support\ImportoInParole;
use App\Services\Import\AnnoImportato;
use App\Services\Import\Canonical\CanonicalSaldiApertura;
use App\Services\Import\Canonical\CanonicalSaldo;
use App\Services\Import\Canonical\CanonicalSoggetto;
use App\Services\Import\EsitoCommit;
use App\Services\Import\ImportContext;
use App\Services\Import\LivelloImport;
use App\Services\Import\PrerequisitoMancante;
use App\Services\Import\Rilievo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Livello 10 — i **saldi di apertura**. Il ponte fra il vecchio gestionale e il nostro (§2).
 *
 * È l'unico dato importato con conseguenze legali: da qui nascono morosità, solleciti e decreti
 * ingiuntivi. Un saldo sbagliato non si nota subito — si trascina in ogni riparto successivo.
 *
 * ## La quadratura è obbligatoria, e non è un avviso
 *
 * Prima di scrivere una sola riga si confronta la somma dei saldi con il **totale scritto nel
 * riparto**. Scarto diverso da zero significa che qualcosa non è stato letto, o è stato letto
 * due volte, o il file è stato modificato dopo l'esportazione: in tutti e tre i casi i saldi non
 * devono entrare, e l'errore porta lo scarto nel messaggio.
 *
 * Il concorrente su questo punto mette un servizio umano di onboarding gratuito. Noi possiamo
 * fare un controllo automatico perché il numero di verifica è **dentro la stampa** che
 * l'amministratore ha appena caricato (§17.5) — e un controllo scala, un servizio no.
 *
 * ## Dove finiscono i saldi dei titolari cessati
 *
 * Sul **saldo solidale** dell'unità (`anagrafica_id` a NULL): è la forma con cui Kondomanager
 * rappresenta un debito che segue la casa e non la persona, art. 63 disp. att. c.c. Il wallet
 * dei Saldi Iniziali la gestisce già, quindi qui non si inventa niente — si compila quello che
 * c'è.
 */
final class LivelloSaldi implements LivelloImport
{
    public const CHIAVE = 'saldi';

    public function chiave(): string
    {
        return self::CHIAVE;
    }

    public function etichetta(): string
    {
        return 'Saldi di apertura';
    }

    public function dipendeDa(): array
    {
        return [LivelloCondominio::CHIAVE, LivelloEsercizi::CHIAVE, LivelloUnita::CHIAVE];
    }

    public function verificaPrerequisiti(ImportContext $ctx): array
    {
        $mancanti = [];

        $esercizio = $ctx->risolto(LivelloEsercizi::CHIAVE);

        if (! $esercizio instanceof Esercizio || ! Esercizio::whereKey($esercizio->getKey())->exists()) {
            $mancanti[] = new PrerequisitoMancante(
                'saldi.esercizio_mancante',
                'I saldi di apertura non hanno un esercizio a cui appartenere.',
                'Importa prima il livello «Esercizi»: un saldo iniziale è per definizione '
                .'l\'apertura di un esercizio preciso.',
            );
        }

        if (! $ctx->haRisolto(LivelloUnita::CHIAVE)) {
            $mancanti[] = new PrerequisitoMancante(
                'saldi.unita_mancanti',
                'Le unità immobiliari non sono in archivio, e ogni saldo appartiene a un\'unità.',
                'Importa prima il livello «Unità immobiliari».',
            );
        }

        // La gestione è il «cassetto» su cui il saldo si appoggia: senza,
        // il wallet non saprebbe a quale gestione riferire il pregresso. La crea il livello
        // «Esercizi» riusando il servizio dell'applicazione — ma si verifica **a database**,
        // non si dà per fatto.
        // L'esercizio che riceve i saldi: l'in corso, se l'anno importato è terminato (1081, 1104). Se non si scrive più (approvato o bloccato, senza un
        // esercizio in corso che lo sostituisca) i saldi non hanno dove andare.
        $destinazione = $this->destinazione($ctx);
        if ($destinazione instanceof Esercizio && ! $destinazione->inCorso()) {
            $anno = AnnoImportato::perEsercizio($destinazione);
            $mancanti[] = new PrerequisitoMancante('saldi.esercizio_chiuso', $anno->fraseDeiSaldiSenzaDestinazione(), $anno->rimedioDeiSaldiSenzaDestinazione());
        }

        if ($destinazione instanceof Esercizio && $this->gestione($destinazione, $ctx) === null) {
            $mancanti[] = new PrerequisitoMancante(
                'saldi.gestione_mancante',
                'L\'esercizio non ha nessuna gestione a cui agganciare i saldi.',
                'Crea una gestione ordinaria sul condominio e collegala all\'esercizio: è il '
                .'cassetto in cui vive il pregresso di ogni condòmino.',
            );
        }

        if (! $ctx->canonico(self::CHIAVE) instanceof CanonicalSaldiApertura) {
            $mancanti[] = new PrerequisitoMancante(
                'saldi.dati_assenti',
                'Nessuno dei file caricati contiene i saldi di apertura.',
                'Serve il «Consuntivo ripartizioni per unità / anagrafica» dell\'ultimo esercizio '
                .'chiuso: è la stampa che porta il saldo finale di ogni condòmino, ed è anche '
                .'quella che contiene il totale su cui verificarli.',
                // Un file che non c'è non è un'incoerenza: è una scelta di chi importa.
                bloccante: false,
            );
        }

        return $mancanti;
    }

    public function commit(ImportContext $ctx): EsitoCommit
    {
        /** @var CanonicalSaldiApertura $dati */
        $dati = $ctx->canonico(self::CHIAVE);
        /** @var Condominio $condominio */
        $condominio = $ctx->risolto(LivelloCondominio::CHIAVE);
        /** @var Esercizio $annoImportato */
        $annoImportato = $ctx->risolto(LivelloEsercizi::CHIAVE);
        // L'anno importato non è in corso e il condominio ne ha uno: i saldi vanno lì, ognuno con l'anno importato come esercizio d'origine (1104).
        /** @var Esercizio $esercizio */
        $esercizio = $this->destinazione($ctx);
        $gestione = $this->gestione($esercizio, $ctx);
        $origineDelFile = (int) $esercizio->id !== (int) $annoImportato->id ? $annoImportato : null;

        $unita = $ctx->risoltiMolti(LivelloUnita::CHIAVE);
        $soggetti = $ctx->risoltiMolti(LivelloSoggetti::CHIAVE);
        $nomiNeiFile = $this->nomiNeiFile($ctx->canonico(LivelloSoggetti::CHIAVE));

        $rilievi = [];
        $avvisi = [];
        $daScrivere = [];

        // ⚠️ **Nessuna persona importata, e saldi intestati a qualcuno: si dice una volta sola.**
        //
        // Senza questa guardia ogni riga intestata produceva `saldi.soggetto_non_trovato` — un
        // errore per riga, tutti uguali — e il messaggio diceva «Il riparto porta un saldo per…»,
        // nominando una stampa che nel percorso del modello compilato a mano **non esiste**.
        // Con venti condòmini erano venti errori identici che raccontavano il file sbagliato.
        //
        // Il livello si ferma comunque, ed è giusto: scrivere solo i saldi solidali e lasciare
        // fuori gli intestati vorrebbe dire mettere in archivio un pregresso più leggero del vero,
        // che è precisamente il difetto che questo livello esiste per impedire.
        $intestati = array_filter($dati->righe, fn (CanonicalSaldo $s) => ! $s->isSolidale());

        if ($soggetti === [] && $intestati !== []) {
            return EsitoCommit::bloccato(Rilievo::errore(
                'saldi.nessuna_persona_importata',
                sprintf(
                    '%d saldi sono intestati a una persona, ma non è stata importata nessuna persona.',
                    count($intestati),
                ),
                $dati->fonte === 'foglio dei saldi'
                    ? 'Il foglio «2 persone» del modello è vuoto: compilalo e ricarica il file. '
                    .'Un saldo intestato ha bisogno di qualcuno a cui essere intestato — se invece '
                    .'quelle posizioni seguono la casa e non la persona, lascia vuota la colonna '
                    .'«persona» e diventano saldi solidali sull\'unità.'
                    : 'Carica anche l\'elenco unità, che è il file da cui arrivano le persone: da '
                    .'solo il riparto porta i nomi ma non le anagrafiche.',
            ));
        }

        foreach ($dati->righe as $saldo) {
            $immobile = $this->risolviUnita($saldo, $unita, $rilievi);

            if ($immobile === null) {
                continue;
            }

            $anagrafica = null;

            if (! $saldo->isSolidale()) {
                $anagrafica = $this->risolviSoggetto($saldo, $soggetti, $rilievi, $avvisi, $dati->fonte === 'foglio dei saldi', $nomiNeiFile);

                if ($anagrafica === null) {
                    continue;
                }
            }

            $daScrivere[] = [$saldo, $immobile, $anagrafica];
        }

        // Un riferimento irrisolto è già un errore di riga; ma anche se lo fosse solo per una,
        // la somma non tornerebbe più e la quadratura lo direbbe comunque. Ci si ferma prima
        // perché il messaggio della riga è più utile di quello dello scarto.
        if ($rilievi !== []) {
            return EsitoCommit::bloccato(...$rilievi);
        }

        $quadratura = $this->verificaQuadratura($dati);

        if ($quadratura !== null) {
            return EsitoCommit::bloccato($quadratura);
        }

        if ($dati->totaleRiferimentoCents === null) {
            $avvisi[] = Rilievo::avviso(
                'saldi.quadratura_non_verificabile',
                'Il file non porta il totale, quindi non ho potuto verificare da solo che i saldi tornino.',
                'Confrontali con l\'ultimo rendiconto approvato prima di emettere il primo piano rate: '
                .'un saldo sbagliato si trascina in tutti i riparti successivi.',
            );
        }

        // Gli esercizi del condominio, dopo il livello degli esercizi: fra questi si cerca l'esercizio d'origine scritto sul foglio.
        $this->esercizi = Esercizio::where('condominio_id', $condominio->id)->get();
        // Gli esercizi scritti sul foglio e non trovati, anche quelli delle righe fuse in una sola posizione.
        $this->nonTrovati = [];
        $daScrivere = $this->accorpaPerPosizione($daScrivere, $avvisi);

        $creati = 0;
        $saltati = 0;
        /** @var list<string> $occupati */
        $occupati = [];
        $uguali = 0;
        /** @var list<string> $incoerenti */
        $incoerenti = [];

        foreach ($daScrivere as [$saldo, $immobile, $anagrafica]) {
            // Lo stesso posto della scheda dei saldi: le righe di un passaggio, e quelle legate a lui, non lo occupano.
            $esistente = Saldo::postoOccupato((int) $esercizio->id, $gestione?->id === null ? null : (int) $gestione->id, (int) $immobile->getKey(),
                $anagrafica?->getKey() === null ? null : (int) $anagrafica->getKey())->first();

            if ($esistente !== null) {
                $saltati++;
                // La posizione c'è già (nell'esercizio in corso, il suo saldo d'apertura; nell'anno importato, il saldo di un'importazione di prima):
                // il saldo del file non si scrive, e si dice con le due cifre. Prima si diceva solo per l'in corso, e nell'anno importato il saldo
                // spariva in silenzio, con l'importazione «riuscita» (Coda 1040). Solo le cifre diverse si elencano: dove le due cifre sono uguali è lo
                // stesso saldo, e non c'è niente da confrontare. Un credito si dice con la parola.
                if ((int) $esistente->saldo_iniziale !== (int) $saldo->importoCents) {
                    $occupati[] = sprintf('%s su %s: %s già %s, %s nel file', $anagrafica?->nome ?? 'saldo solidale', $immobile->descrizione ?? $immobile->nome,
                        ImportoInParole::soldi((int) $esistente->saldo_iniziale), $origineDelFile !== null ? 'nell\'esercizio in corso' : 'in archivio',
                        ImportoInParole::soldi((int) $saldo->importoCents));
                } else {
                    $uguali++;
                }

                continue;
            }

            // L'esercizio d'origine del pregresso, se il foglio lo scrive e il condominio lo ha; altrimenti «origine non dichiarata», mai un rifiuto.
            // Se il foglio non scrive un'origine e l'anno importato è terminato, l'origine è l'anno importato; un'origine scritta dal foglio vale più di questa,
            // perché è più precisa.
            $origine = $this->esercizioOrigine($saldo->esercizioOrigine);
            if ($saldo->esercizioOrigine !== null && $origine === null) {
                $this->nonTrovati[] = $saldo->esercizioOrigine;
            }
            if ($saldo->esercizioOrigine === null) {
                $origine = $origineDelFile;
            }

            $riga = Saldo::create([
                'esercizio_id' => $esercizio->id,
                'condominio_id' => $condominio->id,
                'gestione_id' => $gestione?->id,
                'immobile_id' => $immobile->getKey(),
                'anagrafica_id' => $anagrafica?->getKey(),
                'saldo_iniziale' => $saldo->importoCents,
                'origine' => 'importato',
                'descrizione' => match (true) {
                    $saldo->daTitolareCessato => 'Saldo di un titolare non più attuale, importato sull\'unità (art. 63 disp. att. c.c.)',
                    $saldo->daNomeDiviso => 'Posizione di un nome doppio diviso in due persone: resta in solido sull\'unità',
                    // La causale la porta solo il modello compilato a mano — nelle stampe di
                    // Danea non esiste — ed è l'unico posto in cui sopravvive il *perché* di una
                    // posizione aperta. Sta in coda perché i due casi sopra descrivono come il
                    // saldo è finito lì, che a distanza di un anno conta di più.
                    default => $saldo->causale,
                },
            ] + ($origine === null ? [] : [
                'origine_dichiarata' => 'esercizio',
                'esercizio_origine_id' => $origine->id,
                'origine_dichiarata_da' => auth()->id(),
                'origine_dichiarata_il' => now(),
            ]));

            $ctx->registra(self::CHIAVE, ImportBatchItem::AZIONE_CREATO, $riga, $saldo->rigaSorgente);
            $creati++;

            // Il riparto e l'elenco unità sono due stampe distinte, e nessuno garantisce che
            // raccontino lo stesso momento: il caso vero è il riparto del consuntivo chiuso più
            // l'elenco di oggi, con in mezzo una compravendita. Il saldo finisce allora su una
            // persona che su quell'unità non è più (o non è ancora) titolare.
            //
            // Non è un errore — l'art. 63 disp. att. c.c. rende comunque l'unità il riferimento,
            // e il dato è quello che i file dicono. Ma è **l'unica cosa che nessuno dei due file
            // può dichiarare da solo**, e va detta: incrociarli è il motivo per cui li chiediamo
            // insieme.
            if ($anagrafica !== null && ! $this->haTitolarita($anagrafica, $immobile)) {
                $incoerenti[] = sprintf('%s su %s', $anagrafica->nome, $immobile->descrizione ?? $immobile->nome);
            }
        }

        $divisi = array_filter($daScrivere, fn (array $v) => $v[0]->daNomeDiviso);

        if ($divisi !== []) {
            $avvisi[] = Rilievo::avviso(
                'saldi.da_nome_diviso',
                sprintf(
                    '%d %s di un nome doppio che hai diviso: %s in solido sull\'unità.',
                    count($divisi),
                    count($divisi) === 1 ? 'posizione era' : 'posizioni erano',
                    count($divisi) === 1 ? 'resta' : 'restano',
                ),
                'Il riparto intesta quella posizione a entrambe le persone insieme e non dice in '
                .'che proporzione dividerla: spezzarla a metà sarebbe inventare una ripartizione '
                .'su denaro altrui. Se sai come va divisa, falla tu dopo l\'importazione.',
            );
        }

        if ($incoerenti !== []) {
            $avvisi[] = Rilievo::avviso(
                'saldi.titolarita_non_corrispondente',
                sprintf(
                    '%d %s a una persona che su quell\'unità non risulta titolare: %s.',
                    count($incoerenti),
                    count($incoerenti) === 1 ? 'saldo è intestato' : 'saldi sono intestati',
                    implode('; ', array_slice($incoerenti, 0, 5)).(count($incoerenti) > 5 ? '; …' : ''),
                ),
                'Di solito significa che il riparto e l\'elenco unità sono di due momenti diversi, '
                .'con una compravendita in mezzo. Il saldo è entrato lo stesso e resta legato '
                .'all\'unità: controlla chi deve pagarlo prima di emettere il primo piano rate.',
            );
        }

        if ($occupati !== [] && $origineDelFile === null) {
            // Nell'anno importato: lo stesso file ricaricato dopo averlo corretto, o due esercizi del file che finiscono nella stessa gestione.
            $avvisi[] = Rilievo::avviso(
                'saldi.posto_gia_occupato',
                sprintf('%d %s già un saldo con una cifra diversa nella gestione «%s» dell\'esercizio %s, e il saldo del file non è entrato: %s.',
                    count($occupati), count($occupati) === 1 ? 'posizione ha' : 'posizioni hanno', $gestione?->nome ?? 'senza nome', $esercizio->nome,
                    implode('; ', array_slice($occupati, 0, 5)).(count($occupati) > 5 ? '; …' : '')).($uguali > 0 ? sprintf(' Le altre %d hanno la stessa cifra.', $uguali) : ''),
                'Un saldo in archivio non si sovrascrive da un file: se il file è lo stesso caricato di nuovo dopo una correzione, confronta le due cifre '
                .'e, se quella del file è la giusta, correggila dalla pagina dei saldi.',
            );
        }

        if ($occupati !== [] && $origineDelFile !== null) {
            $avvisi[] = Rilievo::avviso(
                'saldi.posto_occupato_nell_in_corso',
                sprintf('%d %s con una cifra diversa già nell\'esercizio in corso, e il saldo del file non è entrato: %s.', count($occupati), count($occupati) === 1 ? 'posizione' : 'posizioni',
                    implode('; ', array_slice($occupati, 0, 5)).(count($occupati) > 5 ? '; …' : '')).($uguali > 0 ? sprintf(' Le altre %d hanno la stessa cifra.', $uguali) : ''),
                'Il saldo finale di un anno passato è già dentro il saldo d\'apertura dell\'esercizio in corso: confronta le due cifre, e se quella del file è la giusta '
                .'correggila dalla pagina dei saldi.',
            );
        }

        if ($this->nonTrovati !== []) {
            $nonTrovati = array_values(array_unique($this->nonTrovati));
            $avvisi[] = Rilievo::avviso(
                'saldi.esercizio_origine_non_trovato',
                sprintf(
                    'Non ho trovato fra gli esercizi del condominio %s scritto nella colonna «esercizio»: %s.',
                    count($nonTrovati) === 1 ? 'l\'esercizio' : 'gli esercizi',
                    implode(', ', array_map(fn ($e) => "«{$e}»", array_slice($nonTrovati, 0, 5))) . (count($nonTrovati) > 5 ? ', …' : ''),
                ),
                'Quei saldi sono entrati con l\'origine non dichiarata: nell\'elenco delle rate scadute contano oltre 90 giorni. Se l\'esercizio è '
                .'più vecchio del primo che hai in Kondomanager, dichiara «prima del primo esercizio»; altrimenti crealo e dichiara l\'origine '
                .'dalla pagina dei saldi.',
            );
        }

        return new EsitoCommit(creati: $creati, saltati: $saltati, avvisi: $avvisi);
    }

    /** @var \Illuminate\Support\Collection<int, Esercizio> */
    private \Illuminate\Support\Collection $esercizi;

    /** @var list<string> */
    private array $nonTrovati = [];

    /**
     * L'esercizio d'origine scritto sul foglio: il nome dell'esercizio (senza badare alle maiuscole), oppure l'anno, se uno solo degli
     * esercizi del condominio finisce in quell'anno. Nessuno, o più d'uno: null.
     */
    private function esercizioOrigine(?string $scritto): ?Esercizio
    {
        if ($scritto === null || trim($scritto) === '' || ! isset($this->esercizi)) {
            return null;
        }
        $cercato = mb_strtolower(trim($scritto));
        $perNome = $this->esercizi->filter(fn (Esercizio $e) => mb_strtolower(trim((string) $e->nome)) === $cercato);
        if ($perNome->count() === 1) {
            return $perNome->first();
        }
        if (preg_match('/^\d{4}$/', $cercato) === 1) {
            $perAnno = $this->esercizi->filter(fn (Esercizio $e) => $e->data_fine !== null && $e->data_fine->format('Y') === $cercato);

            return $perAnno->count() === 1 ? $perAnno->first() : null;
        }

        return null;
    }

    /**
     * Una posizione sola per **(unità, persona)** — e per (unità, nessuno), che è il solidale.
     *
     * ## Il caso solidale, che c'era già
     *
     * Un'unità ha **un solo** saldo solidale per esercizio e gestione. Lo dice l'architettura dei
     * Saldi Iniziali (`docs/architettura_saldi_iniziali.md` §2) e lo dice il dominio: il saldo
     * solidale è il debito che segue **la casa**, quindi ce n'è uno per casa — non uno per
     * ciascuno dei titolari che si sono succeduti. Un'unità che ha cambiato proprietario e
     * inquilino nello stesso esercizio produce due righe `ex …` nel riparto, ed è il caso
     * normale: la prima stesura le scriveva come due saldi, il secondo veniva scartato dal
     * controllo anti-duplicato, **il suo importo spariva e la quadratura falliva**.
     *
     * ## Il caso intestato, che mancava
     *
     * ⚠️ **Lo stesso identico difetto valeva per le righe con una persona, e lì la quadratura non
     * lo annunciava.** Trovato dalla revisione avversariale della beta.5: due righe intestate alla
     * stessa persona sulla stessa unità — «conguaglio 2024/2025 € 120,50» e «rate non versate
     * € 300,00», che è **esattamente quello che il modello compilabile a mano invita a scrivere** —
     * arrivavano intere al ciclo di scrittura; la prima creava il `Saldo`, la seconda trovava
     * l'esistente su (esercizio, immobile, gestione, anagrafica) e finiva in `saltati`. I € 300
     * non entravano, il lotto si chiudeva «completato», e l'unica traccia era un contatore che
     * ovunque nel prodotto significa «era già in archivio, non l'ho toccato».
     *
     * Sommare è l'unica lettura corretta: in archivio una persona ha **una** posizione per
     * esercizio e gestione, e le due righe del file sono due pezzi della stessa posizione. Le
     * causali si uniscono, così il perché non si perde. E si dice, perché il file diceva un'altra
     * cosa.
     *
     * @param  list<array{0: CanonicalSaldo, 1: Model, 2: Model|null}>  $daScrivere
     * @param  list<Rilievo>  $avvisi
     * @return list<array{0: CanonicalSaldo, 1: Model, 2: Model|null}>
     */
    private function accorpaPerPosizione(array $daScrivere, array &$avvisi): array
    {
        $accumulate = [];
        $fusi = 0;

        foreach ($daScrivere as [$saldo, $immobile, $anagrafica]) {
            // La chiave è la stessa su cui il ciclo di scrittura cerca il duplicato: se due righe
            // collidono là, devono essersi già fuse qui.
            $chiave = $immobile->getKey().'|'.($anagrafica?->getKey() ?? 'solidale');

            if (! isset($accumulate[$chiave])) {
                $accumulate[$chiave] = [$saldo, $immobile, $anagrafica];

                continue;
            }

            /** @var CanonicalSaldo $accumulato */
            $accumulato = $accumulate[$chiave][0];
            $fusi++;

            $accumulate[$chiave][0] = new CanonicalSaldo(
                immobileRef: $accumulato->immobileRef,
                soggettoNome: $accumulato->soggettoNome,
                importoCents: $accumulato->importoCents + $saldo->importoCents,
                daTitolareCessato: $accumulato->daTitolareCessato || $saldo->daTitolareCessato,
                rigaSorgente: $accumulato->rigaSorgente,
                // Trovato dalla revisione avversariale: mancava qui, e il costruttore lo
                // porta a `false` di default. Un saldo nato da «dividi nome doppio» che si
                // fonde con un saldo di un titolare cessato sulla stessa unità perdeva in
                // silenzio l'avviso e la descrizione che lo segnalano.
                daNomeDiviso: $accumulato->daNomeDiviso || $saldo->daNomeDiviso,
                // Due posizioni che si fondono sulla stessa unità hanno due motivi diversi, e
                // tenerne uno solo sarebbe scegliere a caso quale metà della storia raccontare.
                causale: $this->uniscoCausali($accumulato->causale, $saldo->causale),
                // Due righe della stessa posizione: vale l'esercizio d'origine più vecchio, e nessuno se anche una sola non lo dichiara.
                esercizioOrigine: $this->origineDellaFusione($accumulato->esercizioOrigine, $saldo->esercizioOrigine),
            );
        }

        if ($fusi > 0) {
            $avvisi[] = Rilievo::avviso(
                'saldi.righe_fuse_su_una_posizione',
                sprintf(
                    $fusi === 1
                        ? 'Due righe di saldo riguardavano la stessa posizione: le ho sommate in una sola.'
                        : '%d righe di saldo si sovrapponevano ad altre sulla stessa posizione: le ho sommate.',
                    $fusi + 1,
                ),
                'In Kondomanager una persona ha una posizione sola per esercizio, quindi due righe '
                .'della stessa persona sulla stessa unità sono due pezzi dello stesso importo. Le '
                .'causali le trovi unite nella descrizione del saldo: se dovevano restare distinte, '
                .'la strada è registrarle come movimenti, non come saldi di apertura.',
            );
        }

        return array_values($accumulate);
    }

    /**
     * L'esercizio d'origine di due righe fuse: il più vecchio dei due trovati; nessuno se una non lo scrive o non si trova. Uno scritto e non
     * trovato va nell'avviso dell'esito, come quello di una riga sola: la fusione non lo fa sparire.
     */
    private function origineDellaFusione(?string $prima, ?string $seconda): ?string
    {
        $a = $this->esercizioOrigine($prima);
        $b = $this->esercizioOrigine($seconda);
        foreach ([[$prima, $a], [$seconda, $b]] as [$scritto, $trovato]) {
            if ($scritto !== null && trim($scritto) !== '' && $trovato === null) {
                $this->nonTrovati[] = $scritto;
            }
        }
        if ($a === null || $b === null) {
            return null;
        }

        return $a->data_fine <= $b->data_fine ? $prima : $seconda;
    }

    /**
     * Due causali che si fondono in una riga sola, senza ripetere la stessa parola due volte.
     *
     * Il caso frequente non è «due motivi diversi» ma **lo stesso motivo scritto identico** su
     * due righe della stessa unità — «conguaglio 2024/2025» per il proprietario e per
     * l'inquilino. Concatenare alla cieca produrrebbe «conguaglio 2024/2025 · conguaglio
     * 2024/2025», che sembra un difetto anche quando non lo è.
     */
    private function uniscoCausali(?string $prima, ?string $seconda): ?string
    {
        $pezzi = array_values(array_unique(array_filter(
            [$prima, $seconda],
            fn (?string $c) => $c !== null && trim($c) !== '',
        )));

        return $pezzi === [] ? null : implode(' · ', $pezzi);
    }

    /**
     * Il controllo che rende l'importazione difendibile.
     *
     * Confronto **esatto**, in centesimi interi. Una tolleranza qui sarebbe un centesimo che si
     * perde a ogni migrazione, cioè la cosa che nessuno ritrova più — è la stessa scelta già
     * fatta per il riparto manuale del pregresso in `CreatePianoRateRequest`.
     *
     * Pubblico dalla 1.12.0-beta.14 (Coda 759 (2)): lo chiama anche la verifica, `ImportVerificaService::saldiCheNonEntrano()`,
     * così lo scarto si dice prima della conferma, con le stesse cifre, invece di scoprirlo dopo con l'importazione a metà.
     */
    public function verificaQuadratura(CanonicalSaldiApertura $dati): ?Rilievo
    {
        $scarto = $dati->scartoCents();

        if ($scarto === null || $scarto === 0) {
            return null;
        }

        return Rilievo::errore(
            'saldi.non_quadrano',
            sprintf(
                'I saldi non quadrano con il totale del riparto: la stampa dichiara %s, le righe che '
                .'ho letto fanno %s, %s %s.',
                MoneyHelper::format($dati->totaleRiferimentoCents),
                MoneyHelper::format($dati->sommaRigheCents() + $dati->arrotondamentiCents),
                $scarto > 0 ? 'ne mancano' : 'ce ne sono in più',
                MoneyHelper::format(abs($scarto)),
            ),
            'Non importo niente finché non torna: un saldo sbagliato si trascina in ogni riparto '
            .'successivo e non si nota più. Controlla di aver esportato il riparto completo, '
            .'senza filtri e senza righe cancellate a mano.',
        );
    }

    /**
     * Le righe che `commit()` non saprebbe a chi scrivere, dette **prima** della conferma (1.12.0-beta.14): un saldo su un'unità che i
     * file non hanno (o che corrisponde a più unità), un saldo intestato a un nome che non è fra le persone dei file. Scrivendo, il livello
     * si fermava dopo che condominio, unità e persone erano già entrati: l'importazione a metà. La verifica le chiede qui, sui dati dei
     * file, con la stessa ricerca di `commit()` (`risolviUnita()` e `risolviSoggetto()`: la chiave dell'unità o il suo progressivo, il
     * nome senza badare a maiuscole e spazi, i pezzi di un nome scritto in una cella sola) — e `commit()`, che cerca anche fra i nomi dei
     * file, trova ogni riga che la verifica ha trovato.
     *
     * @param  array<string, mixed>  $unita  chiave → unità dei file
     * @param  array<string, CanonicalSoggetto>  $soggetti  chiave → persona dei file
     * @return list<array{saldo: CanonicalSaldo, codice: string}>  `codice`: quello che `commit()` darebbe (`saldi.unita_non_trovata`,
     *                                                             `saldi.unita_ambigua`, `saldi.soggetto_non_trovato`)
     */
    public function righeSenzaDestinatario(CanonicalSaldiApertura $dati, array $unita, array $soggetti): array
    {
        $righe = [];

        foreach ($dati->righe as $saldo) {
            $rilievi = [];
            $avvisi = [];

            if ($this->risolviUnita($saldo, $unita, $rilievi) === null
                || (! $saldo->isSolidale() && $this->risolviSoggetto($saldo, $soggetti, $rilievi, $avvisi, $dati->fonte === 'foglio dei saldi') === null)
            ) {
                $righe[] = ['saldo' => $saldo, 'codice' => $rilievi[0]->codice];
            }
        }

        return $righe;
    }

    /**
     * I nomi delle persone **come li scrivono i file**, per chiave: con «Lascia com'è» la persona in archivio tiene il suo nome, che può
     * essere scritto diversamente (trovata per codice fiscale), mentre il riparto intesta il saldo al nome del file.
     *
     * @return array<string, string>
     */
    private function nomiNeiFile(mixed $soggetti): array
    {
        $nomi = [];

        foreach (is_array($soggetti) ? $soggetti : [] as $chiave => $s) {
            if ($s instanceof CanonicalSoggetto) {
                $nomi[$chiave] = $s->nome;
            }
        }

        return $nomi;
    }

    /**
     * Il riparto stampa solo il progressivo (`01`, `016`), non la terna dell'elenco unità.
     *
     * Su un condominio con una palazzina sola è sufficiente; con più palazzine è **ambiguo**, e
     * l'ambiguità non si risolve indovinando: si chiede. È la trappola 17, che i file veri hanno
     * mostrato solo quando si è arrivati a incrociare due report diversi.
     *
     * @param  array<string, mixed>  $unita  chiave `palazzina-gruppo-progressivo` → immobile (in archivio, o dei file per la verifica)
     * @param  list<Rilievo>  $rilievi
     */
    private function risolviUnita(CanonicalSaldo $saldo, array $unita, array &$rilievi): mixed
    {
        // ⚠️ **La chiave intera vince, quando c'è.** Il riparto di Danea porta solo il
        // progressivo, ed è per quello che esiste la ricerca per coda qui sotto; il modello
        // compilato a mano porta invece la chiave completa, e sulla coda si romperebbe: una
        // sigla come «A-2» diventa la chiave `1-0-A-2`, la cui coda è «2» e non «A-2». Cercarla
        // per intero non è solo più preciso — è **non ambiguo per costruzione**, mentre la
        // ricerca per coda può trovare più candidati e allora si ferma a chiedere.
        $chiaveIntera = trim($saldo->immobileRef);

        if (isset($unita[$chiaveIntera])) {
            return $unita[$chiaveIntera];
        }

        $candidati = $this->candidate($saldo, $unita);

        if (count($candidati) === 1) {
            return reset($candidati);
        }

        $rilievi[] = count($candidati) === 0
            ? Rilievo::errore(
                'saldi.unita_non_trovata',
                sprintf('Il riparto porta un saldo per l\'unità «%s», che non è fra quelle importate.', $saldo->immobileRef),
                'Controlla che il riparto e l\'elenco unità vengano dallo stesso condominio e dallo '
                .'stesso esercizio.',
                $saldo->rigaSorgente,
            )
            : Rilievo::errore(
                'saldi.unita_ambigua',
                sprintf(
                    'Il riparto identifica l\'unità solo con il numero «%s», e in questo condominio ce ne sono %d con quel numero (%s).',
                    $saldo->immobileRef,
                    count($candidati),
                    implode(', ', array_keys($candidati)),
                ),
                'Il riparto porta solo il numero dell\'unità. Scegli l\'unità di questo saldo nella schermata di conferma, '
                .'oppure importa senza i saldi e scrivili a mano.',
                $saldo->rigaSorgente,
            );

        return null;
    }

    /**
     * Le unità che hanno il numero del saldo: la chiave intera, se c'è fra le unità, oppure quelle il cui ultimo pezzo della chiave è
     * quel numero (senza gli zeri davanti). È la ricerca di `risolviUnita()`, e la usa anche la scelta dell'unità (`saldiDaAssegnare()`).
     *
     * @param  array<string, mixed>  $unita
     * @return array<string, mixed>
     */
    private function candidate(CanonicalSaldo $saldo, array $unita): array
    {
        $chiaveIntera = trim($saldo->immobileRef);

        if (isset($unita[$chiaveIntera])) {
            return [$chiaveIntera => $unita[$chiaveIntera]];
        }

        $cercato = ltrim($chiaveIntera, '0');
        $candidati = [];

        foreach ($unita as $chiave => $immobile) {
            $pezzi = explode('-', (string) $chiave);

            if (ltrim(end($pezzi), '0') === $cercato) {
                $candidati[(string) $chiave] = $immobile;
            }
        }

        return $candidati;
    }

    /** Il prefisso delle scelte dell'unità di un saldo in `import_batches.decisioni`: dopo, l'impronta del saldo (`chiaveDellaScelta()`). */
    public const SCELTA_UNITA = 'saldi:unita:';

    /** La chiave della richiesta «Usa i consigli»: scrive le scelte consigliate dei saldi ancora senza unità. Non resta fra le decisioni. */
    public const USA_I_CONSIGLI = 'saldi:consigli';

    /**
     * La chiave della scelta dell'unità di un saldo: la riga del file, il numero dell'unità e il nome, in un'impronta corta. Ricaricando
     * file diversi la riga cambia e la scelta vecchia non trova più il suo saldo: resta sul lotto e non vale.
     */
    public function chiaveDellaScelta(CanonicalSaldo $saldo): string
    {
        $impronta = ($saldo->rigaSorgente ?? '').'|'.trim($saldo->immobileRef).'|'.$this->normalizzaNome($saldo->soggettoNome ?? '');

        return self::SCELTA_UNITA.substr(sha1($impronta), 0, 16);
    }

    /**
     * I saldi il cui numero corrisponde a più unità dei file, con le unità fra cui scegliere e quella consigliata: l'unica candidata in cui
     * compare la persona del saldo (il nome intero, o un pezzo di un nome scritto in una cella sola, con la normalizzazione di
     * `risolviSoggetto()`). Se compare in nessuna o in più d'una, o il saldo è senza persona (solidale), nessun consiglio.
     *
     * @param  array<string, mixed>  $unita  chiave → unità dei file
     * @param  iterable<object>  $titolarita  con `immobileRef` e `soggettoRef`
     * @param  array<string, object>  $soggetti  chiave → persona dei file, con `nome`
     * @return list<array{chiave: string, saldo: CanonicalSaldo, candidate: array<string, list<string>>, consigliata: string|null, compare_in: int}>
     *                                                             `candidate`: chiave dell'unità → nomi delle persone che vi compaiono;
     *                                                             `compare_in`: in quante candidate compare la persona del saldo
     */
    public function saldiDaAssegnare(CanonicalSaldiApertura $dati, array $unita, iterable $titolarita, array $soggetti): array
    {
        $persone = [];

        foreach ($titolarita as $t) {
            $nome = $soggetti[$t->soggettoRef]->nome ?? null;

            if ($nome !== null && trim((string) $nome) !== '') {
                $persone[(string) $t->immobileRef][] = (string) $nome;
            }
        }

        $daAssegnare = [];

        foreach ($dati->righe as $saldo) {
            $candidate = $this->candidate($saldo, $unita);

            if (count($candidate) < 2) {
                continue;
            }

            $conPersone = [];
            foreach (array_keys($candidate) as $chiave) {
                $conPersone[$chiave] = array_values(array_unique($persone[$chiave] ?? []));
            }

            $dove = $this->doveCompare($saldo, $conPersone);

            $daAssegnare[] = [
                'chiave' => $this->chiaveDellaScelta($saldo),
                'saldo' => $saldo,
                'candidate' => $conPersone,
                'consigliata' => count($dove) === 1 ? $dove[0] : null,
                'compare_in' => count($dove),
            ];
        }

        return $daAssegnare;
    }

    /**
     * I saldi con l'unità scelta: il numero del saldo diventa la chiave intera dell'unità, così il livello lo trova senza ambiguità.
     * Una scelta che non è fra le candidate del suo saldo non vale; una scelta di un saldo che non c'è più non trova niente.
     *
     * @param  list<array{chiave: string, saldo: CanonicalSaldo, candidate: array<string, list<string>>, consigliata: string|null, compare_in: int}>  $daAssegnare
     * @param  array<string, mixed>  $decisioni
     */
    public function conLeScelte(CanonicalSaldiApertura $dati, array $daAssegnare, array $decisioni): CanonicalSaldiApertura
    {
        $scelte = [];

        foreach ($daAssegnare as $d) {
            $scelta = $decisioni[$d['chiave']] ?? null;

            if (is_string($scelta) && array_key_exists($scelta, $d['candidate'])) {
                $scelte[spl_object_id($d['saldo'])] = $scelta;
            }
        }

        if ($scelte === []) {
            return $dati;
        }

        return new CanonicalSaldiApertura(
            righe: array_map(fn (CanonicalSaldo $s) => isset($scelte[spl_object_id($s)]) ? $s->conUnita($scelte[spl_object_id($s)]) : $s, $dati->righe),
            totaleRiferimentoCents: $dati->totaleRiferimentoCents,
            arrotondamentiCents: $dati->arrotondamentiCents,
            fonte: $dati->fonte,
        );
    }

    /**
     * Le candidate in cui compare la persona del saldo; nessuna per un saldo senza persona.
     *
     * @param  array<string, list<string>>  $candidate
     * @return list<string>
     */
    private function doveCompare(CanonicalSaldo $saldo, array $candidate): array
    {
        $cercato = $this->normalizzaNome($saldo->soggettoNome ?? '');

        if ($cercato === '') {
            return [];
        }

        $dove = array_keys(array_filter($candidate, function (array $nomi) use ($cercato) {
            foreach ($nomi as $nome) {
                foreach ([$nome, ...(preg_split('#\s*/\s*#', $nome) ?: [])] as $pezzo) {
                    if ($this->normalizzaNome($pezzo) === $cercato) {
                        return true;
                    }
                }
            }

            return false;
        }));

        return array_map('strval', $dove);
    }

    /**
     * Si interroga il **database**, non il canonico: la titolarità può esistere perché l'ha
     * appena scritta questo stesso lotto, o perché c'era già da prima (reimportazione,
     * condominio aperto a mano e completato dopo). Fidarsi del solo canonico direbbe «non è
     * titolare» a chi lo è da un anno.
     *
     * Senza filtro su `attivo`, di proposito: il saldo di un titolare **cessato** è ancora il suo.
     * Per questo non passa da `RisolutoreTitolari` (inventario B1, progetto sul subentro §4.3).
     */
    private function haTitolarita(Model $anagrafica, Model $immobile): bool
    {
        return DB::table('anagrafica_immobile')
            ->where('anagrafica_id', $anagrafica->getKey())
            ->where('immobile_id', $immobile->getKey())
            ->exists();
    }

    /**
     * Il nome si cerca fra quelli delle persone e, per la stessa chiave, fra quelli scritti nei file (`$nomiNeiFile`): la verifica
     * cerca solo fra i secondi (`righeSenzaDestinatario()`), così una riga che la verifica trova, qui si trova sempre.
     *
     * @param  array<string, mixed>  $soggetti  chiave → persona (in archivio, o dei file per la verifica): basta il nome
     * @param  list<Rilievo>  $rilievi
     * @param  list<Rilievo>  $avvisi
     * @param  array<string, string>  $nomiNeiFile
     */
    private function risolviSoggetto(CanonicalSaldo $saldo, array $soggetti, array &$rilievi, array &$avvisi, bool $fonteManuale, array $nomiNeiFile = []): mixed
    {
        $cercato = $this->normalizzaNome($saldo->soggettoNome ?? '');
        $nomi = fn (string|int $chiave, mixed $soggetto): array => array_values(array_unique(array_filter(
            [(string) $soggetto->nome, $nomiNeiFile[$chiave] ?? null],
            fn (?string $n) => $n !== null && $n !== '',
        )));

        foreach ($soggetti as $chiave => $anagrafica) {
            foreach ($nomi($chiave, $anagrafica) as $nome) {
                if ($this->normalizzaNome($nome) === $cercato) {
                    return $anagrafica;
                }
            }
        }

        // Il riparto elenca le persone una per una; l'elenco unità può averle in una cella sola
        // («ROSSI G. /  BIANCHI N.», trappola 8). Cercare il nome fra i componenti è una regola
        // spiegabile — non una somiglianza a occhio — e va **detta**, perché è un accostamento
        // che abbiamo fatto noi.
        foreach ($soggetti as $chiave => $anagrafica) {
            foreach (array_merge(...array_map(fn (string $n) => preg_split('#\s*/\s*#', $n) ?: [], $nomi($chiave, $anagrafica))) as $pezzo) {
                if ($this->normalizzaNome($pezzo) === $cercato && $cercato !== '') {
                    $avvisi[] = Rilievo::avviso(
                        'saldi.soggetto_da_nome_composto',
                        sprintf(
                            'Il saldo di «%s» l\'ho attribuito a «%s», che nel file delle unità è scritto in una cella sola.',
                            $saldo->soggettoNome,
                            $anagrafica->nome,
                        ),
                        'Se quelle sono due persone distinte, dividile prima di emettere le rate: '
                        .'il saldo è ora intestato a entrambe insieme.',
                        $saldo->rigaSorgente,
                    );

                    return $anagrafica;
                }
            }
        }

        // ⚠️ Il rimedio dipende da **da dove arrivano i saldi**: nominare «il riparto» a chi ha
        // compilato un foglio Excel a mano lo manda a cercare un file che non ha mai avuto.
        $rilievi[] = Rilievo::errore(
            'saldi.soggetto_non_trovato',
            sprintf('C\'è un saldo intestato a «%s», che non è fra le persone importate.', $saldo->soggettoNome),
            $fonteManuale
                ? 'Il nome va scritto identico a come compare nel foglio «2 persone». Se quella '
                .'posizione segue la casa e non la persona, lascia la colonna «persona» vuota: '
                .'diventa un saldo solidale sull\'unità.'
                : 'Il riparto e l\'elenco unità devono venire dallo stesso condominio. Se la '
                .'persona compare solo nel riparto, importala prima dal livello «Persone».',
            $saldo->rigaSorgente,
        );

        return null;
    }

    private function normalizzaNome(string $nome): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/', ' ', $nome) ?? ''));
    }

    /** L'esercizio che riceve i saldi: l'in corso se l'anno importato è terminato (`LivelloEsercizi::SALDI_IN`), altrimenti l'anno importato. */
    private function destinazione(ImportContext $ctx): ?Esercizio
    {
        $esercizio = $ctx->risolto(LivelloEsercizi::SALDI_IN) ?? $ctx->risolto(LivelloEsercizi::CHIAVE);

        return $esercizio instanceof Esercizio ? $esercizio : null;
    }

    /**
     * La gestione su cui appoggiare il pregresso.
     *
     * ⚠️ **Prima prendeva sempre la più vecchia agganciata all'esercizio** (`orderBy('id')`), e
     * con due gestioni è quasi sempre quella sbagliata: importando un esercizio **straordinario**
     * i suoi saldi finivano nell'ordinaria, che ha id minore perché è nata prima.
     *
     * Ora la sceglie chi lo sa: `LivelloEsercizi` dichiara quale ha usato. Il vecchio criterio
     * resta come ripiego per i percorsi che non passano da lì — i test che invocano questo
     * livello da solo, e le importazioni riprese da un lotto vecchio.
     */
    private function gestione(Esercizio $esercizio, ?ImportContext $ctx = null): ?Gestione
    {
        // Saldi nell'esercizio in corso: la sua ordinaria, quella che `LivelloEsercizi` ha dichiarato (1104).
        $dellInCorso = $ctx?->risolto(LivelloEsercizi::GESTIONE_SALDI);
        if ($dellInCorso instanceof Gestione && $ctx?->risolto(LivelloEsercizi::SALDI_IN)?->getKey() === $esercizio->getKey()) {
            return $dellInCorso;
        }

        $dichiarata = $ctx?->risolto(LivelloEsercizi::GESTIONE);

        if ($dichiarata instanceof Gestione
            && $dichiarata->esercizi()->whereKey($esercizio->getKey())->exists()
        ) {
            return $dichiarata;
        }

        return Gestione::whereHas('esercizi', fn ($q) => $q->whereKey($esercizio->getKey()))
            ->orderBy('id')
            ->first();
    }
}
