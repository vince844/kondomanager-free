<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Models\Anagrafica;
use App\Models\Esercizio;
use App\Models\Saldo;
use App\Services\Gestionale\Debiti\OriginePregresso;
use App\Services\Gestionale\Esercizi\RiepilogoDellApertura;

/**
 * La riga rapida in testa all'estratto conto di una persona, per rispondere subito a una telefonata: quanto resta da pagare delle rate degli esercizi
 * finiti prima, per anno, e i saldi che il nuovo esercizio ha riportato, con l'origine dichiarata. C'è solo quando in testa alla pagina è l'esercizio
 * in corso; con un altro esercizio in testa, o senza niente da dire, è `null`.
 *
 * Le rate sono quelle del riepilogo dell'apertura (`RiepilogoDellApertura::residuiDegliAnniPrima`), filtrate per la persona. I saldi sono le righe
 * `saldi` dell'esercizio in corso, nel condominio, della persona o delle sue unità senza persona (con `unita`, solo se quel saldo è suo: Coda 1246), diverse da zero, senza quelle dei passaggi di titolarità (`subentro_id`,
 * `passaggio_id`): quelle hanno la loro nota. Due saldi con la stessa origine e lo stesso segno si sommano. Dopo una successione con «Arretrato agli eredi» il
 * saldo del defunto lo leggono gli eredi, ognuno per la sua parte (decisione 1750, {@see SaldiRiportatiAgliEredi}). Tutto in centesimi; positivo = debito,
 * negativo = credito.
 *
 * Decisione 1222 (1): anche il conguaglio di un passaggio che nessun piano ha ancora preso e che sta in un esercizio finito prima (la vendita del
 * 01/07/2026 nei saldi del 2026, il 04/01/2027 con il 2027 in testa). Il saldo del 2027 non lo conta e la scheda del credito sì: senza questa riga la
 * pagina diceva «Saldo € 0,00» a chi ha € 1.814,79 da versare. Le righe sono quelle di `CreditoService::saldiDelPassaggio`, nello stesso perimetro,
 * per passaggio e per esercizio.
 */
final class RigaRapidaDellEstrattoConto
{
    /**
     * @return null|array{
     *     rate: list<array{esercizio_id: int, anno: string, numero: int, totale_cents: int}>,
     *     rate_totale_cents: int,
     *     saldi: list<array{importo_cents: int, etichetta: string, esercizio_origine_anno: ?string, unita: ?string, di_cents?: int, ereditato_da?: string, agli_eredi_cents?: int}>,
     *     conguagli: list<array{importo_cents: int, passaggio: string, anno: string}>, «passaggio» con la preposizione: «della vendita del 01/07/2026»,
     *     anno_in_corso: string
     * }
     */
    public function per(?Esercizio $inTesta, ?Esercizio $aperto, Anagrafica $anagrafica): ?array
    {
        if ($inTesta === null || $aperto === null || (int) $inTesta->id !== (int) $aperto->id) {
            return null;
        }

        $rate = array_map(fn (array $r) => ['esercizio_id' => (int) $r['esercizio']->id, 'anno' => EstrattoContoDellaPersona::anno($r['esercizio']),
            'numero' => $r['numero'], 'totale_cents' => $r['totale_cents']], RiepilogoDellApertura::residuiDegliAnniPrima($aperto, (int) $anagrafica->id));
        $saldi = $this->saldiRiportati($aperto, $anagrafica);
        $conguagli = $this->conguagliDegliAnniPrima($aperto, $anagrafica);

        if ($rate === [] && $saldi === [] && $conguagli === []) {
            return null;
        }

        return ['rate' => $rate, 'rate_totale_cents' => (int) array_sum(array_column($rate, 'totale_cents')), 'saldi' => $saldi, 'conguagli' => $conguagli,
            'anno_in_corso' => EstrattoContoDellaPersona::anno($aperto)];
    }

