<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Helpers\MoneyHelper;
use App\Services\Subentro\FrasiObbligati;

/**
 * Compensare le unità della stessa persona all'apertura (1.13.0-beta.4, Coda 1057; decisioni 1383, 1385, 1387). Un passo del riporto, dopo `doveVanno` e prima di
 * `scritteAMano` ({@see RiportoDellaChiusura::calcola()}): legge le righe del riporto e, per chi l'amministratore ha scelto, sposta il credito di un'unità sul debito di
 * un'altra della stessa persona, con lo stesso ruolo. Di serie non fa niente: ogni unità tiene il suo saldo, come prima.
 *
 * - **«Compensa»**: nella stessa gestione di arrivo. **«Anche fra gestioni»** (la casella): prima la stessa gestione, poi le altre, anche sulla stessa unità
 *   (l'ordine della decisione 30.11).
 * - **La divisione** (1383 (2)): di serie in proporzione ai debiti, con il centesimo di resto ai resti più grandi; le cifre scritte dall'amministratore (`importi`) si
 *   controllano: la somma è quella che si compensa, nessuna unità prende più del suo debito, nessuna cifra sotto zero. Con la casella la somma è una sola, per tutte
 *   le gestioni, e l'ordine lo decide chi scrive le cifre (1387 (2)).
 * - **Lo stesso ruolo** (1383 (3)): proprietario con proprietario, inquilino con inquilino, il ruolo dell'ultimo giorno dell'anno approvato. Chi ha un credito e un
 *   debito solo con due ruoli diversi non compare, e la carta lo dice.
 * - Ogni riga prende `compensato` (+ sul credito, − sul debito: per persona la somma è zero) e `compensato_con`, per le parole. `compensato` entra nel `totale` e
 *   mai nel `conguaglio`, come l'acconto della Coda 1078: il risultato dell'anno e la versione approvata non si muovono.
 *
 * Le scritture le fa {@see ScrittureDiChiusura::delleUnitaCompensate()} con {@see $movimenti}; la carta del passo «Da decidere» legge {@see $persone}.
 */
final class CompensazioneDelleUnita
{
    public const PER_UNITA = 'unita';

    public const COMPENSA = 'compensa';

    public const FRA_GESTIONI = 'anche_fra_gestioni';

    public const SCELTE = [self::PER_UNITA, self::COMPENSA, self::FRA_GESTIONI];

    /**
     * @var list<array<string,mixed>> una voce per persona nella carta: le sue righe, le proposte con le parole, la scelta che vale, le cifre scritte e l'errore
     */
    public array $persone = [];

    /** @var list<array{anagrafica_id:int, nome:string, perche:string}> chi ha un credito e un debito con due ruoli diversi */
    public array $nonCompaiono = [];

    /**
     * @var list<array{anagrafica_id:int, nome:string, da:int, a:int, importo:int, fra:bool}> ogni passaggio di credito: `da` e `a` sono gli indici delle righe del
     *      riporto (credito e debito); `fra` quando le due gestioni di arrivo sono diverse
     */
    public array $movimenti = [];

    /** @var array<int,string> il nome di ogni riga nelle frasi: l'unità, e da dove viene se la stessa unità è due volte nella stessa gestione di arrivo */
    private array $nomi = [];

    /** @var array<int,string> il ruolo di ogni riga (proprietario, inquilino): il credito di un ruolo non paga il debito dell'altro */
    private array $ruoli = [];

    /** @var list<array{anagrafica_id:int, frase:string}> le divisioni scritte che non tornano: il clic si ferma */
    public array $errori = [];

    /** L'anno nuovo come lo dicono le pagine, «2027» o «2026/2027». */
    private string $anno = '';

    /**
     * @param  list<array<string,mixed>>  $righe  le righe del riporto, con la gestione di arrivo; cambiano qui
     * @param  array<string,mixed>  $scelte  le scelte del clic: `compensa` è una lista di `{anagrafica_id, scelta, importi?}`, gli importi già in centesimi
     * @param  callable(int,int):bool  $eraInquilino  persona e unità => inquilino l'ultimo giorno dell'anno approvato
     * @param  callable(int):string  $nomeGestione
     * @param  callable(int):bool  $straordinariaFinita  la gestione d'origine è una straordinaria che finisce con questa chiusura
     * @param  string  $anno  l'anno nuovo come lo dicono le pagine, per le parole
     */
    public static function calcola(array &$righe, array $scelte, callable $eraInquilino, callable $nomeGestione, callable $straordinariaFinita, string $anno): self
    {
        $c = new self;
        $c->anno = $anno;
        foreach ($righe as $i => $r) {
            $righe[$i]['compensato'] = (int) ($r['compensato'] ?? 0);
            $righe[$i]['compensato_con'] = (array) ($r['compensato_con'] ?? []);
        }
        $scelteDi = [];
        foreach ((array) ($scelte['compensa'] ?? []) as $s) {
            if (is_array($s) && isset($s['anagrafica_id'], $s['scelta']) && in_array($s['scelta'], self::SCELTE, true)) {
                $importi = null;
                if (is_array($s['importi'] ?? null)) {
                    $importi = [];
                    foreach ($s['importi'] as $k => $v) {
                        $importi[(string) $k] = (int) $v;
                    }
                }
                $scelteDi[(int) $s['anagrafica_id']] = ['scelta' => (string) $s['scelta'], 'importi' => $importi];
            }
        }

        // Le righe che si possono compensare: con una cifra, una gestione di arrivo e un'unità. Per persona e ruolo.
        $perPersona = [];
        foreach ($righe as $i => $r) {
            if ((int) $r['totale'] === 0 || $r['gestione_di_arrivo'] === null || (int) $r['immobile_id'] === 0) {
                continue;
            }
            $ruolo = $eraInquilino((int) $r['anagrafica_id'], (int) $r['immobile_id']) ? 'inquilino' : 'proprietario';
            $perPersona[(int) $r['anagrafica_id']][$ruolo][] = $i;
        }

        foreach ($perPersona as $aid => $perRuolo) {
            $gruppi = [];
            foreach ($perRuolo as $ruolo => $indici) {
                $crediti = array_filter($indici, fn (int $i) => (int) $righe[$i]['totale'] < 0);
                $debiti = array_filter($indici, fn (int $i) => (int) $righe[$i]['totale'] > 0);
                if ($crediti !== [] && $debiti !== []) {
                    $gruppi[$ruolo] = $indici;
                }
            }
            $nome = (string) $righe[array_values(array_merge(...array_values($perRuolo)))[0]]['nome'];
            if ($gruppi === []) {
                $c->nonCompare($aid, $nome, $perRuolo, $righe);

                continue;
            }
            $c->laPersona($aid, $nome, $gruppi, $righe, $scelteDi[$aid] ?? null, $nomeGestione, $straordinariaFinita);
        }

        return $c;
    }

