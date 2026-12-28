<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import GestionaleLayout from '@/layouts/GestionaleLayout.vue';
import PageHeaderGuide from '@/components/PageHeaderGuide.vue';
import PulsanteGuida from '@/components/PulsanteGuida.vue';
import CommissioniSenzaVoceGuide from '@/components/guides/CommissioniSenzaVoceGuide.vue';
import Alert from '@/components/Alert.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { usePermission } from '@/composables/permissions';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { giornoItaliano } from '@/lib/giorno';
import { vocePropostaPer, vociOfferte, type PropostaCommissione, type VoceCommissione } from '@/lib/gestionale/pagamenti/voceCommissione';
import { ARANCIO, PIEDE, PRINCIPALE, PULSANTE, PULSANTI, RIEPILOGO } from '@/components/assemblee/verbale/finestra';
import { AlertTriangle, Landmark, ListChecks } from 'lucide-vue-next';
import vSelect from 'vue-select';
import 'vue-select/dist/vue-select.css';
import type { Breadcrumb } from '@/components/PageHeaderGuide.vue';
import type { Flash } from '@/types/flash';

/**
 * Le commissioni dei pagamenti scritte senza voce in un esercizio (`CommissioniSenzaVoce::perEsercizio`), e «Assegna la voce» in blocco. Nello stesso
 * elenco gli storni senza voce di una regolazione immediata o di un incasso da terzi di un esercizio chiuso (`natura` «registrazione»): si assegnano a
 * una voce di un'ordinaria dell'esercizio, di spesa la regolazione e di entrata l'incasso (`voce_di_entrata`), e il titolo e le frasi li nominano.
 *
 * Una gestione alla volta (la voce è di una gestione): si sceglie la gestione, si scelgono le commissioni (o tutte quelle della gestione), si
 * sceglie la voce (proposta dall'ultima commissione della gestione), si guarda l'anteprima e si conferma. La pagina manda gli id scelti: il
 * server li ricontrolla e, se nel frattempo una ha già la voce, rifiuta tutta la richiesta. In un esercizio chiuso le commissioni si vedono e non
 * si toccano. Gli importi sono in centesimi; le date arrivano `aaaa-mm-gg` e si scrivono qui.
 *
 * Sotto, «Assegnate da qui» (`CommissioniSenzaVoce::assegnateDaQui`): le righe a cui la voce è stata data da questa pagina, con la voce di oggi, il giorno e
 * chi. Si scelgono, si sceglie la nuova voce e si cambia, o si toglie; la conferma è in linea e dice quanto passa da quale voce a quale, e, se il rendiconto
 * dell'esercizio è approvato, la frase del server. Il server ricontrolla tutto.
 */

interface RigaCommissione { riga_id: number; scrittura_id: number; protocollo: string | null; data: string | null; importo: number; tipo: 'commissione' | 'storno' }
interface Assegnata {
    id: number;
    righe: RigaCommissione[];
    descrizione: string;
    gestione_id: number | null;
    voce_id: number;
    voce: string;
    assegnata_il: string;
    assegnata_da: string | null;
    importo: number;
    cambiabile: boolean;
    motivo: string | null;
    solo_ordinarie: boolean;
    natura: 'commissione' | 'registrazione';
    voce_di_entrata: boolean;
}
interface Commissione {
    id: number;
    righe: RigaCommissione[];
    fornitore: string | null;
    gestione_id: number | null;
    gestione: string | null;
    importo: number;
    assegnabile: boolean;
    motivo: string | null;
    // Lo storno di una commissione che era su una gestione che l'esercizio non ha: la voce si sceglie fra quelle delle ordinarie dell'esercizio.
    solo_ordinarie?: boolean;
    // «registrazione»: lo storno di una regolazione immediata o di un incasso da terzi di un esercizio chiuso.
    natura?: 'commissione' | 'registrazione';
    // Lo storno di un incasso da terzi: si assegna a una voce di entrata.
    voce_di_entrata?: boolean;
}

