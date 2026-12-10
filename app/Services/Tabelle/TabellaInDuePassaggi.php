<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Tabelle;

use App\Models\Tabella;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * La tabella «in due passaggi» (issue #75): la spesa si divide prima fra gli edifici, con una riga per palazzina, poi dentro ogni edificio con la sua
 * tabella interna.
 *
 * Qui le letture che servono alla pagina «Edifici»: quali edifici non sono pronti e perché, e quali tabelle in due passaggi usano una tabella come
 * tabella interna. Il conto dei valori delle unità e il loro ricalcolo arrivano con la seconda PR della #75.
 *
 * ## L'edificio che non è pronto
 *
 * Un edificio senza il suo valore, senza tabella interna, o con una tabella interna non compilata per intero non è pronto: una parte non si inventa.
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

    /** Le tabelle in due passaggi che usano questa come tabella interna. @return Collection<int, Tabella> */
    public static function cheUsano(Tabella $interna): Collection
    {
        return Tabella::query()->where('formazione', Tabella::DUE_PASSAGGI)
            ->whereIn('id', DB::table('tabelle_primo_passaggio')->where('tabella_interna_id', $interna->id)->select('tabella_id'))
            ->orderBy('id')->get();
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
}
