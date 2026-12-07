<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Tabelle;

use App\Models\Gestione;
use App\Models\Tabella;
use App\Services\RegistroModifiche\GestiDelRegistro;
use App\Services\RegistroModifiche\Gesto;
use App\Services\RegistroModifiche\RegistroModifiche;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * La tabella «in due passaggi» (issue #75): la spesa si divide prima fra gli edifici, con una riga per palazzina, poi dentro ogni edificio con la sua
 * tabella interna. Qui si fa il conto, e **il risultato si scrive sulle unità**, in `quote_tabella`: il motore di riparto, il preventivo per l'assemblea,
 * il già versato, i controlli del conguaglio e la sala leggono già quella tabella, e non devono imparare la moltiplicazione.
 *
 * ## Il conto
 *
 * Per ogni unità: `valore dell'edificio × millesimo interno / totale della tabella interna`, cioè la formula della issue («valore dell'edificio / totale
 * × millesimo interno / totale interno × totale») con il totale del primo passaggio che si semplifica. Il valore si scrive con **cinque decimali**, quelli
 * della colonna (`decimal(12,5)`).
 *
 * ## La quadratura
 *
 * Arrotondare ogni unità per conto suo lascerebbe un edificio a 160,99999 o a 161,00002: le unità di un edificio devono fare **esattamente** il valore
 * dell'edificio, o la parte che manca la pagherebbero gli altri edifici (il motore normalizza su `valore / somma dei valori`). Il conto è quindi in
 * centomillesimi interi: ogni unità prende la parte intera, e i centomillesimi che avanzano vanno alle unità con il resto più grande (a pari resto, a
 * quella con l'id più basso: lo stesso conto dà sempre lo stesso risultato).
 *
 * ## L'edificio che non è pronto
 *
 * Un edificio senza tabella interna, o con una tabella interna non compilata per intero, **non scrive nessuna unità**: una parte non si inventa. La
 * tabella resta zoppa, e {@see fermoDellaGenerazione()} ferma la generazione del piano dicendo quale edificio e perché, come oggi fa un millesimo non
 * compilato. Senza il fermo la parte di quell'edificio finirebbe addosso agli altri nove.
 */
final class TabellaInDuePassaggi
{
    /** I decimali che la colonna conserva: `quote_tabella.valore` e `tabelle_primo_passaggio.valore` sono `decimal(12,5)`. */
    private const DECIMALI = 5;

    /**
     * Gli edifici che non sono pronti, con il motivo in una frase.
     *
     * @return list<array{palazzina_id: int, edificio: string, motivo: string}>
     */
    public static function incompleti(Tabella $tabella): array
    {
        $fuori = [];
        foreach (self::righe($tabella) as $riga) {
            $motivo = self::motivo($riga, (int) $tabella->id);
            if ($motivo !== null) {
                $fuori[] = ['palazzina_id' => (int) $riga->palazzina_id, 'edificio' => (string) $riga->edificio, 'motivo' => $motivo];
            }
        }

        return $fuori;
    }

    /**
     * I valori delle unità e, per ognuna, da dove vengono.
     *
     * @return array<int, array{valore: string, passaggi: list<array{edificio: string, valore_edificio: string, millesimo: string, totale_interno: string}>}>
     */
    public static function calcola(Tabella $tabella): array
    {
        $unita = [];
        foreach (self::righe($tabella) as $riga) {
            if (self::motivo($riga, (int) $tabella->id) !== null) {
                continue;
            }
            $quote = DB::table('quote_tabella')->where('tabella_id', $riga->tabella_interna_id)->orderBy('immobile_id')->pluck('valore', 'immobile_id');
            $totaleInterno = self::somma($quote->all());
            $edificio = self::interi((string) $riga->valore);
            $totale = self::interi($totaleInterno);

            // La parte intera di ognuno, in centomillesimi, e il resto.
            $parti = [];
            $assegnati = '0';
            foreach ($quote as $immobileId => $millesimo) {
                $prodotto = bcmul($edificio, self::interi((string) $millesimo), 0);
                $intera = bcdiv($prodotto, $totale, 0);
                $parti[(int) $immobileId] = ['intera' => $intera, 'resto' => bcmod($prodotto, $totale, 0), 'millesimo' => (string) $millesimo];
                $assegnati = bcadd($assegnati, $intera, 0);
            }

            // I centomillesimi che avanzano, uno a testa, a chi ha il resto più grande.
            $avanzo = (int) bcsub($edificio, $assegnati, 0);
            $ordine = array_keys($parti);
            usort($ordine, fn (int $a, int $b) => bccomp($parti[$b]['resto'], $parti[$a]['resto'], 0) ?: $a <=> $b);
            foreach (array_slice($ordine, 0, max(0, $avanzo)) as $immobileId) {
                $parti[$immobileId]['intera'] = bcadd($parti[$immobileId]['intera'], '1', 0);
            }

            foreach ($parti as $immobileId => $parte) {
                $valore = self::daInteri($parte['intera']);
                $unita[$immobileId] ??= ['valore' => '0.00000', 'passaggi' => []];
                $unita[$immobileId]['valore'] = bcadd($unita[$immobileId]['valore'], $valore, self::DECIMALI);
                $unita[$immobileId]['passaggi'][] = [
                    'edificio' => (string) $riga->edificio,
                    'valore_edificio' => bcadd((string) $riga->valore, '0', self::DECIMALI),
                    'millesimo' => bcadd($parte['millesimo'], '0', self::DECIMALI),
                    'totale_interno' => $totaleInterno,
                ];
            }
        }
        ksort($unita);

        return $unita;
    }

    /**
     * Rifà i valori delle unità e li scrive in `quote_tabella`, con una riga nel registro delle modifiche se qualcosa è cambiato. Si chiama nello stesso
     * salvataggio di ciò che l'ha reso necessario: una riga del primo passaggio, o i millesimi di una tabella interna.
     *
     * @return int quante unità sono cambiate (scritte, cambiate o tolte)
     */
    public static function ricalcola(Tabella $tabella, ?int $utenteId = null, ?string $perche = null): int
    {
        if (! $tabella->inDuePassaggi()) {
            return 0;
        }

        $cambiate = 0;
        $prima = GestiDelRegistro::millesimi($tabella);
        $gesto = Gesto::sulModello($tabella)->soloSeCambia()->allaFine(function (Gesto $g) use ($prima, $tabella, $perche) {
            $campi = GestiDelRegistro::campiDeiMillesimi($prima, GestiDelRegistro::millesimi($tabella), self::DECIMALI);
            $g->campi($campi)->riepilogo('Millesimi della tabella in due passaggi «' . $tabella->nome . '» ricalcolati'
                . ($perche !== null ? ' (' . $perche . ')' : '') . ': ' . count($campi) . (count($campi) === 1 ? ' unità cambiata' : ' unità cambiate'));
        });

        RegistroModifiche::durante($gesto, function () use ($tabella, $utenteId, &$cambiate) {
            DB::transaction(function () use ($tabella, $utenteId, &$cambiate) {
                $nuovi = self::calcola($tabella);
                $esistenti = DB::table('quote_tabella')->where('tabella_id', $tabella->id)->get(['id', 'immobile_id', 'valore'])->keyBy('immobile_id');
                $adesso = now();

                foreach ($nuovi as $immobileId => $dati) {
                    $riga = $esistenti->get($immobileId);
                    if ($riga === null) {
                        DB::table('quote_tabella')->insert(['tabella_id' => $tabella->id, 'immobile_id' => $immobileId, 'valore' => $dati['valore'],
                            'created_by' => $utenteId, 'updated_by' => $utenteId, 'created_at' => $adesso, 'updated_at' => $adesso]);
                        $cambiate++;
                    } elseif ($riga->valore === null || bccomp((string) $riga->valore, $dati['valore'], self::DECIMALI) !== 0) {
                        DB::table('quote_tabella')->where('id', $riga->id)->update(['valore' => $dati['valore'], 'updated_by' => $utenteId, 'updated_at' => $adesso]);
                        $cambiate++;
                    }
                }

                $daTogliere = $esistenti->keys()->diff(array_keys($nuovi));
                if ($daTogliere->isNotEmpty()) {
                    $cambiate += DB::table('quote_tabella')->where('tabella_id', $tabella->id)->whereIn('immobile_id', $daTogliere->all())->delete();
                }
            });
        });

        return $cambiate;
    }

    /** Le tabelle in due passaggi che usano questa come tabella interna: cambiati i suoi millesimi, vanno rifatte. @return Collection<int, Tabella> */
    public static function cheUsano(Tabella $interna): Collection
    {
        return Tabella::query()->where('formazione', Tabella::DUE_PASSAGGI)
            ->whereIn('id', DB::table('tabelle_primo_passaggio')->where('tabella_interna_id', $interna->id)->select('tabella_id'))
            ->orderBy('id')->get();
    }

    /** Rifà le tabelle in due passaggi che usano questa come tabella interna. */
    public static function ricalcolaChiUsa(Tabella $interna, ?int $utenteId = null): void
    {
        foreach (self::cheUsano($interna) as $tabella) {
            self::ricalcola($tabella, $utenteId, 'sono cambiati i millesimi di «' . $interna->nome . '»');
        }
    }

    /**
     * La frase che ferma la generazione di un piano: una voce di spesa della gestione è ripartita con una tabella in due passaggi che ha un edificio non
     * pronto. `null` se è tutto a posto.
     */
    public static function fermoDellaGenerazione(Gestione $gestione): ?string
    {
        $tabelle = Tabella::query()->where('formazione', Tabella::DUE_PASSAGGI)
            ->whereIn('id', DB::table('conto_tabella_millesimale')
                ->join('conti', 'conti.id', '=', 'conto_tabella_millesimale.conto_id')
                ->join('piani_conti', 'piani_conti.id', '=', 'conti.piano_conto_id')
                ->where('piani_conti.gestione_id', $gestione->id)
                ->select('conto_tabella_millesimale.tabella_id'))
            ->orderBy('id')->get();

        $frasi = [];
        foreach ($tabelle as $tabella) {
            if (! DB::table('tabelle_primo_passaggio')->where('tabella_id', $tabella->id)->exists()) {
                $frasi[] = 'la tabella «' . $tabella->nome . '» è in due passaggi ma non ha nessun edificio';

                continue;
            }
            foreach (self::incompleti($tabella) as $edificio) {
                $frasi[] = 'nella tabella «' . $tabella->nome . '» l\'edificio «' . $edificio['edificio'] . '» ' . $edificio['motivo'];
            }
        }

        return $frasi === [] ? null
            : 'Il piano non si genera: ' . implode('; ', $frasi) . '. Finché un edificio non è pronto la sua parte non si può dividere fra le sue unità, '
                . 'e finirebbe addosso agli altri edifici. Completa la tabella interna, o sceglila nella pagina «Edifici» della tabella, e genera di nuovo.';
    }

    /** Le righe del primo passaggio con il nome dell'edificio e lo stato della tabella interna. */
    private static function righe(Tabella $tabella): Collection
    {
        return DB::table('tabelle_primo_passaggio as r')
            ->join('palazzine as p', 'p.id', '=', 'r.palazzina_id')
            ->leftJoin('tabelle as i', 'i.id', '=', 'r.tabella_interna_id')
            ->where('r.tabella_id', $tabella->id)
            ->orderBy('p.name')->orderBy('r.id')
            ->get(['r.id', 'r.palazzina_id', 'r.tabella_interna_id', 'r.valore', 'p.name as edificio', 'i.nome as interna', 'i.formazione as formazione_interna']);
    }

    /** Perché l'edificio di questa riga non è pronto; `null` se lo è. */
    private static function motivo(object $riga, int $tabellaId): ?string
    {
        if ($riga->valore === null) {
            return 'non ha il suo valore';
        }
        if ($riga->tabella_interna_id === null) {
            return 'non ha una tabella interna';
        }
        if ((int) $riga->tabella_interna_id === $tabellaId || $riga->formazione_interna === Tabella::DUE_PASSAGGI) {
            return 'ha come tabella interna «' . $riga->interna . '», che è a sua volta in due passaggi';
        }
        $quote = DB::table('quote_tabella')->where('tabella_id', $riga->tabella_interna_id)->pluck('valore');
        if ($quote->isEmpty()) {
            return 'ha la tabella interna «' . $riga->interna . '» senza unità';
        }
        $vuoti = $quote->filter(fn ($v) => $v === null)->count();
        if ($vuoti > 0) {
            return 'ha la tabella interna «' . $riga->interna . '» con ' . ($vuoti === 1 ? 'un millesimo non compilato' : $vuoti . ' millesimi non compilati');
        }
        if (bccomp(self::somma($quote->all()), '0', self::DECIMALI) <= 0) {
            return 'ha la tabella interna «' . $riga->interna . '» con il totale a zero';
        }

        return null;
    }

    /** @param array<int|string, string|null> $valori */
    private static function somma(array $valori): string
    {
        return array_reduce($valori, fn (string $s, $v) => bcadd($s, (string) ($v ?? '0'), self::DECIMALI), '0.00000');
    }

    /** Un valore in centomillesimi interi. */
    private static function interi(string $valore): string
    {
        return bcmul($valore, '100000', 0);
    }

    private static function daInteri(string $interi): string
    {
        return bcdiv($interi, '100000', self::DECIMALI);
    }
}
