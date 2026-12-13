<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Models\Esercizio;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\ContoTabellaMillesimale;
use App\Models\Gestionale\ContoTabellaRipartizione;
use App\Models\Gestionale\RendicontoVersione;
use App\Models\Immobile;
use App\Models\QuotaTabella;
use App\Models\Tabella;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;

/**
 * I millesimi di un esercizio (1.13.0-beta.3, Coda 956, decisioni 1281–1288): i legami delle voci con le tabelle (coefficiente e percentuali fra
 * proprietario, inquilino e usufruttuario) e i valori delle tabelle, com'erano quando l'esercizio è finito. Il modello è `ImportoDellaVoce`: la regola è
 * una sola, **la fotografia se quella voce o quella tabella c'è, altrimenti i dati di oggi**.
 *
 * Tre tabelle (`fotografie_dei_millesimi`, la testata; `fotografie_dei_valori`; `fotografie_delle_divisioni`). La testata dice «fotografata» anche se è
 * vuota: una voce senza tabelle ha la testata e nessuna divisione. La riga con `gestione_id` diverso da 0 è la fotografia di una stagione e vince sulla
 * riga di tutte quando si legge quella gestione (decisione 1288); le altre gestioni non la vedono.
 *
 * **Si legge una volta per calcolo**: `per()` dà un lettore per un esercizio e una gestione, che legge le testate una volta e poi i legami e i valori
 * di molte voci e tabelle insieme (il consuntivo di un condominio da 3.000 unità costa 14–15 secondi, e non deve crescere in modo visibile). Chi calcola
 * tiene il suo lettore; chi legge una sola volta ne fa uno e basta.
 *
 * Chi scrive: l'apertura del nuovo esercizio (`scatta`), l'importazione, e il cambio dei millesimi (`scattaCioCheManca` per ciò che manca prima del
 * cambio; `riscrivi` per «Anche per il 2026»). `comeSe` dà il calcolo con una fotografia **in memoria**, senza scrivere. Le scritture usano il nome
 * delle tabelle per intero: la guardia del registro legge dal testo su quale tabella si scrive.
 */
final class MillesimiDellEsercizio
{
    public const TESTATE = 'fotografie_dei_millesimi';

    public const VALORI = 'fotografie_dei_valori';

    public const DIVISIONI = 'fotografie_delle_divisioni';

    public const TABELLA = 'tabella';

    public const VOCE = 'voce';

    public const APERTURA = 'apertura';

    public const AGGIORNAMENTO = 'aggiornamento';

    public const IMPORTAZIONE = 'importazione';

    public const CAMBIO = 'cambio';

    public const ANCHE_PER = 'anche_per';

    /**
     * Le fotografie in memoria di `comeSe`: [esercizio][tipo][oggetto] => {gestione, valori|divisioni}. Un elenco in pila: `comeSe` si può annidare, e
     * ogni uscita, anche per un'eccezione, toglie la sua.
     *
     * @var list<array<int, array<string, array<int, array<string, mixed>>>>>
     */
    private static array $provvisorie = [];

    /** @var array<string, array<int, array{id: ?int, provvisoria: ?array}>>|null tipo => oggetto => testata scelta */
    private ?array $testate = null;

    /** @var array<int, list<object>> voce => i suoi legami (la fotografia, o i dati di oggi) */
    private array $legami = [];

    /** @var array<int, array<int, array{valore: mixed, escluso: bool}>> tabella => immobile => la riga, per le tabelle fotografate */
    private array $valori = [];

    private function __construct(private readonly ?int $esercizioId, private readonly int $gestioneId, private readonly bool $propri = false)
    {
    }

    /**
     * Il lettore di un esercizio, per una gestione (la sua riga vince su quella di tutte). Senza esercizio legge solo i dati di oggi.
     *
     * **Un'opera si divide tutta con i millesimi della sua delibera** (Coda 1039, decisione 1300): per una gestione straordinaria, qualunque sia l'esercizio
     * chiesto, si legge quello in cui cade la delibera del primo piano ({@see DeliberaDellOpera::esercizioDeiMillesimi()}). Vale qui, per tutti: le rate di
     * un secondo piano, il conguaglio, i controlli, i fogli. Ciò che nell'anno della delibera era ancora vuoto (una tabella senza millesimi, una voce senza
     * tabelle) si legge nel primo esercizio dopo in cui è compilato ({@see dopoDi()}), lo stesso qualunque sia l'esercizio chiesto: se no un'opera deliberata
     * a dicembre, con la tabella compilata a febbraio, non si dividerebbe, o si dividerebbe ogni anno in un altro modo.
     */
    public static function per(Esercizio|int|null $esercizio, ?int $gestioneId = null): self
    {
        return new self($esercizio instanceof Esercizio ? (int) $esercizio->id : $esercizio, (int) ($gestioneId ?? 0));
    }

    /** Il lettore dei millesimi propri di quell'esercizio anche per un'opera: serve a dire che cosa è cambiato rispetto a quelli della delibera. */
    public static function propri(Esercizio|int|null $esercizio, ?int $gestioneId = null): self
    {
        return new self($esercizio instanceof Esercizio ? (int) $esercizio->id : $esercizio, (int) ($gestioneId ?? 0), true);
    }

    // ─── Le domande ───────────────────────────────────────────────────────────────────────────────────────────────────────────

    /** L'esercizio ha almeno una testata (o una fotografia in memoria): niente da sovrapporre se no. */
    public function haLaFotografia(): bool
    {
        return $this->esercizioId !== null && ($this->testate()[self::TABELLA] !== [] || $this->testate()[self::VOCE] !== []);
    }

    public function haLaVoce(int $voce): bool
    {
        return isset($this->testate()[self::VOCE][$voce]);
    }

    public function haLaTabella(int $tabella): bool
    {
        return isset($this->testate()[self::TABELLA][$tabella]);
    }

