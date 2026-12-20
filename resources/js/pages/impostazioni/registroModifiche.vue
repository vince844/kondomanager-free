<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il registro delle modifiche dello studio (§14 del progetto della tappa 1; la bozza: «In Impostazioni la stessa pagina per tutti i condomini dello studio,
 * con il condominio fra i filtri»): la card in Impostazioni. Le righe di tutti i condomini e quelle dello studio (utenti, ruoli, impostazioni).
 *
 * Nella grafica nuova, come le altre pagine delle impostazioni: il fondo grigio, larga al massimo 1280 pixel, il titolo solo per chi legge con la voce; in
 * alto «‹ Impostazioni» a sinistra, a destra «Stampa» e «Registro ▾» chiari e «Guida» nera, per ultima. Le tre card colorate della guida che stavano in
 * testa sono nella guida. Il corpo è quello del registro del condominio con `grafica-nuova`: lì, nel gestionale, resta com'era.
 *
 * Per quanto tempo si tengono le righe (decisione 518 (1)) si sceglie da «Cambia» sulla card «Conservazione»: prima era una carta sotto la tabella. Il
 * salvataggio è una riga del registro: le righe e il conto del mese si rileggono senza ricaricare la pagina.
 */
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { BookOpen, ChevronLeft } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import PulsantiDelRegistro from '@/components/registroModifiche/PulsantiDelRegistro.vue';
import RegistroDelleModifiche from '@/components/registroModifiche/RegistroDelleModifiche.vue';
import ConservazioneDelRegistro from '@/components/registroModifiche/ConservazioneDelRegistro.vue';
import RegistroModificheGuide from '@/components/guides/RegistroModificheGuide.vue';
import { PULSANTE_CHIARO, PULSANTE_NERO } from '@/components/impostazioni/caselle/classi';
import type { FiltriDelRegistro, PaginaDelleRighe } from '@/lib/registroModifiche/registro';
import type { StampaDelRegistro } from '@/lib/registroModifiche/stampa';

interface Scelta { valore: string; nome: string }
const props = defineProps<{
    righe: PaginaDelleRighe;
    riepilogo: { mese: { nome: string; modifiche: number; frase: string }; integrita: { stato: 'mai' | 'integro' | 'non_torna'; parola: string; frase: string } };
    scelte: { chi: Scelta[]; aree: Scelta[]; azioni: Scelta[]; mesi: Scelta[]; condomini: Scelta[] };
    filtri: FiltriDelRegistro;
    dello_studio: boolean;
}>();

const mostraGuida = ref(false);

/** La durata cambiata è una riga del registro: le righe e il conto del mese si rileggono, senza ricaricare la pagina. */
const quandoCambiaLaDurata = () => router.reload({ only: ['righe', 'riepilogo'] });

/** La stampa: la finestra parte dai filtri della pagina, con il condominio fra i filtri e senza «L'esercizio» (lo studio non ne ha uno). */
const stampa = computed<StampaDelRegistro>(() => ({
    indirizzo: route('impostazioni.registro-modifiche.stampa'),
    conto: route('impostazioni.registro-modifiche.stampa.conto'),
    filtri: props.filtri,
    scelte: props.scelte,
    esercizio: null,
    delloStudio: true,
    luogo: 'Tutti i condomini e lo studio',
}));
</script>

<template>
    <Head title="Registro delle modifiche" />
    <AppLayout :breadcrumbs="[]" sfondo="grigio">
        <div class="mx-auto w-full max-w-7xl space-y-4 px-4 pt-4 pb-8 sm:px-6 md:pt-6">
            <h1 class="sr-only">Registro delle modifiche</h1>

            <!-- In alto: «‹ Impostazioni» a sinistra; «Stampa», «Registro ▾» e «Guida» nera, per ultima, a destra. -->
            <div class="flex flex-wrap items-center justify-between gap-2">
                <Link href="/impostazioni" data-azione="impostazioni" :class="PULSANTE_CHIARO">
                    <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
                    <span>Impostazioni</span>
                </Link>
                <div class="sm:min-h-[38px] flex flex-wrap items-center justify-end gap-2">
                    <PulsantiDelRegistro :stampa="stampa" grafica-nuova />
                    <button type="button" data-azione="guida" :class="PULSANTE_NERO" @click="mostraGuida = true">
                        <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Guida</span>
                    </button>
                </div>
            </div>

            <RegistroDelleModifiche :righe="props.righe" :riepilogo="props.riepilogo" :scelte="props.scelte" :filtri="props.filtri" :dello-studio="true" grafica-nuova>
                <template #conservazione>
                    <ConservazioneDelRegistro cambia @cambiata="quandoCambiaLaDurata" />
                </template>
            </RegistroDelleModifiche>
        </div>
        <RegistroModificheGuide v-model:open="mostraGuida" grafica-nuova />
    </AppLayout>
</template>