    /** Le persone con le unità compensate, e quante anche fra gestioni: per il registro delle modifiche. @return array{persone:int, fra:int} */
    public static function quante(array $righe): array
    {
        $persone = [];
        $fra = [];
        foreach ($righe as $r) {
            foreach ((array) ($r['compensato_con'] ?? []) as $x) {
                $persone[(int) $r['anagrafica_id']] = true;
                if ($x['fra'] ?? false) {
                    $fra[(int) $r['anagrafica_id']] = true;
                }
            }
        }

        return ['persone' => count($persone), 'fra' => count($fra)];
    }

    // --- Le parole ---------------------------------------------------------------------------------------------------------------------------

    /**
     * Il nome con la preposizione articolata: «del Box 3», «dell'Appartamento 2», «della Cantina 5», «al Riscaldamento», «nell'Ordinaria». L'articolo si sceglie dalla
     * prima parola (una vocale, la desinenza, poche parole note); quando non si può sapere, per un'unità niente articolo («di Locale 4»), per una gestione «della
     * gestione Scale», che è sempre giusto.
     *
     * @param  string  $preposizione  '' (solo l'articolo), 'di', 'a', 'da', 'in', 'per', 'su'
     */
    public static function con(string $preposizione, string $nome, bool $gestione = false): string
    {
        $articolo = self::articolo($nome);
        if ($articolo === null && $gestione) {
            [$articolo, $nome] = ['la', FrasiObbligati::gestione($nome)];
        }
        if ($articolo === null) {
            return $preposizione === '' ? $nome : $preposizione . ' ' . $nome;
        }
        $forme = [
            '' => ['l' => 'l\'', 'il' => 'il ', 'lo' => 'lo ', 'la' => 'la '],
            'di' => ['l' => 'dell\'', 'il' => 'del ', 'lo' => 'dello ', 'la' => 'della '],
            'a' => ['l' => 'all\'', 'il' => 'al ', 'lo' => 'allo ', 'la' => 'alla '],
            'da' => ['l' => 'dall\'', 'il' => 'dal ', 'lo' => 'dallo ', 'la' => 'dalla '],
            'in' => ['l' => 'nell\'', 'il' => 'nel ', 'lo' => 'nello ', 'la' => 'nella '],
            'per' => ['l' => 'per l\'', 'il' => 'per il ', 'lo' => 'per lo ', 'la' => 'per la '],
            'su' => ['l' => 'sull\'', 'il' => 'sul ', 'lo' => 'sullo ', 'la' => 'sulla '],
        ];

        return $forme[$preposizione][$articolo] . $nome;
    }

    /** L'articolo della prima parola: 'l', 'il', 'lo', 'la', o null se non si può sapere. */
    private static function articolo(string $nome): ?string
    {
        $parola = mb_strtolower((string) preg_replace('/[^\p{L}].*$/u', '', ltrim($nome)));
        if ($parola === '') {
            return null;
        }
        if (in_array($parola, ['box', 'garage', 'posto', 'locale', 'lastrico', 'solaio', 'sottotetto', 'bar', 'parcheggio'], true)) {
            return 'il';
        }
        if (preg_match('/^[aeiouàèéìòù]/u', $parola) === 1) {
            return 'l';
        }
        $finale = mb_substr($parola, -1);
        if ($finale === 'a') {
            return 'la';
        }
        if ($finale === 'o') {
            return preg_match('/^(s[bcdfgklmnpqrstvz]|z|gn|ps|x|y)/u', $parola) === 1 ? 'lo' : 'il';
        }

        return null;
    }

    /** «la gestione Riscaldamento», «l'Ordinaria»: il nome con il suo articolo, maiuscolo se apre la frase. */
    private static function maiuscola(string $s): string
    {
        return mb_strtoupper(mb_substr($s, 0, 1)) . mb_substr($s, 1);
    }

    private static function euro(int $centesimi): string
    {
        return ApprovazioneDellEsercizio::euroConMeno($centesimi);
    }

    /** «A, B e C». @param list<string> $pezzi */
    private static function elenco(array $pezzi): string
    {
        $pezzi = array_values($pezzi);

        return count($pezzi) <= 1 ? (string) ($pezzi[0] ?? '') : implode(', ', array_slice($pezzi, 0, -1)) . ' e ' . $pezzi[count($pezzi) - 1];
    }

    // --- La persona ---------------------------------------------------------------------------------------------------------------------------

    /** @param array<string, list<int>> $perRuolo */
    private function nonCompare(int $aid, string $nome, array $perRuolo, array $righe): void
    {
        $tutte = array_merge(...array_values($perRuolo));
        $haCredito = (bool) array_filter($tutte, fn (int $i) => (int) $righe[$i]['totale'] < 0);
        $haDebito = (bool) array_filter($tutte, fn (int $i) => (int) $righe[$i]['totale'] > 0);
        if (! $haCredito || ! $haDebito || count($perRuolo) < 2) {
            return;
        }
        $pezzi = [];
        foreach (['proprietario' => 'di proprietà', 'inquilino' => 'in affitto'] as $ruolo => $come) {
            $unita = array_values(array_unique(array_map(fn (int $i) => (string) $righe[$i]['unita'], $perRuolo[$ruolo] ?? [])));
            if ($unita !== []) {
                $pezzi[] = self::elenco($unita) . ' ' . $come;
            }
        }
        $this->nonCompaiono[] = ['anagrafica_id' => $aid, 'nome' => $nome, 'perche' => implode(', ', $pezzi)];
    }