    /** La testata c'è per l'oggetto in quell'esercizio, a prescindere dalla gestione (la domanda delle pagine e delle eliminazioni). */
    public static function esiste(Esercizio|int $esercizio, string $tipo, int $oggetto, ?int $gestioneId = null): bool
    {
        $id = $esercizio instanceof Esercizio ? (int) $esercizio->id : $esercizio;
        if (self::fotografiaInMemoria($id, $tipo, $oggetto, $gestioneId ?? 0) !== null) {
            return true;
        }

        return DB::table(self::TESTATE)->where('esercizio_id', $id)->where('tipo', $tipo)->where('oggetto_id', $oggetto)
            ->when($gestioneId !== null, fn ($q) => $q->whereIn('gestione_id', array_unique([0, $gestioneId])))->exists();
    }

    /**
     * «Approvato» (decisione 1281, scettico A4): l'esercizio è chiuso alla scrittura (approvato o bloccato), **oppure** una sua versione del rendiconto è
     * approvata. Oggi l'approvazione è della versione, e l'esercizio resta «terminato». Una funzione sola, che usano anche le tappe dopo.
     */
    public static function approvato(Esercizio $esercizio): bool
    {
        return $esercizio->chiusoAllaScrittura()
            || DB::table('rendiconto_versioni')->where('esercizio_id', $esercizio->id)->where('stato', RendicontoVersione::APPROVATA)->exists();
    }

    // ─── La lettura ───────────────────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * I legami delle voci con le loro tabelle: la fotografia dell'esercizio per le voci che ce l'hanno, i dati di oggi per le altre. Ogni legame ha `id`
     * (quello di `conto_tabella_millesimale`, anche nella fotografia), `conto_id`, `tabella_id`, `coefficiente` e `ripartizioni` (le righe `soggetto` e
     * `percentuale`), nell'ordine dei legami. Una voce senza legami ha l'elenco vuoto. Si legge una volta per voce.
     *
     * @param  list<int>  $voci
     * @return array<int, list<object>>
     */
    public function legami(array $voci): array
    {
        $voci = array_values(array_unique(array_map('intval', $voci)));
        $daLeggere = array_values(array_filter($voci, fn (int $v) => ! array_key_exists($v, $this->legami)));
        if ($daLeggere !== []) {
            $fotografate = [];
            $vive = [];
            foreach ($daLeggere as $v) {
                $t = $this->testate()[self::VOCE][$v] ?? null;
                if ($t === null) {
                    $vive[] = $v;
                } elseif ($t['provvisoria'] !== null) {
                    $this->legami[$v] = $this->comeOggetti($t['provvisoria']['divisioni'], $v);
                } else {
                    $fotografate[(int) $t['id']] = $v;
                }
            }
            if ($fotografate !== []) {
                foreach ($fotografate as $v) {
                    $this->legami[$v] = [];
                }
                foreach (array_chunk(array_keys($fotografate), 500) as $parte) {
                    foreach (DB::table(self::DIVISIONI)->whereIn('fotografia_id', $parte)->orderBy('legame_id')->get() as $d) {
                        $v = $fotografate[(int) $d->fotografia_id];
                        $this->legami[$v][] = $this->comeOggetto($v, (int) $d->legame_id, (int) $d->tabella_id, $d->coefficiente,
                            (array) (is_string($d->ripartizioni) ? json_decode($d->ripartizioni, true) : $d->ripartizioni));
                    }
                }
            }
            if ($vive !== []) {
                foreach (self::legamiDiOggi($vive) as $v => $elenco) {
                    $this->legami[$v] = $this->comeOggetti($elenco, $v);
                }
            }
        }

        return array_intersect_key($this->legami, array_flip($voci));
    }

    /**
     * Le righe delle tabelle: `tabella => immobile => {valore, escluso}`, la fotografia per le tabelle che ce l'hanno, i dati di oggi per le altre.
     *
     * @param  list<int>  $tabelle
     * @return array<int, array<int, array{valore: mixed, escluso: bool}>>
     */
    public function valori(array $tabelle): array
    {
        $tabelle = array_values(array_unique(array_map('intval', $tabelle)));
        $daLeggere = array_values(array_filter($tabelle, fn (int $t) => ! array_key_exists($t, $this->valori)));
        if ($daLeggere !== []) {
            $fotografate = [];
            $vive = [];
            foreach ($daLeggere as $t) {
                $testata = $this->testate()[self::TABELLA][$t] ?? null;
                if ($testata === null) {
                    $vive[] = $t;
                } elseif ($testata['provvisoria'] !== null) {
                    $this->valori[$t] = $testata['provvisoria']['valori'];
                } else {
                    $this->valori[$t] = [];
                    $fotografate[(int) $testata['id']] = $t;
                }
            }
            foreach (array_chunk(array_keys($fotografate), 500) as $parte) {
                foreach (DB::table(self::VALORI)->whereIn('fotografia_id', $parte)->orderBy('id')->get(['fotografia_id', 'immobile_id', 'valore', 'escluso']) as $r) {
                    $this->valori[$fotografate[(int) $r->fotografia_id]][(int) $r->immobile_id] = ['valore' => $r->valore, 'escluso' => (bool) $r->escluso];
                }
            }
            if ($vive !== []) {
                foreach (self::valoriDiOggi($vive) as $t => $righe) {
                    $this->valori[$t] = $righe;
                }
            }
        }

        return array_intersect_key($this->valori, array_flip($tabelle));
    }

