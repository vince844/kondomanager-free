<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Enums\RuoloAnagraficaImmobile;
use App\Exceptions\Gestionale\ChiusuraRifiutataException;
use App\Helpers\MoneyHelper;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Gestionale\SceltaInquilinoSenzaRate;
use App\Models\Saldo;
use App\Services\Gestionale\CifreDelRendiconto;
use App\Services\Gestionale\ConguaglioDelRendiconto;
use App\Services\Gestionale\PagatoAllaData;
use App\Services\Gestionale\VersioniDelRendiconto;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Il prospetto «chiusura e apertura» (decisioni 1304 e 1314, Coda 1046): quattro voci una accanto all'altra, il 31/12 dell'esercizio chiuso e il 01/01 del
 * nuovo. Avvisa, non ferma: se un numero non torna, l'errore è in una registrazione datata in un anno e scritta nell'altro, o in un conguaglio.
 *
 * **I due numeri si leggono da due strade diverse**, se no tornerebbero sempre (il nuovo anno rilegge le stesse registrazioni):
 * - il 31/12, dal giornale **per esercizio**: le registrazioni scritte nell'esercizio chiuso e in quelli prima;
 * - il 01/01, dal giornale **per data**: le registrazioni con la data fino al 31/12, in qualunque esercizio siano scritte.
 * Le due strade si staccano per una registrazione datata in un anno e scritta nell'altro: quelle che «Registrazioni oltre il confine dell'esercizio»
 * ({@see \App\Services\Gestionale\AnnoACavallo}) trova già. Per ogni voce che non torna il prospetto dice quali sono e quanto pesano. La liquidità che le casse
 * hanno come saldo iniziale non ancora portato a giornale non entra: è la stessa nelle due letture.
 *
 * **I condòmini** non si leggono dal giornale ma per persona, con tre cifre che non si confondono: l'**approvata** (il conguaglio della versione che l'assemblea ha
 * votato, {@see VersioniDelRendiconto::perLaChiusura()}), la **portata** nel nuovo anno (prima del clic quella che il riporto scriverebbe, dopo i saldi che ha
 * scritto, senza le rate mai emesse e non pagate che il riporto aggiunge) e quella di **oggi** (il conto rifatto adesso). «Non torna» chi ha la portata diversa
 * dall'approvata o quella di oggi diversa: nel nuovo anno passa la cifra approvata, e la differenza di oggi resta nel vecchio con la sua causa.
 *
 * La forma, fissata per la scheda «Controlli» del rendiconto e per la pagina «Approva»:
 *
 * ```
 * [
 *   'da' => ['id' => int, 'nome' => string, 'anno' => '2026', 'al' => '2026-12-31'],
 *   'a'  => ['id' => int, 'nome' => string, 'anno' => '2027', 'dal' => '2027-01-01'],
 *   'portato' => bool,                 // true: il conguaglio è nel nuovo anno (la colonna «Nel 2027» è ciò che ha scritto); false: ciò che scriverebbe
 *   'da_guardare' => int,              // quante voci non tornano (i condòmini contano una volta)
 *   'voci' => list<[                   // banca e cassa, fondi, fornitori; con l'approvazione anche i condòmini a debito, a credito e netto
 *       'chiave' => 'banca_cassa'|'fondi'|'fornitori'|'condomini_debito'|'condomini_credito'|'condomini_netto',
 *       'etichetta' => string, 'prima' => ?int, 'dopo' => ?int,   // centesimi; null: non c'è da dire (il riporto è rinviato, o non c'è ancora l'approvazione)
 *       'differenza' => ?int, 'torna' => bool, 'frase' => ?string, 'href' => ?string, 'cassetto' => ?string,   // cassetto: «fattura:{id}» dove «Aprila» porta a una fattura
 *   ]>,
 *   'condomini' => ?[                  // null senza una versione approvata
 *       'totale' => int, 'non_tornano' => int, 'frase' => ?string,      // frase: perché la colonna «Nel nuovo anno» non c'è (riporto rinviato)
 *       'righe' => list<['anagrafica_id' => int, 'nome' => string, 'unita' => string, 'immobile_id' => ?int, 'ruolo' => ?string, 'approvato' => int, 'portato' => ?int,
 *                        'oggi' => int, 'torna' => bool, 'causa' => ?string]>,   // ruolo: «proprietario», «inquilino» (più ruoli, separati da una virgola)
 *   ],
 *   'fornitori' => list<['fornitore' => string, 'fatture' => int, 'prima' => int, 'dopo' => int]>,   // i saldi aperti al 31/12, per fornitore, con le due strade
 * ]
 * ```
 *
 * Le righe dei condòmini sono tutte, ordinate per nome, quelle che non tornano per prime; chi legge decide quante mostrarne.
 */
