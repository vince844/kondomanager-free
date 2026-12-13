<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Models\Gestionale\Conto;
use App\Models\Gestionale\PianoRate;
use Illuminate\Support\Facades\DB;

/**
 * «La voce sale» (1.13.0-beta.3, tappa 7, Coda 962, decisioni 1351 e 1352): una voce che un piano approvato con le rate emesse tiene può **salire**.
 * Il piano non cambia: chiede la sua copia (`piano_rate_capitoli.importo`), e nessuna quota si muove; l'assemblea che alza il preventivo ad aprile non
 * obbliga a disfare il piano di gennaio. La differenza si chiede dopo, con un piano sulle rate che mancano (`PianoDellaDifferenza`).
 *
 * Una voce sale solo se ogni piano che la tiene la tiene **con la sua riga e con la sua cifra**: un piano che la chiede attraverso un capitolo (la parte
 * della sottovoce la decide la divisione del motore, e alzarla la cambierebbe), con una riga senza cifra (chiede la voce com'è oggi, e cambierebbe da sé),
 * un piano straordinario o il piano delle fatture a € 0 (Coda 742) resta ferma come prima, con la sua frase (`BloccoDellaVoce`).
 *
 * Sotto ciò che i piani chiedono la voce non scende mai: è il blocco elastico di sempre, `ContoController::update`. Il minimo è la somma delle cifre
 * delle righe della voce nei piani che contano (non quelli di un esercizio già fotografato, `ImportoDellaVoce::pianiFuoriDalBlocco`).
 */
final class LaVoceSale
{
    /**
     * @param  list<int>  $ids
     * @param  array<int, list<array<string, mixed>>>|null  $blocchi  `Conto::pianiCheBloccanoLaVoce` già letto per queste voci (la pagina lo legge una volta)
     * @return array<int, array{sale: bool, minimo: int, piani: list<array{id: int, nome: string}>}> per ogni voce tenuta da un piano che conta; le altre non ci sono
     */
    public static function perLeVoci(array $ids, ?array $blocchi = null): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $blocchi ??= Conto::pianiCheBloccanoLaVoce($ids);
        $esito = [];
        foreach ($ids as $id) {
            $tengono = $blocchi[$id] ?? [];
            if ($tengono === []) {
                continue;
            }
            $fuori = ImportoDellaVoce::pianiFuoriDalBlocco(array_map(fn (array $p) => (int) $p['id'], $tengono));
            $contano = array_values(array_filter($tengono, fn (array $p) => ! in_array((int) $p['id'], $fuori, true)));
            if ($contano === []) {
                continue;
            }
            $righe = DB::table('piano_rate_capitoli')->where('conto_id', $id)->get(['piano_rate_id', 'importo']);
            $righe = $righe->reject(fn ($r) => in_array((int) $r->piano_rate_id, $fuori, true));
            $importoDellaVoce = (int) DB::table('conti')->where('id', $id)->value('importo');
            // Il minimo è quello del blocco elastico: la cifra della riga, o l'importo di oggi per una riga senza cifra.
            $minimo = (int) $righe->sum(fn ($r) => $r->importo !== null ? abs((int) $r->importo) : abs($importoDellaVoce));
            $conSuaRiga = $righe->filter(fn ($r) => $r->importo !== null)->pluck('piano_rate_id')->map(fn ($p) => (int) $p)->all();
            $tipi = PianoRate::query()->whereIn('id', array_map(fn (array $p) => (int) $p['id'], $contano))->pluck('tipo', 'id');
            // Una spesa col segno meno (dato delle versioni fino alla 1.11) è una correzione, non un preventivo che sale: resta ferma.
            $sale = $importoDellaVoce >= 0;
            foreach ($contano as $p) {
                if ($p['capitolo'] !== null || ($p['fattura'] ?? null) !== null || ($tipi[(int) $p['id']] ?? null) === 'straordinario'
                    || ! in_array((int) $p['id'], $conSuaRiga, true)) {
                    $sale = false;
                    break;
                }
            }
            $esito[$id] = ['sale' => $sale, 'minimo' => $minimo, 'piani' => array_map(fn (array $p) => ['id' => (int) $p['id'], 'nome' => (string) $p['nome']], BloccoDellaVoce::piani($contano))];
        }

        return $esito;
    }

    /** Il minimo sotto cui la voce non scende, se la voce può salire; altrimenti null. */
    public static function minimoDellaVoceCheSale(int $id, ?array $blocchi = null): ?int
    {
        $voce = self::perLeVoci([$id], $blocchi)[$id] ?? null;

        return $voce !== null && $voce['sale'] ? $voce['minimo'] : null;
    }
}