    /**
     * Le voci caricate prendono, in memoria, i legami dell'esercizio (`tabelleMillesimali`, con `ripartizioni` e `tabella`), anche le sottovoci caricate, a
     * ogni livello. Solo le voci fotografate; le altre restano com'erano. Il numero `tabelle_millesimali_count`, se la voce lo porta, si allinea. Niente
     * si scrive: i modelli non sono salvabili. Le tabelle sono quelle già caricate sui legami vivi, altrimenti si leggono (una volta).
     *
     * @param  iterable<Conto>  $voci
     */
    public function sovrapponiLeVoci(iterable $voci): void
    {
        if (! $this->haLaFotografia()) {
            return;
        }
        $tutte = [];
        $raccogli = function (iterable $elenco) use (&$raccogli, &$tutte) {
            foreach ($elenco as $voce) {
                if (! $voce instanceof Conto) {
                    continue;
                }
                $tutte[(int) $voce->id][] = $voce;
                if ($voce->relationLoaded('sottoconti')) {
                    $raccogli($voce->sottoconti);
                }
            }
        };
        $raccogli($voci);
        $fotografate = array_values(array_filter(array_keys($tutte), fn (int $id) => $this->haLaVoce($id)));
        if ($fotografate === []) {
            return;
        }
        // Le tabelle già in memoria (stesse istanze, come nel caricamento di prima), poi quelle che mancano.
        $tabelle = [];
        foreach ($tutte as $modelli) {
            foreach ($modelli as $voce) {
                if ($voce->relationLoaded('tabelleMillesimali')) {
                    foreach ($voce->tabelleMillesimali as $ctm) {
                        if ($ctm->relationLoaded('tabella') && $ctm->tabella !== null) {
                            $tabelle[(int) $ctm->tabella_id] ??= $ctm->tabella;
                        }
                    }
                }
            }
        }
        $legami = $this->legami($fotografate);
        $servono = array_values(array_diff(array_unique(array_map(fn (object $l) => (int) $l->tabella_id, array_merge(...array_values($legami) ?: [[]]))), array_keys($tabelle)));
        foreach (array_chunk($servono, 500) as $parte) {
            foreach (Tabella::query()->whereIn('id', $parte)->get() as $t) {
                $tabelle[(int) $t->id] = $t;
            }
        }
        foreach ($fotografate as $voceId) {
            $elenco = new EloquentCollection(array_map(function (object $l) use ($tabelle) {
                $ctm = (new ContoTabellaMillesimale())->forceFill(['id' => $l->id, 'conto_id' => $l->conto_id, 'tabella_id' => $l->tabella_id, 'coefficiente' => $l->coefficiente]);
                $ctm->exists = true;
                $ctm->syncOriginal();
                $ctm->setRelation('tabella', $tabelle[(int) $l->tabella_id] ?? null);
                $ctm->setRelation('ripartizioni', new EloquentCollection(array_map(function (object $r) use ($l) {
                    $rip = (new ContoTabellaRipartizione())->forceFill(['conto_tabella_millesimale_id' => $l->id, 'soggetto' => $r->soggetto, 'percentuale' => $r->percentuale]);
                    $rip->exists = true;
                    $rip->syncOriginal();

                    return $rip;
                }, $l->ripartizioni)));

                return $ctm;
            }, $legami[$voceId] ?? []));
            foreach ($tutte[$voceId] as $voce) {
                $voce->setRelation('tabelleMillesimali', $elenco);
                if (array_key_exists('tabelle_millesimali_count', $voce->getAttributes())) {
                    $voce->setAttribute('tabelle_millesimali_count', $elenco->count());
                    $voce->syncOriginalAttribute('tabelle_millesimali_count');
                }
            }
        }
    }

    /**
     * Le tabelle caricate prendono le loro righe (`quote`): la fotografia per le tabelle che ce l'hanno, la lettura di oggi per le altre che non le hanno
     * ancora. Con `$conLeUnita` ogni riga porta l'unità con i suoi titolari (il piano la legge così; il consuntivo le carica da sé, una volta per tutto
     * il calcolo).
     *
     * @param  iterable<Tabella>  $tabelle
     */
    public function caricaLeQuote(iterable $tabelle, bool $conLeUnita = false): void
    {
        $tutte = [];
        foreach ($tabelle as $t) {
            $tutte[(int) $t->id] = $t;
        }
        if ($tutte === []) {
            return;
        }
        $fotografate = array_filter($tutte, fn (Tabella $t) => $this->haLaTabella((int) $t->id));
        $vive = array_filter($tutte, fn (Tabella $t) => ! isset($fotografate[(int) $t->id]) && ! $t->relationLoaded('quote'));
        if ($vive !== []) {
            (new EloquentCollection(array_values($vive)))->load($conLeUnita ? ['quote.immobile.anagrafiche'] : ['quote']);
        }
        if ($fotografate === []) {
            return;
        }
        // Le righe lette qui servono a costruire le quote e non restano nella cache del lettore: il motore libera le quote voce dopo voce, e tenerle
        // anche qui raddoppierebbe la memoria a 3.000 unità × 30 tabelle.
        $giaLette = array_intersect_key($this->valori, $fotografate);
        $righe = $this->valori(array_keys($fotografate));
        $unita = [];
        if ($conLeUnita) {
            $ids = [];
            foreach ($righe as $perImmobile) {
                foreach (array_keys($perImmobile) as $iid) {
                    $ids[(int) $iid] = true;
                }
            }
            foreach (array_chunk(array_keys($ids), 1000) as $parte) {
                foreach (Immobile::with('anagrafiche')->whereIn('id', $parte)->get() as $i) {
                    $unita[(int) $i->id] = $i;
                }
            }
        }
        foreach ($fotografate as $tid => $tabella) {
            $quote = [];
            foreach ($righe[$tid] ?? [] as $iid => $r) {
                $q = (new QuotaTabella())->forceFill(['tabella_id' => $tid, 'immobile_id' => $iid, 'valore' => $r['valore'], 'escluso' => $r['escluso']]);
                $q->exists = true;
                $q->syncOriginal();
                if ($conLeUnita) {
                    $q->setRelation('immobile', $unita[$iid] ?? null);
                }
                $quote[] = $q;
            }
            $tabella->setRelation('quote', new EloquentCollection($quote));
            if (! isset($giaLette[$tid])) {
                unset($this->valori[$tid]);
            }
        }
    }

    /**
     * Il piano di un esercizio fotografato legge i millesimi di quell'anno (scettico B1): le voci caricate del piano, con le loro sottovoci, prendono i
     * legami della fotografia e le loro tabelle le sue righe, con le unità e i titolari. Come `sovrapponiLeVoci` e `caricaLeQuote` insieme.
     *
     * @param  iterable<Conto>  $voci
     */
    public function sovrapponiAlPiano(iterable $voci): void
    {
        if (! $this->haLaFotografia()) {
            return;
        }
        $this->sovrapponiLeVoci($voci);
        $tabelle = [];
        $raccogli = function (iterable $elenco) use (&$raccogli, &$tabelle) {
            foreach ($elenco as $voce) {
                if (! $voce instanceof Conto) {
                    continue;
                }
                if ($voce->relationLoaded('tabelleMillesimali')) {
                    foreach ($voce->tabelleMillesimali as $ctm) {
                        if ($ctm->tabella !== null) {
                            $tabelle[(int) $ctm->tabella_id] = $ctm->tabella;
                        }
                    }
                }
                if ($voce->relationLoaded('sottoconti')) {
                    $raccogli($voce->sottoconti);
                }
            }
        };
        $raccogli($voci);
        $this->caricaLeQuote(array_values($tabelle), conLeUnita: true);
    }