final class ProspettoChiusuraApertura
{
    /** @return array<string,mixed>|null null se non c'è un esercizio dopo */
    public static function per(Esercizio $chiuso): ?array
    {
        // «Dal giorno dopo»: su SQLite le date sono testo con l'ora, e '2026-01-01 00:00:00' > '2026-01-01' è vero.
        $giornoDopo = CarbonImmutable::parse($chiuso->data_fine->format('Y-m-d'), 'UTC')->addDay()->format('Y-m-d');
        $nuovo = Esercizio::where('condominio_id', $chiuso->condominio_id)->where('data_inizio', '>=', $giornoDopo)->orderBy('data_inizio')->first();
        if ($nuovo === null) {
            return null;
        }
        $condominio = Condominio::findOrFail($chiuso->condominio_id);
        $fine = $chiuso->data_fine->format('Y-m-d');

        $voci = self::vociDelGiornale($condominio, $chiuso, $nuovo);
        $chiusura = ChiusuraEsercizio::dellEsercizio((int) $chiuso->id);
        $portato = $chiusura !== null && $chiusura->riportata();
        $condomini = self::condomini($condominio, $chiuso, $nuovo, $chiusura);
        if ($condomini !== null) {
            $voci = [...$voci, ...self::vociDeiCondomini($condomini)];
        }
        $daGuardare = count(array_filter($voci, fn (array $v) => ! $v['torna'] && ! str_starts_with($v['chiave'], 'condomini_')))
            + ($condomini !== null && $condomini['non_tornano'] > 0 ? 1 : 0);

        return [
            'da' => ['id' => (int) $chiuso->id, 'nome' => (string) $chiuso->nome, 'anno' => AperturaDellEsercizio::anno($chiuso), 'al' => $fine],
            'a' => ['id' => (int) $nuovo->id, 'nome' => (string) $nuovo->nome, 'anno' => AperturaDellEsercizio::anno($nuovo), 'dal' => $nuovo->data_inizio->format('Y-m-d')],
            'portato' => $portato, 'da_guardare' => $daGuardare, 'voci' => $voci, 'condomini' => $condomini,
            'fornitori' => self::fornitori($condominio, $chiuso),
        ];
    }

    /**
     * I fornitori con un saldo aperto al 31/12, uno per uno, letti con le due strade del giornale: il 31/12 dalle fatture scritte nell'esercizio chiuso e in quelli
     * prima, il 01/01 dalle fatture con la data fino al 31/12 in qualunque esercizio. Per ognuno le fatture aperte (quelle del 31/12) e le due cifre: il residuo verso il
     * fornitore alla fine dell'esercizio, con la nota di credito col segno meno e senza le coppie fattura e nota di storno. Chi ha zero nelle due letture non c'è; i fornitori sono in ordine di nome.
     *
     * @return list<array{fornitore: string, fatture: int, prima: int, dopo: int}>
     */
    private static function fornitori(Condominio $condominio, Esercizio $chiuso): array
    {
        $fine = $chiuso->data_fine->format('Y-m-d');
        $pagato = new PagatoAllaData();
        $prima = [];
        // Gli esercizi fino a quello chiuso: quelli che cominciano prima del giorno dopo la sua fine (su SQLite le date sono testo con l'ora).
        $giornoDopo = CarbonImmutable::parse($fine, 'UTC')->addDay()->format('Y-m-d');
        foreach (Esercizio::where('condominio_id', $condominio->id)->where('data_inizio', '<', $giornoDopo)->pluck('id') as $id) {
            $prima += $pagato->perFatture((int) $condominio->id, $fine, (int) $id, true);
        }
        $dopo = $pagato->perFatture((int) $condominio->id, $fine, null, true);
        $per = [];
        foreach (['prima' => $prima, 'dopo' => $dopo] as $chiave => $fatture) {
            // Come la pagina dello stato patrimoniale: la coppia fattura e nota di storno non si elenca, e il residuo di una nota di credito (positivo, come
            // quello di una fattura) si toglie da ciò che si deve al fornitore.
            $fuori = \App\Services\Gestionale\StatoPatrimonialePaginaService::coppieDiStorno($fatture);
            foreach ($fatture as $id => $f) {
                if ((int) $f['residuo'] === 0 || isset($fuori[$id])) {
                    continue;
                }
                $nome = trim((string) ($f['fornitore'] ?? '')) === '' ? 'Senza fornitore' : (string) $f['fornitore'];
                $per[$nome] ??= ['fornitore' => $nome, 'fatture' => 0, 'prima' => 0, 'dopo' => 0];
                $per[$nome][$chiave] += $f['nota_credito'] ? -(int) $f['residuo'] : (int) $f['residuo'];
                if ($chiave === 'prima') {
                    $per[$nome]['fatture']++;
                }
            }
        }
        $righe = array_values(array_filter($per, fn (array $r) => $r['prima'] !== 0 || $r['dopo'] !== 0));
        usort($righe, fn (array $a, array $b) => mb_strtolower($a['fornitore']) <=> mb_strtolower($b['fornitore']));

        return $righe;
    }

