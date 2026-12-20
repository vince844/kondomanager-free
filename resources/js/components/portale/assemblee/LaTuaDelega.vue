<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «La tua delega» nella colonna di destra della pagina (tappa 15): lo stato, a chi, per quali punti, come è firmata e quando. «Cambia la delega» (o
 * «Dai la delega»), «Revoca» con una conferma, «Scarica la delega» (il file caricato o il PDF della firma con l'accesso). Prima di darla, se lo studio
 * accetta la firma a mano, «Scarica da firmare»: la delega intestata da stampare e firmare (decisione 1541). Dopo, se al delegato è partita l'email, la
 * riga che lo dice; se non è partita perché il delegato ha spento «Aggiornamento delega» e la vede nel suo portale, la riga che lo dice (decisione 1554
 * (2)). Per una delega non accettata il motivo e «Scegli un'altra persona».
 * Quando la delega non si cambia più la frase dice perché, con la parola che manda il server (`chiusa`): cominciata, giorno passato, solo su carta,
 * annullata, deserta, tenuta. Per un'assemblea annullata il badge non resta verde: la delega non serve più. Se la revoca non passa (la sala si è aperta
 * nel frattempo) la conferma si riapre con il motivo. Il valore sta accanto all'etichetta, come nelle altre pagine.
 */
import { trans } from 'laravel-vue-i18n';
import { Download } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import BadgeElenco from '@/components/BadgeElenco.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import RiquadroLaterale from '@/components/portale/dettaglio/RiquadroLaterale.vue';
import { badgeDellaDelega, fraseDellaDelegaChiusa, oraDi, puntiDellaDelega } from '@/lib/portale/assemblee';
import { revocaLaDelega } from '@/lib/portale/delega';
import { CLASSE_AZIONE_DEL_PIEDE, CLASSE_AZIONE_DEL_PIEDE_PIENA } from '@/lib/portale/elenco';
import { giornoInItaliano } from '@/lib/portale/posizione';
import type { DelegaDellaPersona } from '@/types/portale';

defineOptions({ name: 'LaTuaDelega' });

const props = defineProps<{
    delega: DelegaDellaPersona;
    /** Quanti punti ha l'ordine del giorno: per «tutti gli 8 punti». */
    punti: number;
}>();

const emit = defineEmits<{ (e: 'apri'): void }>();

const badge = computed(() => badgeDellaDelega(props.delega.stato, props.delega.chiusa));
const chiConfermaLaRevoca = ref(false);
const revocaInCorso = ref(false);
/** Il motivo per cui la revoca non è passata, nella conferma riaperta. */
const erroreDellaRevoca = ref<string | null>(null);

function apriLaConferma(): void {
    erroreDellaRevoca.value = null;
    chiConfermaLaRevoca.value = true;
}

const mandata = computed(() => {
    if (!props.delega.mandata_il) {
        return null;
    }

    return trans('portale.delega.mandata', { giorno: giornoInItaliano(props.delega.mandata_il.split(' ')[0]), ora: oraDi(props.delega.mandata_il) });
});

/** «Scarica da firmare»: prima di darla (o dopo una non accettata), quando lo studio accetta la firma a mano. */
const daFirmare = computed<string | null>(() =>
    props.delega.modificabile && props.delega.stato !== 'ricevuta' && props.delega.firme.includes('mano') ? props.delega.modulo_url : null,
);

const pulsanteDellaDelega = computed(() => {
    if (props.delega.stato === 'non_accettata') {
        return 'portale.delega.scegli_altra';
    }

    return props.delega.stato === 'ricevuta' ? 'portale.delega.cambia' : 'portale.assemblee.dai_la_delega';
});

/** Nella colonna stretta (al telefono e a destra sul computer) le parole brevi, perché i pulsanti stiano su una riga: «Cambia», «Revoca», «Scarica». */
const pulsanteBreve = computed<string | null>(() => (props.delega.stato === 'ricevuta' ? 'portale.delega.cambia_breve' : null));

function revoca(): void {
    if (!props.delega.revoca_url || revocaInCorso.value) {
        return;
    }
    revocaInCorso.value = true;
    erroreDellaRevoca.value = null;
    revocaLaDelega(props.delega.revoca_url, {
        onSuccess: () => {
            chiConfermaLaRevoca.value = false;
        },
        onError: (errori) => {
            // Il pulsante della conferma la chiude: la si riapre con il motivo, perché non sembri revocata.
            erroreDellaRevoca.value = (errori as Record<string, string>).delega ?? trans('portale.delega.errori.generico');
            chiConfermaLaRevoca.value = true;
        },
        onFinish: () => {
            revocaInCorso.value = false;
        },
    });
}
</script>

