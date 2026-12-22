<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

declare(strict_types=1);

namespace App\Services\Gestionale;

/**
 * I filtri della scheda «Conguaglio»: una o più persone o unità, una gestione, il verso del conguaglio. Li usano la scheda, la stampa per persona,
 * l'archivio dei fogli e l'invio per email, così ciò che si stampa e si manda è ciò che si vede.
 *
 * Nell'indirizzo: `solo=p12,u34` (p = persona, u = unità), `gestione=5` (0 = «da altre gestioni»), `verso=debito|credito`. Un valore che non si
 * riconosce non filtra. Si filtrano le righe di {@see ConguaglioDelRendiconto::righe()}, quindi un numero di un altro condominio non trova niente.
 *
 * Con le persone, le unità o il verso i totali di una gestione e del condominio non sono la somma delle righe mostrate: {@see perRighe()} lo dice, e la
 * scheda e la stampa non li mettono accanto.
 */
final class FiltriDelConguaglio
{
    public const VERSI = ['debito', 'credito'];

    /** Quante scelte si leggono dall'indirizzo: oltre, si usa il verso o la gestione. */
    private const SCELTE_LETTE = 500;

    /** Quanti nomi si scrivono nella frase della stampa; oltre, il loro numero. */
    private const NOMI_IN_FRASE = 8;

    /**
     * @param  array<int,true>  $persone
     * @param  array<int,true>  $unita
     */
    private function __construct(private readonly array $persone, private readonly array $unita, private readonly ?int $gestione, private readonly ?string $verso) {}

    /** @param  array<string,mixed>  $input  la richiesta, o i filtri conservati con un invio */
    public static function da(array $input): self
    {
        $scelte = ['p' => [], 'u' => []];
        $solo = is_string($input['solo'] ?? null) ? array_slice(explode(',', $input['solo']), 0, self::SCELTE_LETTE) : [];
        foreach ($solo as $s) {
            if (preg_match('/^([pu])([1-9]\d{0,17})$/', trim($s), $m) === 1) {
                $scelte[$m[1]][(int) $m[2]] = true;
            }
        }
        $g = $input['gestione'] ?? null;
        $gestione = is_int($g) && $g >= 0 ? $g : (is_string($g) && preg_match('/^\d{1,18}$/', $g) === 1 ? (int) $g : null);
        $verso = in_array($input['verso'] ?? null, self::VERSI, true) ? (string) $input['verso'] : null;

        return new self($scelte['p'], $scelte['u'], $gestione, $verso);
    }

    public function attivi(): bool
    {
        return $this->perRighe() || $this->gestione !== null;
    }

    /** Se le righe di una gestione possono non esserci tutte: allora i suoi totali e quelli del condominio non vanno accanto. */
    public function perRighe(): bool
    {
        return $this->persone !== [] || $this->unita !== [] || $this->verso !== null;
    }

    /**
     * La persona scelta quando il filtro è una persona sola e nient'altro: nessuna unità, nessuna gestione, nessun verso. È il filtro con cui la scritta di
     * un saldo riportato porta alla scheda (Coda 1115), e la testa della scheda dice la cifra riportata di quella persona. Null con ogni altro filtro.
     */
    public function solaPersona(): ?int
    {
        return count($this->persone) === 1 && $this->unita === [] && $this->gestione === null && $this->verso === null ? (int) array_key_first($this->persone) : null;
    }

    /** I filtri come stanno nell'indirizzo, senza quelli vuoti. @return array<string,string> */
    public function query(): array
    {
        return array_filter(['solo' => implode(',', $this->solo()), 'gestione' => $this->gestione === null ? '' : (string) $this->gestione, 'verso' => (string) $this->verso],
            fn ($v) => $v !== '');
    }

    /** Le persone e le unità scelte, come nell'indirizzo. @return list<string> */
    public function solo(): array
    {
        return [...array_map(fn ($i) => 'p'.$i, array_keys($this->persone)), ...array_map(fn ($i) => 'u'.$i, array_keys($this->unita))];
    }