    // --- Banca e cassa, fondi, fornitori: il giornale letto in due modi -------------------------------------------------------------------------

    /** @return list<array<string,mixed>> */
    private static function vociDelGiornale(Condominio $condominio, Esercizio $chiuso, Esercizio $nuovo): array
    {
        $casse = DB::table('casse')->where('condominio_id', $condominio->id)->whereNotNull('conto_contabile_id')->get(['tipo', 'conto_contabile_id']);
        $perChiave = [
            'banca_cassa' => ['Banca e cassa', $casse->where('tipo', '!=', 'fondo')->pluck('conto_contabile_id')->map(fn ($i) => (int) $i)->all(), 1],
            'fondi' => ['Fondi', $casse->where('tipo', 'fondo')->pluck('conto_contabile_id')->map(fn ($i) => (int) $i)->all(), 1],
            'fornitori' => ['Fornitori, debiti aperti', DB::table('conti_contabili')->where('condominio_id', $condominio->id)->where('ruolo', 'debiti_fornitori')
                ->whereNull('deleted_at')->pluck('id')->map(fn ($i) => (int) $i)->all(), -1],
        ];
        $esercizi = Esercizio::where('condominio_id', $condominio->id)->get()->keyBy('id');
        $fino = $esercizi->filter(fn (Esercizio $e) => $e->data_inizio->lte($chiuso->data_inizio))->keys()->map(fn ($i) => (int) $i)->all() ?: [0];
        $dopoLaFine = CarbonImmutable::parse($chiuso->data_fine->format('Y-m-d'), 'UTC')->addDay()->format('Y-m-d');

        $righe = [];
        foreach ($perChiave as $chiave => [$etichetta, $conti, $segno]) {
            $base = fn () => DB::table('righe_scritture as r')->join('scritture_contabili as sc', 'sc.id', '=', 'r.scrittura_id')->whereNull('sc.deleted_at')
                ->where('sc.condominio_id', $condominio->id)->whereNull('sc.chiusura_id')->whereIn('r.conto_contabile_id', $conti ?: [0]);
            $somma = DB::raw("CASE WHEN r.tipo_riga = 'dare' THEN r.importo ELSE -r.importo END");
            // Il 31/12 dal giornale per esercizio, il 01/01 per data: due strade, e si staccano per una registrazione datata in un anno e scritta nell'altro.
            $prima = $segno * (int) $base()->whereIn('sc.esercizio_id', $fino)->sum($somma);
            $dopo = $segno * (int) $base()->where('sc.data_competenza', '<', $dopoLaFine)->sum($somma);
            $cause = $prima === $dopo ? [] : self::cause($base(), $somma, $segno, $fino, $dopoLaFine, $esercizi, $chiuso, $condominio);
            $righe[] = ['chiave' => $chiave, 'etichetta' => $etichetta, 'prima' => $prima, 'dopo' => $dopo, 'differenza' => $dopo - $prima, 'torna' => $prima === $dopo,
                'frase' => $cause === [] ? null : self::fraseDelleCause($cause), 'href' => self::hrefDelleCause($cause, $condominio, $chiuso),
                // «Aprila» porta a una fattura sola: la pagina «Approva» la apre di fianco, nel cassetto, invece di uscire.
                'cassetto' => count($cause) === 1 && $cause[0]['fattura_id'] !== null ? 'fattura:' . $cause[0]['fattura_id'] : null];
        }

        return $righe;
    }