<template>
    <RiquadroLaterale :titolo="trans('portale.delega.titolo')" riquadro="la-tua-delega">
        <p v-if="delega.stato === 'non_data'" data-campo="spiegazione" class="text-xs text-muted-foreground">{{ trans('portale.delega.spiegazione') }}</p>

        <div class="grid grid-cols-[auto_minmax(0,1fr)] items-start gap-x-3.5 gap-y-2.5 text-[13px]">
            <span class="pt-0.5 text-muted-foreground">{{ trans('portale.delega.stato') }}</span>
            <span data-campo="stato" class="flex flex-wrap items-center">
                <BadgeElenco data-stato-delega :data-stato="delega.stato" :class="badge.classi">
                    <span class="size-1.5 shrink-0 rounded-full" :class="badge.pallino" aria-hidden="true" />
                    <span>{{ badge.testo }}</span>
                </BadgeElenco>
            </span>

            <template v-if="delega.delegato">
                <span class="text-muted-foreground">{{ trans('portale.delega.a_chi') }}</span>
                <span data-campo="delegato" class="font-medium text-foreground">{{ delega.delegato }}</span>

                <span class="text-muted-foreground">{{ trans('portale.delega.per') }}</span>
                <span data-campo="punti" class="font-medium text-foreground">{{ puntiDellaDelega(delega.punti, punti) }}</span>

                <template v-if="delega.firma">
                    <span class="text-muted-foreground">{{ trans('portale.delega.firma') }}</span>
                    <span data-campo="firma" class="font-medium text-foreground">{{ trans(`portale.delega.firme.${delega.firma}`) }}</span>
                </template>
            </template>
        </div>

        <p v-if="mandata && delega.stato !== 'non_data'" data-campo="mandata" class="text-xs text-muted-foreground tabular-nums">{{ mandata }}</p>
        <p v-if="delega.email_al_delegato && delega.stato === 'ricevuta' && delega.delegato" data-campo="email-mandata" class="text-xs text-muted-foreground">
            {{ trans('portale.delega.email_mandata', { delegato: delega.delegato }) }}
        </p>
        <p
            v-else-if="delega.nel_portale_del_delegato && delega.stato === 'ricevuta' && delega.delegato"
            data-campo="nel-portale"
            class="text-xs text-muted-foreground"
        >
            {{ trans('portale.delega.nel_portale', { delegato: delega.delegato }) }}
        </p>

        <p
            v-if="delega.stato === 'non_accettata' && delega.motivo && delega.chiusa !== 'annullata'"
            data-campo="motivo"
            class="text-[13px] text-foreground"
        >
            {{ trans(`portale.delega.motivi.${delega.motivo}`) }}
        </p>

        <p v-if="!delega.modificabile" data-campo="chiusa" :data-chiusa="delega.chiusa ?? 'chiusa'" class="text-xs text-muted-foreground">
            {{ fraseDellaDelegaChiusa(delega.chiusa) }}
        </p>

        <!-- I pulsanti piccoli del piede, su una riga: sotto i 24rem della colonna le parole brevi (la stessa riga al telefono e a destra sul computer). -->
        <div v-if="delega.modificabile || delega.delega_url" class="@container">
            <div data-azioni class="flex flex-wrap items-center gap-1.5">
                <button
                    v-if="delega.modificabile"
                    type="button"
                    data-azione="delega"
                    :class="CLASSE_AZIONE_DEL_PIEDE_PIENA"
                    :aria-label="trans(pulsanteDellaDelega)"
                    @click="emit('apri')"
                >
                    <template v-if="pulsanteBreve">
                        <span class="@sm:hidden">{{ trans(pulsanteBreve) }}</span>
                        <span class="hidden @sm:inline">{{ trans(pulsanteDellaDelega) }}</span>
                    </template>
                    <template v-else>{{ trans(pulsanteDellaDelega) }}</template>
                </button>
                <button
                    v-if="delega.modificabile && delega.revoca_url"
                    type="button"
                    data-azione="revoca"
                    :class="CLASSE_AZIONE_DEL_PIEDE"
                    @click="apriLaConferma"
                >
                    {{ trans('portale.delega.revoca') }}
                </button>
                <a
                    v-if="delega.delega_url"
                    :href="delega.delega_url"
                    data-azione="scarica-delega"
                    :class="CLASSE_AZIONE_DEL_PIEDE"
                    :aria-label="trans('portale.delega.scarica')"
                >
                    <Download class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                    <span class="@sm:hidden">{{ trans('portale.delega.scarica_breve') }}</span>
                    <span class="hidden @sm:inline">{{ trans('portale.delega.scarica') }}</span>
                </a>
                <a v-if="daFirmare" :href="daFirmare" data-azione="scarica-da-firmare" :class="CLASSE_AZIONE_DEL_PIEDE">
                    <Download class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                    <span>{{ trans('portale.delega.scarica_da_firmare') }}</span>
                </a>
            </div>
        </div>

        <ConfirmDialog
            v-model="chiConfermaLaRevoca"
            :title="trans('portale.delega.revoca_finestra.titolo')"
            :confirm-text="trans('portale.delega.revoca_finestra.conferma')"
            :cancel-text="trans('portale.delega.revoca_finestra.annulla')"
            :loading="revocaInCorso"
            :loading-text="trans('portale.delega.revoca_finestra.in_corso')"
            :disabled="!delega.modificabile"
            size="sm"
            @confirm="revoca"
        >
            <!-- Lo slot sta dentro un paragrafo: righe in span a blocco. -->
            <span class="block">{{ trans('portale.delega.revoca_finestra.testo', { delegato: delega.delegato ?? '' }) }}</span>
            <span v-if="erroreDellaRevoca" data-errore="delega" class="mt-2 block text-xs text-destructive">{{ erroreDellaRevoca }}</span>
        </ConfirmDialog>
    </RiquadroLaterale>
</template>
