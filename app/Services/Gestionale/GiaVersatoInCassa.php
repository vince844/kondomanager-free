<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Enums\TipoMovimentoContabile;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\ContributoVersato;
use Illuminate\Support\Facades\DB;

/**
 * Coda 1234 (decisioni 1696 e 1705): quanto del già versato di una voce è entrato nelle casse, e quanto se ne dichiara «ancora fermo».
 *
 * La regola è una: i soldi di una voce in una cassa sono la somma delle righe «registrata in cassa» di tutti i suoi esercizi. Chi salva il già versato
 * scrive la differenza fra questa somma e ciò che è già entrato, così correggere € 1.863,27 in € 1.683,27 fa scendere la cassa di € 180,00, e il già
 * versato del secondo esercizio entra anche lui. Prima si accreditava solo la prima volta, e azzerando le righe si accreditava di nuovo.
 *
 * **Ciò che è entrato** sono le scritture di tipo `accantonamento` legate alla voce (`riferimento` sulla riga della cassa, dalla 1.13.0-beta.6). Quelle di
 * prima non hanno il legame, solo la causale «Già versato — nome della voce»: si riconoscono dal nome. Dove il nome non basta (due voci con lo stesso nome,
 * una voce che dopo ha cambiato nome, un'altra che oggi ha il nome di allora) non si tira a indovinare: vale come entrato ciò che le righe dichiarano,
 * `certo` è falso, la pagina non avvisa e il salvataggio muove solo la differenza fra le righe di prima e quelle nuove.
 */
final class GiaVersatoInCassa
{
    public const PRIMA_VOLTA = 'Già versato — ';

    public const CORREZIONE = 'Correzione del già versato — ';

    /**
     * Le casse di una voce, per `cassa_id`: solo quelle con qualcosa di entrato o di dichiarato.
     *
     * @return array<int, array{accreditato: int, dichiarato: int, certo: bool}>
     */
    public static function dellaVoce(Conto $voce): array
    {
        return self::delCondominio((int) $voce->pianoConto->condominio_id)[(int) $voce->id] ?? [];
    }

    /**
     * Quanto dichiarano adesso le righe della voce, sommate per cassa, di tutti i suoi esercizi.
     *
     * @return array<int, int> cassa => centesimi
     */
    public static function dichiarato(Conto $voce): array
    {
        return ContributoVersato::where('target_type', Conto::class)->where('target_id', $voce->id)
            ->where('liquidita_stato', ContributoVersato::LIQUIDITA_REGISTRATA_IN_CASSA)->whereNotNull('cassa_id')
            ->groupBy('cassa_id')->selectRaw('cassa_id, SUM(importo_cents) as importo')->pluck('importo', 'cassa_id')->map(fn ($c) => (int) $c)->all();
    }