    /**
     * Le registrazioni che staccano le due strade, con il peso sulla voce: scritte nell'esercizio chiuso (o prima) con la data dopo la sua fine, o scritte dopo
     * con la data dentro.
     *
     * @param  \Illuminate\Database\Query\Builder  $base
     * @return list<array{protocollo:?string, data:string, importo:int, nel:string, verso:string, fattura_id:?int, fattura:?string, fornitore:?string}>
     */
    private static function cause($base, $somma, int $segno, array $fino, string $dopoLaFine, $esercizi, Esercizio $chiuso, Condominio $condominio): array
    {
        return $base->leftJoin('fattura_scrittura as fs', fn ($j) => $j->on('fs.scrittura_contabile_id', '=', 'sc.id')->where('fs.tipo', 'competenza'))
            ->leftJoin('fatture_passive as fp', 'fp.id', '=', 'fs.fattura_passiva_id')->leftJoin('fornitori as fo', 'fo.id', '=', 'fp.fornitore_id')
            ->where(fn ($q) => $q->where(fn ($a) => $a->whereIn('sc.esercizio_id', $fino)->where('sc.data_competenza', '>=', $dopoLaFine))
                ->orWhere(fn ($b) => $b->whereNotIn('sc.esercizio_id', $fino)->where('sc.data_competenza', '<', $dopoLaFine)))
            ->groupBy('sc.id', 'sc.numero_protocollo', 'sc.data_competenza', 'sc.esercizio_id', 'fp.id', 'fp.numero_documento', 'fo.ragione_sociale')
            ->orderBy('sc.data_competenza')->orderBy('sc.id')
            ->selectRaw('sc.id, sc.numero_protocollo, sc.data_competenza, sc.esercizio_id, fp.id as fattura_id, fp.numero_documento, fo.ragione_sociale as fornitore')
            ->selectRaw("SUM(CASE WHEN r.tipo_riga = 'dare' THEN r.importo ELSE -r.importo END) as peso")
            ->get()->map(function ($r) use ($segno, $fino, $esercizi) {
                $peso = $segno * (int) $r->peso;

                return ['protocollo' => $r->numero_protocollo, 'data' => substr((string) $r->data_competenza, 0, 10), 'importo' => $peso,
                    'nel' => (string) ($esercizi[(int) $r->esercizio_id]?->nome ?? ''), 'verso' => in_array((int) $r->esercizio_id, $fino, true) ? 'A' : 'B',
                    'fattura_id' => $r->fattura_id === null ? null : (int) $r->fattura_id, 'fattura' => $r->numero_documento, 'fornitore' => $r->fornitore,
                    'anno_della_data' => substr((string) $r->data_competenza, 0, 4), 'anno_scritto' => isset($esercizi[(int) $r->esercizio_id]) ? AperturaDellEsercizio::anno($esercizi[(int) $r->esercizio_id]) : ''];
            })->filter(fn (array $c) => $c['importo'] !== 0)->values()->all();
    }

    /** @param list<array<string,mixed>> $cause */
    private static function fraseDelleCause(array $cause): string
    {
        $dette = array_map(function (array $c) {
            $che = $c['fattura'] !== null ? 'La fattura ' . ($c['fornitore'] ? $c['fornitore'] . ' ' : '') . 'n. ' . $c['fattura'] : 'La registrazione ' . ($c['protocollo'] ?? 'senza numero');
            $dataDetta = CarbonImmutable::parse($c['data'])->format('d/m/Y');

            return $che . ' di ' . MoneyHelper::format(abs($c['importo'])) . ' è datata il ' . $dataDetta . ' ed è registrata nel ' . ($c['anno_scritto'] !== '' ? $c['anno_scritto'] : $c['nel']) . '.';
        }, array_slice($cause, 0, 3));
        $altre = count($cause) - 3;

        return implode(' ', $dette) . ($altre > 0 ? ' E altre ' . $altre . '.' : '');
    }

    /** Una sola fattura: la sua pagina; altrimenti il controllo delle registrazioni oltre il confine. */
    private static function hrefDelleCause(array $cause, Condominio $condominio, Esercizio $chiuso): ?string
    {
        if ($cause === []) {
            return null;
        }
        if (count($cause) === 1 && $cause[0]['fattura_id'] !== null) {
            return route('admin.gestionale.fatture.show', ['condominio' => $condominio->id, 'fattura' => $cause[0]['fattura_id']], false);
        }

        return route('admin.gestionale.esercizi.rendiconto.controlli', ['condominio' => $condominio->id, 'esercizio' => $chiuso->id], false);
    }

