<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace Tests\Support\Gestionale;

use Tests\Support\RegistroModifiche\LettoreDelleScritture;

/**
 * Il lettore dei punti che scrivono le registrazioni contabili: `scritture_contabili`, `righe_scritture`, `saldi` (1.13.0-beta.2, tappa 1; progetto
 * dell'apertura, sezione 2, parte 4; scettico del progetto, M5 e basso 11).
 *
 * Legge il testo del codice, istruzione per istruzione (con `LettoreDelleScritture::istruzioni()`), e per ognuna che scrive su una delle tre tabelle dice
 * se passa dagli eventi dei modelli (la guardia sui modelli la vede: `con_eventi`) o no (`senza_eventi`: le operazioni in blocco su una query, `DB::table`,
 * l'SQL scritto a mano, i `…Quietly`, `insert`/`upsert`, ciò che sta dentro `withoutEvents`; ognuna vuole la chiamata esplicita alla guardia).
 *
 * Le forme che riconosce:
 * - i modelli per nome: `ScritturaContabile::create(…)`, `Saldo::where(…)->update(…)`, `RigaScrittura::insert(…)`, `Saldo::find($id)->delete()`;
 * - `DB::table('saldi')…->delete()` e l'SQL a mano che nomina una delle tre tabelle;
 * - le relazioni dei modelli che portano a uno dei tre (lette dai sorgenti di `app/Models`): `$condominio->saldi()->delete()` (in blocco),
 *   `$scrittura->righe()->create(…)` (con gli eventi), `$pagamento->scrittura->update(…)`. Un nome che un altro modello usa per altro (`righe` è anche
 *   di `FatturaPassiva` e di `DelegaF24`) conta solo su una variabile che contiene uno dei tre;
 * - le variabili che contengono uno dei tre: i parametri con il tipo, le assegnazioni da una delle forme qui sopra o da `new`, i `foreach` su di loro, i
 *   parametri delle funzioni passate a `each`/`map` su di loro; su queste `->save()` dopo un'assegnazione, `->update()`, `->delete()`, `->forceDelete()`,
 *   `->restore()`, `->increment()`, `->decrement()`. Una variabile che tiene una query (`$q = Saldo::where(…)`) scrive in blocco;
 * - `$this` nei tre modelli.
 *
 * Che cosa non vede: le catene di chiamate (un metodo che riceve un modello senza tipo e lo salva); le variabili riempite da un metodo di un altro file; le
 * proprietà di una classe (`$this->saldo->save()` fuori dai modelli); una scrittura costruita in un modo che le espressioni non riconoscono.
 */
final class LettoreDeiPuntiCheScrivono
{
    public const CON_EVENTI = 'con_eventi';

    public const SENZA_EVENTI = 'senza_eventi';

    /** I tre modelli sotto la guardia e le loro tabelle. */
    public const MODELLI = ['ScritturaContabile' => 'scritture_contabili', 'RigaScrittura' => 'righe_scritture', 'Saldo' => 'saldi'];

    /** I file dei tre modelli: lì `$this` è uno di loro. */
    private const FILE_DEI_MODELLI = ['app/Models/Gestionale/ScritturaContabile.php', 'app/Models/Gestionale/RigaScrittura.php', 'app/Models/Saldo.php'];

    /** Su un'istanza, con gli eventi. */
    private const ISTANZA_CON = 'save|saveOrFail|update|updateOrFail|delete|deleteOrFail|forceDelete|restore|increment|decrement|incrementEach|decrementEach|push|touch';

    /** Su un'istanza, senza gli eventi. */
    private const ISTANZA_SENZA = 'saveQuietly|updateQuietly|deleteQuietly|forceDeleteQuietly|restoreQuietly|incrementQuietly|decrementQuietly|touchQuietly';

    /** Su una query, una relazione o il modello: creano o cancellano modelli uno per uno, con gli eventi. */
    private const CREANO_CON = 'create|createMany|forceCreate|firstOrCreate|updateOrCreate|createOrFirst|save|saveMany|destroy';

    /** Su una query, una relazione o il modello: scrivono senza gli eventi. */
    private const QUERY_SENZA = 'update|delete|forceDelete|restore|increment|decrement|incrementEach|decrementEach|insert|insertGetId|insertOrIgnore|insertUsing|upsert|updateOrInsert|truncate|createQuietly|forceCreateQuietly|createManyQuietly|saveQuietly|saveManyQuietly|withoutEvents';