    /**
     * @param  array<string, list<int>>  $gruppi  ruolo => indici delle righe, solo i ruoli con un credito e un debito
     * @param  array{scelta:string, importi:?array<string,int>}|null  $scelta
     */
    private function laPersona(int $aid, string $nome, array $gruppi, array &$righe, ?array $scelta, callable $nomeGestione, callable $straordinariaFinita): void
    {
        // I crediti prima, come nella bozza: «Box 3 − € 50,00 · Appartamento 2 € 200,00», «Nel 2027: Box 3 € 0,00, Appartamento 2 € 150,00».
        $tutte = array_merge(...array_values($gruppi));
        $indici = [...array_filter($tutte, fn (int $i) => (int) $righe[$i]['totale'] < 0), ...array_filter($tutte, fn (int $i) => (int) $righe[$i]['totale'] >= 0)];
        foreach ($gruppi as $ruolo => $suoi) {
            foreach ($suoi as $i) {
                $this->ruoli[$i] = (string) $ruolo;
            }
        }
        $chiave = fn (int $i) => (int) $righe[$i]['gestione_di_arrivo'] . '|' . (int) $righe[$i]['immobile_id'] . '|' . (int) $righe[$i]['gestione_id'];
        $prima = array_map(fn (int $i) => (int) $righe[$i]['totale'], array_combine($indici, $indici));
        $nomeArrivo = fn (int $i) => $nomeGestione((int) $righe[$i]['gestione_di_arrivo']);
        // La stessa unità due volte nella stessa gestione di arrivo (il conguaglio di una gestione finita portato nell'ordinaria): la riga che viene
        // dall'altra gestione dice da dove, «Int. 2 dal Riscaldamento 2025».
        foreach ($indici as $i) {
            $doppia = array_filter($indici, fn (int $j) => $j !== $i && (int) $righe[$j]['immobile_id'] === (int) $righe[$i]['immobile_id']
                && (int) $righe[$j]['gestione_di_arrivo'] === (int) $righe[$i]['gestione_di_arrivo']) !== [];
            $this->nomi[$i] = $doppia && (int) $righe[$i]['gestione_id'] !== (int) $righe[$i]['gestione_di_arrivo']
                ? $this->nomeDi($righe, $i) . ' ' . self::con('da', (string) $righe[$i]['gestione'], true) : $this->nomeDi($righe, $i);
        }

        // Le proposte, per ogni ruolo: nella stessa gestione, e anche fra gestioni.
        $proposte = [self::COMPENSA => [], self::FRA_GESTIONI => []];
        $gruppiCampi = [self::COMPENSA => [], self::FRA_GESTIONI => []];
        $haStessa = false;
        $haFra = false;
        foreach ($gruppi as $suoi) {
            [$stessa, $restaCredito, $restaDebito] = $this->stessaGestione($suoi, $prima, $righe);
            foreach ($stessa['gruppi'] as $g) {
                $gruppiCampi[self::COMPENSA][] = $g;
                $haStessa = true;
            }
            $proposte[self::COMPENSA] += $stessa['importi'];
            $fra = $this->fraGestioni($suoi, $prima, $righe, $stessa['importi'], $restaCredito, $restaDebito);
            $proposte[self::FRA_GESTIONI] += $fra['importi'];
            $gruppiCampi[self::FRA_GESTIONI][] = $fra['gruppo'];
            $haFra = $haFra || $fra['cambia'];
        }

        // La scelta che vale. «Compensa» senza coppie nella stessa gestione, o la casella dove non cambia niente, valgono come la scelta che resta.
        $voluta = $scelta['scelta'] ?? self::PER_UNITA;
        $modo = match (true) {
            $voluta === self::FRA_GESTIONI && $haFra => self::FRA_GESTIONI,
            $voluta !== self::PER_UNITA && $haStessa => self::COMPENSA,
            default => self::PER_UNITA,
        };
        // Le cifre si cambiano solo nella stessa gestione: fra gestioni decide l'ordine della 30.11, prima il debito della stessa gestione, poi gli altri in proporzione.
        $scritti = $modo === self::COMPENSA ? ($scelta['importi'] ?? null) : null;
        $errore = null;
        $ricevono = $modo === self::PER_UNITA ? [] : $proposte[$modo];
        // Un gruppo ha i campi se ha più debiti e il credito non li paga tutti: solo allora la divisione si può scegliere. Solo con «Compensa».
        $conCampi = fn (string $m, array $g) => $m === self::COMPENSA && count($g['debiti']) > 1
            && $g['totale'] < (int) array_sum(array_map(fn (int $i) => $prima[$i], $g['debiti']));
        // Le cifre scritte contano solo nei gruppi con i campi: gli altri seguono sempre la proposta, anche se la pagina ne ha copiato le cifre e poi
        // «Vanno nel saldo» le ha cambiate. Cifre scritte per righe che non sono più quelle di adesso (la gestione di arrivo è cambiata, è entrato un
        // debito), o senza più un gruppo con i campi, valgono come non scritte, e torna la proporzione. La pagina fa lo stesso.
        $daiCampi = [];
        foreach ($gruppiCampi[self::COMPENSA] as $g) {
            if ($conCampi(self::COMPENSA, $g)) {
                foreach ($g['debiti'] as $i) {
                    $daiCampi[$i] = $chiave($i);
                }
            }
        }
        if ($scritti !== null) {
            $adesso = array_map($chiave, array_keys($ricevono));
            $lette = array_map('strval', array_keys($scritti));
            sort($adesso);
            sort($lette);
            if ($daiCampi === [] || $adesso !== $lette) {
                $scritti = null;
            }
        }
        $daScritti = null;
        if ($scritti !== null) {
            $daScritti = [];
            foreach ($ricevono as $i => $x) {
                $daScritti[$i] = isset($daiCampi[$i]) ? (int) $scritti[$daiCampi[$i]] : $x;
            }
            $errore = $this->controlla($nome, $daScritti, $prima, $righe, $gruppiCampi[$modo]);
            if ($errore === null) {
                $ricevono = $daScritti;
            } else {
                $this->errori[] = ['anagrafica_id' => $aid, 'frase' => $errore];
            }
        }
        $comeScritto = $scritti !== null && $errore === null && $ricevono !== $proposte[$modo];

        // I passaggi: con un errore niente, e il clic si ferma.
        $flussi = $errore === null && $modo !== self::PER_UNITA ? $this->flussi($indici, $prima, $ricevono, $righe) : [];
        foreach ($flussi as [$da, $a, $importo]) {
            $fra = (int) $righe[$da]['gestione_di_arrivo'] !== (int) $righe[$a]['gestione_di_arrivo'];
            $this->movimenti[] = ['anagrafica_id' => $aid, 'nome' => $nome, 'da' => $da, 'a' => $a, 'importo' => $importo, 'fra' => $fra];
            $righe[$da]['compensato'] += $importo;
            $righe[$da]['totale'] += $importo;
            $righe[$a]['compensato'] -= $importo;
            $righe[$a]['totale'] -= $importo;
            $righe[$da]['compensato_con'][] = ['immobile_id' => (int) $righe[$a]['immobile_id'], 'unita' => (string) $righe[$a]['unita'], 'gestione' => $nomeArrivo($a), 'importo' => $importo, 'fra' => $fra];
            $righe[$a]['compensato_con'][] = ['immobile_id' => (int) $righe[$da]['immobile_id'], 'unita' => (string) $righe[$da]['unita'], 'gestione' => $nomeArrivo($da), 'importo' => -$importo, 'fra' => $fra];
        }

        // La carta: le righe, la casella, la frase sull'art. 1135, le parole di ogni scelta.
        $arrivi = array_values(array_unique(array_map(fn (int $i) => (int) $righe[$i]['gestione_di_arrivo'], $indici)));
        $casella = null;
        $frase1135 = null;
        if ($haFra) {
            // La casella dice solo il credito che passa a un'altra gestione: il credito della stessa gestione del debito lo usa già «Compensa».
            $daCredito = array_values(array_unique(array_map($nomeArrivo, array_filter($indici, fn (int $i) => $prima[$i] < 0))));
            $daDebito = array_values(array_unique(array_map($nomeArrivo, array_filter($indici, fn (int $i) => $prima[$i] > 0))));
            $coppie = [];
            foreach ($daCredito as $x) {
                foreach ($daDebito as $y) {
                    if ($x !== $y) {
                        $coppie[] = [$x, $y];
                    }
                }
            }
            $casella = 'Usa il credito ' . self::elenco(array_map(fn (string $g) => self::con('di', $g, true), array_values(array_unique(array_column($coppie, 0))))) . ' '
                . self::elenco(array_map(fn (string $g) => self::con('per', $g, true), array_values(array_unique(array_column($coppie, 1)))));
            $lavori = array_values(array_unique(array_map(fn (int $i) => (string) $righe[$i]['gestione'], array_filter($indici, fn (int $i) => $prima[$i] < 0
                && (int) $righe[$i]['gestione_di_arrivo'] === (int) $righe[$i]['gestione_id'] && $straordinariaFinita((int) $righe[$i]['gestione_id'])))));
            if ($lavori !== []) {
                $frase1135 = 'Il credito viene ' . self::elenco(array_map(fn (string $g) => self::con('da', $g, true), $lavori)) . ', finit' . (count($lavori) === 1 ? 'a' : 'e')
                    . '. Usalo per un\'altra gestione solo se l\'assemblea non ne ha deciso un altro uso (art. 1135 n. 3 c.c.).';
            }
        }
        $dopo = fn (array $ricevono) => $this->dopo($indici, $prima, $ricevono, $righe);
        $voce = fn (string $m) => ['importi' => $this->perChiave($proposte[$m], $chiave), 'dopo' => $this->perChiave($dopo($proposte[$m]), $chiave),
            'gruppi' => array_values(array_map(fn (array $g) => ['chiavi' => array_map($chiave, $g['debiti']), 'totale' => $g['totale'], 'campi' => $conCampi($m, $g),
                'frase' => $this->fraseDelGruppo($g, $indici, $prima, $righe)], array_filter($gruppiCampi[$m], fn (array $g) => $g['debiti'] !== []))),
            'campi' => (bool) array_filter($gruppiCampi[$m], fn (array $g) => $conCampi($m, $g)),
            'testo' => $this->testo($indici, $prima, $this->flussi($indici, $prima, $proposte[$m], $righe), $righe, $nomeArrivo, false)];
        $this->persone[] = [
            'anagrafica_id' => $aid, 'nome' => $nome, 'ruolo' => array_key_first($gruppi),
            'riassunto' => $this->riassunto($indici, $prima, $righe, $nomeArrivo,
                fn (int $i) => (int) $righe[$i]['gestione_di_arrivo'] === (int) $righe[$i]['gestione_id'] && $straordinariaFinita((int) $righe[$i]['gestione_id'])),
            'righe' => array_values(array_map(fn (int $i) => ['chiave' => $chiave($i), 'immobile_id' => (int) $righe[$i]['immobile_id'], 'unita' => $this->nomeDi($righe, $i),
                'gestione_id' => (int) $righe[$i]['gestione_di_arrivo'], 'gestione' => $nomeArrivo($i), 'importo' => $prima[$i],
                'finita' => (int) $righe[$i]['gestione_di_arrivo'] === (int) $righe[$i]['gestione_id'] && $straordinariaFinita((int) $righe[$i]['gestione_id'])], $indici)),
            'una_gestione' => count($arrivi) === 1,
            'ha_stessa' => $haStessa, 'ha_fra' => $haFra, 'casella' => $casella, 'frase_1135' => $frase1135,
            'proposte' => [
                self::PER_UNITA => ['testo' => $this->testo($indici, $prima, [], $righe, $nomeArrivo, false)],
                self::COMPENSA => $haStessa ? $voce(self::COMPENSA) : null,
                self::FRA_GESTIONI => $haFra ? $voce(self::FRA_GESTIONI) : null,
            ],
            'scelta' => $modo,
            'importi' => $daScritti === null ? null : $this->perChiave($daScritti, $chiave),
            'come_scritto' => $comeScritto,
            'testo' => $errore ?? $this->testo($indici, $prima, $flussi, $righe, $nomeArrivo, $comeScritto),
            'errore' => $errore,
            'conferma' => $flussi === [] ? null : $this->perLaConferma($indici, $prima, $flussi, $righe, $nomeArrivo),
        ];
    }

