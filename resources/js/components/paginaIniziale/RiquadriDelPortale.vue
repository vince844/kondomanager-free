<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * I riquadri della pagina iniziale (forma 7, decisione 964): ognuno mostra un pezzo di ciò che c'è nel portale (le rate, la bacheca, i
 * documenti, la strada di una segnalazione, la prossima assemblea), con esempi uguali per tutti.
 *
 * - La card dell'accesso viene per prima (decisione 968), con accanto la card dello studio (decisione 970), e non ha titolo (decisione 963): i tre passi seguono «Abilita
 *   registrazione utenti», e la riga sotto dice che cosa fare se l'invito non arriva o, con le registrazioni aperte, che con un invito non
 *   serve registrarsi. Chi è già entrato non la vede.
 * - Le assemblee sono una striscia su tutta la riga sotto documenti e segnalazioni (decisione 967), con «Dai la delega»: un esempio, come
 *   gli altri riquadri, che non porta da nessuna parte.
 * - La card dello studio (`CardStudio.vue`) sta accanto ai passi, in alto; per chi è già entrato, che i passi non li vede, accanto
 *   alla striscia delle assemblee, in fondo, con la stessa misura (decisione 970, bozza A). Senza recapiti non c'è, e i passi prendono tutta la riga (decisione 966). L'email arriva già ricomposta (`email`).
 */
import { computed } from 'vue';
import { Banknote, FileText, MailCheck, Megaphone, Users, Wrench } from 'lucide-vue-next';
import { haRecapiti, passiDellAccesso, type StudioDellaPagina } from '@/lib/paginaIniziale/studio';
import CardStudio from './CardStudio.vue';

const props = defineProps<{
    studio: StudioDellaPagina;
    /** L'email dello studio in chiaro, ricomposta da `Welcome.vue`; `null` se non c'è o lo studio non mostra i recapiti. */
    email: string | null;
    registrazioniAperte: boolean;
    conAccesso: boolean;
}>();

const passi = computed(() => passiDellAccesso(props.registrazioniAperte));
const conStudio = computed(() => haRecapiti(props.studio));

const ICONA = 'flex size-[26px] shrink-0 items-center justify-center rounded-[7px] bg-neutral-950 text-white dark:bg-white dark:text-neutral-950';
const CARD = 'flex flex-col overflow-hidden rounded-[14px] border border-border bg-card p-4 shadow-2xs';
</script>

