<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Spatie\LaravelSettings\Migrations\SettingsMigration;

// Decisione 1341 (Coda 1072): il logo online, separato da quello delle stampe. Il «Logo» va sopra le pagine di accesso, l'«Icona» nel menu e nella testa
// della pagina iniziale. Vuoti di serie, anche sulle installazioni che si aggiornano: senza, resta il «Km» di KondoManager. Una guardia per impostazione.
return new class extends SettingsMigration
{
    public function up(): void
    {
        if (! $this->migrator->exists('general.logo_online_path')) {
            $this->migrator->add('general.logo_online_path', null);
        }
        if (! $this->migrator->exists('general.icona_online_path')) {
            $this->migrator->add('general.icona_online_path', null);
        }
    }

    public function down(): void
    {
        $this->migrator->deleteIfExists('general.logo_online_path');
        $this->migrator->deleteIfExists('general.icona_online_path');
    }
};