    /**
     * Nella stessa gestione di arrivo: per ogni gestione con un credito e un debito, la cifra che si compensa (il credito, o i debiti se sono meno) divisa fra i debiti in
     * proporzione. Rende le proposte (indice => centesimi), i gruppi per i campi e ciò che resta.
     *
     * @param  list<int>  $suoi
     * @return array{0: array{importi: array<int,int>, gruppi: list<array{debiti: list<int>, totale:int}>}, 1: array<int,int>, 2: array<int,int>}
     */
    private function stessaGestione(array $suoi, array $prima, array $righe): array
    {
        $perGestione = [];
        foreach ($suoi as $i) {
            $perGestione[(int) $righe[$i]['gestione_di_arrivo']][$prima[$i] < 0 ? 'crediti' : 'debiti'][] = $i;
        }
        $importi = [];
        $gruppi = [];
        $restaCredito = [];
        $restaDebito = [];
        foreach ($perGestione as $g) {
            $crediti = $g['crediti'] ?? [];
            $debiti = $g['debiti'] ?? [];
            $credito = (int) array_sum(array_map(fn (int $i) => -$prima[$i], $crediti));
            $debito = (int) array_sum(array_map(fn (int $i) => $prima[$i], $debiti));
            $totale = $crediti !== [] && $debiti !== [] ? min($credito, $debito) : 0;
            $parti = $totale === 0 ? [] : self::inProporzione($totale, array_combine($debiti, array_map(fn (int $i) => $prima[$i], $debiti)));
            if ($totale > 0) {
                $gruppi[] = ['debiti' => $debiti, 'totale' => $totale];
            }
            foreach ($debiti as $i) {
                if ($totale > 0) {
                    $importi[$i] = $parti[$i] ?? 0;
                }
                $restaDebito[$i] = $prima[$i] - ($parti[$i] ?? 0);
            }
            $resto = $credito - $totale;
            $diCrediti = $resto === 0 || $crediti === [] ? [] : self::inProporzione($resto, array_combine($crediti, array_map(fn (int $i) => -$prima[$i], $crediti)));
            foreach ($crediti as $i) {
                $restaCredito[$i] = $diCrediti[$i] ?? 0;
            }
        }

        return [['importi' => $importi, 'gruppi' => $gruppi], $restaCredito, $restaDebito];
    }

