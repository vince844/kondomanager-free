<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Inbox;

use App\Models\Condominio;
use App\Models\Evento;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;

/**
 * I numeri del cassetto «Statistiche» dell'Action inbox (decisioni 975 e 976): quanti compiti arrivano, quanti si chiudono e in quanto tempo, per settimana
 * negli ultimi 3 mesi (13 colonne, da lunedì; l'ultima è la settimana di oggi) o per mese negli ultimi 12 (l'ultima colonna è il mese di oggi).
 *
 * Un compito è un evento che chiede un'azione e non è privato, aperto o chiuso: i compiti di {@see Evento::scopeCompitiNonChiusi()} senza la condizione su
 * `is_completed`. Sono compiti anche quelli che il programma chiude da solo togliendo `meta.requires_action` (la fattura pagata, lo scoperto coperto da
 * addebiti, la sopravvenienza del piano rate rigenerato: la 983 del registro delle decisioni), se sono chiusi (`is_completed`, nella colonna o in `meta`) e
 * di un tipo con una pagina sua in {@see TipiDeiCompiti::TIPI}: i promemoria e le rate dei condòmini, che un'azione non l'hanno mai chiesta, restano fuori.
 * Valgono le regole della pagina: il condominio scelto, i compiti delle segnalazioni che chi legge può aprire e ciò che può moderare
 * ({@see CompitoDellaSegnalazione::soloQuelliCheVede()}). Il giorno è quello dell'amministratore ({@see FasceDeiCompiti::oggi()}): la creazione e la
 * chiusura, scritte in UTC, si leggono nel suo fuso; la scadenza è la data di `start_time`, come l'agenda la scrive.
 *
 * Le definizioni:
 * - arrivati, per il giorno di creazione (`created_at`); chiusi, per il giorno di chiusura (`completed_at`, con `is_completed`); per un compito chiuso dal
 *   programma senza `completed_at` (la sopravvenienza, e la fattura pagata prima della 983), il giorno dell'ultimo aggiornamento (`updated_at`);
 * - in tempo, un compito chiuso entro il giorno della sua scadenza; in ritardo, dopo. Valgono, come «scaduti», solo per i tipi con una scadenza: le
 *   segnalazioni, i bonifici segnalati e ciò che è da moderare stanno a parte ({@see FasceDeiCompiti::A_PARTE});
 * - per chiudere, i giorni dalla creazione alla chiusura: la mediana, non la media, che un compito vecchio sposta troppo;
 * - l'arretrato di una colonna, i compiti arrivati prima della sua fine e non ancora chiusi a quel momento; la fine della colonna di oggi è domani a
 *   mezzanotte. Un compito chiuso senza il giorno della chiusura non è né fra i chiusi né nell'arretrato;
 * - aperti e scaduti adesso, gli stessi numeri delle linguette «Tutti» e «Scaduti» della pagina: i compiti di {@see Evento::scopeCompitiAperti()}, senza i
 *   «Ricordamelo» in attesa, e la regola di «scaduto» di {@see FasceDeiCompiti::filtraQuando()}.
 *
 * Un compito con più condomini conta una volta, nel condominio con l'id più piccolo; con un condominio scelto, in quello; senza condominio è «Generale»,
 * come in {@see RiepilogoDellInbox}.
 *
 * Il peso (misurato il 04/12/2026, Apple M1 Pro, SQLite in memoria): due letture, i compiti con le sole colonne che servono e gli id di quelli aperti, poi
 * i conti in PHP; 3.500 compiti (1.930 aperti) in 40 condomini in 0,03 secondi e 5 MB, per tutti e due i periodi. Va bene fino a qualche migliaio di compiti.
 */
final class StatisticheDellInbox
{
    /** I periodi, con il numero delle colonne; un periodo che non c'è vale il primo. */
    public const PERIODI = ['3m' => 13, '12m' => 12];

    public const DI_SERIE = '3m';

    /** I mesi nelle etichette delle colonne. */
    public const MESI = ['gen', 'feb', 'mar', 'apr', 'mag', 'giu', 'lug', 'ago', 'set', 'ott', 'nov', 'dic'];