    // --- I condòmini, per persona: approvata, portata, oggi -----------------------------------------------------------------------------------

    /** @return array<string,mixed>|null */
    private static function condomini(Condominio $condominio, Esercizio $chiuso, Esercizio $nuovo, ?ChiusuraEsercizio $chiusura): ?array
    {
        $versione = VersioniDelRendiconto::perLaChiusura($chiuso);
        if ($versione === null) {
            return null;
        }
        $persone = [];
        $registra = function (array $r, string $chiave) use (&$persone) {
            $id = (int) ($r['anagrafica_id'] ?? 0);
            if ($id === 0) {
                return;
            }
            $persone[$id] ??= ['anagrafica_id' => $id, 'nome' => (string) ($r['nome'] ?? ''), 'unita' => [], 'immobili' => [], 'approvato' => 0, 'oggi' => 0, 'portato' => null, 'chiesto_dopo' => 0, 'gia_portate' => 0];
            if (filled($r['unita'] ?? null)) {
                $persone[$id]['unita'][(string) $r['unita']] = true;
            }
            if (($r['immobile_id'] ?? null) !== null) {
                $persone[$id]['immobili'][(int) $r['immobile_id']] = true;
            }
            $persone[$id][$chiave] += (int) ($r['conguaglio'] ?? 0);
        };
        // Le righe «da altre gestioni» (le spese di una sola unità scritte su una gestione che l'esercizio non ha) il riporto le porta: stanno anche in «approvato» e in «oggi».
        foreach ([...$versione['conguaglio']['righe'], ...$versione['conguaglio']['da_altre_gestioni']] as $r) {
            $registra($r, 'approvato');
        }
        $cifreDiOggi = app(CifreDelRendiconto::class)->delConguaglio($chiuso, app(ConguaglioDelRendiconto::class)->leggi($chiuso));
        $diOggi = VersioniDelRendiconto::conguaglioPerLaChiusura($cifreDiOggi);
        foreach ([...$diOggi['righe'], ...$diOggi['da_altre_gestioni']] as $r) {
            $registra($r, 'oggi');
        }

        // La portata: dopo il clic ciò che ha scritto, prima ciò che scriverebbe. Con il riporto rinviato non c'è.
        $frase = null;
        $portata = null;
        if ($chiusura !== null && $chiusura->riportata()) {
            $portata = self::portataScritta($chiusura);
        } elseif ($chiusura !== null) {
            $frase = 'Il conguaglio non è riportato: il riparto aspetta. La colonna «Nel ' . AperturaDellEsercizio::anno($nuovo) . '» si legge dopo che lo si riporta.';
        } else {
            try {
                $anteprima = ChiusuraDellEsercizio::anteprima($condominio, $chiuso, []);
                $portata = $anteprima === null ? null : self::portataPrevista($anteprima->righe);
                $frase = $anteprima === null ? 'Il conguaglio non si riporta con l\'approvazione: la colonna «Nel ' . AperturaDellEsercizio::anno($nuovo) . '» si legge dopo che lo si riporta.' : null;
            } catch (ChiusuraRifiutataException) {
                $frase = 'Il conguaglio non si può ancora riportare: la colonna «Nel ' . AperturaDellEsercizio::anno($nuovo) . '» si legge dopo.';
            }
        }

        // Le scelte del clic per l'inquilino senza rate spostano una parte dell'approvata da una persona all'altra della stessa unità: è voluto, non un errore.
        // Il conguaglio di oggi la sposta anche lui, perché legge la scelta salvata.
        $spostamenti = $chiusura !== null && $chiusura->riportata() ? self::spostamentiDelClic($chiusura, $versione) : ['per' => [], 'frasi' => []];

        $ruoli = self::ruoli($persone);
        $righe = [];
        foreach ($persone + array_fill_keys(array_keys($spostamenti['per']), null) as $id => $p) {
            $p ??= ['nome' => $spostamenti['nomi'][$id] ?? '', 'unita' => [], 'immobili' => [], 'approvato' => 0, 'oggi' => 0];
            $dato = $portata[$id] ?? null;
            $portato = $portata === null ? null : ($dato['portato'] ?? 0);
            $attesa = $p['approvato'] + ($spostamenti['per'][$id] ?? 0);
            $torna = ($portato === null || $portato === $attesa) && $p['oggi'] === $attesa;
            $nota = $spostamenti['frasi'][$id] ?? null;
            $righe[] = ['anagrafica_id' => $id, 'nome' => $p['nome'], 'unita' => implode(', ', array_keys($p['unita'])), 'approvato' => $p['approvato'], 'portato' => $portato,
                // L'unità e il ruolo, per la stampa che li ordina e li dice accanto al nome: la prima unità (per numero) della persona e il ruolo che ha su quelle.
                'immobile_id' => $p['immobili'] === [] ? null : min(array_keys($p['immobili'])), 'ruolo' => $ruoli[$id] ?? null,
                'oggi' => $p['oggi'], 'attesa' => $attesa, 'torna' => $torna,
                'causa' => $torna ? $nota : trim(($nota === null ? '' : $nota . ' ') . self::causaDelCondomino($p, $portato, $dato, $chiuso, $nuovo, $attesa))];
        }
        usort($righe, fn (array $a, array $b) => [$a['torna'] ? 1 : 0, mb_strtolower($a['nome'])] <=> [$b['torna'] ? 1 : 0, mb_strtolower($b['nome'])]);

        return ['totale' => count($righe), 'non_tornano' => count(array_filter($righe, fn (array $r) => ! $r['torna'])), 'frase' => $frase, 'righe' => $righe];
    }