<template>
    <div data-riquadri class="mx-auto grid w-full max-w-6xl grid-cols-2 gap-3 px-4 py-6 sm:px-8 sm:py-8 lg:grid-cols-4">
        <div v-if="conAccesso" id="accesso" data-card-accesso :class="[CARD, conStudio ? 'lg:col-span-3' : 'lg:col-span-4']" class="col-span-2 justify-center scroll-mt-6">
            <ol class="m-0 grid list-none grid-cols-1 gap-3 p-0 sm:grid-cols-3 sm:gap-0">
                <li v-for="(passo, i) in passi" :key="passo.titolo" data-passo class="relative grid grid-cols-[30px_1fr] gap-x-2.5 sm:block sm:pr-[18px]">
                    <span class="relative z-[1] row-span-2 flex size-[30px] items-center justify-center rounded-[9px] bg-neutral-950 text-[13px] font-bold text-white sm:mb-2.5 dark:bg-white dark:text-neutral-950">{{ i + 1 }}</span>
                    <span v-if="i < passi.length - 1" class="absolute top-[15px] right-2 left-[38px] hidden border-t-2 border-dashed border-border sm:block" aria-hidden="true" />
                    <b class="block text-sm font-semibold">{{ passo.titolo }}</b>
                    <span class="text-[13px] text-muted-foreground">{{ passo.testo }}</span>
                </li>
            </ol>
            <p data-dopo-i-passi class="mt-3.5 mb-0 flex items-center gap-2 border-t border-border/70 pt-3 text-[12.5px] text-muted-foreground">
                <MailCheck class="size-3.5 shrink-0" aria-hidden="true" />
                <template v-if="registrazioniAperte">Hai ricevuto un invito? Apri il suo link: non serve registrarsi.</template>
                <template v-else-if="email">
                    <span>L’invito non è arrivato? Scrivi allo studio: <a :href="`mailto:${email}`" class="font-semibold text-foreground underline-offset-[3px] hover:underline">{{ email }}</a></span>
                </template>
                <template v-else>L’invito non è arrivato? Chiedilo allo studio che amministra il tuo condominio.</template>
            </p>
        </div>

        <CardStudio v-if="conStudio && conAccesso" :studio="studio" :email="email" class="lg:col-span-1" />

        <div data-riquadro="rate" :class="CARD" class="col-span-2 lg:row-span-2">
            <div class="mb-2.5 flex items-center gap-2 text-[13px] font-semibold"><span :class="ICONA"><Banknote class="size-3.5" /></span>Rate</div>
            <span class="text-xs text-muted-foreground">La prossima, entro il 31/03</span>
            <span class="mt-1.5 mb-1 text-[40px] leading-none font-semibold tracking-[-0.03em] tabular-nums">€ 120,00</span>
            <span class="inline-flex self-start rounded-md border border-amber-200 bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-800 dark:border-amber-800/70 dark:bg-amber-950/40 dark:text-amber-300">Da pagare</span>
            <div class="mt-4 mb-1.5 flex gap-1" aria-hidden="true">
                <i class="h-2 flex-1 rounded-[3px] bg-neutral-950 dark:bg-white" /><i class="h-2 flex-1 rounded-[3px] bg-neutral-950 dark:bg-white" /><i class="h-2 flex-1 rounded-[3px] bg-neutral-950 dark:bg-white" /><i class="h-2 flex-1 rounded-[3px] bg-border" />
            </div>
            <span class="text-xs text-muted-foreground">3 rate pagate su 4 dell’esercizio 2025–2026</span>
            <ul class="mt-3.5 hidden border-t border-border/70 sm:block">
                <li v-for="rata in ['Rata 3 · 31/12', 'Rata 2 · 30/09', 'Rata 1 · 30/06']" :key="rata" class="flex items-center justify-between border-b border-border/70 py-2 text-[13px] last:border-b-0">
                    <span>{{ rata }}</span>
                    <span class="rounded-md border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 dark:border-emerald-800/70 dark:bg-emerald-950/40 dark:text-emerald-300">Pagata</span>
                </li>
            </ul>
        </div>

        <div data-riquadro="bacheca" :class="CARD" class="col-span-2">
            <div class="mb-2.5 flex items-center gap-2 text-[13px] font-semibold"><span :class="ICONA"><Megaphone class="size-3.5" /></span>Bacheca</div>
            <div v-for="(avviso, i) in [{ g: '14', m: 'apr', t: 'Lavori al tetto', d: 'Il ponteggio resta fino a fine maggio.' }, { g: '20', m: 'mar', t: 'Convocazione dell’assemblea ordinaria', d: 'Seconda convocazione alle 18:30, in sala riunioni.' }]" :key="avviso.t" class="flex gap-2.5 py-2" :class="i > 0 ? 'border-t border-border/70' : ''">
                <span class="w-[38px] shrink-0 rounded-lg border border-border py-0.5 text-center leading-tight"><b class="block text-sm">{{ avviso.g }}</b><span class="text-[11px] text-muted-foreground">{{ avviso.m }}</span></span>
                <span class="min-w-0"><b class="block text-[13px] font-semibold">{{ avviso.t }}</b><span class="text-xs text-muted-foreground">{{ avviso.d }}</span></span>
            </div>
        </div>

        <div data-riquadro="documenti" :class="CARD">
            <div class="mb-2.5 flex items-center gap-2 text-[13px] font-semibold"><span :class="ICONA"><FileText class="size-3.5" /></span>Documenti</div>
            <span v-for="doc in ['Rendiconto 2025', 'Regolamento', 'Verbale del 20/03']" :key="doc" class="mb-1.5 flex min-w-0 items-center gap-2 rounded-lg border border-border bg-muted/40 px-2 py-1.5 text-xs">
                <i class="shrink-0 rounded border border-red-200 bg-red-50 px-1 text-[11px] font-bold text-red-700 not-italic dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">PDF</i><span class="truncate">{{ doc }}</span>
            </span>
        </div>

        <div data-riquadro="segnalazioni" :class="CARD">
            <div class="mb-2.5 flex items-center gap-2 text-[13px] font-semibold"><span :class="ICONA"><Wrench class="size-3.5" /></span>Segnalazioni</div>
            <ol class="m-0 list-none p-0">
                <li v-for="(passo, i) in [{ t: 'Inviata · 02/03', f: true }, { t: 'Presa in carico · 03/03', f: true }, { t: 'In lavorazione', f: true }, { t: 'Chiusa', f: false }]" :key="passo.t" class="relative flex items-start gap-2.5 pb-2.5 text-xs" :class="passo.f ? 'text-foreground' : 'text-muted-foreground'">
                    <span class="relative z-[1] mt-[3px] size-2.5 shrink-0 rounded-full border-2" :class="passo.f ? 'border-neutral-950 bg-neutral-950 dark:border-white dark:bg-white' : 'border-border bg-card'" />
                    <span v-if="i < 3" class="absolute top-3.5 bottom-0 left-[4px] w-0.5 bg-border" aria-hidden="true" />
                    {{ passo.t }}
                </li>
            </ol>
        </div>

        <div
            data-riquadro="assemblee"
            :class="[CARD, conStudio && !conAccesso ? 'lg:col-span-3' : 'lg:col-span-4']"
            class="col-span-2 gap-3 sm:flex-row sm:items-center sm:gap-4"
        >
            <div class="flex shrink-0 items-center gap-2 text-[13px] font-semibold"><span :class="ICONA"><Users class="size-3.5" /></span>Assemblee</div>
            <div class="flex min-w-0 flex-1 items-center gap-2.5 sm:border-l sm:border-border/70 sm:pl-4">
                <span class="w-[38px] shrink-0 rounded-lg border border-border py-0.5 text-center leading-tight"><b class="block text-sm">9</b><span class="text-[11px] text-muted-foreground">apr</span></span>
                <span class="min-w-0"><b class="block text-[13px] font-semibold">Assemblea ordinaria</b><span class="text-xs text-muted-foreground">Giovedì alle 18:30, in sala riunioni · 4 punti all’ordine del giorno</span></span>
            </div>
            <div class="flex shrink-0 items-center gap-3 border-t border-border/70 pt-2.5 sm:border-t-0 sm:pt-0">
                <span data-dai-la-delega class="inline-flex h-[26px] items-center rounded-md bg-neutral-950 px-2.5 text-[11.5px] font-semibold text-white dark:bg-white dark:text-neutral-950">Dai la delega</span>
            </div>
        </div>

        <!-- Chi è già entrato non ha i passi: lo studio sta accanto alle assemblee, tre colonne e una come la riga dei passi (decisione 970, bozza A) -->
        <CardStudio v-if="conStudio && !conAccesso" :studio="studio" :email="email" class="lg:col-span-1" />
    </div>
</template>