    /** @var array<string, string> Il giorno dell'amministratore di ogni istante già letto: molti compiti nascono insieme, con la stessa ora. */
    private array $giorni = [];

    private DateTimeZone $fusoDelDatabase;

    private DateTimeZone $fusoDellUtente;

    /**
     * @param  string  $periodo  `3m` (per settimana) o `12m` (per mese)
     * @param  bool|int  $segnalazioni  le segnalazioni che chi legge vede ({@see CompitoDellaSegnalazione::chiVede()})
     * @param  array<string, mixed>|null  $moderare  ciò che chi legge modera, e le prossime azioni che sa fare ({@see CompitoDaModerare::chiVede()}); senza, niente
     * @return array{
     *     periodo: string, oggi: string, aperti: int, scaduti: int,
     *     da: string, a: string, arrivati: int, chiusi: int, conScadenza: int, inTempo: int, mediana: int|float|null,
     *     colonne: list<array{etichetta: string, da: string, a: string, arrivati: int, chiusi: int, inTempo: int, inRitardo: int, arretrato: int}>,
     *     tipi: list<array{tipo: string, nome: string, chiusi: int, mediana: int|float|null}>,
     *     condomini: list<array{id: ?int, nome: string, aperti: int, scaduti: int, chiusi: int, mediana: int|float|null}>
     * }
     */
    public function leggi(string $periodo, ?int $condominioId, bool|int $segnalazioni, ?array $moderare, ?FasceDeiCompiti $fasce = null): array
    {
        $fasce ??= FasceDeiCompiti::oggi();
        $periodo = isset(self::PERIODI[$periodo]) ? $periodo : self::DI_SERIE;
        $this->fusoDelDatabase = new DateTimeZone((string) config('app.timezone', 'UTC'));
        $this->fusoDellUtente = new DateTimeZone((string) config('app.user_timezone', 'Europe/Rome'));

        $oggi = CarbonImmutable::parse($fasce->oggi, 'UTC')->startOfDay();
        $domani = $oggi->addDay()->format('Y-m-d');
        $colonne = $this->colonne($periodo, $oggi);
        $inizio = $colonne[0]['da'];
        $fine = $colonne[array_key_last($colonne)]['fine'];
        $compiti = $this->compiti($condominioId, $segnalazioni, $moderare, $fasce);

        $chiusiNelPeriodo = array_values(array_filter($compiti, fn ($c) => $c['chiusura'] !== null && $c['chiusura'] >= $inizio && $c['chiusura'] < $fine));
        $serie = [];
        foreach ($colonne as $colonna) {
            ['da' => $da, 'fine' => $fineColonna] = $colonna;
            // L'arretrato si conta alla fine della colonna, e per la colonna di oggi adesso: a mezzanotte di domani.
            $fineArretrato = min($fineColonna, $domani);
            $riga = ['etichetta' => $colonna['etichetta'], 'da' => self::italiano($da), 'a' => self::italiano(min($colonna['ultimo'], $oggi->format('Y-m-d'))),
                'arrivati' => 0, 'chiusi' => 0, 'inTempo' => 0, 'inRitardo' => 0, 'arretrato' => 0];
            foreach ($compiti as $c) {
                if ($c['arrivo'] !== null && $c['arrivo'] >= $da && $c['arrivo'] < $fineColonna) {
                    $riga['arrivati']++;
                }
                if ($c['chiusura'] !== null && $c['chiusura'] >= $da && $c['chiusura'] < $fineColonna) {
                    $riga['chiusi']++;
                    if (! $c['aParte']) {
                        $c['chiusura'] <= $c['scadenza'] ? $riga['inTempo']++ : $riga['inRitardo']++;
                    }
                }
                $arrivato = $c['arrivo'] === null || $c['arrivo'] < $fineArretrato;
                $chiusoPrima = $c['chiuso'] && ($c['chiusura'] === null || $c['chiusura'] < $fineArretrato);
                if ($arrivato && ! $chiusoPrima) {
                    $riga['arretrato']++;
                }
            }
            $serie[] = $riga;
        }

        $conScadenza = array_filter($chiusiNelPeriodo, fn ($c) => ! $c['aParte']);

        return [
            'periodo' => $periodo,
            'oggi' => self::italiano($oggi->format('Y-m-d')),
            'aperti' => count(array_filter($compiti, fn ($c) => $c['aperto'])),
            'scaduti' => count(array_filter($compiti, fn ($c) => $c['scaduto'])),
            'da' => self::italiano($inizio),
            'a' => self::italiano($oggi->format('Y-m-d')),
            'arrivati' => array_sum(array_column($serie, 'arrivati')),
            'chiusi' => count($chiusiNelPeriodo),
            'conScadenza' => count($conScadenza),
            'inTempo' => count(array_filter($conScadenza, fn ($c) => $c['chiusura'] <= $c['scadenza'])),
            'mediana' => self::mediana(self::giorniPerChiudere($chiusiNelPeriodo)),
            'colonne' => $serie,
            'tipi' => $this->perTipo($chiusiNelPeriodo),
            'condomini' => $this->perCondominio($compiti, $inizio, $fine),
        ];
    }

