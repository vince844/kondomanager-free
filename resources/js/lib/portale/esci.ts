// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { router } from '@inertiajs/vue3';
import { transChoice } from 'laravel-vue-i18n';
import { cancellaIlLavoroSenzaRete, contaIlLavoroNonArrivato } from '@/lib/senzaRete/uscita';

export async function esciDalPortale(): Promise<void> {
    const nonArrivati = await contaIlLavoroNonArrivato();
    if (nonArrivati > 0 && !globalThis.confirm?.(transChoice('portale.profilo.esci_conferma', nonArrivati))) {
        return;
    }

    await cancellaIlLavoroSenzaRete({ ancheLaCoda: true });
    router.post(route('logout'), {}, {
        onSuccess: () => {
            router.flushAll();
        },
    });
}
