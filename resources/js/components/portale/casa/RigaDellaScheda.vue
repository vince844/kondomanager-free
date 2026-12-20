<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->

<script setup lang="ts">
import { type Component, computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ArrowRight, Download } from 'lucide-vue-next';
import { classiDelBadge, type TonoDelDaFare } from '@/lib/portale/casa';

/**
 * Una riga delle linguette della Casa, com'è nelle «Attività recenti» della dashboard dello studio (decisione 1528): l'icona in un
 * quadrato grigio, il titolo con il badge accanto, sotto i dettagli divisi dal punto, la freccia a destra. Il badge è grigio come
 * nello studio; con un tono («Da confermare», «Aperta») prende il colore del suo stato.
 *
 * Con `href` la riga è un collegamento che Inertia precarica al passaggio del mouse; con `scarica` è un collegamento normale, che
 * scarica il file; senza, è una riga ferma. `precarica` a `false` per le pagine che scrivono qualcosa quando si aprono: la scheda di una
 * comunicazione registra l'apertura, ma non da un precaricamento (`LettureComunicazione`), e il clic servito dal precaricamento non
 * arriverebbe al server.
 */

const props = withDefaults(
    defineProps<{
        icona: Component;
        titolo: string;
        badge?: string | null;
        tono?: TonoDelDaFare | null;
        dettagli?: Array<string | null | undefined>;
        href?: string | null;
        scarica?: boolean;
        precarica?: boolean;
    }>(),
    {
        badge: null,
        tono: null,
        dettagli: () => [],
        href: null,
        scarica: false,
        precarica: true,
    },
);

const testoDeiDettagli = computed(() =>
    props.dettagli
        .map((parte) => parte?.trim() ?? '')
        .filter((parte) => parte.length > 0)
        .join(' · '),
);

const classiDelBadgeDellaRiga = computed(() =>
    props.tono && props.tono !== 'neutro'
        ? ['border', classiDelBadge(props.tono)]
        : ['border border-border bg-muted/60 text-foreground/80'],
);
</script>

<template>
    <component
        :is="href ? (scarica ? 'a' : Link) : 'div'"
        :href="href ?? undefined"
        :prefetch="href && !scarica && precarica ? '' : undefined"
        :class="[
            'flex w-full items-start justify-between gap-3 px-5 py-3 text-left',
            href ? 'cursor-pointer transition-colors hover:bg-muted/40' : '',
        ]"
    >
        <div class="flex min-w-0 items-start gap-3">
            <div
                aria-hidden="true"
                class="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-lg border border-border/80 bg-muted/50 text-muted-foreground"
            >
                <component :is="icona" class="size-4 shrink-0" />
            </div>
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <span
                        data-campo="titolo"
                        :title="titolo"
                        class="min-w-0 truncate text-[13px] font-semibold text-foreground max-md:break-words max-md:whitespace-normal"
                    >
                        {{ titolo }}
                    </span>
                    <span
                        v-if="badge"
                        data-campo="badge"
                        :class="['shrink-0 rounded-md px-1.5 py-0.5 text-xs font-medium whitespace-nowrap tabular-nums', ...classiDelBadgeDellaRiga]"
                    >
                        {{ badge }}
                    </span>
                </div>
                <p
                    v-if="testoDeiDettagli"
                    data-campo="dettagli"
                    class="mt-0.5 truncate text-xs text-muted-foreground tabular-nums max-md:break-words max-md:whitespace-normal"
                >
                    {{ testoDeiDettagli }}
                </p>
            </div>
        </div>
        <!-- Una riga che scarica un file ha l'icona del download, le altre la freccia (decisione 1533). -->
        <Download v-if="href && scarica" data-icona="scarica" class="mt-1 size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
        <ArrowRight v-else-if="href" data-icona="vai" class="mt-1 size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
    </component>
</template>