const props = defineProps<{
    condominio: { id: number; nome: string };
    condomini: any[];
    esercizio: { id: number; nome: string; stato: string; aperto: boolean };
    commissioni: Commissione[];
    totale: { numero: number; importo: number };
    frase_chiuso: string | null;
    voci: VoceCommissione[];
    voci_di_entrata?: VoceCommissione[];
    proposte: PropostaCommissione[];
    assegnate?: Assegnata[];
    rendiconto_approvato?: string | null;
}>();

/** La frase del server (`CommissioniSenzaVoce::STORNI_DI_DUE_TIPI`): la pagina la dice prima di inviare. */
const FRASE_DUE_TIPI = 'Lo storno di un incasso da terzi va su una voce di entrata, le commissioni e gli altri storni su una voce di spesa: si assegnano in due volte.';

const storno = (c: Commissione) => c.natura === 'registrazione';
// Con gli storni delle registrazioni il titolo e le frasi li nominano.
const conStorni = computed(() => props.commissioni.some(storno));
const titolo = computed(() => (conStorni.value ? 'Commissioni e storni senza voce' : 'Commissioni senza voce'));
/** «1 commissione», «2 storni», «1 commissione e 1 storno»: le commissioni (con i loro storni) e gli storni delle registrazioni. */
const quante = (lista: Commissione[]) => {
    const storni = lista.filter(storno).length;
    const commissioni = lista.length - storni;
    return [
        commissioni > 0 ? (commissioni === 1 ? '1 commissione' : `${commissioni} commissioni`) : null,
        storni > 0 ? (storni === 1 ? '1 storno' : `${storni} storni`) : null,
    ].filter(Boolean).join(' e ');
};

const { generateRoute, generatePath } = usePermission();
const { euro } = useCurrencyFormatter();
const page = usePage<{ flash: { message?: Flash }; errors: Record<string, string> }>();
const flashMessage = computed(() => page.props.flash?.message);
const errori = computed(() => page.props.errors ?? {});

const breadcrumbs = computed<Breadcrumb[]>(() => [
    { title: 'Gestionale', href: generatePath('gestionale/:condominio', { condominio: props.condominio.id }) },
    { title: 'Pagamenti', href: generatePath('gestionale/:condominio/pagamenti-fornitori', { condominio: props.condominio.id }) },
    { title: titolo.value },
]);

// Le gestioni che hanno commissioni nell'elenco, nell'ordine in cui compaiono.
const gestioni = computed(() => {
    const viste = new Map<number, string>();
    for (const c of props.commissioni) {
        if (c.gestione_id !== null && !viste.has(c.gestione_id)) viste.set(c.gestione_id, c.gestione ?? `Gestione ${c.gestione_id}`);
    }
    return [...viste].map(([id, nome]) => ({ id, nome }));
});

const gestioneScelta = ref<number | null>(gestioni.value[0]?.id ?? null);
// L'elenco cambia senza ricaricare la pagina (una voce tolta torna qui sopra): se la gestione scelta non c'è più, o non ce n'era nessuna, si prende la prima.
watch(gestioni, (elenco) => {
    if (!elenco.some((g) => g.id === gestioneScelta.value)) gestioneScelta.value = elenco[0]?.id ?? null;
});
const visibili = computed(() => props.commissioni.filter((c) => c.gestione_id === gestioneScelta.value));
const assegnabili = computed(() => visibili.value.filter((c) => c.assegnabile));
const scelte = ref<number[]>([]);
const voceId = ref<number | null>(null);
// Con lo storno di una commissione che era su una gestione che l'esercizio non ha fra le scelte, solo le voci delle ordinarie dell'esercizio.
const soloOrdinarie = computed(() => props.commissioni.some((c) => c.solo_ordinarie && scelte.value.includes(c.id)));
// Lo storno di un incasso da terzi va su una voce di entrata; scelto con altre righe, che vanno su una voce di spesa, non si assegna.
const sceltiDiEntrata = computed(() => props.commissioni.filter((c) => c.voce_di_entrata && scelte.value.includes(c.id)).length);
const diEntrata = computed(() => sceltiDiEntrata.value > 0);
const dueTipi = computed(() => diEntrata.value && sceltiDiEntrata.value !== scelte.value.length);
// Le voci della gestione delle commissioni scelte, poi quelle delle gestioni ordinarie dell'esercizio (Coda 553); per lo storno di un incasso, le voci di
// entrata delle ordinarie dell'esercizio.
const vociDellaScelta = computed(() => (diEntrata.value
    ? vociOfferte(props.voci_di_entrata ?? [], gestioneScelta.value, props.esercizio?.id ?? null, true)
    : vociOfferte(props.voci, gestioneScelta.value, props.esercizio?.id ?? null, soloOrdinarie.value)));
