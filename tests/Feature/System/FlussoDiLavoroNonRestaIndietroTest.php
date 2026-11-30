<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # Il documento di processo non può restare indietro
 *
 * ## Il difetto che questa guardia esiste per prendere
 *
 * `docs/flusso_di_lavoro_rilascio.md` è l'unico documento di processo del progetto, e la sua Fase
 * 0.3 dice di rileggerlo e correggerlo **a ogni beta**, scrivendoci le lezioni di quella appena
 * chiusa. È scritto in grassetto, con una checklist di cinque punti e con la motivazione: *«se
 * scivola lui, non c'è più niente che tenga in riga gli altri»*.
 *
 * È stato saltato **due volte**: aprendo la beta.58 (recuperato due giri dopo, nella .59) e di
 * nuovo nella .62 e nella .63, scoperto aprendo la beta.64. Una regola che sta scritta, è motivata
 * e viene saltata due volte non ha un problema di formulazione: ha un problema di visibilità.
 *
 * ## Perché lo strumento che c'era non poteva vederlo
 *
 * `kondomanager:verifica-documentazione` misura già l'età dei documenti in beta e mostra i dieci
 * più vecchi. Ma li ordina per età **assoluta**, e quell'elenco è dominato da documenti a «31 beta
 * fa». Il flusso di lavoro, anche quando è indietro, sta a «1 beta fa» o «2 beta fa»: non comparirà
 * **mai** in una classifica dei dieci più vecchi.
 *
 * È l'unico documento del progetto la cui età accettabile è **zero**, misurato con il metro degli
 * altri cinquantacinque, per cui trenta beta di età sono normali. La classifica misura la cosa
 * giusta per 55 documenti su 56 e la cosa sbagliata proprio per quello che le tiene in riga tutte.
 *
 * ## Perché due controlli e non uno
 *
 * Perché l'intestazione e le sezioni sono due stati **indipendenti**, e solo il secondo è il danno
 * vero. Aprendo la beta.62 l'intestazione è stata aggiornata — nomina la .62 — ma le lezioni della
 * .62 non sono mai state scritte. Una guardia sulla sola intestazione si sarebbe quindi dichiarata
 * soddisfatta esattamente nel giro in cui il documento stava cominciando a mentire.
 *
 * ⚠️ **Corretto il 30/08/2026, aprendo la 1.11.0-beta.6, e la correzione riguarda proprio questo
 * paragrafo.** Il controllo sull'intestazione era descritto qui come «il più debole dei due», e
 * quella frase ha funzionato da anestetico: era **cieco**, non debole. Confrontava con
 * `str_contains($intestazione, "beta.{$beta}")`, quindi cercando `beta.5` trovava `beta.50`…
 * `beta.59` del ciclo 1.10 ed era verde per costruzione. Le beta **.3, .4 e .5** sono passate senza
 * che l'intestazione le nominasse, e nessuno se n'è accorto perché il test diceva di sì.
 *
 * **Dichiarare debole un presidio non è documentarlo: è smettere di guardarlo.** Chi leggeva sapeva
 * già che valeva poco, quindi non si è chiesto se valesse zero. Il confronto ora passa da
 * `intestazioneNomina()` — versione intera più lookahead — e ha il suo autocontrollo, che prima non
 * aveva: è la metà del file che nella stesura precedente non era provata.
 *
 * ## Cosa questa guardia NON copre
 *
 * - **Non dice che le lezioni siano buone**: dice che ci sono. Una sezione con dentro una riga
 *   vuota la soddisfa. La qualità è di chi scrive e della revisione, non di un `preg_match`.
 * - **Non copre i buchi storici**: guarda solo la beta precedente a quella in sviluppo. La beta.51
 *   non ha una sezione e non l'avrà mai; sanare all'indietro non è il mestiere di questa guardia.
 * - **Non copre gli altri documenti**: per quelli l'età è una misura, non un difetto, ed è giusto
 *   che resti tale — è il comando `kondomanager:verifica-documentazione` a mostrarla.
 * - **Non dice che l'intestazione sia stata *riverificata*, solo che nomina la versione.** Chi
 *   scrive «riletto su 1.11.0-beta.6» senza aver ricontato niente la soddisfa. È il limite che il
 *   paragrafo qui sopra ha già pagato una volta, ed è irriducibile: nessun `preg_match` distingue
 *   una cifra misurata da una ricopiata.
 * - **Non copre il caso in cui la versione in `config/app.php` non sia stata alzata.** Se la .6
 *   restasse dichiarata `beta.5`, questa guardia chiederebbe la .5 e sarebbe soddisfatta. Il
 *   presidio di quel passo è la Fase 4 del flusso, non questo file.
 * - **Non conta una sezione scritta con il solo suffisso.** «Le lezioni della beta.41» non dice di
 *   quale ciclo: vale solo l'intestazione con la versione intera, come per l'intestazione di stato.
 * - **Non gira su un clone pulito**: `docs/*` è gitignorato, quindi il documento non è nel
 *   repository. Su una macchina che non ce l'ha i test si saltano invece di fallire, come già fa
 *   `VerificaDocumentazioneCommandTest` con `roadmap.md`.
 *
 * ## La terza guardia, dalla 1.11.0-beta.50: le sezioni omonime
 *
 * Il ciclo 1.10 è arrivato alla beta.77, quindi fino alla 1.11.0-beta.77 ogni numero ha un omonimo: un'intestazione che scrive
 * «beta.50» senza il ciclo può parlare dell'una o dell'altra, e chi cerca le lezioni della .50 trova quelle sbagliate. La regola
 * è una casella della Fase 0.1 (lezione 15 della 1.11.0-beta.49: la 0.3 l'aveva trovata come rilievo in quattro aperture di
 * fila); qui diventa codice. Nessuna intestazione del documento nomina `beta.N` senza il ciclo davanti, per la N della beta in
 * corso.
 *
 * **Quale N.** Non quella di `config/app.php`: la versione si alza solo in Fase 2, e nella Fase 0, quando la casella va
 * eseguita, `config` dice ancora la beta chiusa. Nemmeno «`config` + 1» e basta: dalla Fase 2 alla chiusura direbbe la beta
 * dopo, e la beta in corso resterebbe senza guardia proprio mentre si scrivono le sue lezioni. La beta in corso è quella che ha
 * un verbale aperto: N + 1 se in `docs/` c'è `piano_esecutivo_beta{N+1}*.md` (la beta dopo quella di `config` è stata aperta),
 * altrimenti N. Così vale in tutte le fasi: in Fase 0–1 della .50 `config` dice .49 e il verbale della .50 c'è; dalla Fase 2
 * `config` dice .50 e il verbale della .51 non c'è ancora.
 * Limiti: non vede una menzione nel corpo del testo (la casella della 0.1 le guarda a mano) né la forma «la .50» senza
 * «beta»; le righe dentro un blocco di codice non contano. Il giorno che un ciclo nuovo (1.12) arrivasse alla beta.30 con i
 * verbali della 1.11 ancora in `docs/`, la guardia leggerebbe N + 1 per sbaglio: sbaglierebbe verso il rosso, non verso il
 * cieco, e la correzione sarebbe archiviare i verbali.
 *
 * ## Dalla 1.12.0-beta.1: le lezioni nello storico
 *
 * Il 04/11/2026 il flusso è diventato una checklist (decisione 181.1): le 118 sezioni di lezioni sono scese, intere e con i
 * titoli di sempre, in `docs/flusso_storico_riletture.md`, e nel flusso ogni lezione è una casella nel blocco della sua fase.
 * Le tre guardie sulle lezioni (quante sezioni si riconoscono, la sezione della beta precedente, le intestazioni senza il ciclo)
 * leggono quindi il flusso e lo storico insieme. Lo storico che manca non fa saltare niente: si guarda il solo flusso, come prima.
 * Limite: la guardia non dice in quale dei due file la sezione sta, né che la casella della lezione sia nel flusso. Quella è la
 * Fase 0.3, a mano.
 *
 * ## La quarta guardia, dalla 1.12.0-beta.16: il documento della chiusura dell'esercizio (Coda 797)
 *
 * `docs/chiusura_esercizio_vincoli.md` raccoglie, beta per beta, ciò che il futuro modulo della chiusura dovrà rispettare. La casella
 * della Fase 2 del flusso chiede la sezione «(dalla x.y.z-beta.N …» della beta appena chiusa; la .13 e la .14 l'hanno dimenticata
 * (decisione 735). La guardia chiede la sezione della beta precedente a quella di `config/app.php`, con la versione intera; basta anche
 * «nessuna voce» nel titolo, che dice che la domanda è stata posta.
 * Cosa NON copre: controlla che la sezione **ci sia**, non che sia buona né completa; non guarda i buchi storici (la .2, la .3, la .7,
 * la .8 e la .11 della 1.12 non hanno la loro sezione e restano così); non dice che la voce sia nella sezione giusta del documento. Su
 * una macchina senza `docs/` si salta, come le altre.
 */

use Illuminate\Support\Facades\Artisan;

/** Il documento di processo, per percorso assoluto: qui non si dipende dalla directory di lavoro. */
function documentoDiProcesso(): string
{
    return dirname(__DIR__, 3).'/docs/flusso_di_lavoro_rilascio.md';
}

/**
 * Lo storico del documento di processo, dove stanno le lezioni delle beta.
 *
 * Dal 04/11/2026 (1.12.0-beta.1, decisione 181.1) il flusso è una checklist: ogni lezione porta una casella nel blocco della sua
 * fase, e la sezione con il perché sta in `flusso_storico_riletture.md`, con il titolo di sempre. Le guardie sulle lezioni
 * leggono quindi i due file insieme; prima di quel giorno le sezioni stavano tutte nel flusso, e lo storico non ne aveva.
 */
function documentoDelleLezioni(): string
{
    return dirname(__DIR__, 3).'/docs/flusso_storico_riletture.md';
}

/** Il documento dei vincoli della chiusura dell'esercizio (quarta guardia). */
function documentoDellaChiusura(): string
{
    return dirname(__DIR__, 3).'/docs/chiusura_esercizio_vincoli.md';
}

/**
 * Le beta che nel documento della chiusura hanno una sezione, con la versione intera: da un titolo (da due a sei `#`, fuori dai blocchi di
 * codice) che contiene «(dalla x.y.z-beta.N». Il `(?!\d)` tiene la .15 distinta dalla .150, come in `intestazioneNomina()`.
 *
 * @return list<string>
 */
function betaConSezioneDellaChiusura(string $testo): array
{
    $trovate = [];
    $dentroIlCodice = false;

    foreach (explode("\n", $testo) as $riga) {
        if (str_starts_with(ltrim($riga), '```')) {
            $dentroIlCodice = ! $dentroIlCodice;

            continue;
        }
        if ($dentroIlCodice || ! preg_match('/^#{2,6}\s/', $riga)) {
            continue;
        }
        if (preg_match_all('#\(dalla\s+(\d+\.\d+\.\d+-beta\.\d+)(?!\d)#u', $riga, $m)) {
            array_push($trovate, ...$m[1]);
        }
    }

    $trovate = array_values(array_unique($trovate));
    sort($trovate, SORT_NATURAL);

    return $trovate;
}

/**
 * Il testo in cui si cercano le sezioni delle lezioni: il flusso e, se c'è, lo storico.
 *
 * Il flusso resta dentro anche se dal 04/11/2026 non ha più sezioni di lezioni: una sezione scritta lì per abitudine conta
 * lo stesso, e la guardia non deve diventare rossa per il posto, ma per la mancanza.
 */
function testoDelleLezioni(): string
{
    $testo = file_get_contents(documentoDiProcesso());

    return file_exists(documentoDelleLezioni()) ? $testo."\n".file_get_contents(documentoDelleLezioni()) : $testo;
}

/**
 * Il numero di beta della versione in sviluppo, letto da `config/app.php`.
 *
 * `null` quando la versione non è una beta — su una stabile questa guardia non ha niente da dire,
 * e pretendere una sezione «lezioni della 1.10.0» sarebbe un rilievo che nessuno chiuderebbe mai.
 */
function betaInSviluppo(): ?int
{
    return preg_match('#-beta\.(\d+)#', (string) config('app.version'), $m)
        ? (int) $m[1]
        : null;
}

/**
 * L'intestazione di stato nomina **questa** versione, e non una che le somiglia.
 *
 * ⚠️ **Questa funzione esiste perché il controllo che sostituisce era cieco, ed è stato verde per
 * tre giri senza guardare niente.** Fino al 30/08/2026 qui c'era
 * `str_contains($intestazione, "beta.{$beta}")`: con la versione in sviluppo a `1.11.0-beta.5`
 * cercava la stringa `beta.5`, che è **contenuta in** `beta.50`, `beta.52` … `beta.59` — nove
 * menzioni del ciclo 1.10 scritte in quell'intestazione da settimane. Il risultato è che le beta
 * **.3, .4 e .5** sono passate senza che l'intestazione le nominasse mai, e la .6 sarebbe passata
 * identica (`beta.60`…`beta.66`).
 *
 * Due proprietà che il confronto nuovo ha e quello vecchio non aveva:
 *
 * - **la versione intera**, non il suffisso: `1.11.0-beta.6` e non `beta.6`. Un `beta.6` senza
 *   ciclo davanti non distingue la 1.11 dalla 1.10, e questo documento copre due cicli;
 * - **il lookahead negativo sulla cifra**, che è la parte che il ciclo precedente ha reso
 *   necessaria: la 1.10 è arrivata alla beta.77, quindi anche la 1.11 può arrivare alla .60, e
 *   senza `(?!\d)` il difetto tornerebbe identico fra cinquantaquattro beta.
 *
 * È la stessa famiglia del comando anti-collisione dei codici della coda, che leggeva un intervallo
 * di caratteri e ha smesso di funzionare quando l'intervallo si è riempito: **un confronto per
 * sottostringa è un intervallo travestito**, e regge solo finché lo spazio dei nomi è rado.
 */
function intestazioneNomina(string $intestazione, string $versione): bool
{
    return (bool) preg_match('#'.preg_quote($versione, '#').'(?!\d)#', $intestazione);
}

/**
 * Le beta che nel documento hanno una sezione di lezioni, come etichette: `1.11.0-beta.41` quando l'intestazione scrive la
 * versione intera, `beta.41` quando scrive il solo suffisso.
 *
 * ⚠️ **Corretto il 03/10/2026, aprendo la 1.11.0-beta.42: il controllo era cieco al ciclo.** Restituiva i soli numeri, e
 * il test della beta precedente cercava `41`: lo trovava nei «controlli imparati nella 1.10.0-beta.41» del ciclo prima, ed
 * era verde anche senza le lezioni della 1.11.0-beta.41. È lo stesso difetto che il 30/08 aveva reso cieca l'intestazione
 * (`intestazioneNomina()`), in un'altra funzione: il ciclo 1.10 è arrivato alla beta.77, quindi dalla 1.11.0-beta.35 alla
 * .78 ogni beta precedente aveva un omonimo. Ora la sezione conta solo con la versione intera.
 *
 * ⚠️ **Le intestazioni non hanno una forma sola**, e non si può pretenderla: trenta beta di
 * lezioni hanno prodotto «I due controlli imparati nella beta.36», «Le cinque lezioni della beta.54», «La
 * lezione dell'apertura della beta.50» e «Le lezioni della beta.57 e della beta.58 — due giri
 * arretrati». Imporre un formato unico vorrebbe dire riscrivere ventotto intestazioni per far
 * contento un test, che è il contrario del punto.
 *
 * Si riconosce quindi dal *senso*: un'intestazione di terzo livello che parla di lezioni, controlli
 * o cose imparate, e che nomina almeno una beta. Da una sola intestazione se ne estraggono anche
 * più d'una — la riga della .57 e .58 ne dichiara due.
 *
 * @return list<int>
 */
function betaConSezioneDiLezioni(string $testo): array
{
    $trovate = [];

    foreach (explode("\n", $testo) as $riga) {
        if (! str_starts_with($riga, '### ')) {
            continue;
        }

        if (! preg_match('#lezion|controll|imparat#iu', $riga)) {
            continue;
        }

        if (preg_match_all('#(\d+\.\d+\.\d+-)?beta\.(\d+)#', $riga, $m, PREG_SET_ORDER)) {
            foreach ($m as $menzione) {
                $trovate[] = ($menzione[1] ?? '') . 'beta.' . (int) $menzione[2];
            }
        }
    }

    $trovate = array_values(array_unique($trovate));
    sort($trovate, SORT_NATURAL);

    return $trovate;
}

/** Il ciclo della versione in sviluppo, `1.11.0` per `1.11.0-beta.42`. */
function cicloInSviluppo(): ?string
{
    return preg_match('#^(\d+\.\d+\.\d+)-beta\.#', (string) config('app.version'), $m) ? $m[1] : null;
}

/**
 * La beta in corso (1.11.0-beta.50, guardia delle sezioni omonime): quella di `config/app.php`, o la successiva se il suo verbale
 * è già aperto in `docs/` (vedi «Quale N» in testa). `null` se la versione non è una beta.
 *
 * @param list<string> $verbali i file `piano_esecutivo_beta*.md` presenti, per nome o percorso
 */
function betaInCorso(string $versioneConfig, array $verbali): ?int
{
    if (! preg_match('#-beta\.(\d+)$#', $versioneConfig, $m)) {
        return null;
    }
    $n = (int) $m[1];
    foreach ($verbali as $verbale) {
        // `piano_esecutivo_beta50.md`, e anche le forme con un suffisso come `piano_esecutivo_beta34_b3a.md`.
        if (preg_match('#^piano_esecutivo_beta(\d+)(?:_[^/]*)?\.md$#', basename($verbale), $v) && (int) $v[1] === $n + 1) {
            return $n + 1;
        }
    }

    return $n;
}

/**
 * Le intestazioni (righe che cominciano con da uno a sei `#`, fuori dai blocchi di codice) che nominano `beta.N` senza il ciclo
 * davanti, con il numero di riga. `1.10.0-beta.50` e `1.11.0-beta.50` vanno bene; `beta.50` da solo no; `beta.500` non è la .50.
 *
 * @return list<string>
 */
function intestazioniSenzaCiclo(string $testo, int $n): array
{
    $trovate = [];
    $dentroIlCodice = false;
    foreach (explode("\n", $testo) as $i => $riga) {
        if (str_starts_with(ltrim($riga), '```')) {
            $dentroIlCodice = ! $dentroIlCodice;

            continue;
        }
        if ($dentroIlCodice || ! preg_match('/^#{1,6}\s/', $riga)) {
            continue;
        }
        if (preg_match_all('#(\d+\.\d+\.\d+-)?beta\.(\d+)(?!\d)#', $riga, $m, PREG_SET_ORDER)) {
            foreach ($m as $menzione) {
                if (($menzione[1] ?? '') === '' && (int) $menzione[2] === $n) {
                    $trovate[] = ($i + 1).': '.$riga;

                    break;
                }
            }
        }
    }

    return $trovate;
}

/**
 * I rapporti del sito delle beta della 1.12, per numero di beta: `docs/riferimenti/beta<N>_1_12_lavori/sito/rapporto.md`.
 *
 * @return array<int, string> il testo di ogni rapporto, indicizzato dal numero di beta
 */
function rapportiDelSitoDellaDodici(): array
{
    $rapporti = [];
    foreach (glob(dirname(__DIR__, 3).'/docs/riferimenti/beta*_1_12_lavori/sito/rapporto.md') ?: [] as $file) {
        if (preg_match('#/beta(\d+)_1_12_lavori/#', $file, $m)) {
            $rapporti[(int) $m[1]] = (string) file_get_contents($file);
        }
    }
    ksort($rapporti);

    return $rapporti;
}

/**
 * Il rapporto del sito ha una sezione di lezioni: un titolo (da uno a sei `#`, fuori dai blocchi di codice) che contiene «lezion», senza
 * badare alle maiuscole.
 */
function rapportoHaLezioni(string $rapporto): bool
{
    $dentroIlCodice = false;
    foreach (explode("\n", $rapporto) as $riga) {
        if (str_starts_with(ltrim($riga), '```')) {
            $dentroIlCodice = ! $dentroIlCodice;

            continue;
        }
        if (! $dentroIlCodice && preg_match('/^#{1,6}\s/', $riga) && mb_stripos($riga, 'lezion') !== false) {
            return true;
        }
    }

    return false;
}

/**
 * Lo storico ha, per la beta `$n` della 1.12, un titolo «Le lezioni della Fase 5 della 1.12.0-beta.N»: la versione intera, e il lookahead sulla
 * cifra come in `intestazioneNomina()`, così la .1 non è la .10 e la 1.11.0-beta.9 non è la 1.12.0-beta.9.
 */
function storicoHaLeLezioniDellaFase5(string $storico, int $n): bool
{
    $dentroIlCodice = false;
    foreach (explode("\n", $storico) as $riga) {
        if (str_starts_with(ltrim($riga), '```')) {
            $dentroIlCodice = ! $dentroIlCodice;

            continue;
        }
        if (! $dentroIlCodice && preg_match('/^#{1,6}\s.*Le lezioni della Fase 5 della 1\.12\.0-beta\.'.$n.'(?!\d)/u', $riga)) {
            return true;
        }
    }

    return false;
}

/**
 * Le beta della 1.12 che nel rapporto del sito hanno una sezione di lezioni e nello storico non hanno le lezioni della loro Fase 5.
 *
 * ⚠️ Non vede che le lezioni siano buone, né che ogni lezione abbia la sua casella nel blocco della fase del flusso: solo che il titolo c'è. Non vede
 * una sezione di lezioni scritta nel rapporto con un titolo senza «lezion», né un rapporto che manca. Non vede se la sezione è vuota (un titolo «Nessuna lezione»
 * chiede lo stesso la sezione nello storico), e nello storico le maiuscole contano: «Le lezioni della fase 5» non vale.
 *
 * @param  array<int, string>  $rapporti  il testo del rapporto di ogni beta, indicizzato dal numero di beta
 * @return list<int>
 */
function betaConLezioniDelSitoSenzaLoStorico(array $rapporti, string $storico): array
{
    $mancanti = [];
    foreach ($rapporti as $n => $rapporto) {
        if (rapportoHaLezioni($rapporto) && ! storicoHaLeLezioniDellaFase5($storico, (int) $n)) {
            $mancanti[] = (int) $n;
        }
    }

    return $mancanti;
}

it('trova davvero delle sezioni di lezioni, invece di guardare il vuoto', function () {
    // ⚠️ Senza questo, il giorno che le intestazioni cambiano forma la guardia diventa verde perché
    // non riconosce più niente — la forma di guasto peggiore, perché si presenta come un successo.
    // È la lezione della beta.61: tre guardie scritte nella .60 si svuotavano tutte senza che un
    // test diventasse rosso. Dalla 1.12.0-beta.1 le sezioni stanno nello storico: si contano nei due file.
    $sezioni = betaConSezioneDiLezioni(testoDelleLezioni());

    expect(count($sezioni) > 15)->toBeTrue(
        "Riconosciute solo ".count($sezioni)." sezioni di lezioni: il riconoscitore non funziona più.\n".
        "Il flusso e il suo storico ne hanno una per quasi ogni beta dalla .34 in poi. Se le intestazioni\n".
        "hanno cambiato forma, va aggiornato `betaConSezioneDiLezioni()` — non allentata questa soglia."
    );
})->skip(fn () => ! file_exists(documentoDiProcesso()), 'docs/ è gitignorato: il documento non è su questa macchina');

it('ha la sezione delle lezioni della beta precedente', function () {
    $beta = betaInSviluppo();

    if ($beta === null || $beta <= 1) {
        expect(true)->toBeTrue();

        return;
    }

    $precedente = cicloInSviluppo() . '-beta.' . ($beta - 1);
    $sezioni = betaConSezioneDiLezioni(testoDelleLezioni());

    expect(in_array($precedente, $sezioni, true))->toBeTrue(
        "La versione in sviluppo è la beta.{$beta}, ma né in `docs/flusso_di_lavoro_rilascio.md` né in\n".
        "`docs/flusso_storico_riletture.md` c'è una sezione con le lezioni della {$precedente}, scritta\n".
        "con la versione intera.\n\n".
        "È la **Fase 0.3** del processo, e non è un adempimento: è il passo che tiene vero l'unico\n".
        "documento che tiene in riga tutti gli altri. Si è già perso due volte — aprendo la .58 e\n".
        "poi nella .62 e nella .63 — e tutte e due le volte se ne è accorto qualcuno per caso.\n\n".
        "Da fare adesso, non dopo: rileggere il flusso dall'inizio alla fine, scrivere le lezioni\n".
        "della {$precedente} in fondo allo storico **con il perché e non solo la regola**, dare a ognuna\n".
        "la sua casella nel blocco della fase, e ricontrollare una per una le cifre che il flusso\n".
        "dichiara — non ricordarle.\n\n".
        "Sezioni presenti oggi: ".implode(', ', $sezioni)
    );
})->skip(fn () => ! file_exists(documentoDiProcesso()), 'docs/ è gitignorato: il documento non è su questa macchina');

it('il documento della chiusura ha la sezione della beta precedente', function () {
    $beta = betaInSviluppo();

    if ($beta === null || $beta <= 1) {
        expect(true)->toBeTrue();

        return;
    }

    $precedente = cicloInSviluppo().'-beta.'.($beta - 1);
    $sezioni = betaConSezioneDellaChiusura(file_get_contents(documentoDellaChiusura()));

    expect(in_array($precedente, $sezioni, true))->toBeTrue(
        "La versione in sviluppo è la beta.{$beta}, ma in `docs/chiusura_esercizio_vincoli.md` non c'è una sezione della\n".
        "{$precedente}: il modulo della chiusura leggerebbe un documento senza i suoi vincoli.\n\n".
        "Da fare adesso (è la casella della Fase 2 del flusso): in fondo alla sezione 11, un titolo\n".
        "«### Titolo (dalla {$precedente}, …)» con i vincoli che la beta ha aggiunto. Se non ne ha aggiunti, lo stesso\n".
        "titolo e una riga: «nessuna voce».\n\n".
        "Sezioni presenti oggi: ".implode(', ', $sezioni)
    );
})->skip(fn () => ! file_exists(documentoDellaChiusura()), 'docs/ è gitignorato: il documento non è su questa macchina');

it("l'intestazione di stato nomina la versione in sviluppo", function () {
    $beta = betaInSviluppo();

    if ($beta === null) {
        expect(true)->toBeTrue();

        return;
    }

    // Solo l'intestazione, non tutto il documento: la Fase 3 e le sezioni di lezioni nominano le
    // beta per conto loro, e cercare in tutto il file renderebbe questo controllo sempre verde.
    $testo = file_get_contents(documentoDiProcesso());
    $inizio = strpos($testo, '<!-- verifica-documentazione -->');
    $fine = strpos($testo, '<!-- /verifica-documentazione -->');

    expect($inizio !== false)->toBeTrue('Il documento ha perso i marcatori dell\'intestazione di stato');

    $intestazione = substr($testo, $inizio, $fine - $inizio);
    $versione = (string) config('app.version');

    expect(intestazioneNomina($intestazione, $versione))->toBeTrue(
        "L'intestazione di stato di `docs/flusso_di_lavoro_rilascio.md` non nomina la versione\n".
        "**{$versione}**, che è quella in sviluppo secondo `config/app.php`.\n\n".
        "⚠️ Va scritta **per intero** — `{$versione}`, non `beta.{$beta}` —: questo documento copre\n".
        "due cicli di release, e il solo suffisso non distingue la 1.11 dalla 1.10. È esattamente\n".
        "l'ambiguità che ha reso cieco il controllo precedente, verde per tre giri di fila.\n\n".
        "Nell'intestazione va scritto anche **cosa è cambiato**: quali cifre sono state riverificate\n".
        "e quali erano invecchiate. Su questo documento invecchiano ogni volta, e la conta si rifà."
    );
})->skip(fn () => ! file_exists(documentoDiProcesso()), 'docs/ è gitignorato: il documento non è su questa macchina');

it("il controllo sull'intestazione morde: una versione che somiglia non basta", function () {
    // ⚠️ **Questo è il test che nella stesura precedente non c'era**, ed è il motivo per cui il
    // difetto è vissuto tre giri. Passa dalla **stessa funzione** del test vero — lezione 3 della
    // beta.60: una guardia provata su una copia della sua espressione regolare prova la copia.
    //
    // L'intestazione finta contiene le versioni del ciclo 1.10 che contengono `1.11.0-beta.6`…
    // non come sottostringa, ma riproduce la forma esatta del difetto: una menzione più lunga che
    // comincia con quella cercata.
    $finta = 'riletto su 1.11.0-beta.60 e su 1.11.0-beta.61, poi su 1.10.0-beta.6 chiudendola';

    expect(intestazioneNomina($finta, '1.11.0-beta.6'))->toBeFalse(
        'Il lookahead non morde: `1.11.0-beta.6` sta combaciando dentro `1.11.0-beta.60`, che è '.
        'il difetto per cui questa funzione esiste.'
    );

    // E il controprova: quando la versione c'è davvero, la deve vedere — in tutte le posizioni in
    // cui l'intestazione la scrive, compresa quella in fondo alla frase e quella fra asterischi.
    expect(intestazioneNomina('… Versione all\'apertura: **1.11.0-beta.6**.', '1.11.0-beta.6'))->toBeTrue()
        ->and(intestazioneNomina('aprendo la 1.11.0-beta.6, con le lezioni', '1.11.0-beta.6'))->toBeTrue()
        ->and(intestazioneNomina('chiusa il 30/08 su 1.11.0-beta.6', '1.11.0-beta.6'))->toBeTrue();

    // ⚠️ E il caso che ha prodotto il guasto vero, riprodotto tale e quale: il suffisso nudo del
    // ciclo precedente non deve più valere come menzione della versione in sviluppo.
    expect(intestazioneNomina('riletto su 1.10.0-beta.50 e su 1.10.0-beta.59', '1.11.0-beta.5'))->toBeFalse();
});

it('la guardia morde: una beta senza sezione viene vista', function () {
    // L'autocontrollo passa dalla **stessa funzione** del test vero — è la lezione della beta.60:
    // una guardia provata su una copia prova la copia. Qui si dà in pasto al riconoscitore un
    // documento finto con un buco noto, e si verifica che il buco si veda.
    $finto = <<<'MD'
    ### Le cinque lezioni della beta.90
    testo
    ### Le tre lezioni della beta.92
    testo
    ### Il sito parla al presente, e la beta.91 non è il presente
    testo
    MD;

    $sezioni = betaConSezioneDiLezioni($finto);

    expect($sezioni)->toContain('beta.90')
        ->and($sezioni)->toContain('beta.92')
        // ⚠️ La .91 è nominata, ma da un'intestazione che non è una sezione di lezioni — la forma
        // è quella vera di «### Il sito parla al presente, e la beta non è il presente». Se
        // comparisse, il riconoscitore starebbe accettando qualunque menzione e la guardia sarebbe
        // verde per sempre.
        ->and($sezioni)->not->toContain('beta.91');
});

it('la guardia morde anche fra due cicli: la beta.41 del ciclo prima non vale per la .41 di questo', function () {
    // Il difetto del 03/10/2026, riprodotto tale e quale: aprendo la 1.11.0-beta.42 la sezione cercata era la .41, e c'era —
    // quella della 1.10.0-beta.41. Passa dalla stessa funzione del test vero.
    $finto = <<<'MD'
    ### I due controlli imparati nella 1.10.0-beta.41
    testo
    ### Le lezioni della Fase 5 della beta.41
    testo
    MD;

    expect(betaConSezioneDiLezioni($finto))->toBe(['1.10.0-beta.41', 'beta.41'])
        ->and(in_array('1.11.0-beta.41', betaConSezioneDiLezioni($finto), true))->toBeFalse()
        ->and(betaConSezioneDiLezioni("### Le dieci lezioni della 1.11.0-beta.41 — scritte aprendo la .42\n"))->toBe(['1.11.0-beta.41']);
});

it('il comando che misura i documenti non sostituisce questa guardia', function () {
    // Non è un test di cortesia: documenta il **perché** questo file esiste accanto a uno strumento
    // che sembra già coprire la materia. Se un giorno il comando imparasse a segnalare da sé il
    // documento di processo, questa guardia diventerebbe ridondante — e quel giorno lo si scopre
    // da qui, non ricordandoselo.
    Artisan::call('kondomanager:verifica-documentazione');
    $uscita = Artisan::output();

    // La parola «età» sta in ogni uscita (la legenda di ogni cartella, l'ultima riga): non prova niente. Quello che conta è che il primo livello, dove sta
    // il documento di processo, abbia l'età fra le cose che si guardano: la legenda lo dice riga per riga.
    expect(preg_match('/^\s*primo livello\s+\d+\s+intestazione, età, riferimenti, link$/mu', $uscita) === 1)->toBeTrue(
        'Il comando non guarda più l\'età dei documenti del primo livello: verificare se ora presidia da sé il documento di processo.'
    );

    // L'elenco per età mostra i più vecchi in assoluto. Il documento di processo, anche quando è
    // indietro, ha un'età di una o due beta: non ci entra mai. È esattamente questo il buco.
    // Si guarda solo l'elenco per età: dalla Coda 458 il comando legge anche le sottocartelle, e un
    // link o un riferimento rotto che nomina il flusso, in un documento qualunque, compare fra i
    // link rotti senza che il comando abbia imparato a presidiare il documento di processo.
    preg_match_all('/^\s*-?\d+ beta fa\s+(\S+)\s*$/mu', $uscita, $elencoPerEta);

    expect(in_array('flusso_di_lavoro_rilascio.md', $elencoPerEta[1], true))->toBeFalse(
        "Il comando ora nomina da sé il documento di processo nell'elenco predefinito.\n".
        'Se lo fa perché ha imparato a presidiarlo, questa guardia va rivista.'
    );
});

it('nessuna intestazione nomina la beta in corso senza il ciclo: «beta.N» da solo è anche la beta.N della 1.10', function () {
    $n = betaInCorso((string) config('app.version'), glob(dirname(documentoDiProcesso()).'/piano_esecutivo_beta*.md') ?: []);

    if ($n === null) {
        expect(true)->toBeTrue();

        return;
    }

    // Dalla 1.12.0-beta.1 le lezioni stanno nello storico: chi cerca quelle della .N le cerca anche lì.
    $senzaCiclo = [];
    foreach (array_filter([documentoDiProcesso(), documentoDelleLezioni()], 'file_exists') as $documento) {
        foreach (intestazioniSenzaCiclo(file_get_contents($documento), $n) as $riga) {
            $senzaCiclo[] = basename($documento).': '.$riga;
        }
    }

    expect($senzaCiclo)->toBe([],
        "Nel flusso o nel suo storico ci sono intestazioni che scrivono «beta.{$n}» senza il ciclo, e la beta in corso\n".
        "è la {$n}: fino alla .77 ogni numero della 1.11 ha un omonimo nella 1.10, e chi cerca le lezioni della .{$n} trova\n".
        "quelle dell'altro ciclo.\n\n".
        "È la casella «Le sezioni omonime della 1.10 prendono il prefisso adesso» della **Fase 0.1**: ogni riga prende il\n".
        "prefisso del ciclo di cui parla (`1.10.0-`, `1.11.0-` o `1.12.0-`), poi si aggiornano i contatori del riquadro delle omonimie.\n\n".
        "Righe: ".implode(' | ', $senzaCiclo)
    );
})->skip(fn () => ! file_exists(documentoDiProcesso()), 'docs/ è gitignorato: il documento non è su questa macchina');

it('la guardia delle omonime morde: un\'intestazione con «beta.50» da sola si vede, con il ciclo no, e nemmeno la .500 o una riga di codice', function () {
    // Passa dalla **stessa funzione** della guardia vera (lezione 3 della beta.60): il documento finto ha un buco noto.
    $finto = <<<'MD'
    ### Le due lezioni dell'apertura della 1.10.0-beta.50
    testo che nomina la beta.50 nel corpo: il corpo non conta
    ### Le lezioni della beta.50
    ## Fase 0 della 1.11.0-beta.50
    #### Un rimando alla beta.500
    ```bash
    # grep della beta.50 in un blocco di codice
    ```
    ### Le lezioni della beta.49 e della beta.50 — una riga che ne nomina due
    ###### Una casella della beta.50, al sesto livello
    MD;

    // Revisione dei test della Fase 1: la riga al sesto livello prende la mutazione `#{1,6}` → `#{1,3}`, che prima sopravviveva
    // (il documento ha già un'intestazione `####`, alla riga 7814).
    expect(intestazioniSenzaCiclo($finto, 50))->toBe([
        '3: ### Le lezioni della beta.50',
        '9: ### Le lezioni della beta.49 e della beta.50 — una riga che ne nomina due',
        '10: ###### Una casella della beta.50, al sesto livello',
    ])
        // La stessa riga con il ciclo davanti non è un'omonima.
        ->and(intestazioniSenzaCiclo("### Le lezioni della 1.11.0-beta.50\n### I controlli della 1.10.0-beta.50\n", 50))->toBe([]);
});

it('la beta in corso si legge dal verbale aperto: con config ancora alla .49 e il verbale della .50 è la .50; dalla Fase 2, config alla .50, resta la .50', function () {
    $verbali = ['docs/piano_esecutivo_beta34_b3a.md', 'docs/piano_esecutivo_beta49.md', 'docs/piano_esecutivo_beta50.md'];

    // Fase 0–1: `config/app.php` dice ancora la beta chiusa; il verbale della .50 è aperto.
    expect(betaInCorso('1.11.0-beta.49', $verbali))->toBe(50)
        // Dalla Fase 2 alla chiusura: `config` alzato alla .50, il verbale della .51 non c'è ancora.
        ->and(betaInCorso('1.11.0-beta.50', $verbali))->toBe(50)
        // Aperta la .51 (verbale scritto), con `config` ancora alla .50.
        ->and(betaInCorso('1.11.0-beta.50', [...$verbali, 'docs/piano_esecutivo_beta51.md']))->toBe(51)
        // Il verbale con il suffisso conta come gli altri; uno con un numero diverso no.
        ->and(betaInCorso('1.11.0-beta.33', $verbali))->toBe(34)
        ->and(betaInCorso('1.11.0-beta.40', $verbali))->toBe(40)
        // Su una stabile non c'è una beta in corso.
        ->and(betaInCorso('1.11.0', $verbali))->toBeNull();
});

it('trova davvero i rapporti del sito con le lezioni, invece di guardare il vuoto', function () {
    $conLezioni = array_keys(array_filter(rapportiDelSitoDellaDodici(), 'rapportoHaLezioni'));

    expect(count($conLezioni) >= 4)->toBeTrue(
        'Riconosciuti solo '.count($conLezioni)." rapporti del sito con una sezione di lezioni: ne dovrebbero esserci almeno quattro (beta.2, .5, .6, .9).\n".
        'Se i titoli hanno cambiato forma, va aggiornato `rapportoHaLezioni()` — non allentata questa soglia.'
    );
})->skip(fn () => ! file_exists(documentoDelleLezioni()), 'docs/ non è su questa macchina');

it('le lezioni della Fase 5 di ogni rapporto del sito stanno nello storico, con il loro titolo', function () {
    $mancanti = betaConLezioniDelSitoSenzaLoStorico(rapportiDelSitoDellaDodici(), (string) file_get_contents(documentoDelleLezioni()));

    expect($mancanti)->toBe([],
        'Il rapporto del sito di queste beta della 1.12 ha una sezione di lezioni, e lo storico (`docs/flusso_storico_riletture.md`) non ha il titolo '.
        "«Le lezioni della Fase 5 della 1.12.0-beta.N» (la versione intera): beta ".implode(', ', $mancanti).".\n\n".
        'Le lezioni della Fase 5 si scrivono nello storico con il perché, e ognuna ha la sua casella nel blocco della fase: sono la Fase 0.3 della beta dopo.'
    );
})->skip(fn () => ! file_exists(documentoDelleLezioni()), 'docs/ non è su questa macchina');

it('la guardia delle lezioni della Fase 5 morde: un rapporto con le lezioni e lo storico senza il loro titolo si vede', function () {
    // Passa dalle stesse funzioni del test vero: una guardia provata su una copia prova la copia.
    $rapporto = "# Rapporto\n## 7. Il sito\ntesto\n## 8. Lezioni per il flusso\ntesto\n";
    $senzaLezioni = "# Rapporto\n## 7. Il sito\ntesto\n";
    $storico = "### Le lezioni della Fase 5 della 1.12.0-beta.2 — scritte il 14/11/2026\ntesto\n";

    // Il rapporto di una beta con le lezioni e lo storico che non le ha: rosso atteso.
    expect(betaConLezioniDelSitoSenzaLoStorico([7 => $rapporto], $storico))->toBe([7])
        // Quando lo storico le ha, verde; e un rapporto senza lezioni non chiede niente.
        ->and(betaConLezioniDelSitoSenzaLoStorico([2 => $rapporto], $storico))->toBe([])
        ->and(betaConLezioniDelSitoSenzaLoStorico([7 => $senzaLezioni], $storico))->toBe([])
        // Il titolo si cerca nei titoli, non in una riga qualunque, e le maiuscole di «lezion» non contano.
        ->and(rapportoHaLezioni("## LEZIONI per il flusso\n"))->toBeTrue()
        ->and(rapportoHaLezioni("testo con le lezioni imparate\n"))->toBeFalse()
        ->and(rapportoHaLezioni("```\n## Le lezioni\n```\n"))->toBeFalse();
});

it('la guardia delle lezioni della Fase 5 morde anche sulla versione: la .1 non è la .10, e la 1.11.0-beta.9 non è la 1.12.0-beta.9', function () {
    $rapporto = "## 9. Lezioni per il flusso\n";

    // Lo storico ha le lezioni della beta.10: la beta.1 non le ha.
    $storicoDellaDieci = "### Le lezioni della Fase 5 della 1.12.0-beta.10 — scritte il 20/11/2026\n";
    expect(storicoHaLeLezioniDellaFase5($storicoDellaDieci, 10))->toBeTrue()
        ->and(storicoHaLeLezioniDellaFase5($storicoDellaDieci, 1))->toBeFalse()
        ->and(betaConLezioniDelSitoSenzaLoStorico([1 => $rapporto], $storicoDellaDieci))->toBe([1]);

    // Un'altra beta con la stessa cifra, di un altro ciclo: non vale.
    $storicoDelCicloPrima = "### Le lezioni della Fase 5 della 1.11.0-beta.9 — scritte il 03/11/2026\n";
    expect(storicoHaLeLezioniDellaFase5($storicoDelCicloPrima, 9))->toBeFalse()
        ->and(betaConLezioniDelSitoSenzaLoStorico([9 => $rapporto], $storicoDelCicloPrima))->toBe([9])
        // Con la versione intera della 1.12 vale, e solo nei titoli.
        ->and(storicoHaLeLezioniDellaFase5("### Le lezioni della Fase 5 della 1.12.0-beta.9 — scritte il 14/11/2026\n", 9))->toBeTrue()
        ->and(storicoHaLeLezioniDellaFase5("Le lezioni della Fase 5 della 1.12.0-beta.9, nel testo\n", 9))->toBeFalse();
});

it('la guardia delle lezioni della Fase 5 non conta un titolo scritto dentro un blocco di codice dello storico, come nel rapporto', function () {
    $dentro = "```\n### Le lezioni della Fase 5 della 1.12.0-beta.9\n```\n";

    expect(storicoHaLeLezioniDellaFase5($dentro, 9))->toBeFalse()
        ->and(storicoHaLeLezioniDellaFase5($dentro."### Le lezioni della Fase 5 della 1.12.0-beta.9\n", 9))->toBeTrue();
});

it('la guardia della chiusura morde: vale la sezione di questa beta e di questo ciclo, in un titolo e fuori dal codice', function () {
    // Passa dalla **stessa funzione** del test vero (lezione 3 della beta.60). Ogni caso è un documento finto a sé, così un
    // riconoscimento sbagliato si vede sul caso che lo produce.
    $vale = fn (string $testo) => in_array('1.12.0-beta.15', betaConSezioneDellaChiusura($testo), true);

    expect($vale("### Le voci nuove (dalla 1.12.0-beta.15, tappa 1; 24/11/2026)\n"))->toBeTrue()
        // «Nessuna voce» soddisfa la guardia, ed è voluto: dice che la domanda è stata posta.
        ->and($vale("### Nessuna voce (dalla 1.12.0-beta.15: la beta non tocca gli esercizi)\n"))->toBeTrue()
        ->and($vale("## Al secondo livello (dalla 1.12.0-beta.15)\n"))->toBeTrue()
        ->and($vale("###### Al sesto livello (dalla 1.12.0-beta.15)\n"))->toBeTrue()
        // Un altro ciclo con la stessa cifra, e la .150 che comincia con la .15.
        ->and($vale("### Una voce vecchia (dalla 1.11.0-beta.15)\n"))->toBeFalse()
        ->and($vale("### Una voce lontana (dalla 1.12.0-beta.150)\n"))->toBeFalse()
        // Fuori dai titoli e dentro un blocco di codice non conta.
        ->and($vale("```\n### Dentro il codice (dalla 1.12.0-beta.15)\n```\n"))->toBeFalse()
        ->and($vale("Una riga del testo che nomina (dalla 1.12.0-beta.15, tappa 1).\n"))->toBeFalse()
        ->and($vale("- (dalla 1.12.0-beta.15) in un elenco\n"))->toBeFalse()
        // Il primo livello è il titolo del documento, non una sezione.
        ->and($vale("# Il documento (dalla 1.12.0-beta.15)\n"))->toBeFalse()
        // Un titolo che nomina la versione senza «dalla» non è una sezione di vincoli.
        ->and($vale("### Il ripristino della 1.12.0-beta.15\n"))->toBeFalse();

    // Dopo la chiusura di un blocco di codice si torna a contare, e le versioni escono intere, ordinate e senza ripetizioni.
    $testo = "```\n### (dalla 1.12.0-beta.9)\n```\n### B (dalla 1.12.0-beta.10)\n### A (dalla 1.12.0-beta.2)\n### Ancora (dalla 1.12.0-beta.10)\n";
    expect(betaConSezioneDellaChiusura($testo))->toBe(['1.12.0-beta.2', '1.12.0-beta.10']);
});