    /**
     * Quali delle voci date hanno almeno un legame nell'esercizio (la fotografia per le fotografate, `$oggi` per le altre): `voce => true`. Serve a chi
     * decide dove si divide una cifra (`CalcoloQuoteService::lavoriOrdinari`). `$oggi` è l'insieme già letto (voce => true) dei dati di oggi.
     *
     * @param  list<int>  $voci
     * @param  array<int, mixed>  $oggi
     * @return array<int, true>
     */
    public function conTabelle(array $voci, array $oggi): array
    {
        $esito = $oggi;
        $fotografate = array_values(array_filter(array_map('intval', $voci), fn (int $v) => $this->haLaVoce($v)));
        foreach ($this->legami($fotografate) as $v => $elenco) {
            unset($esito[$v]);
            if ($elenco !== []) {
                $esito[$v] = true;
            }
        }

        return $esito;
    }

    // ─── La scrittura ─────────────────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * La fotografia di tutte le tabelle e le voci del condominio, per l'esercizio che finisce (o è appena nato terminato): una testata per ciascuna, con i
     * valori e le divisioni di oggi. Ciò che c'è già non si riscrive. Chi chiama sta dentro la sua transazione. Ritorna le testate scritte.
     */
    public static function scatta(Esercizio $esercizio, string $origine): int
    {
        return self::scattaCioCheManca($esercizio, $origine);
    }

    /**
     * La fotografia di ciò che manca, per le tabelle e le voci date (senza elenco: tutte quelle del condominio). Una testata che c'è non si tocca, per la
     * gestione data (0 = tutte): la fotografia è quella del primo momento. Ritorna le testate scritte.
     *
     * @param  list<int>|null  $tabelle
     * @param  list<int>|null  $voci
     */
    public static function scattaCioCheManca(Esercizio $esercizio, string $origine, ?array $tabelle = null, ?array $voci = null, int $gestioneId = 0): int
    {
        if ($tabelle === null && $voci === null) {
            $tabelle = self::tabelleDelCondominio((int) $esercizio->condominio_id);
            $voci = self::vociDelCondominio((int) $esercizio->condominio_id);
        }
        $tabelle ??= [];
        $voci ??= [];

        return self::scrivi($esercizio, $origine, array_map('intval', $tabelle), array_map('intval', $voci), $gestioneId, false);
    }

    /**
     * Riscrive la fotografia con i dati di oggi: «Anche per il 2026» e la parte di una stagione. Senza gestione (`null`) riscrive la riga di tutte e **toglie**
     * quella di ogni singola stagione per quell'oggetto (la fotografia dell'anno è una); con una gestione riscrive solo la sua riga. Ritorna le testate scritte.
     *
     * @param  list<int>  $tabelle
     * @param  list<int>  $voci
     * @param  list<int>  $ferme  le gestioni che tengono la loro riga, com'è adesso: le opere e le stagioni già conguagliate in un esercizio approvato ({@see conserva()})
     */
    public static function riscrivi(Esercizio $esercizio, string $origine, array $tabelle = [], array $voci = [], ?int $gestioneId = null, array $ferme = []): int
    {
        $tabelle = array_map('intval', $tabelle);
        $voci = array_map('intval', $voci);
        foreach ($ferme as $g) {
            self::conserva($esercizio, (int) $g, $tabelle, $voci);
        }

        return self::scrivi($esercizio, $origine, $tabelle, $voci, $gestioneId ?? 0, true, $gestioneId === null, array_map('intval', $ferme));
    }

    /**
     * La riga di tutte si copia in una della sola gestione, dove non c'è già: ciò che la gestione legge resta quello anche dopo la riscrittura dell'anno.
     *
     * @param  list<int>  $tabelle
     * @param  list<int>  $voci
     */
    private static function conserva(Esercizio $esercizio, int $gestioneId, array $tabelle, array $voci): void
    {
        foreach ([self::TABELLA => [$tabelle, self::VALORI, ['immobile_id', 'valore', 'escluso']],
            self::VOCE => [$voci, self::DIVISIONI, ['tabella_id', 'legame_id', 'coefficiente', 'ripartizioni']]] as $tipo => [$oggetti, $righe, $colonne]) {
            $testate = DB::table(self::TESTATE)->where('esercizio_id', $esercizio->id)->where('tipo', $tipo)->whereIn('oggetto_id', $oggetti)
                ->whereIn('gestione_id', [0, $gestioneId])->get();
            $sue = $testate->where('gestione_id', $gestioneId)->pluck('oggetto_id')->all();
            foreach ($testate->where('gestione_id', 0)->whereNotIn('oggetto_id', $sue) as $t) {
                $nuova = DB::table(self::TESTATE)->insertGetId(['esercizio_id' => $t->esercizio_id, 'tipo' => $t->tipo, 'oggetto_id' => $t->oggetto_id, 'gestione_id' => $gestioneId,
                    'origine' => $t->origine, 'created_at' => now(), 'updated_at' => now()]);
                DB::table($righe)->insertUsing(['fotografia_id', ...$colonne], DB::table($righe)->where('fotografia_id', $t->id)->selectRaw((int) $nuova . ' as fotografia_id')->addSelect($colonne));
            }
        }
    }