// Una voce scelta che non è più fra quelle offerte (la scelta ora ha uno storno da dare a un'ordinaria) lascia il posto alla proposta, o al campo vuoto.
// Le proposte sono voci di spesa: per una voce di entrata il campo resta vuoto.
watch(vociDellaScelta, (offerte) => {
    if (voceId.value !== null && !offerte.some((v) => v.id === voceId.value)) {
        voceId.value = diEntrata.value ? null : vocePropostaPer(props.proposte, props.voci, gestioneScelta.value, props.esercizio?.id ?? null, soloOrdinarie.value);
    }
});
const mostraAnteprima = ref(false);
const invioInCorso = ref(false);

// Cambiando gestione si riparte: nessuna commissione scelta, la voce proposta della nuova gestione.
watch(gestioneScelta, (gestione) => {
    scelte.value = [];
    voceId.value = vocePropostaPer(props.proposte, props.voci, gestione, props.esercizio?.id ?? null);
    mostraAnteprima.value = false;
}, { immediate: true });

const tutteScelte = computed(() => assegnabili.value.length > 0 && assegnabili.value.every((c) => scelte.value.includes(c.id)));
const scegliTutte = () => {
    scelte.value = tutteScelte.value ? [] : assegnabili.value.map((c) => c.id);
};

const daAssegnare = computed(() => assegnabili.value.filter((c) => scelte.value.includes(c.id)));
const importoScelto = computed(() => daAssegnare.value.reduce((somma, c) => somma + c.importo, 0));
const voceScelta = computed(() => [...props.voci, ...(props.voci_di_entrata ?? [])].find((v) => v.id === voceId.value) ?? null);
const puoAssegnare = computed(() => props.esercizio.aperto && daAssegnare.value.length > 0 && voceScelta.value !== null && !dueTipi.value);

const mostraGuida = ref(false);

// ── «Assegnate da qui»: cambia o togli la voce ──────────────────────────────────────────────────────────────────────
const assegnate = computed(() => props.assegnate ?? []);
const sceltiQui = ref<number[]>([]);
const nuovaVoce = ref<number | null>(null);
// Il gesto in conferma: la frase in linea, con «Annulla» e «Conferma».
const gesto = ref<'cambia' | 'togli' | null>(null);
const daCambiare = computed(() => assegnate.value.filter((a) => a.cambiabile && sceltiQui.value.includes(a.id)));
const importoQui = computed(() => daCambiare.value.reduce((somma, a) => somma + a.importo, 0));
const gestioniQui = computed(() => new Set(daCambiare.value.map((a) => a.gestione_id)));
const entrateQui = computed(() => daCambiare.value.filter((a) => a.voce_di_entrata).length);
/** La scelta che il server rifiuterebbe: due gestioni, o lo storno di un incasso insieme ad altre righe. */
const fermoQui = computed(() => (gestioniQui.value.size > 1
    ? 'Le righe scelte sono di gestioni diverse: si cambiano una gestione alla volta.'
    : (entrateQui.value > 0 && entrateQui.value !== daCambiare.value.length ? FRASE_DUE_TIPI : null)));
