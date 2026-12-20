<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Events\Documenti;

use App\Models\Documento;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class NotifyAdminOfCreatedDocumento
{
    use Dispatchable, SerializesModels;

    public array $validated;
    public Documento $documento;

    /**
     * Create a new event instance.
     */
    /**
     * `$fileCambiato` (19/12/2026): il documento non è nuovo, è tornato da approvare perché chi non pubblica da sé ne ha cambiato il file dal
     * portale; la mail allo studio lo dice, invece di «ha creato un nuovo documento».
     */
    public function __construct(array $validated, Documento $documento, public bool $fileCambiato = false)
    {
        $this->validated = $validated;
        $this->documento = $documento;
    }

}