    /**
     * Le colonne del periodo: il primo giorno, l'ultimo e il giorno dopo la fine (escluso), come «Y-m-d», con l'etichetta: «7 set» per le settimane;
     * «gen 2026» per i mesi, con l'anno a gennaio e nella prima colonna, poi «feb», «mar»…
     *
     * @return list<array{etichetta: string, da: string, ultimo: string, fine: string}>
     */
    private function colonne(string $periodo, CarbonImmutable $oggi): array
    {
        $colonne = [];
        if ($periodo === '12m') {
            $mese = $oggi->startOfMonth();
            for ($k = self::PERIODI['12m'] - 1; $k >= 0; $k--) {
                $da = $mese->subMonthsNoOverflow($k);
                $anno = $da->month === 1 || $k === self::PERIODI['12m'] - 1 ? ' ' . $da->year : '';
                $colonne[] = ['etichetta' => self::MESI[$da->month - 1] . $anno, 'da' => $da->format('Y-m-d'),
                    'ultimo' => $da->endOfMonth()->format('Y-m-d'), 'fine' => $da->addMonthNoOverflow()->format('Y-m-d')];
            }

            return $colonne;
        }
        $lunedi = $oggi->startOfWeek(CarbonInterface::MONDAY);
        for ($k = self::PERIODI['3m'] - 1; $k >= 0; $k--) {
            $da = $lunedi->subWeeks($k);
            $colonne[] = ['etichetta' => $da->day . ' ' . self::MESI[$da->month - 1], 'da' => $da->format('Y-m-d'),
                'ultimo' => $da->addDays(6)->format('Y-m-d'), 'fine' => $da->addWeek()->format('Y-m-d')];
        }

        return $colonne;
    }