    /**
     * Anche fra gestioni, con l'ordine della 30.11: la proposta della stessa gestione, poi il credito che resta sui debiti che restano, in proporzione. Cambia le
     * cifre solo se resta un credito in una gestione e un debito in un'altra: altrimenti la casella non c'è. Il gruppo dei campi è uno solo, tutti i debiti.
     *
     * @return array{importi: array<int,int>, gruppo: array{debiti: list<int>, totale:int}, cambia: bool}
     */
    private function fraGestioni(array $suoi, array $prima, array $righe, array $stessa, array $restaCredito, array $restaDebito): array
    {
        $credito = (int) array_sum($restaCredito);
        $aperti = array_filter($restaDebito, fn (int $d) => $d > 0);
        $debito = (int) array_sum($aperti);
        $cambia = false;
        foreach (array_keys(array_filter($restaCredito, fn (int $c) => $c > 0)) as $c) {
            foreach (array_keys($aperti) as $d) {
                $cambia = $cambia || (int) $righe[$c]['gestione_di_arrivo'] !== (int) $righe[$d]['gestione_di_arrivo'];
            }
        }
        $importi = $stessa;
        $altro = $cambia ? self::inProporzione(min($credito, $debito), $aperti) : [];
        $debiti = array_values(array_filter($suoi, fn (int $i) => $prima[$i] > 0));
        foreach ($debiti as $i) {
            $importi[$i] = ($stessa[$i] ?? 0) + ($altro[$i] ?? 0);
        }
        $tuttoCredito = (int) array_sum(array_map(fn (int $i) => -$prima[$i], array_filter($suoi, fn (int $i) => $prima[$i] < 0)));
        $tuttoDebito = (int) array_sum(array_map(fn (int $i) => $prima[$i], $debiti));

        return ['importi' => $importi, 'gruppo' => ['debiti' => $debiti, 'totale' => min($tuttoCredito, $tuttoDebito)], 'cambia' => $cambia];
    }

    /**
     * Le cifre scritte dall'amministratore: per ogni gruppo la somma è quella che si compensa, nessuna sotto zero, nessuna più del debito. Rende la frase dell'errore.
     *
     * @param  array<int,int>  $scritti  indice della riga a debito => centesimi
     * @param  list<array{debiti: list<int>, totale:int}>  $gruppi
     */
    private function controlla(string $nome, array $scritti, array $prima, array $righe, array $gruppi): ?string
    {
        foreach ($scritti as $i => $x) {
            if ($x < 0) {
                return 'La cifra ' . self::con('di', $this->nomeDi($righe, $i)) . ' di ' . $nome . ' è sotto zero: scrivi € 0,00 o di più.';
            }
            if ($x > $prima[$i]) {
                return self::maiuscola(self::con('', $this->nomeDi($righe, $i))) . ' di ' . $nome . ' ha ' . MoneyHelper::format($prima[$i]) . ' di debito: non può prendere '
                    . MoneyHelper::format($x) . ' di credito.';
            }
        }
        foreach ($gruppi as $g) {
            $somma = (int) array_sum(array_map(fn (int $i) => $scritti[$i] ?? 0, $g['debiti']));
            if ($somma !== $g['totale']) {
                return 'La divisione del credito di ' . $nome . ' non torna: ' . MoneyHelper::format($somma) . ' su ' . MoneyHelper::format($g['totale']) . '. Correggi le cifre nella carta.';
            }
        }

        return null;
    }

    /**
     * Chi dà a chi: prima nella stessa gestione di arrivo, poi fra gestioni. Ogni credito dà la sua parte in proporzione; i passaggi si fanno in ordine, il primo
     * credito con il primo debito.
     *
     * @param  list<int>  $indici
     * @param  array<int,int>  $ricevono  indice della riga a debito => centesimi che prende
     * @return list<array{0:int, 1:int, 2:int}> [credito, debito, centesimi]
     */
    private function flussi(array $indici, array $prima, array $ricevono, array $righe): array
    {
        // Un ruolo alla volta, come le proposte: il credito da proprietario non paga il debito da inquilino (art. 63 disp. att. c.c.).
        $perRuolo = [];
        foreach ($indici as $i) {
            $perRuolo[$this->ruoli[$i] ?? ''][] = $i;
        }
        $flussi = [];
        foreach ($perRuolo as $suoi) {
            array_push($flussi, ...$this->flussiDiUnRuolo($suoi, $prima, array_intersect_key($ricevono, array_flip($suoi)), $righe));
        }

        return $flussi;
    }