    /**
     * Le righe del conguaglio dei passaggi della persona che nessun piano ha preso (`is_applicato` falso, `subentro_id` o `passaggio_id`, come
     * `CreditoService::saldiDelPassaggio`) e che stanno in un esercizio diverso da `$esercizioId`: quelle che la scheda del credito conta e il saldo di
     * quell'esercizio no. Le righe senza esercizio non stanno in nessun saldo e restano fuori.
     *
     * @return \Illuminate\Support\Collection<int, Saldo>
     */
    public static function conguagliFuoriDa(int $condominioId, int $anagraficaId, int $esercizioId): \Illuminate\Support\Collection
    {
        return Saldo::where('condominio_id', $condominioId)->where('anagrafica_id', $anagraficaId)->where('is_applicato', false)
            ->where(fn ($q) => $q->whereNotNull('subentro_id')->orWhereNotNull('passaggio_id'))
            ->whereNotNull('esercizio_id')->where('esercizio_id', '!=', $esercizioId)->where('saldo_iniziale', '!=', 0)
            ->orderBy('id')->get(['id', 'esercizio_id', 'subentro_id', 'passaggio_id', 'saldo_iniziale']);
    }

    /** @return list<array{importo_cents: int, passaggio: string, anno: string}> */
    private function conguagliDegliAnniPrima(Esercizio $inCorso, Anagrafica $anagrafica): array
    {
        $righe = self::conguagliFuoriDa((int) $inCorso->condominio_id, (int) $anagrafica->id, (int) $inCorso->id);
        if ($righe->isEmpty()) {
            return [];
        }
        $esercizi = Esercizio::whereIn('id', $righe->pluck('esercizio_id')->unique()->all())->get()->keyBy('id');
        $passaggi = \App\Models\Gestionale\Subentro::whereIn('id', $righe->pluck('subentro_id')->filter()->unique()->all())->get()->keyBy('id');

        $gruppi = [];
        foreach ($righe as $riga) {
            $chiave = $riga->esercizio_id . '|' . ($riga->subentro_id ?? 'p' . $riga->passaggio_id);
            $passaggio = $riga->subentro_id !== null && isset($passaggi[$riga->subentro_id])
                ? \App\Services\Subentro\FermataDopoScrivi::di(\App\Services\Subentro\FermataDopoScrivi::passaggioInParole($passaggi[$riga->subentro_id]))
                : 'di un passaggio';
            $gruppi[$chiave] ??= ['importo_cents' => 0, 'passaggio' => $passaggio, 'anno' => EstrattoContoDellaPersona::anno($esercizi[$riga->esercizio_id]),
                'data_inizio' => $esercizi[$riga->esercizio_id]->data_inizio?->toDateString()];
            $gruppi[$chiave]['importo_cents'] += (int) $riga->saldo_iniziale;
        }
        // Dal più vecchio, come le rate; una coppia che si annulla nella stessa persona non dice niente.
        $gruppi = array_filter($gruppi, fn (array $g) => $g['importo_cents'] !== 0);
        usort($gruppi, fn (array $a, array $b) => strcmp((string) $a['data_inizio'], (string) $b['data_inizio']));

        return array_map(fn (array $g) => ['importo_cents' => $g['importo_cents'], 'passaggio' => $g['passaggio'], 'anno' => $g['anno']], $gruppi);
    }