    /**
     * I compiti, letti una volta con le sole colonne che servono, e gli id di quelli aperti adesso; i giorni come «Y-m-d» nel giorno dell'amministratore.
     *
     * @return list<array{tipo: string, aParte: bool, condominio: int, scadenza: string, arrivo: ?string, chiusura: ?string, chiuso: bool, aperto: bool, scaduto: bool}>
     */
    private function compiti(?int $condominioId, bool|int $segnalazioni, ?array $moderare, FasceDeiCompiti $fasce): array
    {
        $conLeRegole = fn () => Evento::query()
            ->when($condominioId !== null, fn ($q) => $q->whereHas('condomini', fn ($c) => $c->where('condomini.id', $condominioId)))
            ->where(fn ($q) => CompitoDellaSegnalazione::soloQuelliCheVede($q, $segnalazioni, $moderare));
        $tipoSql = FasceDeiCompiti::sqlTipo();
        $condominioSql = $condominioId !== null
            ? (string) (int) $condominioId
            : '(SELECT MIN(ce.condominio_id) FROM condominio_evento ce WHERE ce.evento_id = eventi.id)';

        // I compiti aperti e chiusi: quelli di `Evento::scopeCompitiNonChiusi()`, senza la condizione su `is_completed`; e quelli che il programma ha chiuso
        // togliendo `requires_action`, dei tipi con una pagina sua.
        $chiede = self::sqlVeroNelMeta('requires_action');
        $chiusoSql = '(eventi.is_completed = 1 OR ' . self::sqlVeroNelMeta('is_completed') . ')';
        $tipiDelProgramma = array_keys(array_filter(TipiDeiCompiti::TIPI, fn (array $voce) => $voce['pagina']));
        $righe = $conLeRegole()
            ->where(fn ($q) => $q->whereRaw($chiede)
                ->orWhere(fn ($dalProgramma) => $dalProgramma->whereRaw($chiusoSql)
                    ->whereRaw("{$tipoSql} IN (" . implode(', ', array_fill(0, count($tipiDelProgramma), '?')) . ')', $tipiDelProgramma)))
            ->where(fn ($q) => $q->where('eventi.visibility', '!=', 'private')->orWhereNull('eventi.visibility'))
            ->toBase()
            ->selectRaw("eventi.id, {$tipoSql} as tipo_compito, {$condominioSql} as condominio_compito, eventi.start_time, eventi.created_at, "
                . "eventi.completed_at, eventi.updated_at, CASE WHEN {$chiusoSql} THEN 1 ELSE 0 END as chiuso_compito, "
                . "CASE WHEN {$chiede} THEN 1 ELSE 0 END as chiede_compito")
            ->get();
        $aperti = $conLeRegole()->compitiAperti()->toBase()->pluck('eventi.id')->map(fn ($id) => (int) $id)->flip();

        // La soglia di «scaduto» della linguetta «Scaduti» ({@see FasceDeiCompiti::filtraQuando()}): la fine dell'ultima fascia scaduta, senza un limite in
        // basso; i tipi a parte non scadono.
        $fasceScadute = FasceDeiCompiti::QUANDO['scaduti'];
        $sogliaScaduti = $fasce->inizioDelGiorno((int) FasceDeiCompiti::FASCE[$fasceScadute[array_key_last($fasceScadute)]][1]);

        $compiti = [];
        foreach ($righe as $r) {
            $tipo = $r->tipo_compito === null ? null : (string) $r->tipo_compito;
            $aParte = isset(FasceDeiCompiti::A_PARTE[(string) $tipo]);
            $inizioCompito = $r->start_time === null ? null : (string) $r->start_time;
            $chiuso = (bool) $r->chiuso_compito;
            $aperto = isset($aperti[(int) $r->id]);
            // Chiuso dal programma senza il giorno della chiusura: il giorno dell'ultimo aggiornamento, che è quello della chiusura.
            $chiusura = $r->completed_at ?? ((bool) $r->chiede_compito ? null : $r->updated_at);
            $compiti[] = [
                'tipo' => (string) TipiDeiCompiti::canonico($tipo),
                'aParte' => $aParte,
                'condominio' => $r->condominio_compito === null ? 0 : (int) $r->condominio_compito,
                'scadenza' => $inizioCompito === null ? '' : substr($inizioCompito, 0, 10),
                'arrivo' => $this->giorno($r->created_at),
                'chiusura' => $chiuso ? $this->giorno($chiusura) : null,
                'chiuso' => $chiuso,
                'aperto' => $aperto,
                'scaduto' => $aperto && ! $aParte && $inizioCompito !== null && $inizioCompito < $sogliaScaduti,
            ];
        }

        return $compiti;
    }

    /**
     * Per i compiti chiusi nel periodo, per tipo: quanti e in quanti giorni (la mediana); dal più lento.
     *
     * @return list<array{tipo: string, nome: string, chiusi: int, mediana: int|float|null}>
     */
    private function perTipo(array $chiusi): array
    {
        $perTipo = [];
        foreach ($chiusi as $c) {
            $perTipo[$c['tipo']][] = $c;
        }

        return collect($perTipo)
            ->map(fn ($compiti, $tipo) => ['tipo' => (string) $tipo, 'nome' => TipiDeiCompiti::nome($tipo === '' ? null : (string) $tipo),
                'chiusi' => count($compiti), 'mediana' => self::mediana(self::giorniPerChiudere($compiti))])
            ->sort(fn ($a, $b) => [$b['mediana'] ?? -1, $b['chiusi'], $a['nome']] <=> [$a['mediana'] ?? -1, $a['chiusi'], $b['nome']])
            ->values()->all();
    }

