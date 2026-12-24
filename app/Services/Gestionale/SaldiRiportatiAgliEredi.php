<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Actions\PianoRate\GenerateSaldiAction;
use App\Helpers\MoneyHelper;
use App\Models\Anagrafica;
use App\Models\Gestionale\Subentro;
use App\Models\Saldo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Chi legge un saldo degli anni prima nella riga «Dagli anni prima» dell'estratto conto, e per quanto (Coda 1246, decisione 1750). La riga segue il debito: dopo
 * una successione con «Arretrato agli eredi» la legge l'erede, e con più eredi ognuno legge la sua parte, con le stesse quote delle rate.
 *
 * Il caso: Sarti, interno 1, ha € 300,00 degli anni prima, già nelle rate del 2026, e muore il 01/07. Con l'arretrato agli eredi Sarti deve € 0,00: i € 300,00
 * li legge Dolci, l'erede, o € 150,00 per uno Dolci e Neri. Con l'arretrato a nome del defunto restano nell'estratto conto di Sarti.
 *
 * Ciò che il defunto aveva già versato resta a lui: di € 300,00 in dodici rate, con sei pagate, agli eredi passano € 150,00. Il versato paga prima il debito più
 * vecchio, come nella lettura dei debiti ({@see Debiti\LetturaDebiti::quoteDeiPiani()}). Chi ha una parte dell'unità per conto suo continua a leggere il saldo
 * intero dell'unità, e non anche la parte che eredita. Tutto in centesimi; positivo = debito, negativo = credito. **Sola lettura.**
 */
final class SaldiRiportatiAgliEredi
{
    /** @var Collection<int, Subentro> le successioni con «Arretrato agli eredi», dalla prima: se un erede muore a sua volta, la sua viene dopo */
    private Collection $successioni;

    public function __construct(private readonly int $condominioId)
    {
        $this->successioni = Subentro::conLaPosizioneAgliEredi($condominioId);
    }

    /**
     * Le persone di cui questa può aver ereditato l'arretrato, anche per due successioni di seguito: i loro saldi possono essere suoi.
     *
     * @return list<int>
     */
    public function defuntiDi(int $anagraficaId): array
    {
        $persone = [$anagraficaId];
        foreach ($this->successioni->reverse() as $s) {
            if (array_intersect(array_keys($s->pesiDegliEredi()), $persone) !== []) {
                $persone[] = (int) $s->anagrafica_uscente_id;
            }
        }

        return array_values(array_diff(array_unique($persone), [$anagraficaId]));
    }

    /**
     * Chi legge il saldo: per persona quanto (`importo`), il saldo intero se il suo è una parte (`di`), da chi l'ha ereditato (`ereditato_da`) e, per il defunto
     * che ne aveva versato una parte, quanto è passato agli eredi (`agli_eredi`). Nullo quando di un saldo dell'unità non si sa di chi è.
     *
     * @return array<int, array{importo: int, di: ?int, ereditato_da: ?string, agli_eredi: ?int}>|null
     */
    public function chiLegge(Saldo $saldo): ?array
    {
        $regole = app(GenerateSaldiAction::class);
        $intero = (int) $saldo->saldo_iniziale;
        $persone = $saldo->anagrafica_id !== null ? [(int) $saldo->anagrafica_id] : $regole->personeDelSaldoDellUnita($saldo);
        if ($persone === null) {
            return null;
        }
        $successioni = $this->successioni->filter(fn (Subentro $s) => in_array((int) $saldo->immobile_id, $s->unitaDelPassaggio(), true));
        $quote = $diAllora = [];
        if ($saldo->anagrafica_id === null && $successioni->isNotEmpty()) {
            $quote = $regole->quoteDeiSaldiDellUnita([$saldo])[(int) $saldo->id] ?? [];
            $diAllora = $regole->quotePrimaDegliEredi($saldo);
            // Due saldi nella stessa rata: la quota non dice quanto è di ciascuno e la divisione è della regola, che nomina già gli eredi; il piano ha ancora il
            // defunto. Il caso: € 300,00 dell'unità e € 120,00 di Sarti (60 %) insieme: la parte di Sarti è € 180,00, non l'intero.
            if (array_diff($persone, array_keys($quote)) !== []) {
                $quote = $diAllora + $quote;
            }
        }

        // `sua`: la sua parte del debito. Di un saldo dell'unità chi l'ha per conto suo legge l'intero, che è dell'unità.
        $parti = [];
        foreach ($persone as $chi) {
            $parti[$chi] = ['importo' => $intero, 'sua' => $quote[$chi] ?? $intero, 'defunti' => [], 'agli_eredi' => null];
        }
        foreach ($successioni as $s) {
            $defunto = (int) $s->anagrafica_uscente_id;
            if (! isset($parti[$defunto])) {
                $parti = $this->giaDegliEredi($parti, $quote, $diAllora, $s);

                continue;
            }
            // Ciò che ha ereditato passa intero: di quella parte il saldo non dice che cosa ha versato.
            $sua = $parti[$defunto]['sua'];
            $passa = $parti[$defunto]['defunti'] !== [] ? $sua : $this->rimastoAperto($saldo, $s, $defunto, $sua);
            if ($passa === 0) {
                continue;
            }
            if ($passa === $sua) {
                unset($parti[$defunto]);
            } else {
                $parti[$defunto] = ['importo' => $sua - $passa, 'sua' => $sua - $passa, 'agli_eredi' => $passa] + $parti[$defunto];
            }
            foreach (array_filter(MoneyHelper::ripartisciPerQuote($passa, $s->pesiDegliEredi())) as $erede => $parte) {
                if (isset($parti[$erede]) && $parti[$erede]['defunti'] === []) {
                    continue;
                }
                $aveva = $parti[$erede]['importo'] ?? 0;
                $parti[$erede] = ['importo' => $aveva + $parte, 'sua' => $aveva + $parte, 'defunti' => [...($parti[$erede]['defunti'] ?? []), $defunto], 'agli_eredi' => null];
            }
        }
        $nomi = Anagrafica::whereKey(array_unique(array_merge(...array_column($parti, 'defunti') ?: [[]])))->pluck('nome', 'id');

        return array_map(fn (array $p) => [
            'importo' => $p['importo'],
            'di' => $p['importo'] === $intero ? null : $intero,
            'ereditato_da' => $p['defunti'] === [] ? null : collect($p['defunti'])->unique()->map(fn (int $id) => (string) ($nomi[$id] ?? 'chi è morto'))->join(', ', ' e '),
            'agli_eredi' => $p['agli_eredi'],
        ], $parti);
    }

