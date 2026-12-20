<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Azioni» nella dashboard dello studio, dopo «Da fare» (decisione 1469, Coda 1133): il pulsante nero, come «Azioni» del gestionale (decisione 1420),
 * con le azioni veloci del lato social in due gruppi, «Scrivi» e «Aggiungi». Ogni voce apre la pagina nuova di sempre; con un condominio scelto nel menu
 * in alto, la pagina lo ha già compilato dove ha il campo del condominio. Le voci, i permessi e gli indirizzi stanno in `lib/dashboard/azioniDelloStudio.ts`.
 *
 * Senza nessuna voce il pulsante non c'è. Sotto `md` lo stesso menu sale dal basso, con le voci alte da toccare col dito, come «Esporta» degli elenchi
 * (decisione 1466); sul telefono il pulsante è largo tutta la riga, come gli altri della riga in alto.
 */
import { computed, ref, type Component } from 'vue';
import { Link } from '@inertiajs/vue3';
import { useMediaQuery } from '@vueuse/core';
import { Briefcase, CalendarPlus, ChevronDown, FileText, Megaphone, UserPlus, Wrench, Zap } from 'lucide-vue-next';
import { Drawer, DrawerContent, DrawerDescription, DrawerTitle } from '@/components/ui/drawer';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { usePermission } from '@/composables/permissions';
import { gruppiDelleAzioni, type ChiaveAzione } from '@/lib/dashboard/azioniDelloStudio';

const props = defineProps<{
    /** Il condominio scelto nel menu in alto della dashboard (`condominio_scelto`), o null per tutti i condomini. */
    condominioId?: number | null;
}>();

const { generateRoute, hasPermission } = usePermission();

const telefono = useMediaQuery('(max-width: 767px)');
const cassettoAperto = ref(false);

const ICONE: Record<ChiaveAzione, Component> = {
    comunicazione: Megaphone,
    segnalazione: Wrench,
    documento: FileText,
    evento: CalendarPlus,
    persona: UserPlus,
    fornitore: Briefcase,
};

const gruppi = computed(() =>
    gruppiDelleAzioni(
        (permesso) => hasPermission([permesso]),
        props.condominioId ?? null,
        (rotta, parametri) => route(generateRoute(rotta), parametri),
    ),
);

const PULSANTE =
    'inline-flex h-[30px] w-full shrink-0 cursor-pointer items-center justify-center gap-2 rounded-lg bg-neutral-950 px-3 text-[13px] font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 sm:w-auto dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200';
const VOCE = 'flex w-full cursor-pointer items-start gap-2.5 rounded-md px-2.5 text-left text-foreground no-underline transition-colors';
</script>

<template>
    <template v-if="gruppi.length > 0">
        <DropdownMenu v-if="!telefono">
            <DropdownMenuTrigger as-child>
                <button type="button" data-azione="azioni" :class="PULSANTE">
                    <Zap class="size-3.5 shrink-0" aria-hidden="true" />
                    <span>Azioni</span>
                    <ChevronDown class="size-3.5 shrink-0" aria-hidden="true" />
                </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" class="z-50 w-[320px] p-1.5">
                <!-- Gli attributi vanno su un elemento dentro: `DropdownMenuContent` comincia con il portale, che non li porta. -->
                <div data-menu-azioni>
                    <template v-for="(gruppo, i) in gruppi" :key="gruppo.titolo">
                        <DropdownMenuSeparator v-if="i > 0" class="my-1" />
                        <DropdownMenuLabel class="px-2.5 pt-1.5 pb-1 text-xs font-medium text-muted-foreground">{{ gruppo.titolo }}</DropdownMenuLabel>
                        <DropdownMenuItem v-for="voce in gruppo.voci" :key="voce.chiave" as-child :class="[VOCE, 'py-2']">
                            <Link :href="voce.href" prefetch :data-voce-azione="voce.chiave">
                                <component :is="ICONE[voce.chiave]" class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                <span class="min-w-0">
                                    <span class="block text-[13px] font-semibold">{{ voce.titolo }}</span>
                                    <span class="block text-xs leading-snug text-muted-foreground">{{ voce.riga }}</span>
                                </span>
                            </Link>
                        </DropdownMenuItem>
                    </template>
                </div>
            </DropdownMenuContent>
        </DropdownMenu>

        <template v-else>
            <button type="button" data-azione="azioni" :class="PULSANTE" @click="cassettoAperto = true">
                <Zap class="size-3.5 shrink-0" aria-hidden="true" />
                <span>Azioni</span>
                <ChevronDown class="size-3.5 shrink-0" aria-hidden="true" />
            </button>
            <Drawer v-model:open="cassettoAperto">
                <DrawerContent class="z-50 pb-[max(1rem,env(safe-area-inset-bottom))]">
                    <!-- Gli attributi vanno su un elemento dentro: `DrawerContent` comincia con il portale, che non li porta. -->
                    <div data-cassetto-azioni class="max-h-[80vh] overflow-y-auto px-3 pt-2 pb-2">
                        <DrawerTitle class="sr-only">Azioni</DrawerTitle>
                        <DrawerDescription class="sr-only">Che cosa vuoi scrivere o aggiungere.</DrawerDescription>
                        <div v-for="(gruppo, i) in gruppi" :key="gruppo.titolo" :class="i > 0 ? 'mt-1 border-t border-border pt-1' : ''">
                            <p data-gruppo class="px-2.5 pt-2.5 pb-1 text-[13px] text-muted-foreground">{{ gruppo.titolo }}</p>
                            <Link
                                v-for="voce in gruppo.voci"
                                :key="voce.chiave"
                                :href="voce.href"
                                :data-voce-azione="voce.chiave"
                                :class="[VOCE, 'min-h-14 py-3 hover:bg-muted active:bg-muted']"
                                @click="cassettoAperto = false"
                            >
                                <component :is="ICONE[voce.chiave]" class="mt-0.5 size-5 shrink-0 text-muted-foreground" aria-hidden="true" />
                                <span class="min-w-0">
                                    <span class="block text-[15px] font-semibold">{{ voce.titolo }}</span>
                                    <span class="block text-[13px] leading-snug text-muted-foreground">{{ voce.riga }}</span>
                                </span>
                            </Link>
                        </div>
                    </div>
                </DrawerContent>
            </Drawer>
        </template>
    </template>
</template>