    /**
     * Le voci di un condominio con del già versato in cassa, entrato o dichiarato.
     *
     * @return array<int, array<int, array{accreditato: int, dichiarato: int, certo: bool}>> voce => cassa => cifre
     */
    public static function delCondominio(int $condominioId): array
    {
        // Le voci del condominio per nome: le scritture di prima hanno solo quello.
        $voci = Conto::query()->whereHas('pianoConto', fn ($q) => $q->where('condominio_id', $condominioId))->get(['id', 'nome', 'richiede_gia_versato'])->keyBy('id');
        $causaleDi = $voci->map(fn (Conto $v) => mb_substr(self::PRIMA_VOLTA . $v->nome, 0, 255))->all();
        $perCausale = [];
        foreach ($causaleDi as $voce => $causale) {
            $perCausale[$causale][] = (int) $voce;
        }

        $dichiarato = [];
        $conRighe = [];
        foreach (DB::table('contributi_versati')->where('condominio_id', $condominioId)->where('target_type', Conto::class)
            ->get(['target_id', 'cassa_id', 'liquidita_stato', 'importo_cents']) as $r) {
            $conRighe[(int) $r->target_id] = true;
            if ($r->liquidita_stato === ContributoVersato::LIQUIDITA_REGISTRATA_IN_CASSA && $r->cassa_id !== null) {
                $dichiarato[(int) $r->cassa_id][(int) $r->target_id] = ($dichiarato[(int) $r->cassa_id][(int) $r->target_id] ?? 0) + (int) $r->importo_cents;
            }
        }

        // Entrato per cassa: legato alla voce, o con la sola causale.
        $legato = [];
        $senzaLegame = [];
        $quante = [];
        foreach (DB::table('righe_scritture as r')->join('scritture_contabili as sc', 'sc.id', '=', 'r.scrittura_id')
            ->where('sc.condominio_id', $condominioId)->where('sc.tipo_movimento', TipoMovimentoContabile::ACCANTONAMENTO->value)->whereNull('sc.deleted_at')->whereNotNull('r.cassa_id')
            ->get(['r.cassa_id', 'r.tipo_riga', 'r.importo', 'r.riferimento_type', 'r.riferimento_id', 'sc.causale']) as $r) {
            $cassa = (int) $r->cassa_id;
            $importo = $r->tipo_riga === 'dare' ? (int) $r->importo : -(int) $r->importo;
            if ($r->riferimento_type === Conto::class && $r->riferimento_id !== null) {
                $legato[$cassa][(int) $r->riferimento_id] = ($legato[$cassa][(int) $r->riferimento_id] ?? 0) + $importo;
            } elseif (str_starts_with((string) $r->causale, self::PRIMA_VOLTA)) {
                $senzaLegame[$cassa][(string) $r->causale] = ($senzaLegame[$cassa][(string) $r->causale] ?? 0) + $importo;
                $quante[$cassa][(string) $r->causale] = ($quante[$cassa][(string) $r->causale] ?? 0) + 1;
            }
        }

        $manca = fn (int $cassa, int $voce) => ($dichiarato[$cassa][$voce] ?? 0) - ($legato[$cassa][$voce] ?? 0);
        $vociDellaCassa = fn (int $cassa) => array_keys(($dichiarato[$cassa] ?? []) + ($legato[$cassa] ?? []));
        // Un accredito di prima con il nome di oggi di `$voce` che non spiegano già le righe di un'altra voce con lo stesso nome.
        $haIlSuo = function (int $cassa, int $voce) use ($senzaLegame, $perCausale, $manca, $causaleDi): bool {
            $causale = $causaleDi[$voce];

            return isset($senzaLegame[$cassa][$causale]) && array_filter($perCausale[$causale], fn (int $v) => $v !== $voce && $manca($cassa, $v) !== 0) === [];
        };
        // Le voci con quel nome dichiarano quanto è entrato con quel nome: l'accredito di prima è delle loro righe.
        $torna = fn (int $cassa, string $causale) => array_sum(array_map(fn (int $v) => $manca($cassa, $v), $perCausale[$causale] ?? [])) === $senzaLegame[$cassa][$causale];

        // Le voci con dei soldi in una cassa e nessun accredito di prima con il loro nome: può mancare davvero (Coda 754), o stare sotto il nome che avevano
        // allora. Chi ha il suo accredito in un'altra cassa ha solo cambiato cassa.
        $senzaNome = [];
        foreach (array_keys($dichiarato + $legato) as $cassa) {
            foreach ($vociDellaCassa($cassa) as $voce) {
                if ($manca($cassa, $voce) !== 0 && ! isset($senzaLegame[$cassa][$causaleDi[$voce]])
                    && array_filter(array_keys($senzaLegame), fn (int $c) => $haIlSuo($c, $voce)) === []) {
                    $senzaNome[$cassa][$voce] = true;
                }
            }
        }
        // Un nome di allora che nessuna voce ha più: una ha cambiato nome, o è stata tolta. E può averlo cambiato anche un'altra, che oggi ha il nome di una terza.
        $nomiPersi = array_diff_key(array_merge([], ...array_values($senzaLegame)), $perCausale) !== [];

        // L'accredito di prima può essere di una voce senza nome quando chi ha oggi quel nome non ha righe di prima in quella cassa, o ha più di un accredito con
        // lo stesso nome, o quando un altro nome si è perso.
        $diUnAltra = fn (int $cassa, string $causale) => $senzaNome !== [] && ! $torna($cassa, $causale)
            && ($nomiPersi || $quante[$cassa][$causale] > 1 || array_filter($perCausale[$causale] ?? [], fn (int $v) => $manca($cassa, $v) > 0) === []);
        $conteso = false;
        foreach ($senzaLegame as $cassa => $accrediti) {
            foreach (array_keys($accrediti) as $causale) {
                $conteso = $conteso || $diUnAltra($cassa, $causale);
            }
        }

        $esito = [];
        foreach (array_keys($dichiarato + $legato + $senzaLegame) as $cassa) {
            // La cassa ha in tutto quanto le righe dichiarano: è giusta così, qualunque nome abbiano le sue voci.
            $giusta = array_sum(array_map(fn (int $v) => $manca($cassa, $v), $vociDellaCassa($cassa))) === array_sum($senzaLegame[$cassa] ?? []);
            $trattate = [];
            foreach ($senzaLegame[$cassa] ?? [] as $causale => $entrato) {
                $omonime = $perCausale[$causale] ?? [];
                // Con più voci dello stesso nome che non tornano: è dell'unica che ha, o può avere, un già versato.
                $possibili = array_values(array_filter($omonime, fn (int $v) => isset($conRighe[$v]) || isset($legato[$cassa][$v])))
                    ?: array_values(array_filter($omonime, fn (int $v) => (bool) $voci[$v]->richiede_gia_versato));
                foreach ($omonime as $voce) {
                    $trattate[$voce] = true;
                    $sua = count($omonime) === 1 || $possibili === [$voce];
                    $esito[$voce][$cassa] = match (true) {
                        $giusta || $torna($cassa, $causale) => ['accreditato' => $dichiarato[$cassa][$voce] ?? 0, 'certo' => true],
                        $diUnAltra($cassa, $causale) => ['accreditato' => $dichiarato[$cassa][$voce] ?? 0, 'certo' => false],
                        $sua => ['accreditato' => ($legato[$cassa][$voce] ?? 0) + $entrato, 'certo' => true],
                        count($possibili) === 1 => ['accreditato' => $legato[$cassa][$voce] ?? 0, 'certo' => true],
                        default => ['accreditato' => $dichiarato[$cassa][$voce] ?? 0, 'certo' => false],
                    };
                }
            }
            foreach (array_diff($vociDellaCassa($cassa), array_keys($trattate)) as $voce) {
                $esito[$voce][$cassa] = match (true) {
                    $giusta => ['accreditato' => $dichiarato[$cassa][$voce] ?? 0, 'certo' => true],
                    isset($senzaNome[$cassa][$voce]) && $conteso => ['accreditato' => $dichiarato[$cassa][$voce] ?? 0, 'certo' => false],
                    default => ['accreditato' => $legato[$cassa][$voce] ?? 0, 'certo' => true],
                };
            }
        }
        foreach ($esito as $voce => $casse) {
            foreach ($casse as $cassa => $c) {
                $quanto = $dichiarato[$cassa][$voce] ?? 0;
                if ($c['accreditato'] === 0 && $quanto === 0) {
                    unset($esito[$voce][$cassa]);
                } else {
                    $esito[$voce][$cassa]['dichiarato'] = $quanto;
                }
            }
            ksort($esito[$voce]);
        }

        return array_filter($esito);
    }
}