    /**
     * Il saldo dell'unità che la regola del piano dà già agli eredi al posto del defunto (decisione 685 (1)): ognuno legge la sua parte. Chi aveva una parte
     * dell'unità quel giorno legge l'intero, come sempre; chi ci stava da inquilino, o ne era stato proprietario anni prima, no. Una successione di prima
     * dell'esercizio non c'entra: quell'anno gli eredi sono già i titolari, e il defunto fra quelli di allora non c'è.
     *
     * @param  array<int, array<string, mixed>>  $parti
     * @param  array<int, int>  $quote
     * @param  array<int, int>  $diAllora  di chi era il saldo prima delle successioni ({@see GenerateSaldiAction::quotePrimaDegliEredi()})
     * @return array<int, array<string, mixed>>
     */
    private function giaDegliEredi(array $parti, array $quote, array $diAllora, Subentro $s): array
    {
        $defunto = (int) $s->anagrafica_uscente_id;
        if (! isset($diAllora[$defunto])) {
            return $parti;
        }
        foreach (array_keys($s->pesiDegliEredi()) as $chi) {
            if (isset($parti[$chi], $quote[$chi]) && ! isset($diAllora[$chi])) {
                $parti[$chi] = ['importo' => $quote[$chi], 'defunti' => [...$parti[$chi]['defunti'], $defunto]] + $parti[$chi];
            }
        }

        return $parti;
    }

    /**
     * Quanto della parte del defunto era ancora da versare quando la successione è stata registrata: è ciò che l'arretrato ha portato agli eredi. Un saldo che
     * nessun piano fermo aveva preso passa intero (è fra le fonti dell'arretrato). Di uno già nelle rate si guardano le quote del defunto che lo portano, con i
     * versamenti di prima della successione. Un saldo scritto dopo la successione non è passato.
     */
    private function rimastoAperto(Saldo $saldo, Subentro $s, int $defunto, int $sua): int
    {
        if (in_array((int) $saldo->id, $s->fontiDellArretrato(), true)) {
            return $sua;
        }
        if ($saldo->piano_rate_id === null || $saldo->created_at > $s->created_at) {
            return 0;
        }
        $quote = DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $saldo->piano_rate_id)
            ->where('rate_quote.anagrafica_id', $defunto)->where('rate_quote.immobile_id', $saldo->immobile_id)->whereNotNull('rate_quote.regole_calcolo')
            ->get(['rate_quote.id', 'rate_quote.importo', 'rate_quote.regole_calcolo']);
        $versato = DB::table('quota_scrittura')->whereIn('rate_quota_id', $quote->pluck('id'))->where('created_at', '<=', $s->created_at)
            ->groupBy('rate_quota_id')->selectRaw('rate_quota_id, SUM(importo_pagato) as versato')->pluck('versato', 'rate_quota_id');

        $portato = 0;
        $aperto = 0.0;
        foreach ($quote as $q) {
            $regole = is_string($q->regole_calcolo) ? (json_decode($q->regole_calcolo, true) ?: []) : (array) $q->regole_calcolo;
            $usato = (int) ($regole['importi']['saldo_usato'] ?? 0);
            $dettagli = (array) ($regole['dettagli_saldo'] ?? []);
            $dettaglio = collect(isset($dettagli['saldo_origine_id']) ? [$dettagli] : $dettagli)->first(fn ($d) => is_array($d) && (int) ($d['saldo_origine_id'] ?? 0) === (int) $saldo->id);
            if ($usato === 0 || $dettaglio === null) {
                continue;
            }
            $resto = (int) $q->importo - (int) ($versato[$q->id] ?? 0);
            // Un debito di prima lo paga per primo ciò che è stato versato sulla rata. Un credito di prima ha ridotto la rata: passa per la parte della rata ancora
            // aperta; se è più grande della rata, per il credito che resta.
            $apertoQui = match (true) {
                $usato > 0 => min(max(0, $usato - (int) ($versato[$q->id] ?? 0)), max(0, $resto)),
                (int) $q->importo > 0 => $usato * max(0, $resto) / (int) $q->importo,
                default => max($usato, min(0, $resto)),
            };
            // Con le due regole del pregresso la quota dice quanto porta di ogni saldo; altrimenti vale la proporzione della quota intera.
            $qui = (int) ($dettaglio['quota_nella_rata'] ?? $usato);
            $portato += $qui;
            $aperto += $qui * $apertoQui / $usato;
        }

        return $portato === 0 ? 0 : (int) round($sua * $aperto / $portato);
    }
}
