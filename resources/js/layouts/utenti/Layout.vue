<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La cornice dei quattro elenchi della sezione «Utenti e accessi» nella grafica nuova (decisioni 949 e 950): utenti,
 * ruoli, permessi e inviti.
 *
 * In alto «‹ Impostazioni» a sinistra, a destra i comandi della pagina (lo slot `azioni`) e «Guida» per ultima; sotto,
 * le schede della sezione con il loro numero, nello stile delle schede del fornitore (`NavSezione` con `schede`); poi
 * la pagina. Sul telefono le schede sono la barra fissa in basso (`inBassoSulTelefono`, decisione 1464). Il messaggio dell'ultima azione lo mostra ogni pagina sopra il suo elenco, sotto i filtri (decisione 1349).
 * Il titolo resta per chi legge lo schermo con la voce (`sr-only`).
 *
 * ## Quali schede si vedono (decisione 950 (3))
 *
 * Le decide il server, con la stessa porta di ogni controller (`SchedeDellaSezioneUtenti`), e le manda nella prop
 * `schede` della pagina: una scheda senza numero non c'è. Prima la barra sceglieva da sé — «Ruoli» solo
 * all'amministratore, «Permessi» e «Inviti» sempre — e chi non poteva aprire «Permessi» riceveva «non autorizzato».
 *
 * La guida è `UtentiGuide.vue`, la stessa di prima: le quattro pagine raccontano la stessa storia.
 */
import { computed, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { BookOpen, ChevronLeft, KeyRound, Mail, ShieldCheck, UsersRound } from 'lucide-vue-next';
import type { Component } from 'vue';
import NavSezione, { type VoceSezione } from '@/components/NavSezione.vue';
import UtentiGuide from '@/components/guides/UtentiGuide.vue';

defineProps<{
    /** Il titolo della pagina, per chi legge lo schermo con la voce. */
    titolo: string;
}>();

type ChiaveScheda = 'utenti' | 'ruoli' | 'permessi' | 'inviti';

const page = usePage<{ schede?: Partial<Record<ChiaveScheda, number>> }>();

const SCHEDE: ReadonlyArray<{ chiave: ChiaveScheda; titolo: string; href: string; icona: Component }> = [
    { chiave: 'utenti', titolo: 'Utenti', href: '/utenti', icona: UsersRound },
    { chiave: 'ruoli', titolo: 'Ruoli', href: '/ruoli', icona: ShieldCheck },
    { chiave: 'permessi', titolo: 'Permessi', href: '/permessi', icona: KeyRound },
    { chiave: 'inviti', titolo: 'Inviti', href: '/inviti', icona: Mail },
];

const voci = computed<VoceSezione[]>(() => {
    const schede = page.props.schede ?? {};

    return SCHEDE.filter((scheda) => typeof schede[scheda.chiave] === 'number').map((scheda) => ({
        title: scheda.titolo,
        href: scheda.href,
        icon: scheda.icona,
        badge: String(schede[scheda.chiave]),
    }));
});

const guidaAperta = ref(false);
</script>

<template>
    <div class="min-h-full">
        <div class="mx-auto w-full max-w-7xl space-y-5 px-4 py-6 sm:px-6">
            <h1 class="sr-only">{{ titolo }}</h1>

            <div class="flex flex-wrap items-center justify-between gap-2">
                <Link
                    href="/impostazioni"
                    data-azione="impostazioni"
                    class="inline-flex h-[30px] shrink-0 items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                >
                    <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
                    <span>Impostazioni</span>
                </Link>
                <div class="sm:min-h-[38px] flex flex-wrap items-center justify-end gap-2">
                    <slot name="azioni" />
                    <button
                        type="button"
                        data-azione="guida"
                        class="inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                        @click="guidaAperta = true"
                    >
                        <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Guida</span>
                    </button>
                </div>
            </div>

            <!-- Sul telefono le schede sono la barra in basso, come nella scheda del fornitore e nella dashboard (decisione 1464). -->
            <NavSezione v-if="voci.length > 0" :items="voci" schede in-basso-sul-telefono />

            <slot />

            <!-- Lo spazio della barra in basso, che altrimenti coprirebbe l'ultima riga della pagina. -->
            <div v-if="voci.length > 0" data-spazio-barra-in-basso class="h-16 md:hidden" aria-hidden="true" />
        </div>
    </div>

    <UtentiGuide v-model:open="guidaAperta" />
</template>