    /**
     * Ciò che il riporto scriverebbe, per persona: il conguaglio meno ciò che è già stato chiesto dopo la versione e già portato, senza le rate che il riporto aggiunge.
     *
     * @param  list<array<string,mixed>>  $righe
     * @return array<int, array{portato:int, chiesto_dopo:int, gia_portate:int}>
     */
    private static function portataPrevista(array $righe): array
    {
        $per = [];
        foreach ($righe as $r) {
            $id = (int) $r['anagrafica_id'];
            $per[$id] ??= ['portato' => 0, 'chiesto_dopo' => 0, 'gia_portate' => 0];
            $per[$id]['portato'] += (int) $r['conguaglio'] - (int) $r['chiesto_dopo'] - (int) $r['gia_portate'];
            $per[$id]['chiesto_dopo'] += (int) $r['chiesto_dopo'];
            $per[$id]['gia_portate'] += (int) $r['gia_portate'];
        }

        return $per;
    }

    /**
     * Ciò che il riporto ha scritto, per persona: i saldi della chiusura, meno le rate mai emesse e non pagate che il riporto aggiunge al conguaglio, e meno l'acconto
     * che entra nel saldo (Coda 1078).
     *
     * L'elenco si fa anche dalle righe della chiusura, non solo dai saldi: chi ha le righe a zero non ha un saldo, ma ha un portato (Coda 1057, prova B). Rossi con
     * il conguaglio a − € 100,00 e la rata non pagata a € 100,00 «nel saldo» non ha nessun saldo nel nuovo anno, e prima risultava «non torna».
     *
     * @return array<int, array{portato:int, chiesto_dopo:int, gia_portate:int}>
     */
    private static function portataScritta(ChiusuraEsercizio $chiusura): array
    {
        $per = [];
        foreach (Saldo::where('chiusura_id', $chiusura->id)->whereNotNull('anagrafica_id')->get(['anagrafica_id', 'saldo_iniziale']) as $s) {
            $per[(int) $s->anagrafica_id]['portato'] = ($per[(int) $s->anagrafica_id]['portato'] ?? 0) + (int) $s->saldo_iniziale;
        }
        foreach ((array) ($chiusura->righe['persone'] ?? []) as $r) {
            $id = (int) ($r['anagrafica_id'] ?? 0);
            if ($id === 0) {
                continue;
            }
            $per[$id]['portato'] ??= 0;
            // L'acconto che entra nel saldo (Coda 1078) non è un conguaglio: è un credito di un'altra cosa, e il confronto con la cifra approvata non lo conta.
            $per[$id]['portato'] -= (int) ($r['mai_emesse'] ?? 0) + (int) ($r['non_pagate'] ?? 0) + (int) ($r['acconto'] ?? 0);
            $per[$id]['chiesto_dopo'] = ($per[$id]['chiesto_dopo'] ?? 0) + (int) ($r['chiesto_dopo'] ?? 0);
            $per[$id]['gia_portate'] = ($per[$id]['gia_portate'] ?? 0) + (int) ($r['gia_portate'] ?? 0);
        }

        return array_map(fn (array $p) => $p + ['chiesto_dopo' => 0, 'gia_portate' => 0], $per);
    }