    /**
     * I flussi delle righe di un ruolo: vedi {@see flussi()}.
     *
     * @param  list<int>  $indici
     * @param  array<int,int>  $prima
     * @param  array<int,int>  $ricevono
     * @return list<array{0:int, 1:int, 2:int}>
     */
    private function flussiDiUnRuolo(array $indici, array $prima, array $ricevono, array $righe): array
    {
        $ricevono = array_filter($ricevono, fn (int $x) => $x > 0);
        if ($ricevono === []) {
            return [];
        }
        $crediti = array_values(array_filter($indici, fn (int $i) => $prima[$i] < 0));
        $resta = array_combine($crediti, array_map(fn (int $i) => -$prima[$i], $crediti));
        $flussi = [];
        $daPrendere = $ricevono;
        // Nella stessa gestione.
        foreach (array_unique(array_map(fn (int $i) => (int) $righe[$i]['gestione_di_arrivo'], $indici)) as $g) {
            $suoiCrediti = array_values(array_filter($crediti, fn (int $i) => (int) $righe[$i]['gestione_di_arrivo'] === $g));
            $suoiDebiti = array_values(array_filter(array_keys($daPrendere), fn (int $i) => (int) $righe[$i]['gestione_di_arrivo'] === $g));
            $credito = (int) array_sum(array_map(fn (int $i) => $resta[$i], $suoiCrediti));
            $debito = (int) array_sum(array_map(fn (int $i) => $daPrendere[$i], $suoiDebiti));
            $qui = min($credito, $debito);
            if ($qui <= 0) {
                continue;
            }
            $danno = self::inProporzione($qui, array_combine($suoiCrediti, array_map(fn (int $i) => $resta[$i], $suoiCrediti)));
            $prendono = self::inProporzione($qui, array_combine($suoiDebiti, array_map(fn (int $i) => $daPrendere[$i], $suoiDebiti)));
            foreach (self::accoppia($danno, $prendono) as $f) {
                $flussi[] = $f;
                $resta[$f[0]] -= $f[2];
                $daPrendere[$f[1]] -= $f[2];
            }
        }
        // Fra gestioni: ciò che resta.
        $daPrendere = array_filter($daPrendere, fn (int $x) => $x > 0);
        $fuori = (int) array_sum($daPrendere);
        if ($fuori > 0) {
            $conCredito = array_filter($resta, fn (int $x) => $x > 0);
            $danno = self::inProporzione(min($fuori, (int) array_sum($conCredito)), $conCredito);
            foreach (self::accoppia($danno, $daPrendere) as $f) {
                $flussi[] = $f;
            }
        }

        return $flussi;
    }

    /**
     * Il primo con il primo, finché c'è da dare.
     *
     * @param  array<int,int>  $danno
     * @param  array<int,int>  $prendono
     * @return list<array{0:int, 1:int, 2:int}>
     */
    private static function accoppia(array $danno, array $prendono): array
    {
        $flussi = [];
        $danno = array_filter($danno, fn (int $x) => $x > 0);
        $prendono = array_filter($prendono, fn (int $x) => $x > 0);
        while ($danno !== [] && $prendono !== []) {
            $c = array_key_first($danno);
            $d = array_key_first($prendono);
            $x = min($danno[$c], $prendono[$d]);
            $flussi[] = [$c, $d, $x];
            $danno[$c] -= $x;
            $prendono[$d] -= $x;
            if ($danno[$c] === 0) {
                unset($danno[$c]);
            }
            if ($prendono[$d] === 0) {
                unset($prendono[$d]);
            }
        }

        return $flussi;
    }

    /**
     * Un totale in parti proporzionali ai pesi, in centesimi: il resto va ai resti più grandi, a parità al primo.
     *
     * @param  array<int,int>  $pesi
     * @return array<int,int>
     */
    private static function inProporzione(int $totale, array $pesi): array
    {
        $somma = (int) array_sum($pesi);
        if ($totale <= 0 || $somma <= 0) {
            return array_map(fn () => 0, $pesi);
        }
        $parti = [];
        $resti = [];
        foreach ($pesi as $k => $p) {
            $esatta = intdiv($totale * $p, $somma);
            $parti[$k] = $esatta;
            $resti[$k] = ($totale * $p) % $somma;
        }
        $manca = $totale - (int) array_sum($parti);
        $ordine = array_keys($resti);
        usort($ordine, fn ($a, $b) => [$resti[$b], array_search($a, array_keys($pesi), true)] <=> [$resti[$a], array_search($b, array_keys($pesi), true)]);
        foreach (array_slice($ordine, 0, $manca) as $k) {
            $parti[$k]++;
        }

        return $parti;
    }

    /** Le cifre del nuovo anno, riga per riga, con i passaggi. @return array<int,int> */
    private function dopo(array $indici, array $prima, array $ricevono, array $righe): array
    {
        $dopo = $prima;
        foreach ($this->flussi($indici, $prima, $ricevono, $righe) as [$da, $a, $x]) {
            $dopo[$da] += $x;
            $dopo[$a] -= $x;
        }

        return $dopo;
    }

    /** @param array<int,int> $perIndice @return array<string,int> */
    private function perChiave(array $perIndice, callable $chiave): array
    {
        $esito = [];
        foreach ($perIndice as $i => $x) {
            $esito[$chiave($i)] = $x;
        }

        return $esito;
    }