    /**
     * Il calcolo con la fotografia **in memoria**, senza scrivere (come `CompetenzaDelPiano::comeSeFosseIn`): per le tabelle e le voci date, l'esercizio
     * legge i dati di oggi come se `riscrivi` li avesse già scritti. I lettori creati dentro `$calcolo` la vedono; quelli creati prima, no. Alla fine,
     * anche se il calcolo lancia un'eccezione, la memoria torna com'era.
     *
     * @param  list<int>  $tabelle
     * @param  list<int>  $voci
     * @param  list<int>  $ferme  le gestioni che tengono la loro riga, come in {@see riscrivi()}
     */
    public static function comeSe(Esercizio|int $esercizio, array $tabelle, array $voci, ?int $gestioneId, callable $calcolo, array $ferme = []): mixed
    {
        $id = $esercizio instanceof Esercizio ? (int) $esercizio->id : $esercizio;
        $g = (int) ($gestioneId ?? 0);
        $fotografia = [];
        foreach (self::valoriDiOggi(array_map('intval', $tabelle)) as $t => $righe) {
            $fotografia[self::TABELLA][$t] = ['gestione' => $g, 'ferme' => $ferme, 'valori' => $righe];
        }
        foreach (self::legamiDiOggi(array_map('intval', $voci)) as $v => $elenco) {
            $fotografia[self::VOCE][$v] = ['gestione' => $g, 'ferme' => $ferme, 'divisioni' => $elenco];
        }
        self::$provvisorie[] = [$id => $fotografia];
        $livello = count(self::$provvisorie);

        try {
            return $calcolo();
        } finally {
            array_splice(self::$provvisorie, $livello - 1);
        }
    }

    /** Le tabelle e le voci di un oggetto tolto (eliminato): la sua testata se ne va con i suoi dati, in ogni esercizio. */
    public static function togli(string $tipo, int $oggetto): void
    {
        $ids = DB::table('fotografie_dei_millesimi')->where('tipo', $tipo)->where('oggetto_id', $oggetto)->pluck('id')->all();
        foreach (array_chunk($ids, 500) as $parte) {
            DB::table('fotografie_dei_valori')->whereIn('fotografia_id', $parte)->delete();
            DB::table('fotografie_delle_divisioni')->whereIn('fotografia_id', $parte)->delete();
            DB::table('fotografie_dei_millesimi')->whereIn('id', $parte)->delete();
        }
    }