    /** Chiamate che portano i modelli in memoria: dopo di loro un verbo è sull'istanza (o sulle istanze, con `each`). */
    private const IN_MEMORIA = 'get|first|firstOrFail|firstOrNew|find|findOrFail|findOrNew|findMany|sole|each|cursor|lazy|lazyById|chunk|chunkById|map|all|fresh|refresh|replicate|firstWhere|last|make|newModelInstance|hydrate|filter|reject|values|keyBy|sortBy|sortByDesc|unique';

    /** Le ultime chiamate che non lasciano una query in mano: un'istanza, una collezione o un valore. */
    private const NON_QUERY = 'count|exists|doesntExist|sum|value|pluck|max|min|avg|toArray|toBase|implode|groupBy|isEmpty|isNotEmpty|load|loadMissing';

    private readonly LettoreDelleScritture $istruzioni;

    /**
     * @param array<string, string> $relazioni nome della relazione => tabella di uno dei tre modelli
     * @param list<string> $ambigue i nomi che un altro modello usa per una relazione verso un modello diverso
     */
    public function __construct(private readonly array $relazioni, private readonly array $ambigue = [])
    {
        $this->istruzioni = new LettoreDelleScritture([], []);
    }

    /** Il lettore con le relazioni dei modelli di `app/Models` che portano a uno dei tre. */
    public static function daiModelli(): self
    {
        $relazioni = [];
        $altre = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Models'), \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $sorgente = (string) file_get_contents($file->getPathname());
            preg_match_all('/function\s+(\w+)\s*\(\s*\)[^{;]*\{(.*?)(?=\n\s*(?:public|protected|private)\s+(?:static\s+)?function|\z)/s', $sorgente, $metodi, PREG_SET_ORDER);
            foreach ($metodi as [, $nome, $corpo]) {
                if (! preg_match('/\$this->(?:hasMany|hasOne|belongsTo|belongsToMany|hasManyThrough|hasOneThrough|morphMany|morphOne|morphToMany)\(\s*\\\\?(?:[\w\\\\]*\\\\)?(\w+)::class/', $corpo, $m)) {
                    continue;
                }
                if (isset(self::MODELLI[$m[1]])) {
                    $relazioni[$nome] = self::MODELLI[$m[1]];
                } else {
                    $altre[$nome] = true;
                }
            }
        }
        ksort($relazioni);
        $ambigue = array_values(array_intersect(array_keys($relazioni), array_keys($altre)));
        sort($ambigue);

