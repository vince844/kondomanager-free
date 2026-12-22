<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\RegistroModifiche\Schede;

use App\Models\Gestione;
use Illuminate\Database\Eloquent\Model;

/** La gestione (`GestioniEdit.vue`); le voci compaiono nella sua «Storia» (P22). */
final class GestioneNelRegistro extends SchedaNelRegistro
{
    public const MODELLO = Gestione::class;

    public const AREA = 'piani_rate';

    public const TIPO = 'gestione';

    public const PAROLA = 'Gestione';

    public const ETICHETTE = [
        'nome' => 'Nome gestione',
        'descrizione' => 'Descrizione',
        'tipo' => 'Tipologia',
        'data_inizio' => 'Data inizio',
        'data_fine' => 'Data fine',
        'note' => 'Note',
        // «Le gestioni che si pagano a parte» delle impostazioni del condominio (1.13.0-beta.6, Coda 1054): le parole della pagina.
        'portale_a_parte' => 'Si paga a parte',
        'portale_conto_corrente_id' => 'Il conto della gestione a parte',
    ];

    public const FORMATI = [
        'tipo' => ['scelta', ['ordinaria' => 'Ordinaria', 'straordinaria' => 'Straordinaria']],
        'data_inizio' => 'data',
        'data_fine' => 'data',
        'portale_a_parte' => 'si_no',
        'portale_conto_corrente_id' => ['chiave', \App\Models\ContoCorrente::class, 'iban'],
    ];

    /** Il condominio dall'indirizzo; «attiva» la forza il programma (nessuna pagina la scrive). */
    public const ESCLUSI = ['condominio_id'];

    /** Il lucchetto dei saldi e la sua nota; `stagione_per_anno` (Coda 956) lo mette il programma, mai l'amministratore da una scheda. */
    public const DEL_PROGRAMMA = ['attiva', 'saldo_applicato', 'nota_saldo', 'stagione_per_anno'];

    public function nome(Model $modello): string
    {
        return 'Gestione «' . $modello->getAttribute('nome') . '»';
    }
}
