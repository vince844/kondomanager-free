<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Traits\RegistraLeModifiche;

/**
 * Le impostazioni di un condominio: una riga per condominio, una colonna per scelta (la scheda «Impostazioni» dell'area «Condominio»). Senza la riga valgono i
 * valori di serie, che {@see delCondominio()} rende senza scrivere niente.
 *
 * @property int $condominio_id
 * @property string $recupero_salita
 * @property bool $recupero_suggerisce_azione
 * @property ?int $aggiornate_da
 *
 * Le assemblee: `assemblee_teste`, come contano le teste nel caso misto (Rossi con l'Int. 3 da solo e l'Int. 5 a metà con Bianchi): `due_teste` di serie,
 * o `una_testa` per il condominio che ha una regola sua; non si cambia mentre un'assemblea del condominio è in corso ({@see \App\Services\Assemblee\Sala\ImpostazioniDellaSala}).
 *
 * Decisioni 493 e 494: le otto scelte sugli interessi degli eredi («Recupero dei crediti», sezione «Gli interessi degli eredi»), una colonna ciascuna, con i
 * nomi di {@see \App\Services\Gestionale\Accessori\RegoleDegliEredi::SCELTE}: valgono per ogni successione, salvo quella che le cambia per sé.
 *
 * Il portale dei condòmini (1505): `portale_mostra_situazione`, «I condòmini vedono la loro posizione», spento di serie (nessuna cifra nel
 * portale di questo condominio); `portale_conto_corrente_id`, «Il conto per i bonifici» di «Da pagare adesso», nullo di serie (nessun IBAN). Lo legge
 * {@see \App\Support\Portale\PosizioneDelPortale}.
 */
class ImpostazioniCondominio extends Model
{
    use RegistraLeModifiche;

    protected $table = 'impostazioni_condominio';

    /** Dopo una lettera, quando scadono rate nuove: la salita va avanti (di serie). */
    public const SALITA_AVANTI = 'avanti';

    /** Dopo una lettera, quando scadono rate nuove: per le rate nuove si ricomincia. */
    public const SALITA_RICOMINCIA = 'ricomincia';

    public const SALITE = [self::SALITA_AVANTI, self::SALITA_RICOMINCIA];

    /** Le teste del caso misto: una testa sola per le persone legate da una comproprietà (la scelta del condominio con una regola sua). */
    public const UNA_TESTA = 'una_testa';

    /** Le teste del caso misto: la persona per le sue unità, e l'unità in comproprietà a parte con il suo rappresentante (di serie). */
    public const DUE_TESTE = 'due_teste';

    public const TESTE = [self::UNA_TESTA, self::DUE_TESTE];

    /** I valori di serie, gli stessi delle colonne. */
    public const DI_SERIE = ['recupero_salita' => self::SALITA_AVANTI, 'recupero_suggerisce_azione' => true]
        + ['assemblee_teste' => self::DUE_TESTE]
        + ['portale_mostra_situazione' => false, 'portale_conto_corrente_id' => null]
        // Il credito e le segnalazioni dal portale (decisioni 1614 e 1615): accesi di serie, come il portale di prima.
        + ['portale_usa_credito' => true, 'portale_segnalazioni' => true]
        + \App\Services\Gestionale\Accessori\RegoleDegliEredi::DI_SERIE;

    protected $fillable = ['condominio_id', 'recupero_salita', 'recupero_suggerisce_azione', 'aggiornate_da',
        'eredi_interessi_sugli_interessi', 'eredi_dal_decesso', 'eredi_tolleranza_rata_nuova', 'eredi_rata_per_rata', 'eredi_versamento_prima', 'eredi_anche_accordo',
        'eredi_buco_continuano', 'eredi_interessi_defunto_agli_eredi', 'assemblee_teste', 'portale_mostra_situazione', 'portale_conto_corrente_id',
        'portale_usa_credito', 'portale_segnalazioni'];

    protected $casts = [
        'condominio_id' => 'integer',
        'recupero_suggerisce_azione' => 'boolean',
        'aggiornate_da' => 'integer',
        'eredi_interessi_sugli_interessi' => 'boolean',
        'eredi_dal_decesso' => 'boolean',
        'eredi_tolleranza_rata_nuova' => 'boolean',
        'eredi_rata_per_rata' => 'boolean',
        'eredi_versamento_prima' => 'boolean',
        'eredi_anche_accordo' => 'boolean',
        'eredi_buco_continuano' => 'boolean',
        'eredi_interessi_defunto_agli_eredi' => 'boolean',
        'portale_mostra_situazione' => 'boolean',
        'portale_conto_corrente_id' => 'integer',
        'portale_usa_credito' => 'boolean',
        'portale_segnalazioni' => 'boolean',
    ];

    protected $attributes = self::DI_SERIE;

    /** Le impostazioni del condominio: la sua riga, o i valori di serie senza scrivere niente. */
    public static function delCondominio(int $condominioId): self
    {
        return self::where('condominio_id', $condominioId)->first() ?? new self(['condominio_id' => $condominioId] + self::DI_SERIE);
    }

    /** Le scelte, per la pagina. */
    public function perLaPagina(): array
    {
        return ['recupero_salita' => (string) $this->recupero_salita, 'recupero_suggerisce_azione' => (bool) $this->recupero_suggerisce_azione];
    }

    /** La sezione «Il portale dei condòmini», per la pagina: gli interruttori e il conto scelto. */
    public function perIlPortale(): array
    {
        return ['mostra_situazione' => (bool) $this->portale_mostra_situazione, 'conto_corrente_id' => $this->portale_conto_corrente_id !== null ? (int) $this->portale_conto_corrente_id : null,
            'usa_credito' => (bool) ($this->portale_usa_credito ?? true), 'segnalazioni' => (bool) ($this->portale_segnalazioni ?? true)];
    }

    public function condominio(): BelongsTo
    {
        return $this->belongsTo(Condominio::class);
    }
}
