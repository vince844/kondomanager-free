<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Spatie\LaravelSettings\Migrations\SettingsMigration;

// Decisione 966: «Mostra i recapiti nella pagina iniziale», spento di serie anche sulle installazioni che si aggiornano. Spento, la pagina che vede
// chi non è entrato non mostra indirizzo, telefono ed email dello studio; nome, comune, logo e partita IVA si vedono sempre.
return new class extends SettingsMigration
{
    public function up(): void
    {
        if (! $this->migrator->exists('print.studio_recapiti_pubblici')) {
            $this->migrator->add('print.studio_recapiti_pubblici', false);
        }
    }

    public function down(): void
    {
        $this->migrator->deleteIfExists('print.studio_recapiti_pubblici');
    }
};
