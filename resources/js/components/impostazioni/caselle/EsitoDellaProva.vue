<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * L'esito di una prova (scene 2 e 3 della bozza). Andata: quando è partita e, per la PEC, dove guardare le ricevute. Non andata: il motivo in parole
 * semplici, che cosa fare, il pulsante per correggere il campo giusto e «Riprova»; sotto, piccolo, il testo del server per chi assiste lo studio. Il testo
 * del server è di chi l'ha scritto: si mostra com'è, mai come HTML.
 */
import { AlertCircle, Check, KeyRound, RotateCw } from 'lucide-vue-next';
import type { CampoDaCorreggere, MotivoDellaProva } from './tipi';

/** I due pulsanti dentro il riquadro rosso, chiari e piccoli: «Riscrivi la password» e «Riprova». */
const PULSANTE = 'inline-flex h-7 shrink-0 cursor-pointer items-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-2 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700';

defineProps<{
    casella: 'posta' | 'pec';
    andata: boolean;
    quando: string | null;
    destinatario: string | null;
    motivo: MotivoDellaProva | null;
    testo: string | null;
    suggerimento?: string | null;
    /** La posta dell'hosting: l'hosting dice solo se ha preso l'email (Coda 720). */
    hosting?: boolean;
    /** «Riprova» c'è quando si sa verso chi riprovare. */
    puoRiprovare?: boolean;
}>();

defineEmits<{ (e: 'correggi', campo: CampoDaCorreggere): void; (e: 'riprova'): void }>();
</script>

<template>
    <div v-if="andata" class="flex items-start gap-2.5 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2.5 text-[13px] leading-snug text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300"
        data-testid="prova-andata">
        <Check class="mt-px size-4 shrink-0" aria-hidden="true" />
        <p v-if="casella === 'pec'" class="[overflow-wrap:anywhere]">La prova è partita {{ quando }} e il gestore l'ha accettata. Nella casella PEC arrivano la ricevuta di
            accettazione e, poco dopo, quella di consegna: guardale lì.</p>
        <p v-else-if="hosting" class="[overflow-wrap:anywhere]" data-testid="prova-presa-dall-hosting">L'hosting ha preso la prova {{ quando }}. Guarda in {{ destinatario }},
            anche nello spam: se fra 10 minuti non c'è, è stata scartata.</p>
        <p v-else class="[overflow-wrap:anywhere]">La prova è partita {{ quando }} verso {{ destinatario }}.</p>
    </div>
    <div v-else class="flex items-start gap-2.5 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2.5 text-[13px] leading-snug text-rose-800 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-300"
        data-testid="prova-non-andata">
        <AlertCircle class="mt-px size-4 shrink-0" aria-hidden="true" />
        <div class="min-w-0">
            <p class="font-semibold" data-testid="motivo-titolo">{{ motivo?.titolo }}</p>
            <p v-if="motivo?.fai" class="mt-0.5" data-testid="motivo-fai">{{ motivo.fai }}</p>
            <p v-if="suggerimento" class="mt-1" data-suggerimento-prova>{{ suggerimento }}</p>
            <div v-if="motivo?.azione || puoRiprovare" class="mt-2 flex flex-wrap gap-2">
                <button v-if="motivo?.azione" type="button" :class="PULSANTE" data-testid="motivo-azione" @click="$emit('correggi', motivo.azione.campo)">
                    <KeyRound v-if="motivo.azione.campo === 'password'" class="size-3.5 shrink-0" aria-hidden="true" /> {{ motivo.azione.etichetta }}
                </button>
                <button v-if="puoRiprovare" type="button" :class="PULSANTE" data-testid="riprova" @click="$emit('riprova')">
                    <RotateCw class="size-3.5 shrink-0" aria-hidden="true" /> Riprova
                </button>
            </div>
            <p v-if="testo" class="mt-1.5 text-xs opacity-90 [overflow-wrap:anywhere]" data-testid="testo-del-server">
                Il testo del server, per chi ti assiste:
                <code class="rounded-md border border-rose-200 bg-card px-1.5 [font-family:inherit] dark:border-rose-900">{{ testo }}</code>
            </p>
        </div>
    </div>
</template>