    /**
     * Il ruolo di ogni persona sulle sue unità («proprietario», «inquilino»): per ogni unità il legame attivo, o l'ultimo; più ruoli diversi si dicono tutti.
     *
     * @param  array<int, array<string,mixed>>  $persone
     * @return array<int, string>
     */
    private static function ruoli(array $persone): array
    {
        $unita = [];
        foreach ($persone as $p) {
            $unita += $p['immobili'];
        }
        if ($persone === [] || $unita === []) {
            return [];
        }
        $visti = [];
        $ruoli = [];
        foreach (DB::table('anagrafica_immobile')->whereIn('anagrafica_id', array_keys($persone))->whereIn('immobile_id', array_keys($unita))
            ->orderByDesc('attivo')->orderByDesc('data_inizio')->orderByDesc('id')->get(['anagrafica_id', 'immobile_id', 'tipologia']) as $l) {
            $chiave = $l->anagrafica_id . '|' . $l->immobile_id;
            if (isset($visti[$chiave]) || ! isset($persone[(int) $l->anagrafica_id]['immobili'][(int) $l->immobile_id])) {
                continue;
            }
            $visti[$chiave] = true;
            $ruolo = RuoloAnagraficaImmobile::tryFrom((string) $l->tipologia);
            $ruoli[(int) $l->anagrafica_id][] = $ruolo === null ? (string) $l->tipologia : mb_strtolower($ruolo->label());
        }

        return array_map(fn (array $r) => implode(', ', array_values(array_unique($r))), $ruoli);
    }

    /**
     * Le scelte del clic per l'inquilino senza rate che spostano una parte del conguaglio approvato fra le persone della stessa unità e gestione («All'inquilino»,
     * «Due importi»): per persona quanto (il riporto meno la versione), il nome di chi nella versione non c'era, e la frase che lo dice a tutte e due.
     *
     * @param  array<string,mixed>  $versione
     * @return array{per: array<int,int>, nomi: array<int,string>, frasi: array<int,string>}
     */
    private static function spostamentiDelClic(ChiusuraEsercizio $chiusura, array $versione): array
    {
        $dette = [SceltaInquilinoSenzaRate::AL_CONDOMINIO => '«All\'inquilino»', SceltaInquilinoSenzaRate::DUE_IMPORTI => '«Due importi»'];
        $unita = [];
        foreach ((array) ($chiusura->scelte['inquilini'] ?? []) as $i) {
            if (isset($dette[$i['scelta'] ?? ''])) {
                $unita[(int) $i['gestione_id'] . '|' . (int) $i['immobile_id']] = $dette[$i['scelta']];
            }
        }
        $diff = [];
        $nomi = [];
        $conta = function (array $r, int $segno) use ($unita, &$diff, &$nomi) {
            $k = (int) ($r['gestione_id'] ?? 0) . '|' . (int) ($r['immobile_id'] ?? 0);
            $id = (int) ($r['anagrafica_id'] ?? 0);
            if (isset($unita[$k]) && $id !== 0) {
                $diff[$k][$id] = ($diff[$k][$id] ?? 0) + $segno * (int) ($r['conguaglio'] ?? 0);
                $nomi[$id] ??= (string) ($r['nome'] ?? '');
            }
        };
        foreach ($unita === [] ? [] : $versione['conguaglio']['righe'] as $r) {
            $conta($r, -1);
        }
        foreach ($unita === [] ? [] : (array) ($chiusura->righe['persone'] ?? []) as $r) {
            $conta($r, 1);
        }
        $per = [];
        $frasi = [];
        foreach ($diff as $k => $persone) {
            $persone = array_filter($persone);
            $da = array_keys(array_filter($persone, fn (int $d) => $d < 0));
            $a = array_keys(array_filter($persone, fn (int $d) => $d > 0));
            // Solo uno spostamento vero: chi perde e chi prende, per la stessa cifra. Il resto lo dice la causa.
            if ($da === [] || $a === [] || array_sum($persone) !== 0) {
                continue;
            }
            $chi = fn (array $ids) => implode(', ', array_map(fn (int $id) => $nomi[$id], $ids));
            $frase = 'Con la scelta ' . $unita[$k] . ' del clic, ' . MoneyHelper::format((int) array_sum(array_filter($persone, fn (int $d) => $d > 0)))
                . ' passano da ' . $chi($da) . ' a ' . $chi($a) . '.';
            foreach ($persone as $id => $d) {
                $per[$id] = ($per[$id] ?? 0) + $d;
                $frasi[$id] = isset($frasi[$id]) ? $frasi[$id] . ' ' . $frase : $frase;
            }
        }

        return ['per' => $per, 'nomi' => $nomi, 'frasi' => $frasi];
    }