    /**
     * La scheda con le sole righe scelte: le gestioni senza righe non ci sono più quando si filtra per persona, unità o verso, e quelle non scelte
     * mai. Il totale di chi ha più unità resta solo se restano tutte le sue unità.
     *
     * @param  array<string,mixed>  $scheda  da {@see ConguaglioDelRendiconto::righe()}
     * @return array<string,mixed>
     */
    public function applica(array $scheda): array
    {
        if (! $this->attivi()) {
            return $scheda;
        }
        $gestioni = [];
        foreach ($scheda['gestioni'] as $g) {
            if ($this->gestione !== null && (int) $g['id'] !== $this->gestione) {
                continue;
            }
            $g['righe'] = $this->righe($g['righe']);
            if ($g['righe'] !== [] || ! $this->perRighe()) {
                $gestioni[] = $g;
            }
        }
        $scheda['gestioni'] = $gestioni;
        $scheda['da_altre_gestioni']['righe'] = $this->gestione !== null && $this->gestione !== 0 ? [] : $this->righe($scheda['da_altre_gestioni']['righe']);

        return $scheda;
    }

    /**
     * Le righe di una gestione che restano. Il verso sceglie la persona, non la riga: chi ha almeno un'unità con quel verso resta con tutte le sue righe, perché
     * una sola delle sue cifre, con l'altra taciuta, si leggerebbe come tutto il suo conguaglio.
     *
     * @param  list<array<string,mixed>>  $righe
     * @return list<array<string,mixed>>
     */
    private function righe(array $righe): array
    {
        if (! $this->perRighe()) {
            return $righe;
        }
        $conIlVerso = [];
        foreach ($righe as $r) {
            if (! $r['subtotale'] && $this->scelta($r) && $this->nelVerso($r)) {
                $conIlVerso[(int) $r['anagrafica_id']] = true;
            }
        }
        $tolte = [];
        $tenute = [];
        foreach ($righe as $i => $r) {
            if ($r['subtotale']) {
                continue;
            }
            if ($this->scelta($r) && isset($conIlVerso[(int) $r['anagrafica_id']])) {
                $tenute[$i] = true;
            } else {
                $tolte[(int) $r['anagrafica_id']] = true;
            }
        }
        $conRighe = [];
        foreach (array_keys($tenute) as $i) {
            $conRighe[(int) $righe[$i]['anagrafica_id']] = true;
        }

        return array_values(array_filter($righe, fn ($r, $i) => $r['subtotale']
            ? isset($conRighe[(int) $r['anagrafica_id']]) && ! isset($tolte[(int) $r['anagrafica_id']])
            : isset($tenute[$i]), ARRAY_FILTER_USE_BOTH));
    }

    /** Se la riga è di una persona o di un'unità scelta; senza scelte, sempre. @param  array<string,mixed>  $r */
    private function scelta(array $r): bool
    {
        return ($this->persone === [] && $this->unita === []) || isset($this->persone[(int) $r['anagrafica_id']]) || isset($this->unita[(int) $r['immobile_id']]);
    }

    /** @param  array<string,mixed>  $r */
    private function nelVerso(array $r): bool
    {
        return match ($this->verso) {
            'debito' => $r['conguaglio'] !== null && $r['conguaglio'] > 0,
            'credito' => $r['conguaglio'] !== null && $r['conguaglio'] < 0,
            default => true,
        };
    }

    /**
     * Quello che serve alla stampa per persona. Le spese non ancora divise si contano sulla stampa intera, della sola gestione scelta se ce n'è una: una gestione
     * senza righe per queste persone può avere spese che, divise, cambiano anche il loro conguaglio. Di chi si vede nella scheda e nella stampa non ha righe (una
     * stagione in corso, senza rate) ci sono i nomi.
     *
     * @param  array<string,mixed>  $stampa  le righe per la stampa, prima dei filtri
     * @param  array<string,mixed>  $scheda  quelle della scheda, prima dei filtri
     * @param  array<int,?string>  $note  da {@see ConguaglioDelRendiconto::noteSenzaCifre()}
     * @return array<string,mixed>
     */
    public function perLaStampa(array $stampa, array $scheda, array $note): array
    {
        if (! $this->attivi()) {
            return ['conguaglio' => $stampa, 'solo' => null, 'sole_righe' => false];
        }
        $filtrata = $this->applica($stampa);
        if ($this->perRighe()) {
            foreach ($filtrata['gestioni'] as $i => $g) {
                $filtrata['gestioni'][$i]['nota_senza_cifre'] = $note[(int) $g['id']] ?? null;
            }
        }
        $nonAttribuite = [];
        $nonCalcolate = [];
        $restano = array_column($filtrata['gestioni'], 'id');
        foreach ($stampa['gestioni'] as $g) {
            if ($this->gestione !== null && (int) $g['id'] !== $this->gestione) {
                continue;
            }
            foreach ($g['non_attribuite'] as $n) {
                $nonAttribuite[] = $n + ['gestione' => $g['nome']];
            }
            if ($g['non_calcolabile'] !== null && ! in_array($g['id'], $restano, true)) {
                $nonCalcolate[] = '«'.$g['nome'].'»';
            }
        }
        $viste = self::elenco($this->applica($scheda));

        return ['conguaglio' => $filtrata, 'solo' => $this->frase($scheda), 'sole_righe' => $this->perRighe(), 'non_attribuite' => $nonAttribuite, 'non_calcolate' => $nonCalcolate,
            'senza_righe' => array_values(array_diff_key(self::persone($viste), self::persone(self::elenco($filtrata)))),
            'fuori_dal_verso' => $this->fuoriDalVerso($scheda, $viste)];
    }

