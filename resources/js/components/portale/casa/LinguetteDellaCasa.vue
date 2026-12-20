<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { type Component, computed, nextTick, ref, useId } from 'vue';
import { trans, transChoice } from 'laravel-vue-i18n';
import { CalendarClock, Folders, Megaphone, Tags } from 'lucide-vue-next';
import { CLASSE_FORMA_DEL_NUMERO, type LinguettaDellaCasa, classiDelNumero, linguetteVisibili, numeroInEvidenza } from '@/lib/portale/casa';
import { scorriFinoA, vSfumaAiBordi } from '@/lib/sfumaAiBordi';
import type { NumeriDelleLinguette } from '@/types/portale';

/**
 * La scheda della Casa con le quattro linguette «Bacheca · Segnalazioni · Agenda · Documenti» (tappa 14, Casa G). Ogni linguetta ha la sua icona,
 * la stessa del menu, e il suo numero, contato dal server; quella senza il permesso non c'è (decisione 1493). Sotto, il pannello della linguetta
 * aperta: il contenuto lo dà la pagina, con uno slot per linguetta.
 *
 * Come la scheda «Attività recenti» dello studio (decisione 1531): i pulsanti della linguetta aperta stanno in alto a destra, accanto alle
 * linguette (slot `azioni`; sul telefono sotto le linguette), non in fondo. I quattro pannelli stanno nella stessa cella di una griglia e i
 * chiusi sono invisibili e inerti: la scheda è alta quanto il pannello più alto, e cambiando linguetta la pagina non salta.
 */
const props = defineProps<{
    numeri: NumeriDelleLinguette;
}>();

const aperta = defineModel<LinguettaDellaCasa | null>('aperta', { required: true });

defineSlots<Record<LinguettaDellaCasa, () => unknown> & { azioni?: (scope: { aperta: LinguettaDellaCasa }) => unknown }>();

const ICONE: Record<LinguettaDellaCasa, Component> = {
    bacheca: Megaphone,
    segnalazioni: Tags,
    agenda: CalendarClock,
    documenti: Folders,
};

const NOMI: Record<LinguettaDellaCasa, string> = {
    bacheca: 'portale.casa.linguette.bacheca',
    segnalazioni: 'portale.casa.linguette.segnalazioni',
    agenda: 'portale.casa.linguette.agenda',
    documenti: 'portale.casa.linguette.documenti',
};

const QUANTE: Record<LinguettaDellaCasa, string> = {
    bacheca: 'portale.casa.linguette.quante.bacheca',
    segnalazioni: 'portale.casa.linguette.quante.segnalazioni',
    agenda: 'portale.casa.linguette.quante.agenda',
    documenti: 'portale.casa.linguette.quante.documenti',
};

const formato = new Intl.NumberFormat('it-IT', { useGrouping: 'always' } as Intl.NumberFormatOptions);

const voci = computed(() =>
    linguetteVisibili(props.numeri).map((chiave) => {
        const numero = props.numeri[chiave] ?? 0;

        return {
            chiave,
            numero,
            nome: trans(NOMI[chiave]),
            quante: transChoice(QUANTE[chiave], numero, { count: formato.format(numero) }),
            icona: ICONE[chiave],
            evidenza: numeroInEvidenza(chiave, numero),
        };
    }),
);

const radice = useId();
const idLinguetta = (chiave: LinguettaDellaCasa) => `${radice}-linguetta-${chiave}`;
const idPannello = (chiave: LinguettaDellaCasa) => `${radice}-pannello-${chiave}`;

const barra = ref<HTMLElement | null>(null);

/** Il numero della linguetta come quello del menu: nero, grigio chiaro quando è zero (decisione 1543; prima azzurro solo per la bacheca). */
function classiDelNumeroDellaLinguetta(numero: number): string[] {
    return [CLASSE_FORMA_DEL_NUMERO, classiDelNumero(numero)];
}