    /**
     * La riga grigia sotto il nome, i crediti prima: «Ordinaria · Box 3 − € 50,00 · Appartamento 2 € 200,00»; con una riga per gestione «Box 1 − € 60,00 nell'Ordinaria ·
     * Interno 6 € 300,00 sul Tetto, finito».
     *
     * @param  list<int>  $indici
     * @param  callable(int):bool  $finita
     */
    private function riassunto(array $indici, array $prima, array $righe, callable $nomeArrivo, callable $finita): string
    {
        $ordinate = [...array_filter($indici, fn (int $i) => $prima[$i] < 0), ...array_filter($indici, fn (int $i) => $prima[$i] > 0)];
        $perGestione = [];
        foreach ($ordinate as $i) {
            $perGestione[$nomeArrivo($i)][] = $i;
        }
        $pezzo = fn (int $i) => $this->nomeDi($righe, $i) . ' ' . self::euro($prima[$i]);
        $finitaLa = fn (string $g) => ', ' . (self::femminile($g) ? 'finita' : 'finito');
        if (count($perGestione) > 1 && max(array_map('count', $perGestione)) === 1) {
            return implode(' · ', array_map(fn (int $i) => $pezzo($i) . ' ' . self::con($finita($i) ? 'su' : 'in', $nomeArrivo($i), true)
                . ($finita($i) ? $finitaLa($nomeArrivo($i)) : ''), $ordinate));
        }
        $pezzi = [];
        foreach ($perGestione as $g => $suoi) {
            $pezzi[] = $g . (array_filter($suoi, $finita) !== [] ? $finitaLa($g) : '');
            foreach ($suoi as $i) {
                $pezzi[] = $pezzo($i);
            }
        }

        return implode(' · ', $pezzi);
    }

    /** Il nome della riga nelle frasi: vedi {@see $nomi}. */
    private function nomeDi(array $righe, int $i): string
    {
        return $this->nomi[$i] ?? (string) $righe[$i]['unita'];
    }

    /** Il nome è femminile? «la Facciata», «l'Ordinaria»; senza un articolo sicuro, «la gestione …». */
    private static function femminile(string $nome): bool
    {
        $articolo = self::articolo($nome);

        return $articolo === null || $articolo === 'la' || ($articolo === 'l' && preg_match('/a$/iu', (string) preg_replace('/[^\p{L}].*$/u', '', ltrim($nome))) === 1);
    }

    /**
     * Sotto i campi che non tornano: «Le cifre devono fare € 60,00, il credito del Box 3.»; se i debiti sono meno del credito, «… quanto i debiti».
     *
     * @param  array{debiti: list<int>, totale:int}  $g
     * @param  list<int>  $indici
     */
    private function fraseDelGruppo(array $g, array $indici, array $prima, array $righe): string
    {
        $arrivi = array_unique(array_map(fn (int $i) => (int) $righe[$i]['gestione_di_arrivo'], $g['debiti']));
        $crediti = array_values(array_filter($indici, fn (int $i) => $prima[$i] < 0 && (count($arrivi) > 1 || in_array((int) $righe[$i]['gestione_di_arrivo'], $arrivi, true))));
        $credito = (int) array_sum(array_map(fn (int $i) => -$prima[$i], $crediti));
        $quale = $credito === $g['totale'] ? 'il credito ' . self::elenco(array_map(fn (int $i) => self::con('di', $this->nomeDi($righe, $i)), $crediti)) : 'quanto i debiti';

        return 'Le cifre devono fare ' . MoneyHelper::format($g['totale']) . ', ' . $quale . '.';
    }

    /**
     * Le parole sotto la scelta, con i nomi e le cifre veri (la bozza della Coda 1057): che cosa paga chi, e da quanto parte ogni unità nel nuovo anno.
     *
     * @param  list<array{0:int, 1:int, 2:int}>  $flussi
     */
    private function testo(array $indici, array $prima, array $flussi, array $righe, callable $nomeArrivo, bool $comeScritto): string
    {
        $anno = 'Nel ' . $this->annoNuovo($righe, $indici);
        $unaGestione = count(array_unique(array_map(fn (int $i) => (int) $righe[$i]['gestione_di_arrivo'], $indici))) === 1;
        if ($flussi === []) {
            return $anno . ': ' . $this->cifre($indici, $prima, $righe, $nomeArrivo, true) . '. Come oggi.';
        }
        $dopo = $prima;
        foreach ($flussi as [$da, $a, $x]) {
            $dopo[$da] += $x;
            $dopo[$a] -= $x;
        }
        $fra = (bool) array_filter($flussi, fn (array $f) => (int) $righe[$f[0]]['gestione_di_arrivo'] !== (int) $righe[$f[1]]['gestione_di_arrivo']);
        $crediti = array_values(array_unique(array_column($flussi, 0)));
        $debiti = array_values(array_unique(array_column($flussi, 1)));
        $presi = [];
        foreach ($flussi as [, $a, $x]) {
            $presi[$a] = ($presi[$a] ?? 0) + $x;
        }
        $totale = (int) array_sum($presi);
        $unita = fn (int $i) => $this->nomeDi($righe, $i);
        $nella = fn (int $i) => self::con('in', $nomeArrivo($i), true);
        $diCrediti = self::elenco(array_map(fn (int $i) => self::con('di', $unita($i)), $crediti));

        if (! $fra && count(array_unique(array_map(fn (int $i) => (int) $righe[$i]['gestione_di_arrivo'], [...$crediti, ...$debiti]))) === 1) {
            // «nell'Ordinaria» solo se la persona ha unità anche in un'altra gestione; un debito della stessa gestione che non prende niente non conta.
            $altrove = ! $unaGestione;
            if (count($debiti) === 1 && ! $comeScritto) {
                $frase = 'Il credito ' . $diCrediti . ', ' . MoneyHelper::format($totale) . ', paga ' . self::con('', $unita($debiti[0]));
                if ($altrove) {
                    return $frase . ' ' . $nella($debiti[0]) . '. ' . $anno . ': ' . $this->cifre($indici, $dopo, $righe, $nomeArrivo, false) . '.';
                }
                if (count($indici) === 2) {
                    return $frase . '. ' . $anno . ' ' . self::con('', $unita($crediti[0])) . ' parte da ' . self::euro($dopo[$crediti[0]]) . ' e ' . self::con('', $unita($debiti[0]))
                        . ' da ' . self::euro($dopo[$debiti[0]]) . '. Resta scritto nel saldo e nella stampa del riporto.';
                }

                return $frase . '. ' . $anno . ': ' . $this->cifre($indici, $dopo, $righe, $nomeArrivo, false) . '.';
            }
            $come = $comeScritto ? 'come hai scritto tu' : 'in proporzione ai debiti';

            return 'Il credito ' . $diCrediti . ', ' . MoneyHelper::format($totale) . ', paga ' . self::elenco(array_map(fn (int $i) => MoneyHelper::format($presi[$i]) . ' ' . self::con('', $unita($i)), $debiti))
                . ', ' . $come . '. ' . $anno . ': ' . $this->cifre($indici, $dopo, $righe, $nomeArrivo, false) . '.';
        }

        $giornale = $fra ? ' Il giornale dirà che l\'hai scelto tu.' : '';
        $stesse = array_values(array_filter($flussi, fn (array $f) => (int) $righe[$f[0]]['gestione_di_arrivo'] === (int) $righe[$f[1]]['gestione_di_arrivo']));
        $altre = array_values(array_filter($flussi, fn (array $f) => (int) $righe[$f[0]]['gestione_di_arrivo'] !== (int) $righe[$f[1]]['gestione_di_arrivo']));
        if (count($crediti) === 1 && count($debiti) === 1) {
            return 'Il credito ' . $diCrediti . ' ' . $nella($crediti[0]) . ', ' . MoneyHelper::format($totale) . ', paga ' . self::con('', $unita($debiti[0])) . ' ' . $nella($debiti[0]) . '. '
                . $anno . ': ' . $this->cifre($indici, $dopo, $righe, $nomeArrivo, false) . '.' . $giornale;
        }
        $perDebito = function (array $flussi) use ($righe, $unita, $nella): array {
            $somme = [];
            foreach ($flussi as [, $a, $x]) {
                $somme[$a] = ($somme[$a] ?? 0) + $x;
            }

            return array_map(fn (int $a) => MoneyHelper::format($somme[$a]) . ' ' . self::con('a', $unita($a)) . ' ' . $nella($a), array_keys($somme));
        };
        $perGestione = function (array $flussi) use ($righe, $nomeArrivo): array {
            $somme = [];
            foreach ($flussi as [, $a, $x]) {
                $somme[$nomeArrivo($a)] = ($somme[$nomeArrivo($a)] ?? 0) + $x;
            }

            return array_map(fn (string $g) => MoneyHelper::format($somme[$g]) . ' ' . self::con('a', $g, true), array_keys($somme));
        };
        $frase = match (true) {
            $stesse !== [] && $altre !== [] => 'Prima ' . self::elenco($perDebito($stesse)) . ', poi ' . self::elenco($perGestione($altre)) . '.',
            $comeScritto => 'Il credito ' . $diCrediti . ', ' . MoneyHelper::format($totale) . ', paga ' . self::elenco($perDebito($flussi)) . ', come hai scritto tu.',
            default => 'Il credito ' . $diCrediti . ', ' . MoneyHelper::format($totale) . ', paga ' . self::elenco($perDebito($flussi)) . '.',
        };

        return $frase . ' ' . $anno . ': ' . $this->cifre($indici, $dopo, $righe, $nomeArrivo, false) . '.' . $giornale;
    }

