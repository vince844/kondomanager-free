<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/*
 * Le installazioni sul proprio computer: il portale dei condòmini e il pianificatore interno. I valori di serie lasciano
 * ogni installazione com'è (portale acceso, pianificatore spento).
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        if (! $this->migrator->exists('general.portale_condomini')) {
            $this->migrator->add('general.portale_condomini', true);
        }

        if (! $this->migrator->exists('general.pianificatore_interno')) {
            $this->migrator->add('general.pianificatore_interno', false);
        }
    }

    public function down(): void
    {
        $this->migrator->deleteIfExists('general.portale_condomini');
        $this->migrator->deleteIfExists('general.pianificatore_interno');
    }
};