    private static function causaDelCondomino(array $p, ?int $portato, ?array $dato, Esercizio $chiuso, Esercizio $nuovo, ?int $attesa = null): string
    {
        $vecchio = AperturaDellEsercizio::anno($chiuso);
        $nuovoAnno = AperturaDellEsercizio::anno($nuovo);
        $attesa ??= $p['approvato'];
        if ($portato !== null && $portato !== $attesa) {
            if (($dato['chiesto_dopo'] ?? 0) !== 0) {
                return 'Dopo la versione approvata sono stati chiesti ' . MoneyHelper::format(abs($dato['chiesto_dopo'])) . ' con un piano o un addebito: nel ' . $nuovoAnno . ' si porta il resto.';
            }
            if (($dato['gia_portate'] ?? 0) !== 0) {
                return 'Una chiusura di prima ne ha già portati ' . MoneyHelper::format(abs($dato['gia_portate'])) . '.';
            }

            return 'Nel ' . $nuovoAnno . ' c\'è una cifra diversa da quella approvata: il riporto non è quello della versione.';
        }
        $differenza = $p['oggi'] - $attesa;

        return 'Nel ' . $nuovoAnno . ' passa la cifra approvata. I ' . MoneyHelper::format(abs($differenza)) . ' ' . ($differenza > 0 ? 'in più' : 'in meno')
            . ' di oggi restano nel ' . $vecchio . ': sono registrazioni fatte dopo la versione approvata.';
    }

    /**
     * Le tre voci dei condòmini: a debito, a credito, netto, per l'approvata e per la portata. Mai un totale solo.
     *
     * @param  array<string,mixed>  $condomini
     * @return list<array<string,mixed>>
     */
    private static function vociDeiCondomini(array $condomini): array
    {
        $conPortata = array_filter($condomini['righe'], fn (array $r) => $r['portato'] !== null) !== [];
        $debito = fn (string $k) => (int) array_sum(array_map(fn (array $r) => max(0, (int) $r[$k]), $condomini['righe']));
        $credito = fn (string $k) => (int) array_sum(array_map(fn (array $r) => max(0, -(int) $r[$k]), $condomini['righe']));
        $netto = fn (string $k) => (int) array_sum(array_column($condomini['righe'], $k));
        // A debito e a credito tornano con le scelte del clic che spostano una parte all'inquilino: la differenza c'è, ed è detta una volta sola.
        $voce = function (string $chiave, string $etichetta, int $prima, ?int $dopo, ?int $attesa = null) {
            $attesa ??= $prima;

            return ['chiave' => $chiave, 'etichetta' => $etichetta, 'prima' => $prima, 'dopo' => $dopo, 'differenza' => $dopo === null ? null : $dopo - $prima,
                'torna' => $dopo === null || $dopo === $attesa, 'spostata' => $dopo !== null && $dopo !== $prima && $dopo === $attesa,
                'frase' => null, 'href' => null, 'cassetto' => null];
        };
        $voci = [
            $voce('condomini_debito', 'Condòmini, a debito', $debito('approvato'), $conPortata ? $debito('portato') : null, $debito('attesa')),
            $voce('condomini_credito', 'Condòmini, a credito', $credito('approvato'), $conPortata ? $credito('portato') : null, $credito('attesa')),
            $voce('condomini_netto', 'Condòmini, netto', $netto('approvato'), $conPortata ? $netto('portato') : null),
        ];
        $spostate = array_keys(array_filter($voci, fn (array $v) => $v['spostata']));
        if ($spostate !== []) {
            $voci[$spostate[0]]['frase'] = (count($spostate) === 2 ? 'le due differenze, a debito e a credito, sono' : 'la differenza è')
                . ' la parte dell\'inquilino senza rate che passa con la scelta del clic; i condòmini, qui sotto, dicono chi.';
        }

        return array_map(function (array $v) {
            unset($v['spostata']);

            return $v;
        }, $voci);
    }
}
