<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Import;

use App\Models\ImportBatch;
use App\Models\ImportBatchItem;

/**
 * Perché una riga dei file non ha creato niente: «saltati», da solo, non lo dice.
 *
 * Sono tre fatti diversi, e nell'esito si leggono con tre parole diverse:
 *
 * - **gia**: era in archivio prima di questa importazione;
 * - **ripetuti**: l'ha creata questa stessa importazione, leggendola in un altro file (la stessa unità nell'elenco unità e nei millesimi);
 * - **fuori**: non è entrata, e un avviso dice perché (un capitolo senza voci, un'unità che aveva già qualcuno collegato, un saldo la cui posizione aveva già un'altra cifra).
 *
 * Il registro del lotto ha l'id di ciò che è stato creato e di ciò che è stato saltato: si confrontano quelli. I livelli che saltano senza
 * registrare (capitoli, titolarità, saldi) si leggono per differenza: in un condominio nato con questa importazione niente poteva esserci già.
 *
 * Il rapporto racconta l'ultima conferma, il registro le tiene tutte: dopo «Riprendi» si guardano solo le righe dell'ultima, altrimenti i conti
 * raddoppiano. Ciò che è entrato nelle conferme prima «c'era già».
 */
final class SaltatiDelLotto
{
    /**
     * @return array<string, array{gia: int, ripetuti: int, fuori: int}>
     */
    public static function perLivello(ImportBatch $lotto): array
    {
        $livelli = $lotto->rapporto['livelli'] ?? [];
        $nuovo = collect($livelli)->contains(fn (array $l) => ($l['livello'] ?? null) === 'condominio' && ($l['creati'] ?? 0) > 0);

        // Ogni conferma comincia dal condominio, e lo registra sempre: la sua ultima riga è dove comincia l'ultima conferma.
        $inizio = ImportBatchItem::query()->where('import_batch_id', $lotto->getKey())->where('livello', 'condominio')->max('id');

        $registro = ImportBatchItem::query()
            ->where('import_batch_id', $lotto->getKey())
            ->when($inizio, fn ($q) => $q->where('id', '>=', $inizio))
            ->whereIn('azione', [ImportBatchItem::AZIONE_CREATO, ImportBatchItem::AZIONE_SALTATO])
            ->get(['livello', 'azione', 'importabile_type', 'importabile_id'])
            ->groupBy('livello');

        $esito = [];

        foreach ($livelli as $l) {
            $saltati = (int) ($l['saltati'] ?? 0);

            if ($saltati === 0) {
                continue;
            }

            $righe = ($registro[$l['livello']] ?? collect())->groupBy('azione');
            $chi = fn (ImportBatchItem $r) => $r->importabile_type.':'.$r->importabile_id;
            $creati = ($righe[ImportBatchItem::AZIONE_CREATO] ?? collect())->whereNotNull('importabile_id')->map($chi)->flip();
            $registrati = $righe[ImportBatchItem::AZIONE_SALTATO] ?? collect();
            $conId = $registrati->whereNotNull('importabile_id')->map($chi);

            $gia = $conId->unique()->reject(fn (string $c) => $creati->has($c))->count();
            $ripetuti = $conId->count() - $gia;
            $fuori = $registrati->count() - $conId->count()
                + collect($l['avvisi'] ?? [])->where('codice', 'capitoli.senza_voci')->count()
                + self::conCifreDiverse($l['avvisi'] ?? []);
            $altri = max(0, $saltati - $gia - $ripetuti - $fuori);

            $esito[$l['livello']] = [
                'gia' => $gia + ($nuovo ? 0 : $altri),
                'ripetuti' => $ripetuti + ($nuovo ? $altri : 0),
                'fuori' => $fuori,
            ];
        }

        return $esito;
    }

    /**
     * I saldi che non sono entrati perché la posizione aveva già una cifra diversa (Coda 1040): non «c'erano già», perché in archivio c'è un'altra
     * cifra. Il livello dei saldi non li registra, e l'avviso è uno solo per livello: quanti sono lo dice il numero in testa («2 posizioni hanno già
     * un saldo con una cifra diversa…»). Quelli con la stessa cifra restano fra i «c'erano già», ed è vero.
     *
     * @param  list<array<string, mixed>>  $avvisi
     */
    private static function conCifreDiverse(array $avvisi): int
    {
        return (int) collect($avvisi)
            ->whereIn('codice', ['saldi.posto_gia_occupato', 'saldi.posto_occupato_nell_in_corso'])
            ->sum(fn (array $a) => preg_match('/^\d+/', (string) ($a['messaggio'] ?? ''), $m) === 1 ? (int) $m[0] : 1);
    }
}
