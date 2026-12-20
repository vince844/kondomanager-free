<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Notifications\Commenti;

use App\Models\User;
use App\Services\CommentoNotificationService;

/**
 * La preferenza di un avviso sui commenti si rilegge quando la coda lo manda (Coda 667): chi l'ha spenta mentre l'email aspettava
 * non la riceve. La scelta della preferenza è quella di chi mette in coda ({@see CommentoNotificationService::tipoDellaPreferenza()}).
 */
trait RispettaLaPreferenzaDelCommento
{
    protected function preferenzaAncoraAccesa(User $chi, string $avviso, bool $comunicazione, ?User $autore = null): bool
    {
        return app(CommentoNotificationService::class)
            ->preferenzaAttiva($chi, CommentoNotificationService::tipoPerChiRiceve($avviso, $comunicazione, $chi, $autore));
    }
}