    /**
     * I piani che il blocco della voce **non** conta quando cambia la tabella, il coefficiente o le percentuali (scettico B1, sulla strada della decisione
     * 1122 per il solo importo): quelli di un esercizio che non è in corso e ha la fotografia di quella voce. Un piano così legge le tabelle della voce da
     * lì quando si ricalcola, e il cambio non lo tocca. Un piano senza esercizio, o di un esercizio senza la fotografia della voce, conta ancora. Il cambio
     * della voce padre resta bloccato: la gerarchia non è fotografata.
     *
     * @param  list<int>  $pianiIds
     * @return list<int> i piani che non contano
     */
    public static function pianiFuoriDalBlocco(int $voceId, array $pianiIds): array
    {
        if ($pianiIds === []) {
            return [];
        }

        return DB::table('piani_rate')->join('esercizi', 'esercizi.id', '=', 'piani_rate.esercizio_id')
            ->whereIn('piani_rate.id', $pianiIds)->where('esercizi.stato', '!=', Esercizio::IN_CORSO)
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from(self::TESTATE)->whereColumn(self::TESTATE . '.esercizio_id', 'piani_rate.esercizio_id')
                ->where(self::TESTATE . '.tipo', self::VOCE)->where(self::TESTATE . '.oggetto_id', $voceId))
            ->pluck('piani_rate.id')->map(fn ($id) => (int) $id)->all();
    }

    // ─── Le eliminazioni ──────────────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * Il primo esercizio, per data, che non è in corso e dove l'unità ha un millesimo diverso da zero in una tabella fotografata: l'unità eliminata lo
     * porterebbe via (la chiave esterna è a cascata). Null se nessuno. Un valore nullo o zero non trattiene l'unità. Nemmeno la fotografia scritta
     * dall'aggiornamento per un esercizio finito prima che l'unità fosse creata, se in quell'esercizio non c'è nessuna spesa: lì i millesimi sono quelli di oggi,
     * non quelli di allora, e non hanno diviso niente.
     */
    public static function primoEsercizioConLUnita(int $immobileId): ?Esercizio
    {
        $id = DB::table(self::VALORI)->join(self::TESTATE, self::TESTATE . '.id', '=', self::VALORI . '.fotografia_id')
            ->join('esercizi', 'esercizi.id', '=', self::TESTATE . '.esercizio_id')
            ->where(self::VALORI . '.immobile_id', $immobileId)->where(self::VALORI . '.valore', '!=', 0)->whereNotNull(self::VALORI . '.valore')
            ->where('esercizi.stato', '!=', Esercizio::IN_CORSO)
            ->where(fn ($q) => $q->where(self::TESTATE . '.origine', '!=', self::AGGIORNAMENTO)
                ->orWhereDate('esercizi.data_fine', '>=', substr((string) (DB::table('immobili')->where('id', $immobileId)->value('created_at') ?? '1900-01-01'), 0, 10))
                ->orWhereExists(fn ($s) => $s->select(DB::raw(1))->from('righe_scritture')->join('scritture_contabili', 'scritture_contabili.id', '=', 'righe_scritture.scrittura_id')
                    ->whereColumn('scritture_contabili.esercizio_id', 'esercizi.id')->whereNotNull('righe_scritture.voce_spesa_id')))
            ->orderBy('esercizi.data_inizio')->orderBy('esercizi.id')->value('esercizi.id');

        return $id === null ? null : Esercizio::query()->find($id);
    }

    /**
     * Il rifiuto dell'eliminazione dell'unità (decisioni 1139 e 1281): con l'anno approvato, la frase della 1139; con l'anno terminato, la strada.
     * «L'unità «Interno 4» ha millesimi nell'esercizio «Esercizio 2026», approvato, che non cambia più: eliminata, quei millesimi sparirebbero dalle
     * tabelle di quell'anno. Lasciala in elenco.» Null se l'unità si elimina.
     */
    public static function rifiutoDellEliminazioneDellUnita(Immobile $immobile): ?string
    {
        $esercizio = self::primoEsercizioConLUnita((int) $immobile->id);
        if ($esercizio === null) {
            return null;
        }
        if (self::approvato($esercizio)) {
            return 'L\'unità «' . $immobile->nome . '» ha millesimi nell\'esercizio ' . $esercizio->nomeEStato() . ', che non cambia più: '
                . 'eliminata, quei millesimi sparirebbero dalle tabelle di quell\'anno. Lasciala in elenco.';
        }

        return 'L\'unità «' . $immobile->nome . '» ha millesimi nell\'esercizio ' . $esercizio->nomeEStato() . ', diviso con i suoi millesimi: '
            . 'eliminata, quell\'anno si dividerebbe diversamente. Porta a zero i suoi millesimi, anche per quell\'anno, e poi eliminala.';
    }

    /**
     * Il rifiuto dell'eliminazione della tabella: una voce, nella fotografia di un esercizio che non è in corso, la usa ancora (la tabella se ne andrebbe
     * dalla divisione di quell'anno). Null se la tabella si elimina.
     */
    public static function rifiutoDellEliminazioneDellaTabella(Tabella $tabella): ?string
    {
        $riga = DB::table(self::DIVISIONI)->join(self::TESTATE, self::TESTATE . '.id', '=', self::DIVISIONI . '.fotografia_id')
            ->join('esercizi', 'esercizi.id', '=', self::TESTATE . '.esercizio_id')->join('conti', 'conti.id', '=', self::TESTATE . '.oggetto_id')
            ->where(self::DIVISIONI . '.tabella_id', $tabella->id)->where(self::TESTATE . '.tipo', self::VOCE)->where('esercizi.stato', '!=', Esercizio::IN_CORSO)
            ->orderBy('esercizi.data_inizio')->orderBy('esercizi.id')->first(['esercizi.id as esercizio_id', 'conti.nome as voce']);
        if ($riga === null) {
            return null;
        }
        $esercizio = Esercizio::query()->findOrFail((int) $riga->esercizio_id);

        return 'La tabella «' . $tabella->nome . '» è la tabella della voce «' . $riga->voce . '» nell\'esercizio ' . $esercizio->nomeEStato()
            . ', diviso con i suoi millesimi: eliminata, quell\'anno si dividerebbe diversamente. Lasciala nell\'elenco delle tabelle.';
    }

    /**
     * Il rifiuto dell'eliminazione della voce: nella fotografia di un esercizio che non è in corso ha delle tabelle **e** in quell'esercizio ha una spesa
     * nel giornale (la regola della fotografia del preventivo, `ImportoDellaVoce::rifiutoDellEliminazione`). Una voce senza spese si elimina, e la sua
     * fotografia se ne va con lei (`togli`).
     */
    public static function rifiutoDellEliminazioneDellaVoce(Conto $voce): ?string
    {
        $riga = DB::table(self::TESTATE)->join('esercizi', 'esercizi.id', '=', self::TESTATE . '.esercizio_id')
            ->where(self::TESTATE . '.tipo', self::VOCE)->where(self::TESTATE . '.oggetto_id', $voce->id)->where('esercizi.stato', '!=', Esercizio::IN_CORSO)
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from(self::DIVISIONI)->whereColumn(self::DIVISIONI . '.fotografia_id', self::TESTATE . '.id'))
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('righe_scritture')->join('scritture_contabili', 'scritture_contabili.id', '=', 'righe_scritture.scrittura_id')
                ->where('righe_scritture.voce_spesa_id', $voce->id)->whereColumn('scritture_contabili.esercizio_id', 'esercizi.id'))
            ->orderBy('esercizi.data_inizio')->orderBy('esercizi.id')->first(['esercizi.id as esercizio_id']);
        if ($riga === null) {
            return null;
        }
        $esercizio = Esercizio::query()->findOrFail((int) $riga->esercizio_id);

        return 'La voce «' . $voce->nome . '» ha spese nell\'esercizio ' . $esercizio->nomeEStato() . ', diviso con le sue tabelle: eliminata, quelle spese '
            . 'si dividerebbero diversamente. Lasciala nel piano dei conti.';
    }

    // ─── Dentro ───────────────────────────────────────────────────────────────────────────────────────────────────────────────

    /** @return array<string, array<int, array{id: ?int, provvisoria: ?array}>> */
    private function testate(): array
    {
        if ($this->testate !== null) {
            return $this->testate;
        }
        if ($this->esercizioId === null) {
            return $this->testate = [self::TABELLA => [], self::VOCE => []];
        }
        $chieste = $this->testateDi($this->esercizioId);
        $delibera = $this->propri || $this->gestioneId === 0 ? null : DeliberaDellOpera::esercizioDeiMillesimi($this->gestioneId);
        if ($delibera === null || $delibera === $this->esercizioId) {
            return $this->testate = $chieste;
        }
        $sue = [self::TABELLA => [], self::VOCE => []];
        foreach ([$delibera, ...self::dopoDi($delibera, $this->gestioneId)] as $esercizio) {
            $testate = $this->testateDi($esercizio);
            $vuote = self::vuote($testate);
            foreach ([self::TABELLA, self::VOCE] as $tipo) {
                $sue[$tipo] += array_diff_key($testate[$tipo], $vuote[$tipo]);
            }
        }

        return $this->testate = $sue;
    }

    /**
     * Gli esercizi della gestione dopo quello della delibera, non in corso, in ordine: una tabella ancora vuota quell'anno, o nata dopo, si legge dal primo in cui
     * è compilata, e da lì resta la stessa per tutta l'opera. Se non lo è in nessuno valgono i dati di oggi. Con la delibera nell'esercizio in corso non ce
     * ne sono: i suoi millesimi sono quelli di oggi, e la fotografia di un altro anno non li copre.
     *
     * @return list<int>
     */
    public static function dopoDi(int $esercizio, int $gestioneId): array
    {
        $suo = DB::table('esercizi')->where('id', $esercizio)->first(['stato', 'data_inizio']);
        if ($suo === null || $suo->stato === Esercizio::IN_CORSO) {
            return [];
        }

        return DB::table('esercizi')->join('esercizio_gestione as eg', 'eg.esercizio_id', '=', 'esercizi.id')->where('eg.gestione_id', $gestioneId)
            ->where('esercizi.stato', '!=', Esercizio::IN_CORSO)->where('esercizi.data_inizio', '>', $suo->data_inizio)
            ->orderBy('esercizi.data_inizio')->orderBy('esercizi.id')->pluck('esercizi.id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /**
     * Le voci che, nella fotografia degli esercizi dati, usano una delle tabelle.
     *
     * @param  list<int>  $tabelle
     * @param  list<int>  $esercizi
     * @return list<int>
     */
    public static function vociDelleTabelle(array $tabelle, array $esercizi): array
    {
        return DB::table(self::DIVISIONI)->join(self::TESTATE, self::TESTATE . '.id', '=', self::DIVISIONI . '.fotografia_id')->where(self::TESTATE . '.tipo', self::VOCE)
            ->whereIn(self::DIVISIONI . '.tabella_id', $tabelle)->whereIn(self::TESTATE . '.esercizio_id', $esercizi)->distinct()->pluck(self::TESTATE . '.oggetto_id')
            ->map(fn ($id) => (int) $id)->all();
    }

    /** Da quale esercizio il lettore legge la tabella; null, i dati di oggi. */
    public function esercizioDellaTabella(int $tabella): ?int
    {
        return $this->testate()[self::TABELLA][$tabella]['esercizio'] ?? null;
    }

    /** @return array<string, array<int, array{id: ?int, provvisoria: ?array, esercizio: int}>> le testate di un esercizio, per la gestione del lettore */
    private function testateDi(int $esercizio): array
    {
        $testate = [self::TABELLA => [], self::VOCE => []];
        // La riga della gestione vince su quella di tutte: si leggono tutte e due e si sceglie per oggetto.
        $righe = DB::table(self::TESTATE)->where('esercizio_id', $esercizio)->whereIn('gestione_id', array_unique([0, $this->gestioneId]))
            ->get(['id', 'tipo', 'oggetto_id', 'gestione_id']);
        foreach ($righe->sortBy('gestione_id') as $r) {
            $testate[(string) $r->tipo][(int) $r->oggetto_id] = ['id' => (int) $r->id, 'provvisoria' => null, 'esercizio' => $esercizio];
        }
        foreach (self::$provvisorie as $pila) {
            foreach ($pila[$esercizio] ?? [] as $tipo => $perOggetto) {
                foreach ($perOggetto as $oggetto => $dati) {
                    if (($dati['gestione'] === 0 && ! in_array($this->gestioneId, $dati['ferme'] ?? [], true)) || $dati['gestione'] === $this->gestioneId) {
                        $testate[$tipo][$oggetto] = ['id' => null, 'provvisoria' => $dati, 'esercizio' => $esercizio];
                    }
                }
            }
        }

        return $testate;
    }

    /**
     * Le fotografie vuote: una tabella senza nessun millesimo, una voce senza tabelle.
     *
     * @param  array<string, array<int, array{id: ?int, provvisoria: ?array}>>  $testate
     * @return array<string, array<int, true>>
     */
    private static function vuote(array $testate): array
    {
        $vuote = [self::TABELLA => [], self::VOCE => []];
        foreach ([self::TABELLA => [self::VALORI, 'valori'], self::VOCE => [self::DIVISIONI, 'divisioni']] as $tipo => [$righe, $chiave]) {
            $perId = [];
            foreach ($testate[$tipo] as $oggetto => $t) {
                if ($t['id'] !== null) {
                    $perId[$t['id']] = $oggetto;
                } elseif (array_filter($t['provvisoria'][$chiave] ?? [], fn ($r) => $tipo === self::VOCE || (float) ($r['valore'] ?? 0) !== 0.0) === []) {
                    $vuote[$tipo][$oggetto] = true;
                }
            }
            $piene = [];
            foreach (array_chunk(array_keys($perId), 500) as $parte) {
                foreach (DB::table(self::TESTATE)->whereIn('id', $parte)->whereExists(fn ($q) => $q->select(DB::raw(1))->from($righe)->whereColumn($righe . '.fotografia_id', self::TESTATE . '.id')
                    ->when($tipo === self::TABELLA, fn ($v) => $v->whereNotNull($righe . '.valore')->where($righe . '.valore', '!=', 0)))->pluck('id') as $id) {
                    $piene[(int) $id] = true;
                }
            }
            foreach (array_diff_key($perId, $piene) as $oggetto) {
                $vuote[$tipo][$oggetto] = true;
            }
        }

        return $vuote;
    }

    private static function fotografiaInMemoria(int $esercizio, string $tipo, int $oggetto, int $gestione): ?array
    {
        foreach (array_reverse(self::$provvisorie) as $pila) {
            $dati = $pila[$esercizio][$tipo][$oggetto] ?? null;
            if ($dati !== null && ($dati['gestione'] === 0 || $dati['gestione'] === $gestione)) {
                return $dati;
            }
        }

        return null;
    }

    /** @param list<array<string, mixed>> $elenco i legami come li dà `legamiDiOggi` */
    private function comeOggetti(array $elenco, int $voce): array
    {
        return array_map(fn (array $l) => $this->comeOggetto($voce, (int) $l['legame_id'], (int) $l['tabella_id'], $l['coefficiente'], (array) ($l['ripartizioni'] ?? [])), $elenco);
    }

    /** @param list<array{soggetto: string, percentuale: mixed}> $ripartizioni */
    private function comeOggetto(int $voce, int $legame, int $tabella, mixed $coefficiente, array $ripartizioni): object
    {
        return (object) ['id' => $legame, 'conto_id' => $voce, 'tabella_id' => $tabella, 'coefficiente' => $coefficiente,
            'ripartizioni' => array_map(fn ($r) => (object) ['soggetto' => (string) $r['soggetto'], 'percentuale' => $r['percentuale']], array_values($ripartizioni))];
    }

    /**
     * I legami di oggi delle voci, nell'ordine dei legami: voce => [{legame_id, tabella_id, coefficiente, ripartizioni: [{soggetto, percentuale}]}], l'elenco
     * vuoto per una voce senza tabelle.
     *
     * @param  list<int>  $voci
     * @return array<int, list<array<string, mixed>>>
     */
    public static function legamiDiOggi(array $voci): array
    {
        $esito = array_fill_keys($voci, []);
        foreach (array_chunk($voci, 500) as $parte) {
            $legami = DB::table('conto_tabella_millesimale')->whereIn('conto_id', $parte)->orderBy('id')->get(['id', 'conto_id', 'tabella_id', 'coefficiente']);
            $ripartizioni = $legami->isEmpty() ? collect() : DB::table('conto_tabella_ripartizioni')->whereIn('conto_tabella_millesimale_id', $legami->pluck('id')->all())
                ->orderBy('id')->get(['conto_tabella_millesimale_id', 'soggetto', 'percentuale'])->groupBy('conto_tabella_millesimale_id');
            foreach ($legami as $l) {
                $esito[(int) $l->conto_id][] = ['legame_id' => (int) $l->id, 'tabella_id' => (int) $l->tabella_id, 'coefficiente' => $l->coefficiente,
                    'ripartizioni' => ($ripartizioni[$l->id] ?? collect())->map(fn ($r) => ['soggetto' => (string) $r->soggetto, 'percentuale' => $r->percentuale])->values()->all()];
            }
        }

        return $esito;
    }

    /**
     * Le righe di oggi delle tabelle: tabella => immobile => {valore, escluso}.
     *
     * @param  list<int>  $tabelle
     * @return array<int, array<int, array{valore: mixed, escluso: bool}>>
     */
    public static function valoriDiOggi(array $tabelle): array
    {
        $esito = array_fill_keys($tabelle, []);
        foreach (array_chunk($tabelle, 500) as $parte) {
            foreach (DB::table('quote_tabella')->whereIn('tabella_id', $parte)->orderBy('id')->get(['tabella_id', 'immobile_id', 'valore', 'escluso']) as $r) {
                $esito[(int) $r->tabella_id][(int) $r->immobile_id] = ['valore' => $r->valore, 'escluso' => (bool) $r->escluso];
            }
        }

        return $esito;
    }

    /** @return list<int> */
    private static function tabelleDelCondominio(int $condominioId): array
    {
        return DB::table('tabelle')->where('condominio_id', $condominioId)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return list<int> */
    private static function vociDelCondominio(int $condominioId): array
    {
        return DB::table('conti')->join('piani_conti', 'piani_conti.id', '=', 'conti.piano_conto_id')->join('gestioni', 'gestioni.id', '=', 'piani_conti.gestione_id')
            ->where('gestioni.condominio_id', $condominioId)->orderBy('conti.id')->pluck('conti.id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Scrive le testate delle tabelle e delle voci date. Con `$riscrivi` toglie prima la testata che c'è per la gestione (e, con `$ognunaDelleStagioni`, quelle
     * di ogni gestione), altrimenti salta le testate che ci sono. I valori delle tabelle si copiano con un `INSERT … SELECT`; le divisioni, poche, da PHP.
     *
     * @param  list<int>  $tabelle
     * @param  list<int>  $voci
     * @param  list<int>  $ferme  le gestioni la cui riga non si toglie
     */
    private static function scrivi(Esercizio $esercizio, string $origine, array $tabelle, array $voci, int $gestioneId, bool $riscrivi, bool $ognunaDelleStagioni = false, array $ferme = []): int
    {
        $adesso = now();
        $scritte = 0;
        foreach ([self::TABELLA => $tabelle, self::VOCE => $voci] as $tipo => $oggetti) {
            foreach (array_chunk(array_values(array_unique($oggetti)), 500) as $parte) {
                if ($riscrivi) {
                    $vecchie = DB::table('fotografie_dei_millesimi')->where('esercizio_id', $esercizio->id)->where('tipo', $tipo)->whereIn('oggetto_id', $parte)
                        ->when(! $ognunaDelleStagioni, fn ($q) => $q->where('gestione_id', $gestioneId))
                        ->when($ferme !== [], fn ($q) => $q->whereNotIn('gestione_id', $ferme))->pluck('id')->all();
                    DB::table('fotografie_dei_valori')->whereIn('fotografia_id', $vecchie)->delete();
                    DB::table('fotografie_delle_divisioni')->whereIn('fotografia_id', $vecchie)->delete();
                    DB::table('fotografie_dei_millesimi')->whereIn('id', $vecchie)->delete();
                }
                $hanno = DB::table('fotografie_dei_millesimi')->where('esercizio_id', $esercizio->id)->where('tipo', $tipo)->where('gestione_id', $gestioneId)
                    ->whereIn('oggetto_id', $parte)->pluck('oggetto_id')->map(fn ($id) => (int) $id)->flip()->all();
                $mancano = array_values(array_filter($parte, fn (int $id) => ! isset($hanno[$id])));
                if ($mancano === []) {
                    continue;
                }
                DB::table('fotografie_dei_millesimi')->insert(array_map(fn (int $id) => ['esercizio_id' => $esercizio->id, 'tipo' => $tipo, 'oggetto_id' => $id,
                    'gestione_id' => $gestioneId, 'origine' => $origine, 'created_at' => $adesso, 'updated_at' => $adesso], $mancano));
                $scritte += count($mancano);
                $ids = DB::table(self::TESTATE)->where('esercizio_id', $esercizio->id)->where('tipo', $tipo)->where('gestione_id', $gestioneId)->whereIn('oggetto_id', $mancano)
                    ->pluck('id', 'oggetto_id')->all();
                if ($tipo === self::TABELLA) {
                    $sorgente = DB::table('quote_tabella as q')->join('fotografie_dei_millesimi as f', 'f.oggetto_id', '=', 'q.tabella_id')
                        ->where('f.tipo', self::TABELLA)->whereIn('f.id', array_values($ids))->select('f.id', 'q.immobile_id', 'q.valore', 'q.escluso');
                    DB::table('fotografie_dei_valori')->insertUsing(['fotografia_id', 'immobile_id', 'valore', 'escluso'], $sorgente);

                    continue;
                }
                $righe = [];
                foreach (self::legamiDiOggi($mancano) as $voce => $elenco) {
                    foreach ($elenco as $l) {
                        $righe[] = ['fotografia_id' => (int) $ids[$voce], 'tabella_id' => $l['tabella_id'], 'legame_id' => $l['legame_id'], 'coefficiente' => $l['coefficiente'],
                            'ripartizioni' => json_encode($l['ripartizioni'])];
                    }
                }
                foreach (array_chunk($righe, 500) as $pezzo) {
                    DB::table('fotografie_delle_divisioni')->insert($pezzo);
                }
            }
        }

        return $scritte;
    }
}