const vociQui = computed(() => {
    const prima = daCambiare.value[0];
    if (!prima) return vociOfferte(props.voci, null, props.esercizio?.id ?? null);
    return entrateQui.value > 0
        ? vociOfferte(props.voci_di_entrata ?? [], prima.gestione_id, props.esercizio?.id ?? null, true)
        : vociOfferte(props.voci, prima.gestione_id, props.esercizio?.id ?? null, daCambiare.value.some((a) => a.solo_ordinarie));
});
watch(vociQui, (offerte) => {
    if (nuovaVoce.value !== null && !offerte.some((v) => v.id === nuovaVoce.value)) nuovaVoce.value = null;
});
watch([sceltiQui, nuovaVoce], () => { gesto.value = null; });
const nuovaVoceScelta = computed(() => [...props.voci, ...(props.voci_di_entrata ?? [])].find((v) => v.id === nuovaVoce.value) ?? null);
const puoTogliere = computed(() => props.esercizio.aperto && daCambiare.value.length > 0 && fermoQui.value === null);
const puoCambiare = computed(() => puoTogliere.value && nuovaVoceScelta.value !== null);
/** «Scelta 1 riga, € 2,50». */
const sceltaQui = computed(() => (daCambiare.value.length === 0
    ? 'Nessuna riga scelta'
    : `${daCambiare.value.length === 1 ? 'Scelta 1 riga' : `Scelte ${daCambiare.value.length} righe`}, ${euro(Math.abs(importoQui.value))}`));
const vociDiPrima = computed(() => [...new Set(daCambiare.value.map((a) => a.voce))].map((v) => `«${v}»`).join(', '));
/** La frase della conferma: quanto passa da quale voce a quale, o quanto esce. */
const fraseConferma = computed(() => (gesto.value === 'togli'
    ? `${euro(Math.abs(importoQui.value))} escono da ${vociDiPrima.value}: tornano senza voce, fuori dal riparto.`
    : `${euro(Math.abs(importoQui.value))} passano da ${vociDiPrima.value} a «${nuovaVoceScelta.value?.label ?? ''}», e con loro il riparto.`));
const invioQui = ref(false);
const confermaQui = () => {
    const quale = gesto.value;
    if (quale === null || invioQui.value || !(quale === 'cambia' ? puoCambiare.value : puoTogliere.value)) return;
    invioQui.value = true;
    router.post(
        route(generateRoute(`gestionale.esercizi.commissioni-senza-voce.${quale}`), { condominio: props.condominio.id, esercizio: props.esercizio.id }),
        quale === 'cambia' ? { righe: daCambiare.value.map((a) => a.id), voce_id: nuovaVoce.value } : { righe: daCambiare.value.map((a) => a.id) },
        {
            preserveScroll: true,
            onSuccess: () => { sceltiQui.value = []; nuovaVoce.value = null; gesto.value = null; },
            onFinish: () => { invioQui.value = false; },
        },
    );
};
const erroreQui = computed(() => errori.value.assegnate ?? errori.value.nuova_voce ?? errori.value.righe ?? null);

const conferma = () => {
    if (!puoAssegnare.value || invioInCorso.value) return;
    invioInCorso.value = true;
    router.post(
        route(generateRoute('gestionale.esercizi.commissioni-senza-voce.assegna'), { condominio: props.condominio.id, esercizio: props.esercizio.id }),
        { commissioni: daAssegnare.value.map((c) => c.id), voce_id: voceId.value },
        {
            preserveScroll: true,
            onSuccess: () => { scelte.value = []; mostraAnteprima.value = false; },
            onFinish: () => { invioInCorso.value = false; },
        },
    );
};
</script>

