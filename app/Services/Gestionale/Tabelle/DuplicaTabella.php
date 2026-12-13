<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Tabelle;

use App\Models\Condominio;
use App\Models\Tabella;
use App\Models\User;
use App\Services\RegistroModifiche\Gesto;
use App\Services\RegistroModifiche\RegistroModifiche;
use Illuminate\Support\Facades\DB;

/**
 * Coda 1015, decisione 1266: «Duplica» una tabella millesimale. È una copia libera e indipendente: porta le caratteristiche della tabella e, per ogni
 * unità, il valore e i coefficienti; la tabella di partenza non si tocca e nessuna voce di spesa usa la copia finché l'amministratore non la sceglie.
 *
 * **Per elenco esplicito, non con `replicate()`.** Ogni colonna di `tabelle` e di `quote_tabella` sta in una delle due liste di sua parte: quelle che si
 * copiano e quelle che no, ciascuna esclusa con la sua ragione. Una colonna nuova (le pull request che portano `tabelle.provvisoria` o la tabella
 * interna di un edificio) non sta in nessuna delle due, e la prova delle colonne di `DuplicaTabellaTest` diventa rossa finché chi la accoglie non decide da che
 * parte va: con `replicate()` sarebbe passata in silenzio, copiando anche ciò che non andava copiato.
 *
 * L'esercizio non c'entra: `store` della tabella non guarda lo stato dell'esercizio e la copia nemmeno; non tocca le voci, quindi nemmeno
 * `MillesimiConIlTerminato` (decisione 1116, che guarda i millesimi di una tabella già in uso) entra qui: la copia nasce senza voci.
 */
final class DuplicaTabella
{
    /** Le colonne di `tabelle` che la copia porta con sé. */
    public const TABELLE_COPIATE = [
        'condominio_id',   // la copia sta nello stesso condominio
        'palazzina_id',
        'scala_id',
        'tipo',
        'quota',
        'numero_decimali',
        'regole_calcolo',
        'descrizione',
        'attiva',          // una tabella in uso si copia in uso; l'amministratore la spegne se non serve
    ];

    /** Le colonne di `tabelle` che la copia non porta, con la ragione. */
    public const TABELLE_ESCLUSE = [
        'id' => 'la copia ha il suo',
        'nome' => 'lo sceglie l\'amministratore nella finestra (proposto: «Nome (copia)»)',
        'note' => 'sono note della tabella di partenza (come è stata approvata, perché si è fatta): sulla copia sarebbero una storia che non è sua',
        'data_inizio' => 'le date restano vuote, come decide la bozza approvata (decisione 1266); oggi nessuna pagina le scrive',
        'data_fine' => 'le date restano vuote, come per data_inizio (decisione 1266)',
        'di_un_gruppo' => 'segna la tabella scelta per un gruppo di unità nelle assemblee (Coda 734): se la copia la portasse, le assemblee ne vedrebbero due uguali. Si segna dalla pagina della copia, se serve',
        'created_by' => 'è chi duplica, non l\'autore della tabella di partenza',
        'updated_by' => 'la copia non è ancora stata modificata da nessuno',
        'created_at' => 'la copia nasce adesso',
        'updated_at' => 'la copia nasce adesso',
    ];

    /** Le colonne di `quote_tabella` che la copia porta con sé, unità per unità. */
    public const QUOTE_COPIATE = ['immobile_id', 'valore', 'coefficienti', 'escluso'];

    /** Le colonne di `quote_tabella` che la copia non porta, con la ragione. */
    public const QUOTE_ESCLUSE = [
        'id' => 'la riga della copia ha il suo',
        'tabella_id' => 'è la copia',
        'created_by' => 'è chi duplica',
        'updated_by' => 'la riga non è ancora stata modificata da nessuno',
        'created_at' => 'la copia nasce adesso',
        'updated_at' => 'la copia nasce adesso',
    ];

    /**
     * Il nome che si propone: «Riscaldamento (copia)», e se esiste già nel condominio «Riscaldamento (copia 2)», «(copia 3)», e così via. Il nome
     * della tabella di partenza non si cambia: la copia di una copia è «Riscaldamento (copia) (copia)», che dice la verità.
     */
    public static function nomeProposto(Condominio|int $condominio, string $nome): string
    {
        $idCondominio = $condominio instanceof Condominio ? (int) $condominio->id : $condominio;

        return self::nomeLibero($nome, self::nomiEsistenti($idCondominio));
    }

    /** @return list<string> */
    private static function nomiEsistenti(int $condominio): array
    {
        return Tabella::query()->where('condominio_id', $condominio)->pluck('nome')->map(fn ($n) => mb_strtolower(trim((string) $n)))->all();
    }

    private static function nomeLibero(string $nome, array $esistenti): string
    {
        $proposto = $nome . ' (copia)';
        for ($n = 2; in_array(mb_strtolower($proposto), $esistenti, true); $n++) {
            $proposto = $nome . ' (copia ' . $n . ')';
        }

        return $proposto;
    }

    /** I nomi proposti di un gruppo di tabelle del condominio: id => nome, una lettura sola dei nomi esistenti. @param iterable<Tabella> $tabelle */
    public static function nomiProposti(Condominio $condominio, iterable $tabelle): array
    {
        $esistenti = self::nomiEsistenti((int) $condominio->id);
        $proposti = [];
        foreach ($tabelle as $t) {
            $proposti[(int) $t->id] = self::nomeLibero((string) $t->nome, $esistenti);
        }

        return $proposti;
    }

    /** Duplica la tabella con il nome dato, per conto di chi duplica. Tutto in una transazione, con una riga sola nel registro delle modifiche. */
    public function esegui(Tabella $origine, string $nome, User $autore): Tabella
    {
        $nome = trim($nome);
        $gesto = Gesto::su('millesimi', 'tabella', null, 'Tabella «' . $nome . '»')->azione('creata')->nelCondominio((int) $origine->condominio_id);

        return DB::transaction(function () use ($origine, $nome, $autore, $gesto) {
            return RegistroModifiche::durante($gesto, function (Gesto $g) use ($origine, $nome, $autore) {
                $copia = new Tabella();
                foreach (self::TABELLE_COPIATE as $colonna) {
                    $copia->setAttribute($colonna, $origine->getAttribute($colonna));
                }
                $copia->nome = $nome;
                $copia->created_by = $autore->id;
                $copia->save();

                $quante = 0;
                foreach ($origine->quote()->orderBy('id')->get() as $quota) {
                    $riga = [];
                    foreach (self::QUOTE_COPIATE as $colonna) {
                        $riga[$colonna] = $quota->getAttribute($colonna);
                    }
                    $copia->quote()->create($riga + ['created_by' => $autore->id]);
                    $quante++;
                }

                $g->oggetto((int) $copia->id, 'Tabella «' . $copia->nome . '»')
                    ->riepilogo('Tabella «' . $copia->nome . '» duplicata da «' . $origine->nome . '»: ' . $quante . ' unità');

                return $copia;
            });
        });
    }
}
