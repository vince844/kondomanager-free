<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il cassetto «Unità della persona» dell'elenco delle anagrafiche (decisione 1544): si apre da «N unità» nel piede della card e dice di
 * quali unità la persona è proprietaria, inquilina e così via, senza entrare nella scheda. Le unità sono divise per condominio, perché una
 * persona può averne in più condomìni; in ogni condominio prima quelle in corso. Le righe sono quelle della card «Unità immobiliari» della
 * scheda: tipo, quota e periodo scritti allo stesso modo.
 */
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import BadgeElenco from '@/components/BadgeElenco.vue';
import { Sheet, SheetClose, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { usePermission } from '@/composables/permissions';
import {
    formattaQuota,
    gruppiPerCondominio,
    periodoDellUnita,
    quanteUnita,
    riassuntoDelleUnita,
    ruoloDellUnita,
} from '@/lib/anagrafiche/unitaDellaPersona';
import { FILA_PULSANTI, PULSANTE_CHIARO, PULSANTE_SCURO } from '@/lib/finestre/pulsanti';
import type { Anagrafica, UnitaDellaPersona } from '@/types/anagrafiche';

const props = defineProps<{
    open: boolean;
    anagrafica: Anagrafica | null;
    unita: UnitaDellaPersona[];
}>();

const emit = defineEmits<{
    (e: 'update:open', valore: boolean): void;
}>();

const { generateRoute } = usePermission();

const gruppi = computed(() => gruppiPerCondominio(props.unita));
const riassunto = computed(() => riassuntoDelleUnita(props.unita));

function urlGestionale(condominioId: number): string {
    return route(generateRoute('gestionale.index'), { condominio: condominioId });
}

const urlScheda = computed(() => (props.anagrafica ? route(generateRoute('anagrafiche.show'), { anagrafica: props.anagrafica.id }) : null));
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent data-cassetto-unita-persona class="flex w-full flex-col gap-0 overflow-hidden p-0 sm:max-w-[460px]">
            <div class="shrink-0 border-b border-border px-5 py-5 pr-12">
                <SheetHeader class="p-0 text-left">
                    <SheetTitle data-campo="nome" class="truncate text-base font-bold tracking-tight text-foreground">
                        {{ anagrafica?.nome }}
                    </SheetTitle>
                    <SheetDescription data-campo="riassunto" class="text-xs text-muted-foreground tabular-nums">
                        {{ riassunto }}
                    </SheetDescription>
                </SheetHeader>
            </div>

            <div class="min-h-0 flex-1 space-y-5 overflow-y-auto px-5 py-4 text-sm">
                <section
                    v-for="gruppo in gruppi"
                    :key="gruppo.condominio_id ?? 'nessuno'"
                    data-gruppo
                    :data-condominio="gruppo.condominio_id ?? 'nessuno'"
                >
                    <div class="flex items-center justify-between gap-3 border-b border-border pb-1.5">
                        <h3 data-campo="condominio" class="min-w-0 truncate text-xs font-semibold text-foreground">
                            {{ gruppo.condominio ?? 'Senza condominio' }}
                        </h3>
                        <div class="flex shrink-0 items-center gap-1.5 text-xs text-muted-foreground">
                            <span data-campo="quante" class="tabular-nums">{{ quanteUnita(gruppo.unita.length) }}</span>
                            <template v-if="gruppo.condominio_id !== null">
                                <span aria-hidden="true">·</span>
                                <Link
                                    :href="urlGestionale(gruppo.condominio_id)"
                                    data-azione="apri-condominio"
                                    class="font-medium text-foreground underline decoration-border underline-offset-[3px] transition-colors hover:decoration-foreground"
                                >
                                    Apri il condominio
                                </Link>
                            </template>
                        </div>
                    </div>

                    <ul class="divide-y divide-border/60">
                        <li
                            v-for="u in gruppo.unita"
                            :key="u.id"
                            data-unita
                            :data-in-corso="u.in_corso ? 'si' : 'no'"
                            class="py-2.5"
                        >
                            <div class="flex flex-wrap items-center gap-2">
                                <span data-campo="etichetta" class="text-[13px] font-semibold text-foreground">{{ u.etichetta }}</span>
                                <BadgeElenco v-if="!u.attivo" data-campo="non-attivo" tono="ambra">non attivo</BadgeElenco>
                            </div>
                            <div class="mt-1 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs">
                                <span class="inline-flex items-baseline gap-1.5">
                                    <span class="text-muted-foreground">Tipo</span>
                                    <span data-campo="tipo" class="font-semibold text-foreground">{{ ruoloDellUnita(u.tipologia) }}</span>
                                </span>
                                <span v-if="formattaQuota(u.quota) !== null" class="inline-flex items-baseline gap-1.5">
                                    <span class="text-muted-foreground">Quota</span>
                                    <span data-campo="quota" class="font-semibold text-foreground tabular-nums">{{ formattaQuota(u.quota) }}&#160;%</span>
                                </span>
                                <span v-if="periodoDellUnita(u)" class="inline-flex items-baseline gap-1.5">
                                    <span class="text-muted-foreground">{{ periodoDellUnita(u)!.etichetta }}</span>
                                    <span data-campo="periodo" class="font-semibold text-foreground tabular-nums">{{ periodoDellUnita(u)!.valore }}</span>
                                </span>
                            </div>
                        </li>
                    </ul>
                </section>

                <p v-if="unita.length === 0" data-campo="vuoto" class="text-[13px] text-muted-foreground">Non è collegata a nessuna unità.</p>
            </div>

            <div class="shrink-0 border-t border-border px-5 py-3">
                <div :class="FILA_PULSANTI">
                    <Link v-if="urlScheda" :href="urlScheda" data-azione="apri-scheda" :class="PULSANTE_SCURO">Apri la scheda</Link>
                    <SheetClose as-child>
                        <button type="button" data-azione="chiudi-in-fondo" :class="PULSANTE_CHIARO">Chiudi</button>
                    </SheetClose>
                </div>
            </div>
        </SheetContent>
    </Sheet>
</template>