    /**
     * Le righe di tutte le gestioni in un elenco solo, nell'ordine della scheda.
     *
     * @return list<array<string,mixed>>
     */
    public static function elenco(array $scheda): array
    {
        $elenco = [];
        foreach ($scheda['gestioni'] as $g) {
            foreach ($g['righe'] as $r) {
                $elenco[] = $r + ['gestione_id' => $g['id']];
            }
        }
        foreach ($scheda['da_altre_gestioni']['righe'] as $r) {
            $elenco[] = $r + ['gestione_id' => 0];
        }

        return $elenco;
    }

    /**
     * Le persone dell'elenco, con il nome, nell'ordine in cui compaiono.
     *
     * @param  list<array<string,mixed>>  $elenco
     * @return array<int,string>
     */
    public static function persone(array $elenco): array
    {
        $persone = [];
        foreach ($elenco as $r) {
            if (! $r['subtotale']) {
                $persone[(int) $r['anagrafica_id']] ??= (string) $r['nome'];
            }
        }

        return $persone;
    }

    /**
     * Quello che la scheda mostra dei filtri: le scelte di adesso, le voci dei menu (dalla scheda intera) e chi resta.
     *
     * @param  array<string,mixed>  $intera  la scheda prima dei filtri
     * @param  list<array<string,mixed>>  $elenco  le righe rimaste
     * @return array<string,mixed>
     */
    public function perLaScheda(array $intera, array $elenco): array
    {
        $persone = [];
        $unita = [];
        $tutte = [];
        foreach (self::elenco($intera) as $r) {
            if ($r['subtotale']) {
                continue;
            }
            $aid = (int) $r['anagrafica_id'];
            $tutte[$r['gestione_id']][$aid] = true;
            $persone[$aid] ??= ['nome' => (string) $r['nome'], 'con' => []];
            if ($r['immobile_id'] !== null && $r['unita'] !== null) {
                $persone[$aid]['con'][(int) $r['immobile_id']] = (string) $r['unita'];
                $unita[(int) $r['immobile_id']] ??= ['nome' => (string) $r['unita'], 'con' => []];
                $unita[(int) $r['immobile_id']]['con'][$aid] = (string) $r['nome'];
            }
        }
        $mostrate = [];
        foreach ($elenco as $r) {
            if (! $r['subtotale']) {
                $mostrate[$r['gestione_id']][(int) $r['anagrafica_id']] = true;
            }
        }
        $voci = function (array $di, string $lettera): array {
            uasort($di, fn ($a, $b) => strnatcasecmp($a['nome'], $b['nome']));

            return array_map(fn ($id, $v) => ['id' => $lettera.$id, 'nome' => $v['nome'], 'con' => implode(', ', $v['con'])], array_keys($di), array_values($di));
        };
        $gestioni = array_map(fn ($g) => ['id' => (int) $g['id'], 'nome' => (string) $g['nome']], $intera['gestioni']);
        if ($intera['da_altre_gestioni']['righe'] !== []) {
            $gestioni[] = ['id' => 0, 'nome' => (string) $intera['da_altre_gestioni']['nome']];
        }

        return [
            'attivi' => $this->attivi(),
            'per_righe' => $this->perRighe(),
            'query' => (object) $this->query(),
            'solo' => $this->solo(),
            'gestione' => $this->gestione,
            'verso' => $this->verso,
            'voci' => [...$voci($persone, 'p'), ...$voci($unita, 'u')],
            'gestioni' => $gestioni,
            'nomi' => array_values(self::persone($elenco)),
            // Con il verso, chi non si vede perché il suo conguaglio non è disponibile: la scheda lo dice.
            'non_disponibili' => $this->fuoriDalVerso($intera, $elenco),
            // Quante persone si vedono in ogni gestione, su quante ne ha.
            'per_gestione' => (object) array_map(fn ($gid) => ['mostrate' => count($mostrate[$gid] ?? []), 'tutte' => count($tutte[$gid])], array_combine(array_keys($tutte), array_keys($tutte))),
        ];
    }