        return new self($relazioni, $ambigue);
    }

    /** @return array<string, string> */
    public function relazioni(): array
    {
        return $this->relazioni;
    }

    /** @return list<string> */
    public function ambigue(): array
    {
        return $this->ambigue;
    }

    /**
     * I punti che scrivono di un sorgente.
     *
     * @param string $percorso il percorso del file da `base_path()`: nei tre modelli `$this` è uno di loro
     * @return list<array{riga: int, metodo: ?string, via: string, testo: string}>
     */
    public function punti(string $sorgente, string $percorso = ''): array
    {
        $istruzioni = $this->istruzioni->istruzioni($sorgente);
        $variabili = $this->variabili($istruzioni, in_array($percorso, self::FILE_DEI_MODELLI, true), $sorgente);
        $punti = [];
        foreach ($istruzioni as $i) {
            $via = $this->via($i['testo'], $variabili[$i['metodo'] ?? ''] ?? ['istanze' => [], 'query' => []]);
            if ($via === null) {
                continue;
            }
            if ($via === self::CON_EVENTI && preg_match('/\bwithoutEvents\(/', $i['contesto'] . ' ' . $i['testo'])) {
                $via = self::SENZA_EVENTI;
            }
            $punti[] = ['riga' => $i['riga'], 'metodo' => $i['metodo'], 'via' => $via, 'testo' => mb_substr($i['testo'], 0, 160)];
        }

        return $punti;
    }

    /**
     * Le variabili di ogni metodo che contengono uno dei tre modelli (`istanze`) o una query su di loro (`query`).
     *
     * @param list<array{riga: int, metodo: ?string, testo: string}> $istruzioni
     * @return array<string, array{istanze: array<string, true>, query: array<string, true>}>
     */
    private function variabili(array $istruzioni, bool $fileDiUnModello, string $sorgente): array
    {
        $tipo = '/(?:\?|\b)(?:[\w\\\\]*\\\\)?(?:' . implode('|', array_keys(self::MODELLI)) . ')(?:\s*\|\s*null)?\s+&?\$(\w+)/';
        $vuoto = ['istanze' => $fileDiUnModello ? ['this' => true] : [], 'query' => []];
        $perMetodo = [];
        // I parametri con il tipo nella firma dei metodi: la firma non è un'istruzione.
        preg_match_all('/function\s+&?(\w+)\s*\((.*?)\)\s*(?::\s*[?\w\\\\|]+\s*)?\{/s', $sorgente, $firme, PREG_SET_ORDER);
        foreach ($firme as [, $metodo, $parametri]) {
            $perMetodo[$metodo] ??= $vuoto;
            if (preg_match_all($tipo, $parametri, $m)) {
                foreach ($m[1] as $nome) {
                    $perMetodo[$metodo]['istanze'][$nome] = true;
                }
            }
        }
        // Le teste dei `foreach` non sono istruzioni (finiscono con la graffa): si leggono dal sorgente, e il metodo è quello della prima istruzione dopo.
        $cicli = [];
        preg_match_all('/\bforeach\s*\((.*?)\s+as\s+(?:\$\w+\s*=>\s*)?&?\$(\w+)\s*\)\s*[{:]/s', $sorgente, $mm, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
        foreach ($mm as $m) {
            $riga = substr_count(substr($sorgente, 0, $m[0][1]), "\n") + 1;
            foreach ($istruzioni as $i) {
                if ($i['riga'] >= $riga) {
                    $cicli[] = [$i['metodo'] ?? '', $m[1][0], $m[2][0]];
                    break;
                }
            }
        }
        // Due giri: una variabile assegnata più in basso nel metodo vale anche per ciò che la nomina più in alto (un ciclo).
        for ($giro = 0; $giro < 2; $giro++) {
            foreach ($cicli as [$metodo, $espressione, $nome]) {
                $perMetodo[$metodo] ??= $vuoto;
                // La testa di un ciclo si legge intera, argomenti compresi: `foreach ($this->famiglia($scrittura) as $scr)` gira su scritture.
                if ($this->nomina($espressione, $perMetodo[$metodo], true)) {
                    $perMetodo[$metodo]['istanze'][$nome] = true;
                }
            }
            foreach ($istruzioni as $i) {
                $chiave = $i['metodo'] ?? '';
                $perMetodo[$chiave] ??= $vuoto;
                $v = &$perMetodo[$chiave];
                $t = $i['testo'];

                // I parametri con il tipo delle funzioni passate: `fn (Saldo $saldo)`, `function (?ScritturaContabile $s)`.
                if (preg_match_all($tipo, $t, $m)) {
                    foreach ($m[1] as $nome) {
                        $v['istanze'][$nome] = true;
                    }
                }
                // Le funzioni passate a una collezione di uno dei tre (`->each(function ($riga) {`): il parametro è un'istanza.
                if ($this->nomina($t, $v)
                    && preg_match_all('/->(?:each|map|filter|reject|transform|eachById|lazy|chunk|chunkById|lazyById)\(\s*(?:static\s+)?(?:function|fn)\s*\(\s*\$(\w+)/', $t, $m)) {
                    foreach ($m[1] as $nome) {
                        $v['istanze'][$nome] = true;
                    }
                }
                // `$x = <uno dei tre>`: una query se finisce con una chiamata di query, altrimenti un'istanza (o una collezione).
                if (preg_match('/^\$(\w+)\s*=\s*(?!=)(.*);$/s', $t, $m) && $this->nomina($m[2], $v)) {
                    if ($this->eUnaQuery($m[2])) {
                        $v['query'][$m[1]] = true;
                        unset($v['istanze'][$m[1]]);
                    } else {
                        $v['istanze'][$m[1]] = true;
                        unset($v['query'][$m[1]]);
                    }
                }
                unset($v);
            }
        }

        return $perMetodo;
    }

    /**
     * Se un'espressione dà uno dei tre: il modello per nome o con `new`, la tabella, una relazione (una ambigua solo su una variabile che contiene uno
     * dei tre), una variabile che lo contiene. Guarda solo la catena di fuori, non gli argomenti delle chiamate, salvo `$conGliArgomenti`.
     *
     * @param array{istanze: array<string, true>, query: array<string, true>} $v
     */
    private function nomina(string $espressione, array $v, bool $conGliArgomenti = false): bool
    {
        $piatta = $conGliArgomenti ? $espressione : $this->piatta($espressione);
        $modelli = implode('|', array_keys(self::MODELLI));
        $tabelle = implode('|', self::MODELLI);
        if (preg_match('/(?:\bnew\s+|\b)(?:[\w\\\\]*\\\\)?(?:' . $modelli . ')\b\s*(?:::|\()/', $piatta)
            || preg_match('/DB::table\(\s*[\'"](?:' . $tabelle . ')[\'"]/', $espressione)) {
            return true;
        }
        foreach ($this->relazioniNelTesto($piatta, $v) as $ignorata) {
            return true;
        }
        foreach ([...array_keys($v['istanze']), ...array_keys($v['query'])] as $nome) {
            if (preg_match('/\$' . preg_quote($nome, '/') . '\b(?!\s*=[^=>])/', $piatta)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Le relazioni verso uno dei tre nel testo (già piatto): per ognuna la posizione e se è chiamata (`->righe()`) o letta (`->scrittura->`).
     *
     * @param array{istanze: array<string, true>, query: array<string, true>} $v
     * @return list<array{0: int, 1: bool}>
     */
    private function relazioniNelTesto(string $piatta, array $v): array
    {
        if ($this->relazioni === []) {
            return [];
        }
        $trovate = [];
        preg_match_all('/(\$\w+)?\??->(' . implode('|', array_keys($this->relazioni)) . ')\b(\s*\(\))?/', $piatta, $mm, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
        foreach ($mm as $m) {
            $ricevente = isset($m[1]) && $m[1][1] >= 0 && $m[1][0] !== '' ? substr($m[1][0], 1) : null;
            if (in_array($m[2][0], $this->ambigue, true) && ($ricevente === null || ! isset($v['istanze'][$ricevente]))) {
                continue;
            }
            $trovate[] = [$m[0][1] + ($ricevente !== null ? strlen($m[1][0]) : 0), isset($m[3]) && $m[3][0] !== ''];
        }

        return $trovate;
    }

    /** Se l'espressione è una query non ancora eseguita: l'ultima chiamata della catena di fuori non porta i modelli in memoria e non crea niente. */
    private function eUnaQuery(string $espressione): bool
    {
        $piatta = trim($this->piatta($espressione));
        if (preg_match('/\bnew\s+/', $piatta) || ! preg_match_all('/(?:::|\??->)(\w+)\s*\(/', $piatta, $m)) {
            return false;
        }

        return ! preg_match('/^(?:' . self::IN_MEMORIA . '|' . self::CREANO_CON . '|' . self::ISTANZA_CON . '|' . self::NON_QUERY . ')$/', (string) end($m[1]));
    }

    /**
     * Come scrive un'istruzione: `con_eventi`, `senza_eventi`, o `null` se non scrive su una delle tre tabelle. Si legge ogni livello delle parentesi per
     * conto suo (una funzione freccia passata a `map` è un livello), così ogni scrittura si trova una volta sola.
     *
     * @param array{istanze: array<string, true>, query: array<string, true>} $v
     */
    private function via(string $t, array $v): ?string
    {
        $trovate = [];
        $modelli = implode('|', array_keys(self::MODELLI));
        foreach ($this->livelli($this->preparata($t)) as $piatta) {
            // L'SQL scritto a mano e `DB::table` su una delle tre tabelle, già nominati da `preparata()`.
            if (str_contains($piatta, 'SQL_SU_UNA_DELLE_TRE()')) {
                $trovate[] = self::SENZA_EVENTI;
            }
            if (preg_match_all('/TABELLA_DELLE_TRE\(\)/', $piatta, $mm, PREG_OFFSET_CAPTURE)) {
                foreach ($mm[0] as [$testa, $da]) {
                    $trovate[] = $this->dopoLaTesta(substr($piatta, $da + strlen($testa)), 'query');
                }
            }
            // Il modello per nome: Modello::metodo(…)…
            if (preg_match_all('/\b(?:[\w\\\\]*\\\\)?(?:' . $modelli . ')::(\w+)\(\)/', $piatta, $mm, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
                foreach ($mm as $m) {
                    $trovate[] = $this->dopoLaTesta(substr($piatta, $m[0][1] + strlen($m[0][0])), $m[1][0]);
                }
            }
            // `(new Saldo([…]))->save()` in un'istruzione sola: la parentesi di fuori è un livello, `->save()` sta in quello sopra.
            if (preg_match('/^\s*new\s+(?:[\w\\\\]*\\\\)?(?:' . $modelli . ')\b/', $piatta)) {
                $trovate[] = $this->newSalvato($t);
            }
            // Le relazioni: ->righe()…->verbo(  /  ->scrittura->verbo(  /  ->righe->each->verbo(
            foreach ($this->relazioniNelTesto($piatta, $v) as [$da, $chiamata]) {
                $dopo = substr($piatta, $da);
                if ($chiamata) {
                    $trovate[] = $this->dopoLaTesta((string) preg_replace('/^\??->\w+\s*\(\)/', '', $dopo), 'query');
                } elseif (preg_match('/^\??->\w+\??->(?:(?:each|map)->)?(\w+)\(/', $dopo, $m)) {
                    $trovate[] = $this->sullIstanza($m[1]);
                }
            }
            // Le variabili: $saldo->save(), $righe->each->delete(), $q->where(…)->delete().
            if (preg_match_all('/\$(\w+)\??->(?:(?:each|map)->)?(\w+)\(/', $piatta, $mm, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
                foreach ($mm as $m) {
                    $nome = $m[1][0];
                    if (isset($v['istanze'][$nome])) {
                        $trovate[] = $this->sullIstanza($m[2][0]);
                    } elseif (isset($v['query'][$nome])) {
                        $trovate[] = $this->dopoLaTesta(substr($piatta, $m[0][1] + strlen($nome) + 1), 'query');
                    }
                }
            }
        }

        $trovate = array_values(array_filter($trovate));
        if ($trovate === []) {
            return null;
        }

        return in_array(self::SENZA_EVENTI, $trovate, true) ? self::SENZA_EVENTI : self::CON_EVENTI;
    }

    /** `(new Saldo([…]))->save()`: il verbo dopo la parentesi che chiude il `new`. */
    private function newSalvato(string $t): ?string
    {
        $modelli = implode('|', array_keys(self::MODELLI));
        if (! preg_match('/\(\s*new\s+(?:[\w\\\\]*\\\\)?(?:' . $modelli . ')\b/', $t, $m, PREG_OFFSET_CAPTURE)) {
            return null;
        }
        $piatta = $this->piatta(substr($t, $m[0][1]));

        return preg_match('/^\(\)\s*->(\w+)\(/', $piatta, $verbo) ? $this->sullIstanza($verbo[1]) : null;
    }

    /**
     * Il testo con `DB::table('saldi')` e l'SQL a mano su una delle tre tabelle scritti come un nome solo: dopo, le parentesi si possono svuotare senza
     * perdere la tabella.
     */
    private function preparata(string $t): string
    {
        $tabelle = implode('|', self::MODELLI);
        $t = (string) preg_replace('/DB::table\(\s*[\'"](?:' . $tabelle . ')[\'"]\s*\)/', 'TABELLA_DELLE_TRE()', $t);

        return (string) preg_replace_callback('/DB::(?:statement|unprepared|update|delete|insert|affectingStatement)\(\s*([\'"])((?:\\\\.|(?!\1).)*)\1/s',
            fn ($m) => preg_match('/\b(?:update|into|from|table|join)\s+`?(?:' . $tabelle . ')`?\b/i', $m[2]) ? 'SQL_SU_UNA_DELLE_TRE()(' : $m[0], $t);
    }

    /** I livelli delle parentesi di un testo, ognuno piatto: quello di fuori e, uno per uno, il contenuto di ogni coppia di parentesi. @return list<string> */
    private function livelli(string $testo): array
    {
        [$piatta, $dentro] = $this->scomponi($testo);
        $livelli = [$piatta];
        foreach ($dentro as $contenuto) {
            array_push($livelli, ...$this->livelli($contenuto));
        }

        return $livelli;
    }

    private function sullIstanza(string $verbo): ?string
    {
        if (preg_match('/^(?:' . self::ISTANZA_SENZA . ')$/', $verbo)) {
            return self::SENZA_EVENTI;
        }

        return preg_match('/^(?:' . self::ISTANZA_CON . ')$/', $verbo) ? self::CON_EVENTI : null;
    }

    /**
     * Che cosa fa la catena piatta che parte da una testa (il modello con il suo primo metodo, una relazione chiamata, una query in una variabile).
     *
     * @param string $primo il primo metodo chiamato sul modello, o «query» per una relazione, `DB::table` o una variabile
     */
    private function dopoLaTesta(string $catena, string $primo): ?string
    {
        if (preg_match('/^(?:' . self::QUERY_SENZA . '|' . self::ISTANZA_SENZA . ')$/', $primo)) {
            return self::SENZA_EVENTI;
        }
        if (preg_match('/^(?:' . self::CREANO_CON . ')$/', $primo)) {
            return self::CON_EVENTI;
        }
        $inMemoria = preg_match('/^(?:' . self::IN_MEMORIA . ')$/', $primo) === 1;
        // La catena (piatta) finisce alla prima virgola o al primo `;`, a `=>`, a `?` e `:` di un'espressione condizionale, o dove si chiude una parentesi
        // aperta prima della testa.
        $catena = preg_split('/[,;]|=>|\?(?!->)|(?<!:):(?!:)|(?<![(\[{])[)\]}]/', $catena, 2)[0];
        // `->each->delete()`: le chiamate di ordine superiore lavorano sulle istanze.
        $catena = preg_replace('/->(each|map|filter|reject)->/', '->$1()->', $catena);
        if (! preg_match_all('/\??->(\w+)\(/', $catena, $chiamate)) {
            return null;
        }
        foreach ($chiamate[1] as $chiamata) {
            if (preg_match('/^(?:' . self::IN_MEMORIA . ')$/', $chiamata)) {
                $inMemoria = true;
                continue;
            }
            if ($inMemoria) {
                if (($via = $this->sullIstanza($chiamata)) !== null) {
                    return $via;
                }
                continue;
            }
            if (preg_match('/^(?:' . self::QUERY_SENZA . ')$/', $chiamata)) {
                return self::SENZA_EVENTI;
            }
            if (preg_match('/^(?:' . self::CREANO_CON . ')$/', $chiamata)) {
                return self::CON_EVENTI;
            }
        }

        return null;
    }

    /** Il testo con il contenuto delle parentesi tolto (restano le parentesi vuote): la catena di fuori si legge senza gli argomenti. */
    private function piatta(string $testo): string
    {
        return $this->scomponi($testo)[0];
    }

    /**
     * Il testo piatto e il contenuto di ogni coppia di parentesi di fuori. Le stringhe restano, con il loro contenuto, solo fuori dalle parentesi. Una
     * parentesi chiusa senza la sua aperta resta com'è: dice dove finisce la catena.
     *
     * @return array{0: string, 1: list<string>}
     */
    private function scomponi(string $testo): array
    {
        $fuori = '';
        $dentro = [];
        $corrente = '';
        $profondita = 0;
        $virgolette = null;
        $n = strlen($testo);
        for ($k = 0; $k < $n; $k++) {
            $c = $testo[$k];
            if ($virgolette !== null) {
                if ($c === '\\' && $k + 1 < $n) {
                    $c .= $testo[++$k];
                } elseif ($c === $virgolette) {
                    $virgolette = null;
                }
                $profondita === 0 ? $fuori .= $c : $corrente .= $c;
                continue;
            }
            if ($c === '\'' || $c === '"') {
                $virgolette = $c;
                $profondita === 0 ? $fuori .= $c : $corrente .= $c;
                continue;
            }
            if ($c === '(' || $c === '[' || $c === '{') {
                if ($profondita === 0) {
                    $fuori .= $c;
                    $corrente = '';
                } else {
                    $corrente .= $c;
                }
                $profondita++;
                continue;
            }
            if ($c === ')' || $c === ']' || $c === '}') {
                if ($profondita === 0) {
                    $fuori .= $c;
                    continue;
                }
                $profondita--;
                if ($profondita === 0) {
                    $fuori .= $c;
                    $dentro[] = $corrente;
                } else {
                    $corrente .= $c;
                }
                continue;
            }
            $profondita === 0 ? $fuori .= $c : $corrente .= $c;
        }

        return [$fuori, $dentro];
    }
}
