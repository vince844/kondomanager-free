<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Actions\Condominio;

use App\Services\RegistroModifiche\GestiDelRegistro;
use App\Services\RegistroModifiche\Gesto;
use App\Services\RegistroModifiche\Lotto;
use App\Services\RegistroModifiche\RegistroModifiche;
use App\Models\Condominio;
use Database\Seeders\CondominioDemoSeeder;
use Illuminate\Support\Facades\DB;

/**
 * Costruisce il condominio dimostrativo, e lo sa rimuovere.
 *
 * ## Perché sta in un'azione e non nel controller
 *
 * Perché la parte difficile non è crearlo — quello lo fa il seeder — ma **poterlo togliere**. I
 * vincoli del database impediscono di eliminare un condominio che ha movimenti contabili
 * (`pagamenti_fornitori`, `deleghe_f24` e `casse` sono in `ON DELETE RESTRICT`), ed è giusto così:
 * un amministratore non deve poter cancellare la contabilità di un condominio vero premendo un
 * pulsante.
 *
 * ⚠️ **Il condominio dimostrativo è l'unico caso in cui quella regola non ha ragione di esistere**,
 * perché quei movimenti li ha scritti il programma e non c'è nessuna contabilità reale da
 * proteggere. Da qui la colonna `is_demo`, e da qui il fatto che questa rimozione **rifiuta** di
 * toccare qualunque condominio che non la porti.
 */
class CreaCondominioDimostrativoAction
{
    /**
     * @return array{condominio: Condominio, avvisi: list<string>}
     */
    public function esegui(): array
    {
        $seeder = new CondominioDemoSeeder();
        // P11 del registro delle modifiche: il condominio di prova è un gesto solo, con il conteggio di ciò che crea.
        RegistroModifiche::durante(
            Gesto::su('condominio', 'condominio', null, 'Condominio di prova')->azione('creata')
                ->riepilogo(fn (Lotto $lotto) => 'Condominio di prova creato: ' . GestiDelRegistro::fraseDeiConteggi(
                    GestiDelRegistro::conteggiDelCondominio((int) $seeder->condominio()->getKey())))
                ->rimando(fn () => ['tipo' => 'condominio', 'id' => (int) $seeder->condominio()->getKey(), 'etichetta' => (string) $seeder->condominio()->nome]),
            function (Gesto $gesto) use ($seeder) {
                $seeder->run();
                $gesto->oggetto((int) $seeder->condominio()->getKey(), 'Condominio ' . $seeder->condominio()->nome)
                    ->nelCondominio($seeder->condominio());
            }
        );

        return [
            'condominio' => $seeder->condominio(),
            'avvisi'     => $seeder->avvisi,
        ];
    }

