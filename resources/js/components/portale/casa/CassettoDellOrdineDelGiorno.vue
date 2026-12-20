<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il cassetto di «+ altri N punti» nella scheda «La prossima assemblea» della Casa (Vincenzo, 19/12, decisione 1543: «si potrebbe aprire un
 * cassetto laterale cliccandoci sopra?»): tutto l'ordine del giorno, con «riservato» come nella pagina dell'assemblea, e in fondo «Chiudi» e
 * «Apri l'assemblea». I punti sono quelli che la Casa ha già: nessuna richiesta al server.
 */
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { X } from 'lucide-vue-next';
import OrdineDelGiorno from '@/components/portale/assemblee/OrdineDelGiorno.vue';
import { Sheet, SheetClose, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { CROCETTA, FILA_PULSANTI } from '@/lib/finestre/pulsanti';
import { CLASSE_PULSANTE_CHIARO, CLASSE_PULSANTE_NERO } from '@/lib/portale/elenco';
import type { PuntoDellOrdineDelGiorno } from '@/types/portale';

defineOptions({ name: 'CassettoDellOrdineDelGiorno' });

const props = defineProps<{
    open: boolean;
    /** «Assemblea ordinaria». */
    tipo: string;
    /** «mercoledì 14/01». */
    quando?: string | null;
    punti: ReadonlyArray<{ numero: number; titolo: string; riservato?: boolean }>;
    /** La pagina dell'assemblea. */
    href?: string | null;
}>();

const emit = defineEmits<{ 'update:open': [aperto: boolean] }>();

/** I punti nella forma dell'elenco della pagina dell'assemblea: qui senza documenti e senza segnalazione. */
const puntiDellElenco = computed<PuntoDellOrdineDelGiorno[]>(() =>
    props.punti.map((punto) => ({
        numero: punto.numero,
        titolo: punto.titolo,
        breve: punto.titolo,
        riservato: punto.riservato === true,
        documenti: [],
        segnalazione: null,
    })),
);

const descrizione = computed(() =>
    props.quando ? trans('portale.casa.assemblea.cassetto_odg.descrizione', { tipo: props.tipo, quando: props.quando }) : props.tipo,
);
</script>

<template>
    <Sheet :open="open" @update:open="(aperto: boolean) => emit('update:open', aperto)">
        <SheetContent data-cassetto="ordine-del-giorno" class="flex w-full flex-col gap-0 overflow-y-auto p-0 sm:max-w-[420px] [&>button]:hidden">
            <div class="flex items-start gap-3 px-5 pt-5">
                <SheetHeader class="min-w-0 flex-1 gap-0.5 p-0 text-left">
                    <SheetTitle data-campo="titolo" class="text-lg font-semibold tracking-tight text-foreground">
                        {{ trans('portale.casa.assemblea.cassetto_odg.titolo') }}
                    </SheetTitle>
                    <SheetDescription data-campo="quando" class="text-[13px] text-muted-foreground">{{ descrizione }}</SheetDescription>
                </SheetHeader>
                <SheetClose data-azione="chiudi" :class="CROCETTA">
                    <X class="size-4" aria-hidden="true" />
                    <span class="sr-only">{{ trans('portale.casa.assemblea.cassetto_odg.chiudi') }}</span>
                </SheetClose>
            </div>

            <div data-riquadro="punti" class="mx-5 mt-4 border-t border-border/60 pt-4 [&_li]:mb-2.5">
                <OrdineDelGiorno :punti="puntiDellElenco" :colonne="false" />
            </div>

            <div :class="['mt-auto border-t border-border/60 px-5 py-4', FILA_PULSANTI]">
                <SheetClose as-child>
                    <button type="button" data-azione="chiudi-in-fondo" :class="CLASSE_PULSANTE_CHIARO">
                        {{ trans('portale.casa.assemblea.cassetto_odg.chiudi') }}
                    </button>
                </SheetClose>
                <Link v-if="href" :href="href" prefetch data-azione="apri-assemblea" :class="CLASSE_PULSANTE_NERO">
                    {{ trans('portale.casa.assemblea.cassetto_odg.apri') }}
                </Link>
            </div>
        </SheetContent>
    </Sheet>
</template>
