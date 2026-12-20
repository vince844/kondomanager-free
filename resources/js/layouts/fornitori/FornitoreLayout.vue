<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Le linguette della scheda del fornitore (decisione 947), gemelle di `layouts/anagrafiche/AnagraficaLayout.vue`:
 * Dettagli, Referenti, Situazione debitoria e Documenti, con il numero accanto.
 *
 * ⚠️ Il layout legge `testa` da `usePage()` (`App\Support\Fornitori\TestaDelFornitore`): ogni pagina che lo monta la
 * riceve dal suo controllore. Senza, le linguette ci sono lo stesso, senza numeri, con l'id del fornitore della pagina.
 */
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { Folders, TextSearch, UsersRound, Wallet } from 'lucide-vue-next';
import NavSezione, { type VoceSezione } from '@/components/NavSezione.vue';
import { usePermission } from '@/composables/permissions';
import type { TestaFornitore } from '@/types/fornitori';

const page = usePage<{ testa?: TestaFornitore; fornitore?: { id: number | string } }>();

const id = computed(() => page.props.testa?.id ?? page.props.fornitore?.id ?? 0);
const conteggi = computed(() => page.props.testa?.conteggi ?? null);
const { generatePath } = usePermission();

const numero = (n: number | undefined) => (n === undefined || n === null ? undefined : String(n));

/**
 * ⚠️ La prima voce è **esatta**, le altre no: `/fornitori/5` è il prefisso di `/fornitori/5/documenti`, e senza `exact`
 * «Dettagli» resterebbe accesa anche sui documenti.
 */
const vociNav = computed<VoceSezione[]>(() => [
    {
        icon: TextSearch,
        title: 'Dettagli',
        exact: true,
        href: generatePath('fornitori/:fornitore', { fornitore: id.value }),
    },
    {
        icon: UsersRound,
        title: 'Referenti',
        href: generatePath('fornitori/:fornitore/anagrafiche', { fornitore: id.value }),
        badge: numero(conteggi.value?.referenti),
    },
    {
        icon: Wallet,
        title: 'Situazione debitoria',
        // Nella barra in basso del telefono le voci sono quattro colonne: il nome intero non ci sta.
        breve: 'Debiti',
        href: generatePath('fornitori/:fornitore/situazione-debitoria', { fornitore: id.value }),
        badge: numero(conteggi.value?.debiti),
    },
    {
        icon: Folders,
        title: 'Documenti',
        href: generatePath('fornitori/:fornitore/documenti', { fornitore: id.value }),
        badge: numero(conteggi.value?.documenti),
    },
]);
</script>

<template>
    <div>
        <!-- Sul telefono le linguette sono la barra in basso, come nella segnalazione e nella scheda della persona (11/12). -->
        <NavSezione :items="vociNav" schede in-basso-sul-telefono class="md:mb-5" />

        <div class="w-full">
            <section class="w-full">
                <slot />
            </section>
        </div>

        <!-- Lo spazio della barra in basso, che altrimenti coprirebbe l'ultima riga della pagina. -->
        <div class="h-8 md:hidden" aria-hidden="true" />
    </div>
</template>