    /**
     * Quante persone il filtro del verso lascia fuori perché il loro conguaglio non è disponibile, fra quelle degli altri filtri.
     *
     * @param  list<array<string,mixed>>  $elenco
     */
    private function fuoriDalVerso(array $intera, array $elenco): int
    {
        if ($this->verso === null) {
            return 0;
        }
        $senzaVerso = self::elenco((new self($this->persone, $this->unita, $this->gestione, null))->applica($intera));
        $senzaCifra = array_values(array_filter($senzaVerso, fn ($r) => ! $r['subtotale'] && $r['conguaglio'] === null));

        return count(array_diff_key(self::persone($senzaCifra), self::persone($elenco)));
    }

    /**
     * La riga sotto il titolo della stampa: di chi sono le righe. Null senza filtri.
     *
     * @param  array<string,mixed>  $intera  la scheda prima dei filtri
     */
    private function frase(array $intera): ?string
    {
        if (! $this->attivi()) {
            return null;
        }
        $nomi = [];
        $unita = [];
        foreach (self::elenco($intera) as $r) {
            if ($r['subtotale']) {
                continue;
            }
            if (isset($this->persone[(int) $r['anagrafica_id']])) {
                $nomi[(int) $r['anagrafica_id']] = (string) $r['nome'];
            }
            if (isset($this->unita[(int) $r['immobile_id']])) {
                $unita[(int) $r['immobile_id']] = (string) $r['unita'];
            }
        }
        $chi = [...array_values($nomi), ...array_values($unita)];
        $verso = match ($this->verso) {
            'debito' => 'un conguaglio da versare',
            'credito' => 'un conguaglio a credito',
            default => null,
        };
        $gestione = null;
        foreach ([...$intera['gestioni'], ['id' => 0, 'nome' => $intera['da_altre_gestioni']['nome']]] as $g) {
            if ($this->gestione !== null && (int) $g['id'] === $this->gestione) {
                $gestione = (string) $g['nome'];
            }
        }
        if (count($chi) > self::NOMI_IN_FRASE) {
            $quante = array_filter([count($nomi) === 0 ? null : (count($nomi) === 1 ? '1 persona' : count($nomi).' persone'),
                count($unita) === 0 ? null : (count($unita) === 1 ? '1 unità' : count($unita).' unità')]);
            $chi = [implode(' e ', $quante).' scelte'];
        }
        $inizio = $chi !== [] ? 'Solo '.self::insieme($chi) : ($verso !== null ? 'Solo chi ha '.$verso : ($gestione !== null ? 'Solo la gestione «'.$gestione.'»' : 'Solo le righe scelte'));
        $dopo = [];
        // Senza la gestione scelta le righe sono quelle delle gestioni con quel verso: le altre della stessa persona non ci sono, e la frase lo dice.
        if ($verso !== null && $gestione === null) {
            $dopo[] = $chi !== [] ? 'nelle gestioni con '.$verso : 'gestione per gestione';
        } elseif ($chi !== [] && $verso !== null) {
            $dopo[] = 'con '.$verso;
        }
        if (($chi !== [] || $verso !== null) && $gestione !== null) {
            $dopo[] = 'nella gestione «'.$gestione.'»';
        }

        return $inizio.($dopo === [] ? '' : ', '.implode(', ', $dopo)).'.';
    }

    /** @param  list<string>  $nomi */
    private static function insieme(array $nomi): string
    {
        $ultimo = array_pop($nomi);

        return $nomi === [] ? (string) $ultimo : implode(', ', $nomi).' e '.$ultimo;
    }
}