    /**
     * Rimuove un condominio dimostrativo e tutto ciò che gli sta attaccato.
     *
     * ⚠️ **L'ordine non è decorativo.** Si cancella dalle foglie verso la radice, perché ogni
     * vincolo `RESTRICT` sulla strada fermerebbe tutto: prima i pagamenti e le deleghe che
     * puntano ai conti contabili, poi le scritture, poi le casse, e solo alla fine il condominio.
     *
     * @throws \RuntimeException se il condominio non è dimostrativo
     */
    public function rimuovi(Condominio $condominio): void
    {
        if (! $condominio->is_demo) {
            // Non è una difesa teorica: senza, un errore di rotta o un id cambiato a mano
            // cancellerebbe la contabilità di un condominio vero senza che niente lo fermi.
            throw new \RuntimeException(
                'Questo condominio non è dimostrativo: non può essere rimosso da qui.'
            );
        }

        // I file dei documenti delle versioni del rendiconto si tolgono dal disco dopo che la cancellazione è andata a buon fine: se si ferma a metà,
        // le righe tornano indietro e i file devono esserci ancora.
        $fileDelleVersioni = [];

        $gesto = GestiDelRegistro::eliminazioneDelCondominio($condominio, 'Condominio di prova eliminato');
        RegistroModifiche::durante($gesto, function () use ($condominio, &$fileDelleVersioni) {
            $id = $condominio->id;

            $contiContabili = DB::table('conti_contabili')->where('condominio_id', $id)->pluck('id');
            $scritture      = DB::table('scritture_contabili')->where('condominio_id', $id)->pluck('id');
            $fatture        = DB::table('fatture_passive')->where('condominio_id', $id)->pluck('id');
            $pagamenti      = DB::table('pagamenti_fornitori')->where('condominio_id', $id)->pluck('id');

            // ⚠️ **Catturati adesso, non dopo.** `anagrafica_condominio` e `condominio_evento`
            // scendono a cascata insieme al condominio: cercare queste persone e questi eventi
            // dopo il `delete()` non troverebbe più niente, ed è esattamente il motivo per cui
            // restavano indietro. Su questa macchina, dopo una ventina di cicli crea/rimuovi,
            // erano 184 anagrafiche orfane su 215 — tre quarti della rubrica.
            $anagrafiche = DB::table('anagrafica_condominio')->where('condominio_id', $id)->pluck('anagrafica_id');
            $eventi      = DB::table('condominio_evento')->where('condominio_id', $id)->pluck('evento_id');

            /*
             * ⚠️ **L'ordine è derivato dai vincoli del database, non indovinato.** Interrogando
             * `information_schema` per i vincoli che **non** sono a cascata, i blocchi verso
             * un'entità del condominio sono sei:
             *
             *   pagamenti_fornitori  -> condomini, conti_contabili   RESTRICT
             *   deleghe_f24          -> condomini, casse, conti, esercizi   RESTRICT
             *   casse                -> conti_contabili              RESTRICT
             *   saldi                -> gestioni                     RESTRICT
             *   fatture_passive      -> esercizi                     NO ACTION
             *   righe_fattura        -> conti                        NO ACTION
             *   rendiconto_versioni  -> condomini, esercizi          RESTRICT
             *
             * Ognuno di questi, se lasciato in piedi, ferma tutta la cancellazione con un errore
             * SQL grezzo. Si va quindi dalle foglie alla radice, e **solo alla fine** si cancella il
             * condominio: da lì in giù il resto scende a cascata.
             *
             * Provato: due tentativi precedenti hanno fallito proprio perché l'ordine era stato
             * dedotto a mente invece che dallo schema.
             */

            // 0. Le assemblee, le delibere, i memo e i preventivi fermati (R15 del progetto della tappa 2): le loro chiavi verso il condominio, le palazzine,
            // le scale, le tabelle e gli esercizi non cancellano in cascata. Dati di prova, scritti da chi prova il condominio.
            \App\Services\Assemblee\GuardieDiCancellazione::togliTuttoDelCondominioDiProva((int) $id);

            // 1. I pagamenti e le deleghe F24, che bloccano condominio, casse, conti ed esercizi.
            DB::table('riga_f24_pagamento')->whereIn('pagamento_fornitore_id', $pagamenti)->delete();
            DB::table('pagamenti_fornitori')->where('condominio_id', $id)->delete();
            DB::table('deleghe_f24')->where('condominio_id', $id)->delete();

            // 2. Le fatture con tutto ciò che ci pende: bloccano gli esercizi e le voci di spesa.
            DB::table('fattura_scrittura')->whereIn('fattura_passiva_id', $fatture)->delete();
            DB::table('fattura_coperture')->whereIn('fattura_passiva_id', $fatture)->delete();
            DB::table('righe_fattura')->whereIn('fattura_passiva_id', $fatture)->delete();
            DB::table('fatture_passive')->where('condominio_id', $id)->delete();

            // 3. Le scritture contabili e le loro righe.
            DB::table('righe_scritture')->whereIn('scrittura_id', $scritture)->delete();
            DB::table('scritture_contabili')->where('condominio_id', $id)->delete();

            // 4. I saldi, che bloccano le gestioni.
            DB::table('saldi')->where('condominio_id', $id)->delete();

            // 4-bis. Le chiusure degli esercizi (1.13.0-beta.3): le loro chiavi da saldi, quote, scritture e accordi sono `restrict`, e loro stesse
            //    bloccano versioni ed esercizi. I saldi e le scritture sono già andati; le quote (che scenderebbero a cascata più giù) e gli accordi
            //    si staccano prima, e poi le chiusure si tolgono, comprese le annullate.
            $chiusure = DB::table('chiusure_degli_esercizi')->where('condominio_id', $id)->pluck('id');
            if ($chiusure->isNotEmpty()) {
                DB::table('rate_quote')->whereIn('chiusura_id', $chiusure)->update(['chiusura_id' => null]);
                DB::table('accordi_rientro')->whereIn('chiusura_id', $chiusure)->update(['chiusura_id' => null]);
                DB::table('scritture_contabili')->whereIn('chiusura_id', $chiusure)->update(['chiusura_id' => null]);
                DB::table('chiusure_degli_esercizi')->whereIn('id', $chiusure)->delete();
            }

            // 5. Le casse, che bloccano i conti contabili. Prima i loro conti correnti: `conti_correnti` è polimorfica e senza chiave esterna, quindi
            //    nessun vincolo li porta via e restavano righe senza padrone (Coda 152).
            DB::table('conti_correnti')->where('contable_type', \App\Models\Gestionale\Cassa::class)
                ->whereIn('contable_id', DB::table('casse')->where('condominio_id', $id)->pluck('id'))->delete();
            DB::table('casse')->where('condominio_id', $id)->delete();

            // 5-bis. Le versioni del rendiconto, che bloccano gli esercizi e il condominio, con i loro documenti (il PDF conservato, le parti, il
            //    verbale): la versione li ha come `documentable`, che il database non porta via da solo.
            $versioni = DB::table('rendiconto_versioni')->where('condominio_id', $id)->pluck('id');
            $documentiDelleVersioni = DB::table('documenti')->where('documentable_type', \App\Models\Gestionale\RendicontoVersione::class)
                ->whereIn('documentable_id', $versioni);
            $fileDelleVersioni = (clone $documentiDelleVersioni)->pluck('path')->all();
            $documentiDelleVersioni->delete();
            DB::table('rendiconto_versioni')->where('condominio_id', $id)->delete();

            // 6. Il condominio: da qui scendono a cascata immobili, tabelle, esercizi, gestioni,
            //    piani dei conti, voci, piani rate, rate e quote.
            $condominio->delete();

            // 7. I conti contabili, che nessuno porta via.
            DB::table('conti_contabili')->whereIn('id', $contiContabili)->delete();

            // 8. I fornitori dimostrativi, ma **solo se non hanno più fatture**: è una rubrica
            //    condivisa fra i condomini, e potrebbero servire a qualcun altro.
            //
            //    ⚠️ Sono **quattro**, non uno. Fino alla .71 questa riga ne confrontava uno solo
            //    e gli altri tre restavano in elenco a ogni rimozione. L'elenco è esplicito e non
            //    un `LIKE '%Demo%'`: un amministratore può benissimo avere un fornitore vero con
            //    «Demo» nel nome, e non deve sparirgli da sotto.
            $fornitoriDemo = [
                'Impresa Manutenzioni Demo s.r.l.',
                'Idraulica Urgenze Demo s.n.c.',
                'Pulizie Aurora Demo s.r.l.',
                'Vetreria Rapida Demo s.r.l.',
            ];

            foreach (DB::table('fornitori')->whereIn('ragione_sociale', $fornitoriDemo)->get() as $fornitore) {
                if (! DB::table('fatture_passive')->where('fornitore_id', $fornitore->id)->exists()) {
                    DB::table('fornitori')->where('id', $fornitore->id)->delete();
                }
            }

            // 9. Le persone della rubrica, con la stessa cautela dei fornitori: si cancella solo
            //    chi **non appartiene più a nessun condominio** e **non è un utente** del
            //    programma. Un condòmino che possiede unità anche altrove resta dov'è, e nessun
            //    account resta senza la sua anagrafica.
            //
            //    Non è pignoleria: dalla .71 le sei persone hanno email, PEC e codice fiscale
            //    fissi, derivati dal progressivo. Lasciarle indietro significa che la **seconda**
            //    demo muore su un errore di integrità, perché quelle colonne sono UNIQUE.
            $superstiti = DB::table('anagrafica_condominio')
                ->whereIn('anagrafica_id', $anagrafiche)
                ->distinct()
                ->pluck('anagrafica_id');

            DB::table('anagrafiche')
                ->whereIn('id', $anagrafiche)
                ->whereNotIn('id', $superstiti->isEmpty() ? [0] : $superstiti)
                ->whereNull('user_id')
                ->delete();

            // 10. Gli eventi dell'inbox operativa e dello scadenzario, se non riguardano più
            //     nessun condominio. Il test «si rimuove senza lasciare niente indietro» non
            //     poteva accorgersene: scorre le tabelle cercando `condominio_id`, e l'evento
            //     il condominio ce l'ha attraverso un pivot.
            $eventiSuperstiti = DB::table('condominio_evento')
                ->whereIn('evento_id', $eventi)
                ->distinct()
                ->pluck('evento_id');

            DB::table('eventi')
                ->whereIn('id', $eventi)
                ->whereNotIn('id', $eventiSuperstiti->isEmpty() ? [0] : $eventiSuperstiti)
                ->delete();
        });

        foreach ($fileDelleVersioni as $percorso) {
            app(\App\Services\Documenti\ArchivioDocumenti::class)->elimina($percorso);
        }
    }

    /**
     * Esiste già un condominio dimostrativo?
     *
     * ⚠️ **Uno alla volta, per scelta.** Due demo non servono a niente — chi vuole capire il
     * programma ne guarda una — e costano: i numeri di documento, il codice e l'email sono unici a
     * database, e due create nello stesso secondo collidevano davvero. Il pulsante si spegne quando
     * ce n'è già una, e si riaccende quando viene rimossa.
     */
    public function esisteGia(): ?Condominio
    {
        return Condominio::where('is_demo', true)->first();
    }
}