    /**
     * Per condominio: aperti e scaduti adesso, chiusi e giorni per chiudere nel periodo; dal più carico, e solo chi ha almeno un compito aperto o chiuso.
     *
     * @return list<array{id: ?int, nome: string, aperti: int, scaduti: int, chiusi: int, mediana: int|float|null}>
     */
    private function perCondominio(array $compiti, string $inizio, string $fine): array
    {
        $perCondominio = [];
        foreach ($compiti as $c) {
            $chiusoNelPeriodo = $c['chiusura'] !== null && $c['chiusura'] >= $inizio && $c['chiusura'] < $fine;
            if (! $c['aperto'] && ! $chiusoNelPeriodo) {
                continue;
            }
            $x = $perCondominio[$c['condominio']] ?? ['aperti' => 0, 'scaduti' => 0, 'chiusi' => []];
            $x['aperti'] += $c['aperto'] ? 1 : 0;
            $x['scaduti'] += $c['scaduto'] ? 1 : 0;
            if ($chiusoNelPeriodo) {
                $x['chiusi'][] = $c;
            }
            $perCondominio[$c['condominio']] = $x;
        }
        $nomi = Condominio::whereIn('id', array_filter(array_keys($perCondominio)))->pluck('nome', 'id');

        return collect($perCondominio)
            ->map(fn ($x, $id) => ['id' => $id === 0 ? null : (int) $id, 'nome' => $id === 0 ? RiepilogoDellInbox::GENERALE : (string) ($nomi[$id] ?? RiepilogoDellInbox::GENERALE),
                'aperti' => $x['aperti'], 'scaduti' => $x['scaduti'], 'chiusi' => count($x['chiusi']), 'mediana' => self::mediana(self::giorniPerChiudere($x['chiusi']))])
            ->sort(fn ($a, $b) => [$b['aperti'], $b['scaduti'], $b['chiusi'], $a['nome']] <=> [$a['aperti'], $a['scaduti'], $a['chiusi'], $b['nome']])
            ->values()->all();
    }

    /** Il giorno dell'amministratore di un istante scritto dal database (in UTC, il fuso dell'applicazione), come «Y-m-d». */
    /** Un valore vero in `meta`, in SQL: il booleano JSON `true` (SQLite lo legge come 1, MySQL come «true»). */
    private static function sqlVeroNelMeta(string $chiave): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "COALESCE(JSON_EXTRACT(eventi.meta, '$.\"{$chiave}\"'), 0) = 1"
            : "COALESCE(CONVERT(JSON_UNQUOTE(JSON_EXTRACT(eventi.meta, '$.\"{$chiave}\"')) USING utf8mb4), 'false') = 'true'";
    }

    private function giorno(mixed $istante): ?string
    {
        if ($istante === null || $istante === '') {
            return null;
        }
        $istante = (string) $istante;

        return $this->giorni[$istante] ??= (new DateTimeImmutable($istante, $this->fusoDelDatabase))->setTimezone($this->fusoDellUtente)->format('Y-m-d');
    }

    /**
     * I giorni dalla creazione alla chiusura di ogni compito; un compito senza il giorno di creazione non c'è.
     *
     * @return list<int>
     */
    private static function giorniPerChiudere(array $compiti): array
    {
        $giorni = [];
        foreach ($compiti as $c) {
            if ($c['arrivo'] !== null && $c['chiusura'] !== null) {
                $giorni[] = max(0, (int) round((strtotime($c['chiusura'] . ' 00:00:00 UTC') - strtotime($c['arrivo'] . ' 00:00:00 UTC')) / 86400));
            }
        }

        return $giorni;
    }

    /** La mediana: il valore di mezzo, o la media dei due di mezzo (per esempio 3,5); senza valori, null. */
    public static function mediana(array $valori): int|float|null
    {
        if ($valori === []) {
            return null;
        }
        sort($valori);
        $n = count($valori);

        return $n % 2 === 1 ? $valori[intdiv($n, 2)] : ($valori[$n / 2 - 1] + $valori[$n / 2]) / 2;
    }

    /** «Y-m-d» in «d/m/Y». */
    private static function italiano(string $giorno): string
    {
        return implode('/', array_reverse(explode('-', $giorno)));
    }
}
