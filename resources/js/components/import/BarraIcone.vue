<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<!--
    Su telefono e tablet i pulsanti diventano icone ferme in fondo allo schermo, con il nome corto sotto: la stessa forma di «Scheda · Commenti ·
    Allegati» nella pagina di una segnalazione. Dal computer (1024 px) in su ci sono i pulsanti interi della `BarraImportazione`.
-->
<script setup lang="ts">
import { computed, type Component } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Ellipsis } from 'lucide-vue-next';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';

export interface Azione {
    chiave: string;
    /** Sotto l'icona, una parola. */
    nome: string;
    /** Nei pulsanti del computer, nel menu «Altro», e per chi usa un lettore di schermo. */
    intero: string;
    icona: Component;
    /** Senza indirizzo è un pulsante: la pagina riceve `scegli`. */
    href?: string;
    /** Un indirizzo fuori dalle pagine Inertia: in questa scheda o in una nuova. */
    fuori?: 'qui' | 'nuova scheda';
    numero?: number;
    /** Quella che porta avanti. */
    nera?: boolean;
    /** Sul telefono va sotto «Altro», se no le icone non ci stanno. */
    altro?: boolean;
}

const props = defineProps<{ azioni: Azione[] }>();
defineEmits<{ scegli: [chiave: string] }>();

// Fino a quattro ci stanno tutte, anche sul telefono. E un «Altro» con una voce sola occuperebbe il posto di quella voce.
const piegate = computed(() => {
    // Al contrario: l'annullamento, che è la prima delle azioni, nel menu viene per ultimo.
    const altre = props.azioni.filter((a) => a.altro).reverse();

    return props.azioni.length > 4 && altre.length > 1 ? altre : [];
});

// Ogni casella parte dalla larghezza del suo nome e si divide il resto: in caselle uguali «Condominio» non ci starebbe, con cinque icone a 360 px.
const CASELLA = 'flex flex-auto cursor-pointer flex-col items-center justify-center gap-1 rounded-xl px-0.5 py-1.5 whitespace-nowrap transition-colors';
const NOME = 'text-xs leading-none';
const elemento = (a: Azione) => (!a.href ? 'button' : a.fuori ? 'a' : Link);
const attributi = (a: Azione) => (a.href ? { href: a.href, ...(a.fuori === 'nuova scheda' ? { target: '_blank' } : {}) } : { type: 'button' as const });
</script>

<template>
    <!-- `mb-0!`: i contenitori con `space-y` le darebbero un margine che la stacca dal fondo. -->
    <nav
        aria-label="Che cosa fare adesso"
        data-barra-icone
        class="fixed inset-x-0 bottom-0 z-40 mb-0! border-t border-border bg-card/95 px-4 pt-1.5 pb-[max(0.5rem,env(safe-area-inset-bottom))] backdrop-blur lg:hidden"
    >
        <div class="mx-auto flex max-w-xl gap-1">
            <DropdownMenu v-if="piegate.length">
                <DropdownMenuTrigger as-child>
                    <button type="button" :class="[CASELLA, 'text-foreground sm:hidden']" data-icona="altro">
                        <Ellipsis class="size-[18px]" aria-hidden="true" />
                        <span :class="[NOME, 'font-medium']">Altro</span>
                    </button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start" side="top" :side-offset="10" class="w-60">
                    <DropdownMenuItem v-for="a in piegate" :key="a.chiave" as-child class="w-full cursor-pointer gap-2 py-2.5 text-sm">
                        <component :is="elemento(a)" v-bind="attributi(a)" :data-voce="a.chiave" @click="!a.href && $emit('scegli', a.chiave)">
                            <component :is="a.icona" class="size-4" aria-hidden="true" /> {{ a.intero }}
                        </component>
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>

            <component
                :is="elemento(a)"
                v-for="a in azioni"
                :key="a.chiave"
                v-bind="attributi(a)"
                :data-icona="a.chiave"
                :aria-label="a.intero"
                :class="[CASELLA, a.nera ? 'bg-neutral-950 text-white dark:bg-white dark:text-neutral-950' : 'text-foreground', { 'max-sm:hidden': piegate.includes(a) }]"
                @click="!a.href && $emit('scegli', a.chiave)"
            >
                <span class="relative inline-flex items-center justify-center">
                    <component :is="a.icona" class="size-[18px]" aria-hidden="true" />
                    <span
                        v-if="a.numero"
                        class="absolute -top-2 left-3 flex h-[18px] min-w-[18px] items-center justify-center rounded-md bg-amber-700 px-1 text-xs leading-none font-bold text-white tabular-nums ring-2 ring-card dark:bg-amber-400 dark:text-neutral-950"
                    >{{ a.numero }}</span>
                </span>
                <span :class="[NOME, a.nera ? 'font-semibold' : 'font-medium']">{{ a.nome }}</span>
            </component>
        </div>
    </nav>
</template>

<style>
/* Lo spazio per la barra, alta 61 px: senza, coprirebbe l'ultima riga del piè di pagina, che sta fuori dalla pagina. */
@media (width < 64rem) {
    body:has([data-barra-icone]) {
        padding-bottom: calc(3.3125rem + max(0.5rem, env(safe-area-inset-bottom)));
    }
}
</style>
