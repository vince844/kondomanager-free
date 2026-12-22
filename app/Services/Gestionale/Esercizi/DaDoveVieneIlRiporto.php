<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Saldo;

/**
 * Da dove viene un importo riportato (Coda 1115, decisioni 1523 e 1530): la scritta del saldo riportato («Dal 2026: conguaglio € 100,00») e la causale
 * «Rata 4, riportata nel 2027» portano alla scheda «Conguaglio» dell'esercizio approvato, filtrata sulla persona (`?solo=p…`). Il caso: Rossi chiede da dove
 * vengono i € 300,00 del suo saldo iniziale, e l'amministratore arriva dalla scritta alla riga di Rossi nel conguaglio del 2026.
 *
 * Gli indirizzi sono del gestionale: li chiedono solo i controller dello studio (la pagina dei saldi e l'estratto conto della persona). Il servizio
 * dell'estratto conto non ne scrive, e il portale dei condòmini e le stampe lo leggono senza.
 */
final class DaDoveVieneIlRiporto
{
    /** La scheda «Conguaglio» dell'esercizio approvato, sulla riga della persona. */
    public static function indirizzo(int $condominioId, int $esercizioId, int $anagraficaId): string
    {
        return route('admin.gestionale.esercizi.rendiconto.conguaglio', ['condominio' => $condominioId, 'esercizio' => $esercizioId, 'solo' => 'p' . $anagraficaId], false);
    }

    /**
     * L'esercizio approvato da cui viene ogni chiusura, in una query.
     *
     * @param  iterable<int|string|null>  $chiusure
     * @return array<int,int> chiusura => esercizio
     */
    public static function eserciziDelleChiusure(iterable $chiusure): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', is_array($chiusure) ? $chiusure : iterator_to_array($chiusure, false)))));
        if ($ids === []) {
            return [];
        }

        return ChiusuraEsercizio::whereIn('id', $ids)->pluck('esercizio_id', 'id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * L'indirizzo per un saldo del riporto: l'esercizio d'origine del saldo (il riporto lo scrive), o quello della sua chiusura. Null per un saldo che non viene
     * da una chiusura, senza persona (il saldo dell'unità) o senza un esercizio d'origine: la scritta resta testo.
     *
     * @param  array<int,int>  $origini  da {@see eserciziDelleChiusure()}
     */
    public static function perIlSaldo(Saldo $saldo, array $origini): ?string
    {
        if ($saldo->chiusura_id === null || $saldo->anagrafica_id === null) {
            return null;
        }
        $origine = $saldo->esercizio_origine_id ?? ($origini[(int) $saldo->chiusura_id] ?? null);

        return $origine === null ? null : self::indirizzo((int) $saldo->condominio_id, (int) $origine, (int) $saldo->anagrafica_id);
    }

    /**
     * Le scritte dei saldi riportati che stanno nel «Saldo iniziale» dell'estratto conto della persona, ognuna con il suo indirizzo. Il saldo iniziale è
     * l'apertura dell'esercizio più vecchio fra quelli mostrati: i saldi di una chiusura ci stanno quando sono scritti in quell'esercizio (le scritture di
     * chiusura non sono nel libro, e i saldi degli esercizi prima non entrano nell'apertura). Senza la scritta, niente.
     *
     * @return list<array{descrizione: string, href: ?string}>
     */
    public static function nelSaldoIniziale(int $condominioId, int $esercizioId, int $anagraficaId): array
    {
        $saldi = Saldo::where('condominio_id', $condominioId)->where('esercizio_id', $esercizioId)->where('anagrafica_id', $anagraficaId)
            ->whereNotNull('chiusura_id')->where('saldo_iniziale', '!=', 0)->orderBy('id')
            ->get(['id', 'condominio_id', 'anagrafica_id', 'chiusura_id', 'esercizio_origine_id', 'descrizione']);
        $origini = self::eserciziDelleChiusure($saldi->pluck('chiusura_id'));

        return $saldi->filter(fn (Saldo $s) => filled($s->descrizione))
            ->map(fn (Saldo $s) => ['descrizione' => (string) $s->descrizione, 'href' => self::perIlSaldo($s, $origini)])->values()->all();
    }

    /**
     * Le righe dell'estratto conto con l'indirizzo sulle righe del riporto («Rata 4, riportata nel 2027»): il conguaglio dell'esercizio della chiusura,
     * quello approvato, non il nuovo. Le altre righe restano come sono.
     *
     * @param  iterable<array<string,mixed>>  $righe
     * @return list<array<string,mixed>>
     */
    public static function nelleRighe(iterable $righe, int $condominioId, int $anagraficaId): array
    {
        $esito = [];
        foreach ($righe as $r) {
            $esito[] = isset($r['riporto_esercizio_id']) ? $r + ['riporto_href' => self::indirizzo($condominioId, (int) $r['riporto_esercizio_id'], $anagraficaId)] : $r;
        }

        return $esito;
    }
}