<template>
    <Head :title="titolo" />

    <GestionaleLayout>
        <div class="px-6 py-8 space-y-4">
            <PageHeaderGuide
                :page-title="titolo"
                :page-subtitle="`Esercizio ${props.esercizio.nome}: le commissioni dei pagamenti registrate prima che avessero una voce${conStorni ? ', e gli storni di registrazioni di un esercizio chiuso rimasti senza voce' : ''}.`"
                :guides="[]"
                :breadcrumbs="breadcrumbs"
                :condominio="(props.condominio as any)"
                :condomini="(props.condomini as any)"
            >
                <template #actions>
                    <PulsanteGuida @click="mostraGuida = true" />
                </template>
            </PageHeaderGuide>

            <CommissioniSenzaVoceGuide v-model:open="mostraGuida" />

            <div v-if="flashMessage">
                <Alert :message="flashMessage.message" :type="flashMessage.type" />
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-4 text-sm text-slate-700 space-y-1.5 dark:border-slate-800 dark:bg-slate-950 dark:text-slate-300">
                <p>
                    Queste commissioni sono sulle «Spese bancarie» di sistema, senza una voce: stanno nei costi dell'esercizio ma restano fuori dal
                    consuntivo delle voci. Assegnando una voce, la commissione entra nel consuntivo di quella voce.
                </p>
                <p class="text-slate-500">
                    Una commissione e il suo storno prendono la voce insieme. Le commissioni nuove la voce l'hanno già: si sceglie nel pagamento.
                </p>
                <p v-if="conStorni" data-testo="storni">
                    Gli storni di una regolazione immediata o di un incasso da terzi di un esercizio chiuso sono sul conto della registrazione, senza voce: stanno
                    nei costi dell'esercizio ma fuori dal riparto. Quello di una registrazione che aveva una voce si assegna a una voce di un'ordinaria di questo
                    esercizio, di spesa per la regolazione e di entrata per l'incasso, ed entra così nel riparto; la riga dice perché gli altri no.
                </p>
            </div>

            <div v-if="props.frase_chiuso" data-testo="chiuso" class="flex items-start gap-2 rounded-xl border border-slate-300 bg-slate-50 px-4 py-3 text-sm text-slate-700">
                <Landmark class="mt-0.5 h-4 w-4 shrink-0" />
                <span>{{ props.frase_chiuso }}</span>
            </div>

            <p v-if="props.commissioni.length === 0" data-testo="vuoto" class="rounded-xl border border-dashed border-slate-300 px-4 py-6 text-center text-sm text-slate-500">
                In questo esercizio nessuna commissione è registrata senza voce.
            </p>

            <template v-else>
                <div class="flex flex-wrap items-end gap-4">
                    <div v-if="gestioni.length > 1" class="space-y-1.5 min-w-56">
                        <Label for="gestione">Gestione</Label>
                        <v-select id="gestione" v-model="gestioneScelta" :options="gestioni" :reduce="(g: any) => g.id" label="nome" :clearable="false" />
                    </div>
                    <p class="text-sm text-slate-600" data-testo="totale">
                        {{ quante(props.commissioni) }} senza voce, per {{ euro(props.totale.importo) }}.
                    </p>
                </div>

                <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-950">
                    <table class="w-full text-sm">
                        <thead class="bg-slate-50 text-left text-[11px] uppercase tracking-wider text-slate-500 dark:bg-slate-900">
                            <tr>
                                <th class="px-3 py-2 w-10">
                                    <input v-if="props.esercizio.aperto && assegnabili.length > 0" type="checkbox" :checked="tutteScelte" @change="scegliTutte"
                                           :aria-label="`Scegli tutte le ${assegnabili.length}`" />
                                </th>
                                <th class="px-3 py-2">Data</th>
                                <th class="px-3 py-2">Protocollo</th>
                                <th class="px-3 py-2">Fornitore</th>
                                <th class="px-3 py-2 text-right">Importo</th>
                                <th class="px-3 py-2"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="c in visibili" :key="c.id" data-riga="commissione" class="border-t border-slate-100 align-top dark:border-slate-800">
                                <td class="px-3 py-2">
                                    <input v-if="c.assegnabile" v-model="scelte" type="checkbox" :value="c.id" :aria-label="`Scegli ${storno(c) ? 'lo storno' : 'la commissione'} ${c.righe[0].protocollo ?? c.id}`" />
                                </td>
                                <td class="px-3 py-2 whitespace-nowrap">
                                    <div v-for="r in c.righe" :key="r.riga_id">{{ giornoItaliano(r.data) }}</div>
                                </td>
                                <td class="px-3 py-2 whitespace-nowrap">
                                    <div v-for="r in c.righe" :key="r.riga_id">{{ r.protocollo ?? '—' }}<span v-if="r.tipo === 'storno'" class="text-slate-500"> (storno)</span></div>
                                </td>
                                <td class="px-3 py-2">{{ c.fornitore ?? '—' }}</td>
                                <td class="px-3 py-2 text-right tabular-nums whitespace-nowrap">{{ euro(c.importo) }}</td>
                                <td class="px-3 py-2 text-xs text-slate-500">{{ c.motivo ?? '' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="props.esercizio.aperto" class="rounded-xl border border-slate-200 bg-white p-4 space-y-3 dark:border-slate-800 dark:bg-slate-950">
                    <div class="flex flex-wrap items-end gap-4">
                        <div class="space-y-1.5 min-w-64">
                            <Label for="voce">Voce da assegnare</Label>
                            <v-select id="voce" v-model="voceId" :options="vociDellaScelta" :reduce="(v: VoceCommissione) => v.id" label="label"
                                      :placeholder="diEntrata ? 'Su quale voce di entrata va lo storno?' : (conStorni ? 'Su quale voce di spesa vanno le righe scelte?' : 'Su quale voce di spesa vanno le commissioni?')" />
                        </div>
                        <Button :disabled="!puoAssegnare" @click="mostraAnteprima = true">
                            <ListChecks class="h-4 w-4 mr-1.5" /> Assegna la voce
                        </Button>
                    </div>
                    <p v-if="dueTipi" data-testo="due-tipi" class="text-sm font-medium text-rose-600">{{ FRASE_DUE_TIPI }}</p>
                    <p v-if="errori.voce_id" class="text-sm font-medium text-rose-600">{{ errori.voce_id }}</p>
                    <p v-if="errori.commissioni" class="text-sm font-medium text-rose-600">{{ errori.commissioni }}</p>

                    <div v-if="mostraAnteprima && puoAssegnare" data-blocco="anteprima" class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 space-y-2">
                        <p class="flex items-start gap-2">
                            <AlertTriangle class="mt-0.5 h-4 w-4 shrink-0" />
                            <span>
                                {{ quante(daAssegnare) }} per {{ euro(importoScelto) }}
                                {{ daAssegnare.length === 1 ? 'prende' : 'prendono' }} la voce «{{ voceScelta!.label }}»: {{ diEntrata ? `l'incassato della voce cambia di ${euro(-importoScelto)}` : `il consuntivo della voce cambia di ${euro(importoScelto)}` }} nell'esercizio {{ props.esercizio.nome }}.
                            </span>
                        </p>
                        <div class="flex gap-2">
                            <Button size="sm" :disabled="invioInCorso" @click="conferma">{{ invioInCorso ? 'Assegnazione…' : 'Conferma' }}</Button>
                            <Button size="sm" variant="outline" @click="mostraAnteprima = false">Annulla</Button>
                        </div>
                    </div>
                </div>
            </template>

            <!-- «Assegnate da qui»: la voce data da questa pagina si cambia o si toglie, finché l'esercizio è aperto. Il riquadro non taglia ciò che esce
                 dai suoi bordi (Coda 1323): il menu «Nuova voce» sta nell'ultima fascia e si apre sotto. -->
            <section v-if="assegnate.length > 0" data-blocco="assegnate"
                     class="rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-950">
                <div class="px-4 pt-4 pb-3">
                    <h2 class="text-base font-semibold text-slate-900 dark:text-white">Assegnate da qui</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">
                        Le righe a cui hai dato la voce da questa pagina. Finché l'esercizio è aperto la puoi cambiare o togliere.
                    </p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-medium uppercase tracking-wider text-slate-500 dark:bg-slate-900 dark:text-slate-400">
                            <tr>
                                <th class="w-10 px-4 py-2"></th>
                                <th class="px-3 py-2">Data</th>
                                <th class="px-3 py-2">Registrazione</th>
                                <th class="px-3 py-2">Voce di oggi</th>
                                <th class="px-3 py-2">Assegnata</th>
                                <th class="px-4 py-2 text-right">Importo</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="a in assegnate" :key="a.id" data-riga="assegnata" class="border-t border-slate-100 align-top dark:border-slate-800">
                                <td class="px-4 py-3">
                                    <input v-if="props.esercizio.aperto && a.cambiabile" v-model="sceltiQui" type="checkbox" :value="a.id"
                                           :aria-label="`Scegli ${a.righe[0].protocollo ?? a.id}`" />
                                </td>
                                <td class="whitespace-nowrap px-3 py-3">{{ giornoItaliano(a.righe[0].data) }}</td>
                                <td class="px-3 py-3">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="font-semibold text-slate-900 dark:text-white">{{ a.righe[0].protocollo ?? '—' }}</span>
                                        <span v-if="a.righe[0].tipo === 'storno'"
                                              class="rounded-md border border-slate-200 px-1.5 py-0.5 text-xs text-slate-600 dark:border-slate-700 dark:text-slate-300">Storno</span>
                                    </div>
                                    <div class="text-xs text-slate-500 dark:text-slate-400">{{ a.descrizione }}</div>
                                    <div v-if="a.righe.length > 1" class="text-xs text-slate-500 dark:text-slate-400">
                                        Con lo storno {{ a.righe[1].protocollo ?? '' }} del {{ giornoItaliano(a.righe[1].data) }}
                                    </div>
                                    <div v-if="a.motivo" class="text-xs text-slate-500 dark:text-slate-400">{{ a.motivo }}</div>
                                </td>
                                <td class="px-3 py-3 font-medium text-slate-900 dark:text-white">{{ a.voce }}</td>
                                <td class="whitespace-nowrap px-3 py-3 text-xs text-slate-500 dark:text-slate-400">
                                    il {{ giornoItaliano(a.assegnata_il) }}<template v-if="a.assegnata_da"> da {{ a.assegnata_da }}</template>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-right font-semibold tabular-nums text-slate-900 dark:text-white">{{ euro(a.importo) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="gesto !== null" data-blocco="conferma-assegnate" class="space-y-3 border-t border-slate-100 px-4 py-3 dark:border-slate-800">
                    <div :class="ARANCIO">
                        <AlertTriangle class="mt-0.5 h-3.5 w-3.5 shrink-0" />
                        <div class="space-y-0.5">
                            <p data-testo="conferma"><strong>{{ fraseConferma }}</strong></p>
                            <p v-if="props.rendiconto_approvato" data-testo="approvato">{{ props.rendiconto_approvato }}</p>
                        </div>
                    </div>
                    <div class="flex justify-end gap-2">
                        <button type="button" :class="PULSANTE" @click="gesto = null">Annulla</button>
                        <button type="button" :class="PRINCIPALE" :disabled="invioQui" @click="confermaQui">{{ invioQui ? 'Un momento…' : 'Conferma' }}</button>
                    </div>
                </div>

                <div v-if="props.esercizio.aperto" :class="[PIEDE, 'rounded-b-xl']">
                    <div class="w-full space-y-1 sm:w-72">
                        <Label for="nuova-voce" class="text-xs text-slate-600 dark:text-slate-400">Nuova voce</Label>
                        <v-select id="nuova-voce" v-model="nuovaVoce" class="menu-campo" :options="vociQui" :reduce="(v: VoceCommissione) => v.id" label="label"
                                  placeholder="Su quale voce vanno?" />
                    </div>
                    <span :class="RIEPILOGO" data-testo="scelta-assegnate">{{ sceltaQui }}</span>
                    <div :class="PULSANTI">
                        <button type="button" :class="PULSANTE" :disabled="!puoTogliere" @click="gesto = 'togli'">Togli la voce</button>
                        <button type="button" :class="PRINCIPALE" :disabled="!puoCambiare" @click="gesto = 'cambia'">Cambia la voce</button>
                    </div>
                    <p v-if="fermoQui" class="w-full text-sm font-medium text-rose-600" data-testo="fermo-assegnate">{{ fermoQui }}</p>
                    <p v-else-if="erroreQui" class="w-full text-sm font-medium text-rose-600" data-testo="errore-assegnate">{{ erroreQui }}</p>
                </div>
            </section>
        </div>
    </GestionaleLayout>
</template>
