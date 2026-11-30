<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `fatture_passive.chiave_storno`: dopo lo storno lo stesso documento si registra di nuovo.
 *
 * L'indice unico `unique_ft_condominio (fornitore_id, condominio_id, numero_documento, data_documento)` ferma il doppio invio dello stesso
 * documento, ma contava anche la fattura stornata e la nota dello storno: la fattura annullata non si registrava più di nuovo con il suo numero, e
 * due storni dello stesso giorno di due fatture con lo stesso numero facevano due note «STORNO-<numero>» con la stessa data, e la seconda si
 * rifiutava fino al giorno dopo.
 *
 * La colonna è sempre piena: **0** = il documento occupa il suo numero (ogni documento vivo); **l'id della riga** = non lo occupa più (la fattura
 * stornata e la nota dello storno, che scrive `StornoFatturaController`). L'indice nuovo `unique_ft_vivi` ha la colonna in coda: due documenti vivi
 * uguali hanno tutti e due 0 e si fermano come prima; un documento stornato ha il suo id, unico per costruzione, e non ferma nessuno. Niente NULL
 * nell'indice: la regola dei NULL negli indici unici cambia fra motori e versioni, lo zero no.
 *
 * L'ordine, come la migrazione dell'indice del 02/09/2026: la colonna; i dati già scritti; l'indice nuovo, con `fornitore_id` in testa, **prima** di
 * togliere il vecchio (InnoDB non toglie l'indice che regge la chiave esterna su `fornitore_id` finché un altro non la porta in testa, errore 1553).
 * L'indice nuovo è più debole del vecchio (una colonna in più), quindi non può fallire sui dati che ci sono.
 *
 * I dati già scritti: prendono il proprio id le fatture stornate (`stato_pagamento = 'stornata'` o `dati_extra.is_stornata`) e le note nate da uno
 * storno (`dati_extra.nota_storno`, oppure l'id scritto in `dati_extra.stornata_da_id` di una fattura, che copre le note più vecchie). Si leggono in
 * PHP, a blocchi, non con un confronto JSON in SQL (il JSON di MySQL e quello di SQLite non si confrontano allo stesso modo).
 *
 * Rieseguibile: una guardia per la colonna, una per l'indice nuovo, una per il vecchio; i dati si riscrivono solo sulle righe ancora a 0.
 */
return new class extends Migration
{
    private const TABELLA = 'fatture_passive';

    private const COLONNA = 'chiave_storno';

    private const NUOVO = 'unique_ft_vivi';

    private const VECCHIO = 'unique_ft_condominio';

    private const COLONNE_VECCHIE = ['fornitore_id', 'condominio_id', 'numero_documento', 'data_documento'];

    public function up(): void
    {
        if (! Schema::hasTable(self::TABELLA)) {
            return;
        }

        if (! Schema::hasColumn(self::TABELLA, self::COLONNA)) {
            Schema::table(self::TABELLA, fn (Blueprint $t) => $t->unsignedBigInteger(self::COLONNA)->default(0)
                ->comment('0 = il documento occupa il suo numero; il suo id = stornato o nota dello storno, fuori dall\'indice unico.'));
        }

        $this->segnaGliStorniGiaScritti();

        if ($this->colonneIndice(self::NUOVO) !== [...self::COLONNE_VECCHIE, self::COLONNA]) {
            Schema::table(self::TABELLA, fn (Blueprint $t) => $t->unique([...self::COLONNE_VECCHIE, self::COLONNA], self::NUOVO));
        }

        if ($this->colonneIndice(self::VECCHIO) !== []) {
            Schema::table(self::TABELLA, fn (Blueprint $t) => $t->dropUnique(self::VECCHIO));
        }
    }

    /**
     * ⚠️ Il ritorno indietro **può fallire, ed è giusto così**: l'indice vecchio è più stretto, quindi se nel frattempo una fattura stornata è stata
     * registrata di nuovo con lo stesso numero e la stessa data (proprio il caso che questa migrazione apre), il vecchio indice non si ricrea. Fallire
     * è meglio che cancellare righe per far posto a un vincolo. Stesso ordine invertito dell'andata: prima si rimette il vecchio, poi si toglie il
     * nuovo, poi la colonna.
     */
    public function down(): void
    {
        if (! Schema::hasTable(self::TABELLA)) {
            return;
        }

        if ($this->colonneIndice(self::VECCHIO) !== self::COLONNE_VECCHIE) {
            Schema::table(self::TABELLA, fn (Blueprint $t) => $t->unique(self::COLONNE_VECCHIE, self::VECCHIO));
        }

        if ($this->colonneIndice(self::NUOVO) !== []) {
            Schema::table(self::TABELLA, fn (Blueprint $t) => $t->dropUnique(self::NUOVO));
        }

        if (Schema::hasColumn(self::TABELLA, self::COLONNA)) {
            Schema::table(self::TABELLA, fn (Blueprint $t) => $t->dropColumn(self::COLONNA));
        }
    }

    /** Le fatture stornate e le note dello storno già scritte prendono il proprio id. */
    private function segnaGliStorniGiaScritti(): void
    {
        $daSegnare = [];

        DB::table(self::TABELLA)
            ->where(self::COLONNA, 0)
            ->select(['id', 'stato_pagamento', 'dati_extra'])
            ->orderBy('id')
            ->chunkById(500, function ($righe) use (&$daSegnare) {
                foreach ($righe as $riga) {
                    $extra = is_string($riga->dati_extra) ? json_decode($riga->dati_extra, true) : (array) ($riga->dati_extra ?? []);
                    $extra = is_array($extra) ? $extra : [];

                    if ($riga->stato_pagamento === 'stornata' || ! empty($extra['is_stornata'])) {
                        $daSegnare[] = (int) $riga->id;
                    }
                    if (! empty($extra['nota_storno'])) {
                        $daSegnare[] = (int) $riga->id;
                    }
                    if (! empty($extra['stornata_da_id'])) {
                        $daSegnare[] = (int) $extra['stornata_da_id'];
                    }
                }
            });

        foreach (array_chunk(array_values(array_unique($daSegnare)), 500) as $blocco) {
            DB::table(self::TABELLA)->whereIn('id', $blocco)->where(self::COLONNA, 0)->update([self::COLONNA => DB::raw('id')]);
        }
    }

    /** Le colonne di un indice, nell'ordine dichiarato; vuoto se l'indice non c'è. `Schema::getIndexes()` vale su MySQL e su SQLite. */
    private function colonneIndice(string $indice): array
    {
        foreach (Schema::getIndexes(self::TABELLA) as $i) {
            if (($i['name'] ?? null) === $indice) {
                return array_values($i['columns'] ?? []);
            }
        }

        return [];
    }
};
