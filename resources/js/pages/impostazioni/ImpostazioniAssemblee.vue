<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La card «Assemblee» delle impostazioni dello studio, solo all'amministratore: valgono per tutti i condomini dello studio, e ogni cambio resta nel
 * registro delle modifiche. Nella grafica nuova, come le impostazioni generali e le stampe: in alto «‹ Impostazioni», «Storia» e «Guida»; tre card con
 * lo stato salvato; un riquadro con le tre righe (il titolo con la «i» e l'esempio, la spiegazione, la riga «Adesso: …» che cambia appena si muove il
 * menu o l'interruttore, «Di serie» solo lì):
 *
 * - **i giorni di posta** per una raccomandata, con cui il programma propone entro quando spedire;
 * - **«La delega oltre il quinto si rifiuta»** (acceso di serie): spento, decide il presidente con il motivo;
 * - **«Il voto discorde dei comproprietari conta astenuto»** (acceso di serie): spento, decide il presidente quale voto vale.
 *
 * «Salva impostazioni» e «Annulla» nella barra in basso; «Salva impostazioni» manda le tre scelte insieme e si accende quando qualcosa cambia, e l'esito
 * si legge nella barra. La scelta delle teste nel caso misto è di ogni condominio, nelle sue impostazioni.
 */
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import MenuFiltroSelect from '@/components/MenuFiltroSelect.vue';
import { BookOpen, Check, ChevronLeft, Clock, LoaderCircle, Mailbox, UserCheck, Users, Vote, X } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import Alert from '@/components/Alert.vue';
import { Switch } from '@/components/ui/switch';
import SuggerimentoDellaI from '@/components/assemblee/convocazione/SuggerimentoDellaI.vue';
import StoriaDellaScheda from '@/components/registroModifiche/StoriaDellaScheda.vue';
import ImpostazioniAssembleeGuide from '@/components/guides/ImpostazioniAssembleeGuide.vue';
import type { Flash } from '@/types/flash';

/** I pulsanti chiari di 30 px: «‹ Impostazioni», «Annulla». */
const PULSANTE_CHIARO = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70 disabled:cursor-not-allowed disabled:opacity-50 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700';
/** Il pulsante nero: «Guida» in alto, «Salva impostazioni» in basso. */
const PULSANTE_NERO = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200';
/** Il riquadro di una parte della pagina, e la sua intestazione. */
const RIQUADRO = 'rounded-xl border border-border bg-card shadow-2xs';
const TESTA_RIQUADRO = 'flex flex-wrap items-baseline justify-between gap-x-4 gap-y-0.5 px-4 py-3 md:px-5';
/** Una riga: sopra il titolo con la spiegazione e il comando a destra, sotto «Adesso: …» largo quanto la riga, uguale nelle tre. */
const RIGA = 'border-t border-border px-4 py-3.5 md:px-5';
/** Con l'interruttore piccolo a destra, in alto, anche al telefono. */
const SOPRA_INTERRUTTORE = 'flex items-start justify-between gap-4';
/** Con un menu: a destra sullo schermo grande, sotto al telefono. */
const SOPRA_MENU = 'flex flex-col justify-between gap-3 sm:flex-row sm:items-start sm:gap-4';
const SPIEGAZIONE_RIGA = 'text-[13px] leading-snug text-muted-foreground';
/** La riga «Adesso: …» sotto un interruttore o un menu. */
const ADESSO = 'mt-2 rounded-md border border-border bg-muted/50 px-2.5 py-1.5 text-xs leading-snug text-foreground';

interface Impostazioni { delega_oltre_il_quinto: 'rifiuta' | 'decide_il_presidente'; voto_discorde_comproprietari: 'astenuti' | 'decide_il_presidente'; giorni_di_posta: number }

const props = defineProps<{ impostazioni: Impostazioni }>();
const page = usePage<{ flash?: { message?: Flash }; errors?: Record<string, string> }>();
const flashMessage = computed(() => page.props.flash?.message);
const errori = computed(() => Object.values(page.props.errors ?? {}).filter((m) => typeof m === 'string'));

const scelte = ref<Impostazioni>({ ...props.impostazioni });
const datiDelleScelte = () => JSON.stringify(scelte.value);
const cambiate = computed(() => datiDelleScelte() !== JSON.stringify(props.impostazioni));
const inCorso = ref(false);
const mostraGuida = ref(false);

const rifiuta = computed({
    get: () => scelte.value.delega_oltre_il_quinto === 'rifiuta',
    set: (acceso: boolean) => { scelte.value.delega_oltre_il_quinto = acceso ? 'rifiuta' : 'decide_il_presidente'; },
});
const astenuti = computed({
    get: () => scelte.value.voto_discorde_comproprietari === 'astenuti',
    set: (acceso: boolean) => { scelte.value.voto_discorde_comproprietari = acceso ? 'astenuti' : 'decide_il_presidente'; },
});
// Il menu è quello dell'elenco delle segnalazioni (decisione 1050 (5)), alto come nelle impostazioni generali.
const GIORNI = Array.from({ length: 10 }, (_, i) => ({ value: String(i + 1), label: i === 0 ? '1 giorno lavorativo' : `${i + 1} giorni lavorativi` }));
const giorniLavorativi = (n: number) => GIORNI[n - 1]?.label ?? `${n} giorni lavorativi`;

const RIGHE = {
    posta: {
        titolo: 'Giorni di posta per una raccomandata',
        esempio: 'Per esempio: con tre giorni, una raccomandata spedita giovedì arriva il martedì dopo; il sabato, la domenica e le feste non contano.',
        spiegazione: 'Quanti giorni lavorativi conti per l\'arrivo, per proporre entro quando spedire le raccomandate della convocazione.',
    },
    quinto: {
        titolo: 'La delega oltre il quinto si rifiuta',
        esempio: 'Per esempio: 26 condòmini, Bianchi Giorgio ha già le deleghe di tre condòmini con 125,70 millesimi, e Rossi Mario (98,30) gli dà la sua: sarebbero 224,00 su 200,00.',
        spiegazione: 'Acceso: il programma la rifiuta e scrive l\'articolo. Spento: avvisa, e decide il presidente con il motivo.',
        acceso: 'Adesso: con più di venti condòmini, la delega che porta il delegato oltre un quinto dei condòmini o del valore si registra rifiutata, con l\'art. 67 c. 1 disp. att. Di serie.',
        spento: 'Adesso: la delega oltre il quinto la decide il presidente: in sala la accetta con il suo motivo, e una delega ricevuta prima la decide all\'apertura.',
    },
    discorde: {
        titolo: 'Il voto discorde dei comproprietari conta astenuto',
        esempio: 'Per esempio: Russo Anna vota a favore e Russo Marco contro, sull\'Int. 5 che hanno in comproprietà.',
        spiegazione: 'Acceso: l\'unità conta astenuta. Spento: decide il presidente quale voto vale, con il motivo.',
        acceso: 'Adesso: se i comproprietari di un\'unità presenti votano in modo diverso, l\'unità conta astenuta, con i suoi millesimi. Di serie.',
        spento: 'Adesso: se i comproprietari votano in modo diverso, il presidente sceglie come conta il voto dell\'unità, e il verbale lo scrive.',
    },
};
const adessoDellaPosta = computed(() => `Adesso: il programma conta ${giorniLavorativi(scelte.value.giorni_di_posta)}`
    + ' di posta, dal lunedì al venerdì e senza le feste, per proporre entro quando spedire.' + (scelte.value.giorni_di_posta === 3 ? ' Di serie.' : ''));

/*
 * Le tre card in alto: lo stato salvato, letto dalle props (non dalle scelte che si stanno cambiando).
 */
const cardDellaPosta = computed(() => {
    const giorni = props.impostazioni.giorni_di_posta;
    return { valore: giorniLavorativi(giorni), nota: giorni === 3 ? 'Di serie, per proporre entro quando spedire' : 'Di serie sono 3' };
});
const cardDelQuinto = computed(() => props.impostazioni.delega_oltre_il_quinto === 'rifiuta'
    ? { valore: 'Si rifiuta', nota: 'Di serie, con l\'art. 67 c. 1 disp. att.' }
    : { valore: 'Decide il presidente', nota: 'Di serie si rifiuta' });
const cardDelDiscorde = computed(() => props.impostazioni.voto_discorde_comproprietari === 'astenuti'
    ? { valore: 'Conta astenuto', nota: 'Di serie, con i millesimi dell\'unità' }
    : { valore: 'Decide il presidente', nota: 'Di serie conta astenuto' });

/*
 * L'esito si legge nella barra in basso, accanto a «Salva impostazioni», come nelle impostazioni generali e nelle stampe: resta finché non si cambia di
 * nuovo qualcosa; il messaggio in cima per lo stesso salvataggio non si ripete.
 */
type EsitoDelSalvataggio = { riuscito: boolean; testo: string; flash: Flash; dati: string };
const esitoDelSalvataggio = ref<EsitoDelSalvataggio | null>(null);
const esitoNellaBarra = computed(() => {
    const esito = esitoDelSalvataggio.value;
    return esito && !errori.value.length && esito.dati === datiDelleScelte() ? esito : null;
});
const flashInCima = computed(() => {
    const inCima = flashMessage.value;
    if (!inCima) return null;
    const dellEsito = esitoDelSalvataggio.value?.flash;
    return dellEsito && inCima.message === dellEsito.message && inCima.type === dellEsito.type ? null : inCima;
});
const oraDiAdesso = () => new Date().toLocaleTimeString('it-IT', { hour: '2-digit', minute: '2-digit' });

function salva() {
    if (!cambiate.value || inCorso.value) return;
    inCorso.value = true;
    esitoDelSalvataggio.value = null;
    router.patch(route('impostazioni.assemblee.update'), { ...scelte.value }, {
        preserveScroll: true,
        onSuccess: (pagina) => {
            const flash = (pagina?.props as { flash?: { message?: Flash } } | undefined)?.flash?.message;
            if (!flash) return;
            esitoDelSalvataggio.value = {
                riuscito: flash.type === 'success',
                testo: flash.type === 'success' ? `Impostazioni salvate alle ${oraDiAdesso()}` : flash.message,
                flash: { message: flash.message, type: flash.type },
                dati: datiDelleScelte(),
            };
        },
        onFinish: () => { inCorso.value = false; },
    });
}
</script>

<template>
    <AppLayout :breadcrumbs="[]" sfondo="grigio">
        <Head title="Le assemblee" />

        <div class="mx-auto w-full max-w-7xl space-y-5 px-4 pt-4 pb-8 sm:px-6 md:pt-6">
            <h1 class="sr-only">Le assemblee</h1>

            <!-- In alto: «‹ Impostazioni» a sinistra; «Storia» e «Guida» nera, per ultima, a destra. -->
            <div class="flex flex-wrap items-center justify-between gap-2">
                <Link href="/impostazioni" data-azione="impostazioni" :class="PULSANTE_CHIARO">
                    <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
                    <span>Impostazioni</span>
                </Link>
                <div
                    class="sm:min-h-[38px] flex flex-wrap items-center justify-end gap-2 [&_button[data-testid='pulsante-storia']]:h-[30px] [&_button[data-testid='pulsante-storia']]:rounded-lg [&_button[data-testid='pulsante-storia']]:border-neutral-300 [&_button[data-testid='pulsante-storia']]:dark:border-neutral-700 [&_button[data-testid='pulsante-storia']]:dark:bg-neutral-800 [&_button[data-testid='pulsante-storia']]:dark:hover:bg-neutral-700 [&_button[data-testid='pulsante-storia']]:bg-card [&_button[data-testid='pulsante-storia']]:px-2.5 [&_button[data-testid='pulsante-storia']]:text-xs [&_button[data-testid='pulsante-storia']]:font-semibold [&_button[data-testid='pulsante-storia']]:text-foreground [&_button[data-testid='pulsante-storia']]:shadow-2xs [&_button[data-testid='pulsante-storia']]:hover:bg-muted/70"
                >
                    <StoriaDellaScheda tipo="impostazioni_assemblee" />
                    <button type="button" data-azione="guida" :class="PULSANTE_NERO" @click="mostraGuida = true">
                        <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Guida</span>
                    </button>
                </div>
            </div>

            <div v-if="flashInCima"><Alert :message="flashInCima.message" :type="flashInCima.type" /></div>

            <!-- Le card in alto: le scelte salvate. -->
            <div class="grid gap-3 sm:grid-cols-3" data-testid="card-assemblee">
                <div :class="[RIQUADRO, 'min-w-0 px-4 py-3.5']" data-card="posta">
                    <p class="flex items-center gap-1.5 text-xs font-medium text-muted-foreground"><Mailbox class="size-3.5 shrink-0" aria-hidden="true" /> Giorni di posta</p>
                    <p class="mt-1 truncate text-lg font-semibold text-foreground">{{ cardDellaPosta.valore }}</p>
                    <p :class="SPIEGAZIONE_RIGA">{{ cardDellaPosta.nota }}</p>
                </div>
                <div :class="[RIQUADRO, 'min-w-0 px-4 py-3.5']" data-card="quinto">
                    <p class="flex items-center gap-1.5 text-xs font-medium text-muted-foreground"><UserCheck class="size-3.5 shrink-0" aria-hidden="true" /> La delega oltre il quinto</p>
                    <p class="mt-1 truncate text-lg font-semibold text-foreground">{{ cardDelQuinto.valore }}</p>
                    <p :class="SPIEGAZIONE_RIGA">{{ cardDelQuinto.nota }}</p>
                </div>
                <div :class="[RIQUADRO, 'min-w-0 px-4 py-3.5']" data-card="discorde">
                    <p class="flex items-center gap-1.5 text-xs font-medium text-muted-foreground"><Vote class="size-3.5 shrink-0" aria-hidden="true" /> Il voto discorde</p>
                    <p class="mt-1 truncate text-lg font-semibold text-foreground">{{ cardDelDiscorde.valore }}</p>
                    <p :class="SPIEGAZIONE_RIGA">{{ cardDelDiscorde.nota }}</p>
                </div>
            </div>

            <form class="space-y-5" @submit.prevent="salva">
                <section :class="RIQUADRO" data-testid="sezione-assemblee">
                    <div :class="TESTA_RIQUADRO">
                        <h2 class="text-sm font-semibold text-foreground">Le assemblee dello studio</h2>
                        <p class="text-xs text-muted-foreground">Valgono per tutti i condomini. Cambiano con «Salva impostazioni».</p>
                    </div>

                    <div :class="RIGA" data-riga="posta">
                        <div :class="SOPRA_MENU">
                            <div class="min-w-0 flex-1">
                                <div class="mb-1 flex items-center gap-1.5">
                                    <span class="text-sm font-semibold text-foreground">{{ RIGHE.posta.titolo }}</span>
                                    <SuggerimentoDellaI :testo="RIGHE.posta.esempio" testid="info-posta" />
                                </div>
                                <p :class="SPIEGAZIONE_RIGA">{{ RIGHE.posta.spiegazione }}</p>
                            </div>
                            <div class="w-full shrink-0 sm:w-[240px]">
                                <div data-testid="giorni-di-posta">
                                    <MenuFiltroSelect :model-value="String(scelte.giorni_di_posta)" :options="GIORNI" :searchable="false" :clearable="false"
                                        altezza-media :aria-label="RIGHE.posta.titolo" @update:model-value="(v) => { if (v) scelte.giorni_di_posta = Number(v) }" />
                                </div>
                            </div>
                        </div>
                        <p :class="ADESSO" data-testid="adesso">{{ adessoDellaPosta }}</p>
                    </div>

                    <div :class="RIGA" data-riga="quinto">
                        <div :class="SOPRA_INTERRUTTORE">
                            <div class="min-w-0 flex-1">
                                <div class="mb-1 flex items-center gap-1.5">
                                    <label for="interruttore-quinto" class="text-sm font-semibold text-foreground">{{ RIGHE.quinto.titolo }}</label>
                                    <SuggerimentoDellaI :testo="RIGHE.quinto.esempio" testid="info-quinto" />
                                </div>
                                <p :class="SPIEGAZIONE_RIGA">{{ RIGHE.quinto.spiegazione }}</p>
                            </div>
                            <Switch id="interruttore-quinto" v-model="rifiuta" size="sm" class="mt-0.5 shrink-0" data-testid="interruttore-quinto" />
                        </div>
                        <p :class="ADESSO" data-testid="adesso">{{ rifiuta ? RIGHE.quinto.acceso : RIGHE.quinto.spento }}</p>
                    </div>

                    <div :class="RIGA" data-riga="discorde">
                        <div :class="SOPRA_INTERRUTTORE">
                            <div class="min-w-0 flex-1">
                                <div class="mb-1 flex items-center gap-1.5">
                                    <label for="interruttore-discorde" class="text-sm font-semibold text-foreground">{{ RIGHE.discorde.titolo }}</label>
                                    <SuggerimentoDellaI :testo="RIGHE.discorde.esempio" testid="info-discorde" />
                                </div>
                                <p :class="SPIEGAZIONE_RIGA">{{ RIGHE.discorde.spiegazione }}</p>
                            </div>
                            <Switch id="interruttore-discorde" v-model="astenuti" size="sm" class="mt-0.5 shrink-0" data-testid="interruttore-discorde" />
                        </div>
                        <p :class="ADESSO" data-testid="adesso">{{ astenuti ? RIGHE.discorde.acceso : RIGHE.discorde.spento }}</p>
                    </div>

                    <!-- In fondo al riquadro: da quando valgono, e dove si sceglie il conto delle teste. -->
                    <ul class="space-y-1.5 rounded-b-xl border-t border-border bg-muted/30 px-4 py-3 md:px-5" data-testid="quando-valgono">
                        <li class="flex gap-2" :class="SPIEGAZIONE_RIGA"><Clock class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" /><span>Valgono da quando salvi. Una sala già aperta tiene le scelte della sua apertura, fino alla chiusura.</span></li>
                        <li class="flex gap-2" :class="SPIEGAZIONE_RIGA"><Users class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" /><span>Il conto delle teste (una testa o due teste si sceglie in ogni condominio) è nelle impostazioni del condominio.</span></li>
                    </ul>
                </section>

                <!-- In basso: «Salva impostazioni» poi «Annulla», in una barra che resta visibile mentre si scorre. -->
                <div class="sticky bottom-0 z-20 flex flex-wrap items-center justify-end gap-2 border-t border-border bg-slate-50 py-3 dark:bg-zinc-950" data-testid="barra-salva">
                    <p v-if="errori.length" role="alert" class="mr-1 w-full text-xs font-medium text-red-600 sm:w-auto dark:text-red-500" data-testid="errori">{{ errori.join(' ') }}</p>
                    <p v-else-if="esitoNellaBarra" :role="esitoNellaBarra.riuscito ? 'status' : 'alert'" data-esito-salvataggio
                        class="mr-1 inline-flex w-full items-center gap-1.5 text-xs font-medium sm:w-auto" :class="esitoNellaBarra.riuscito ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-600 dark:text-red-500'">
                        <Check v-if="esitoNellaBarra.riuscito" class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ esitoNellaBarra.testo }}</span>
                    </p>
                    <button type="submit" :disabled="!cambiate || inCorso" data-testid="salva" data-azione="salva-basso" :class="[PULSANTE_NERO, 'flex-[1.6] px-3 sm:flex-none']">
                        <LoaderCircle v-if="inCorso" class="size-3.5 shrink-0 animate-spin" aria-hidden="true" />
                        <Check v-else class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Salva impostazioni</span>
                    </button>
                    <Link href="/impostazioni" data-azione="annulla-basso" :class="[PULSANTE_CHIARO, 'flex-1 px-3 sm:flex-none']">
                        <X class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Annulla</span>
                    </Link>
                </div>
            </form>
        </div>

        <ImpostazioniAssembleeGuide v-model:open="mostraGuida" />
    </AppLayout>
</template>