/** Con la tastiera le frecce passano da una linguetta all'altra e la aprono; «Inizio» e «Fine» vanno alla prima e all'ultima. */
function muovi(evento: KeyboardEvent, chiave: LinguettaDellaCasa): void {
    const elenco = voci.value.map((voce) => voce.chiave);
    const posto = elenco.indexOf(chiave);
    const quante = elenco.length;
    const verso: Record<string, number> = {
        ArrowRight: (posto + 1) % quante,
        ArrowLeft: (posto - 1 + quante) % quante,
        Home: 0,
        End: quante - 1,
    };

    if (!(evento.key in verso)) {
        return;
    }

    evento.preventDefault();
    const nuova = elenco[verso[evento.key]];
    aperta.value = nuova;

    void nextTick(() => {
        const voce = barra.value?.querySelector<HTMLElement>(`[data-linguetta="${nuova}"]`);
        if (!voce || !barra.value) {
            return;
        }
        voce.focus();
        if (barra.value.scrollWidth > barra.value.clientWidth + 1) {
            barra.value.scrollTo?.({ left: scorriFinoA(barra.value, voce), behavior: 'smooth' });
        }
    });
}
</script>

<template>
    <div data-linguette class="min-w-0 overflow-hidden rounded-xl border border-border bg-card shadow-sm">
        <div data-testa-linguette class="flex flex-col border-b border-border sm:flex-row sm:items-center">
        <nav
            ref="barra"
            v-sfuma-ai-bordi
            role="tablist"
            :aria-label="trans('portale.casa.linguette.etichetta')"
            class="relative flex min-w-0 flex-1 items-center gap-x-6 overflow-x-auto overflow-y-hidden px-5 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
        >
            <button
                v-for="voce in voci"
                :id="idLinguetta(voce.chiave)"
                :key="voce.chiave"
                type="button"
                role="tab"
                :data-linguetta="voce.chiave"
                :aria-selected="aperta === voce.chiave"
                :aria-controls="idPannello(voce.chiave)"
                :tabindex="aperta === voce.chiave ? 0 : -1"
                :class="[
                    'inline-flex h-12 shrink-0 cursor-pointer items-center gap-2 border-b-2 text-[13.5px] whitespace-nowrap transition-colors',
                    aperta === voce.chiave
                        ? 'border-foreground font-semibold text-foreground'
                        : 'border-transparent font-medium text-muted-foreground hover:text-foreground',
                ]"
                @click="aperta = voce.chiave"
                @keydown="muovi($event, voce.chiave)"
            >
                <component :is="voce.icona" class="size-4 shrink-0" aria-hidden="true" />
                <!-- La larghezza è sempre quella del grassetto: la linguetta aperta non spinge le altre. -->
                <span
                    :data-testo="voce.nome"
                    class="inline-flex flex-col after:invisible after:h-0 after:font-semibold after:content-[attr(data-testo)] after:select-none"
                    >{{ voce.nome }}</span
                >
                <span
                    data-numero
                    :data-evidenza="voce.evidenza ? '' : undefined"
                    :title="voce.quante"
                    aria-hidden="true"
                    :class="classiDelNumeroDellaLinguetta(voce.numero)"
                    >{{ formato.format(voce.numero) }}</span
                >
                <span class="sr-only">{{ voce.quante }}</span>
            </button>
        </nav>
            <div
                v-if="aperta && $slots.azioni"
                data-azioni-linguetta
                class="flex shrink-0 flex-wrap items-center gap-2 px-5 pb-3 sm:py-2 sm:pl-3"
            >
                <slot name="azioni" :aperta="aperta" />
            </div>
        </div>

        <div class="grid">
            <div
                v-for="voce in voci"
                :id="idPannello(voce.chiave)"
                :key="voce.chiave"
                role="tabpanel"
                :data-pannello="voce.chiave"
                :aria-labelledby="idLinguetta(voce.chiave)"
                :aria-hidden="aperta === voce.chiave ? undefined : 'true'"
                :inert="aperta === voce.chiave ? undefined : ''"
                :class="['flex min-w-0 flex-col [grid-area:1/1]', aperta === voce.chiave ? '' : 'invisible']"
            >
                <slot :name="voce.chiave" />
            </div>
        </div>
    </div>
</template>