    /** @return list<array{importo_cents: int, etichetta: string, esercizio_origine_anno: ?string, unita: ?string, di_cents?: int, ereditato_da?: string, agli_eredi_cents?: int}> */
    private function saldiRiportati(Esercizio $inCorso, Anagrafica $anagrafica): array
    {
        // Le unità della persona in questo condominio, le stesse della card «Unità immobiliari»: un saldo dell'unità senza persona può essere suo.
        $unita = $anagrafica->immobili()->where('immobili.condominio_id', $inCorso->condominio_id)->get()->keyBy('id');

        // Decisione 1750: anche i saldi di chi gli ha lasciato l'arretrato, che la riga segue ({@see SaldiRiportatiAgliEredi}).
        $eredi = new SaldiRiportatiAgliEredi((int) $inCorso->condominio_id);
        $io = (int) $anagrafica->id;

        $righe = Saldo::query()->with('esercizioOrigine')
            ->where('esercizio_id', $inCorso->id)->where('condominio_id', $inCorso->condominio_id)
            ->where(fn ($q) => $q->whereIn('anagrafica_id', [$io, ...$eredi->defuntiDi($io)])
                ->orWhere(fn ($u) => $u->whereNull('anagrafica_id')->whereIn('immobile_id', $unita->keys()->all())))
            ->where('saldo_iniziale', '!=', 0)->whereNull('subentro_id')->whereNull('passaggio_id')
            ->orderBy('id')->get();

        $gruppi = $successioni = [];
        foreach ($righe as $riga) {
            // Coda 1246: il saldo dell'unità lo legge chi ce l'ha (il piano, o la sua regola), non chi l'unità l'ha comprata dopo. Se non si sa di chi è, chi ha l'unità.
            $lettori = $eredi->chiLegge($riga);
            if ($lettori !== null && ! isset($lettori[$io])) {
                continue;
            }
            $mio = $lettori[$io] ?? ['importo' => (int) $riga->saldo_iniziale, 'di' => null, 'ereditato_da' => null, 'agli_eredi' => null];
            $origine = $riga->esercizioOrigine;
            $voce = $riga->origine_dichiarata === OriginePregresso::ESERCIZIO && $origine === null ? OriginePregresso::NON_DICHIARATA : ($riga->origine_dichiarata ?? OriginePregresso::NON_DICHIARATA);
            // In questa pagina «dovuto con questo piano» non indica un piano: si dice con le rate dell'esercizio in corso.
            $etichetta = $voce === OriginePregresso::CON_IL_PIANO
                ? 'chiesto con le rate del ' . EstrattoContoDellaPersona::anno($inCorso)
                : OriginePregresso::etichetta(['origine' => $voce, 'esercizio' => $origine === null ? null : ['nome' => $origine->nome]]);
            $nomeUnita = $riga->anagrafica_id === null ? $this->nomeDellUnita($unita[$riga->immobile_id]) : null;
            $chiave = implode('|', [$etichetta, $mio['importo'] > 0 ? '+' : '-', $nomeUnita ?? '', $mio['ereditato_da'] ?? '', $mio['agli_eredi'] === null ? '' : 'resto']);
            $gruppi[$chiave] ??= ['importo_cents' => 0, 'etichetta' => $etichetta, 'esercizio_origine_anno' => $origine === null ? null : EstrattoContoDellaPersona::anno($origine), 'unita' => $nomeUnita];
            $gruppi[$chiave]['importo_cents'] += $mio['importo'];
            // Le parole della successione ci sono solo dove c'è una successione: il saldo intero, da chi arriva, quanto è passato agli eredi.
            $successioni[$chiave] ??= ['di_cents' => 0, 'ereditato_da' => $mio['ereditato_da'], 'agli_eredi_cents' => 0];
            $successioni[$chiave]['di_cents'] += $mio['di'] ?? $mio['importo'];
            $successioni[$chiave]['agli_eredi_cents'] += (int) $mio['agli_eredi'];
        }
        foreach ($gruppi as $chiave => $g) {
            $extra = $successioni[$chiave];
            $gruppi[$chiave] = $g + array_filter(['di_cents' => $extra['di_cents'] === $g['importo_cents'] ? null : $extra['di_cents']] + $extra);
        }

        return array_values($gruppi);
    }

    /** Il nome dell'unità come lo scrive la card «Unità immobiliari»: «Int. 1 - P. terra», senza interno il nome. */
    private function nomeDellUnita(\App\Models\Immobile $immobile): string
    {
        $base = $immobile->interno ? "Int. {$immobile->interno}" : ($immobile->nome ?: 'Unità');

        return $immobile->piano ? "{$base} - P. {$immobile->piano}" : $base;
    }
}