    /**
     * «Box 3 − € 50,00, Appartamento 2 € 200,00»; con più gestioni, per gestione: «Ordinaria, Box 3 − € 50,00; Riscaldamento, Appartamento 2 € 200,00», e dopo i
     * passaggi una gestione con una riga sola dice solo la cifra («Ordinaria € 0,00, Riscaldamento € 150,00»).
     */
    private function cifre(array $indici, array $valori, array $righe, callable $nomeArrivo, bool $conUnita): string
    {
        $perGestione = [];
        foreach ($indici as $i) {
            $perGestione[$nomeArrivo($i)][] = $i;
        }
        $pezzo = fn (int $i) => $this->nomeDi($righe, $i) . ' ' . self::euro($valori[$i]);
        if (count($perGestione) === 1) {
            return implode(', ', array_map($pezzo, $indici));
        }
        $piu = (bool) array_filter($perGestione, fn (array $x) => count($x) > 1);
        $pezzi = [];
        foreach ($perGestione as $g => $suoi) {
            $pezzi[] = count($suoi) === 1 && ! $conUnita ? $g . ' ' . self::euro($valori[$suoi[0]]) : $g . ', ' . self::elenco(array_map($pezzo, $suoi));
        }

        return implode($piu || $conUnita ? '; ' : ', ', $pezzi);
    }

    /**
     * La riga del passo «Conferma», sotto «E poi»: «Il credito del Box 3, € 50,00, paga l'Appartamento 2: nel 2027 € 0,00 e € 150,00.»; con più debiti «Il credito del
     * Box 3, € 60,00: € 40,00 all'Appartamento 2 e € 20,00 alla Cantina 5.»
     *
     * @param  list<array{0:int, 1:int, 2:int}>  $flussi
     */
    private function perLaConferma(array $indici, array $prima, array $flussi, array $righe, callable $nomeArrivo): string
    {
        $fra = (bool) array_filter($flussi, fn (array $f) => (int) $righe[$f[0]]['gestione_di_arrivo'] !== (int) $righe[$f[1]]['gestione_di_arrivo']);
        $crediti = array_values(array_unique(array_column($flussi, 0)));
        $presi = [];
        foreach ($flussi as [, $a, $x]) {
            $presi[$a] = ($presi[$a] ?? 0) + $x;
        }
        $dove = fn (int $i) => $fra ? ' ' . self::con('in', $nomeArrivo($i), true) : '';
        $diCrediti = self::elenco(array_map(fn (int $i) => self::con('di', $this->nomeDi($righe, $i)) . $dove($i), $crediti));
        $totale = (int) array_sum($presi);
        if (count($crediti) === 1 && count($presi) === 1) {
            $a = array_key_first($presi);

            return 'Il credito ' . $diCrediti . ', ' . MoneyHelper::format($totale) . ', paga ' . self::con('', $this->nomeDi($righe, $a)) . $dove($a) . ': ' . $this->annoNuovoMinuscolo($righe, $indici)
                . ' ' . self::euro($prima[$crediti[0]] + $totale) . ' e ' . self::euro($prima[$a] - $totale) . '.';
        }

        return 'Il credito ' . $diCrediti . ', ' . MoneyHelper::format($totale) . ': ' . self::elenco(array_map(fn (int $a) => MoneyHelper::format($presi[$a]) . ' ' . self::con('a', $this->nomeDi($righe, $a)) . $dove($a), array_keys($presi))) . '.';
    }

    private function annoNuovo(array $righe, array $indici): string
    {
        return $this->anno;
    }

    private function annoNuovoMinuscolo(array $righe, array $indici): string
    {
        return 'nel ' . $this->anno;
    }
}
