<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref, onMounted, onBeforeUnmount, watch } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import GestionaleLayout from '@/layouts/GestionaleLayout.vue';
import Alert from '@/components/Alert.vue';
import RegolazioneImmediataGuide from '@/components/guides/RegolazioneImmediataGuide.vue';
import type { Flash } from '@/types/flash';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import MoneyInput from '@/components/MoneyInput.vue';
import InputError from '@/components/InputError.vue';
import PageHeaderGuide from '@/components/PageHeaderGuide.vue';
import PulsanteGuida from '@/components/PulsanteGuida.vue';
import { usePermission } from '@/composables/permissions';
import RifiutoEsercizioDaAprire from '@/components/gestionale/esercizi/RifiutoEsercizioDaAprire.vue';
import { fraseDaAprire } from '@/lib/gestionale/esercizi/esercizioDaAprire';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { Zap, Landmark, AlertTriangle, ArrowRight, FileText, Info } from 'lucide-vue-next';
import vSelect from 'vue-select';
import 'vue-select/dist/vue-select.css';
import type { Breadcrumb } from '@/components/PageHeaderGuide.vue';
import { oggiDiRoma } from '@/lib/giorno';

interface Capitolo { id: number; nome: string; parent_nome: string | null; label: string; gestione_id?: number | null }
interface Cassa { id: number; nome: string; tipo: string | null }
interface Gestione { id: number; nome: string; tipo: string; esercizio_ids: number[] }
interface Esercizio { id: number; nome: string }
interface FornitoreOpt { id: number; ragione_sociale: string; soggetto_ritenuta: boolean }

const props = defineProps<{
    condominio: any;
    condomini: any[];
    esercizi: Esercizio[];
    gestioni: Gestione[];
    capitoli: Capitolo[];
    casse: Cassa[];
    fornitori: FornitoreOpt[];
    prossimo_protocollo: string;
    /** Il modulo aperto già compilato da un'altra pagina (le spese della banca dal controllo della banca): l'amministratore lo rilegge e salva lui. */
    precompilata?: { cassa_id: number | null; esercizio_id: number | null; conto_id: number | null; data_operazione: string | null; importo: string | null; causale: string | null } | null;
}>();
const pre = props.precompilata ?? null;

const { generateRoute, generatePath } = usePermission();
const { euro } = useCurrencyFormatter({ fromCents: false });

const breadcrumbs = computed<Breadcrumb[]>(() => [
    { title: 'Gestionale', href: generatePath('gestionale/:condominio', { condominio: props.condominio.id }) },
    { title: 'Fatture e Uscite', href: generatePath('gestionale/:condominio/fatture', { condominio: props.condominio.id }) },
    { title: 'Regolazione immediata' },
]);

const pageGuides = [
    {
        title: 'Quando usarla',
        description: 'Per i fatti che nascono e si estinguono nello stesso momento: imposte di bollo, commissioni bancarie, addebiti automatici, piccole spese. Una sola scrittura, nessun fornitore fittizio.',
        icon: Zap,
        colorVariant: 'amber' as const,
    },
    {
        title: 'Quando NON usarla',
        description: 'Se il fornitore è soggetto a ritenuta d\'acconto, se il debito va tracciato nel tempo o se serve lo scadenziario: in quei casi registra una fattura passiva.',
        icon: FileText,
        colorVariant: 'blue' as const,
    },
    {
        title: 'Effetto contabile',
        description: 'DARE sulla voce, AVERE sulla cassa. La spesa entra nel consuntivo della voce e nel riparto della sua gestione. A differenza della fattura: niente avviso di sforo, e non si addebita a una sola unità.',
        icon: Landmark,
        colorVariant: 'emerald' as const,
    },
];

// Oggi nel calendario di chi usa la pagina, non il giorno di Greenwich (1.12.0-beta.3): alle 00:30 del 01/01 era ancora il 31/12.
const oggi = oggiDiRoma();

interface FormRegolazioneImmediata {
    esercizio_id: number | null;
    gestione_id: number | null;
    conto_id: number | null;
    cassa_id: number | null;
    fornitore_id: number | null;
    data_operazione: string;
    causale: string;
    importo: number;
    /** La data fuori dal periodo della gestione, confermata da chi registra dopo l'avviso del server. */
    conferma_avviso_data: boolean;
    /** La chiave del modulo: lo stesso invio due volte (un doppio clic, la rete che ritenta) fa una registrazione sola. */
    idempotency_key: string;
    regolazione_non_ammessa?: string;
    avviso_data?: string;
}

// NB: il campo NON può chiamarsi `data` — useForm di Inertia espone già un metodo
// form.data(), la collisione impedisce al v-model di legarsi e il campo resta vuoto.
const form = useForm<FormRegolazioneImmediata>({
    esercizio_id: pre?.esercizio_id ?? (props.esercizi.length === 1 ? props.esercizi[0].id : null),
    gestione_id: null,
    conto_id: pre?.conto_id ?? null,
    cassa_id: pre?.cassa_id ?? (props.casse.length === 1 ? props.casse[0].id : null),
    fornitore_id: null,
    data_operazione: pre?.data_operazione ?? oggi,
    causale: pre?.causale ?? '',
    importo: pre?.importo ? Number(pre.importo) : 0,
    conferma_avviso_data: false,
    idempotency_key: crypto.randomUUID(),
});

// Le gestioni disponibili dipendono dall'esercizio scelto (stessa regola del form fattura).
const gestioniDisponibili = computed(() =>
    form.esercizio_id
        ? props.gestioni.filter(g => g.esercizio_ids.includes(Number(form.esercizio_id)))
        : props.gestioni
);

// `immediate` è necessario: con un solo esercizio il valore è già impostato all'avvio,
// quindi senza esecuzione immediata la gestione unica non verrebbe mai preselezionata.
watch(() => form.esercizio_id, () => {
    if (form.gestione_id && !gestioniDisponibili.value.some(g => g.id === form.gestione_id)) {
        form.gestione_id = null;
    }
    if (!form.gestione_id && gestioniDisponibili.value.length === 1) {
        form.gestione_id = gestioniDisponibili.value[0].id;
    }
}, { immediate: true });

// Le voci della gestione scelta: una spesa del riscaldamento non si registra nella gestione ordinaria (il server la rifiuta sul campo della voce).
const capitoliDisponibili = computed(() =>
    form.gestione_id
        ? props.capitoli.filter(c => c.gestione_id == null || c.gestione_id === Number(form.gestione_id))
        : props.capitoli
);

watch(() => form.gestione_id, () => {
    if (form.conto_id && !capitoliDisponibili.value.some(c => c.id === form.conto_id)) {
        form.conto_id = null;
    }
});

// Una voce scelta prima della gestione (il modulo precompilato) porta con sé la sua gestione, se è dell'esercizio.
watch(() => form.conto_id, (id) => {
    const voce = props.capitoli.find(c => c.id === id);
    if (!form.gestione_id && voce?.gestione_id && gestioniDisponibili.value.some(g => g.id === voce.gestione_id)) {
        form.gestione_id = voce.gestione_id;
    }
}, { immediate: true });

// La conferma della data vale per la data, la gestione e l'esercizio per cui è stata data: se cambiano, l'avviso si rilegge.
watch(() => [form.data_operazione, form.gestione_id, form.esercizio_id], () => {
    form.conferma_avviso_data = false;
    form.clearErrors('avviso_data');
});

const confermaData = () => {
    form.conferma_avviso_data = true;
    submit(false);
};

const capitoloSelezionato = computed(() => props.capitoli.find(c => c.id === form.conto_id) ?? null);
const cassaSelezionata = computed(() => props.casse.find(c => c.id === form.cassa_id) ?? null);
const fornitoreSelezionato = computed(() => props.fornitori.find(f => f.id === form.fornitore_id) ?? null);

// Guard rail §6 anticipato in UI: lo stesso controllo esiste nell'Action, ma
// scoprirlo dopo il submit sarebbe una perdita di tempo per l'amministratore.
const bloccoRitenuta = computed(() => fornitoreSelezionato.value?.soggetto_ritenuta === true);

/** Il formato italiano del campo «Importo», come nelle altre pagine: senza, valgono quelli della libreria e 1.234,50 si legge «1,234.50» (Coda 1384). */
const moneyOptions = { prefix: '€ ', suffix: '', thousands: '.', decimal: ',', precision: 2, allowBlank: false, masked: false };
const importoValido = computed(() => Number(form.importo) > 0);

const puoRegistrare = computed(() =>
    !bloccoRitenuta.value &&
    importoValido.value &&
    !!form.esercizio_id && !!form.gestione_id && !!form.conto_id && !!form.cassa_id &&
    form.causale.trim().length >= 3
);

const page = usePage<{ flash: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash.message);
const showGuideCompleta = ref(false);

/**
 * creaAltro: dopo il salvataggio si torna qui, al modulo vuoto — per chi ha
 * una pila di scontrini e commissioni da registrare in fila.
 */
const submit = (creaAltro = false) => {
    if (!puoRegistrare.value) return;
    form.transform((data) => ({ ...data, crea_altro: creaAltro }))
        .post(route(generateRoute('gestionale.regolazioni-immediate.store'), { condominio: props.condominio.id }), {
            preserveScroll: !creaAltro,
            // Tornando allo stesso componente, Inertia riusa l'istanza e il form
            // resterebbe pieno dei valori appena registrati: un click distratto
            // produrrebbe un doppione identico. Il modulo riparte pulito.
            onSuccess: () => {
                // Il modulo svuotato è una regolazione nuova: una chiave nuova (con la stessa, il server renderebbe quella appena scritta).
                if (creaAltro) {
                    form.reset();
                    form.idempotency_key = crypto.randomUUID();
                }
            },
            onFinish: () => {
                form.conferma_avviso_data = false;
            },
        });
};

const linkNuovaFattura = computed(() =>
    route(generateRoute('gestionale.fatture.create'), { condominio: props.condominio.id })
);

// La regolazione vive accanto alle fatture: uscendo si torna lì, non ai movimenti rate.
const urlFatture = computed(() =>
    generatePath('gestionale/:condominio/fatture', { condominio: props.condominio.id })
);

const annulla = () => {
    if (form.isDirty && !confirm('Uscire senza registrare? I dati inseriti andranno persi.')) return;
    router.visit(urlFatture.value);
};

// Inserimento da tastiera: la registrazione di un bollo o di una commissione deve
// costare pochi secondi. Il fuoco parte dall'importo (data, esercizio, gestione e
// cassa sono già compilati), TAB scorre i campi in ordine, Esc esce.
onMounted(() => {
    document.getElementById('importo')?.focus();
    window.addEventListener('keydown', onKeydown);
});

onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown));

function onKeydown(e: KeyboardEvent) {
    if (e.key === 'Escape') {
        e.preventDefault();
        annulla();
    }
}
</script>

<template>
    <Head title="Registrazione a regolazione immediata" />

    <GestionaleLayout>
        <div class="px-6 py-8 space-y-3">
            <PageHeaderGuide
                page-title="Registrazione a regolazione immediata"
                page-subtitle="Prima nota diretta: costo → banca in un'unica scrittura, senza aprire una partita fornitore."
                :guides="pageGuides"
                :breadcrumbs="breadcrumbs"
                :video-url="null"
                :condominio="props.condominio"
                :condomini="props.condomini"
                :back-url="generatePath('gestionale/:condominio/fatture', { condominio: props.condominio.id })"
                back-text="Indietro"
            >
                <template #actions>
                    <PulsanteGuida testo="Guida completa" @click="showGuideCompleta = true" />
                </template>
            </PageHeaderGuide>

            <div v-if="flashMessage" class="mb-6">
                <Alert :message="flashMessage.message" :type="flashMessage.type" />
            </div>

            <div v-if="form.errors.regolazione_non_ammessa"
                 class="flex items-start gap-3 rounded-xl border border-rose-200 bg-rose-50 p-4 text-rose-900 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-100">
                <AlertTriangle class="mt-0.5 h-5 w-5 shrink-0" />
                <div class="space-y-2">
                    <p class="font-semibold">Operazione non ammessa</p>
                    <p class="text-sm">{{ form.errors.regolazione_non_ammessa }}</p>
                    <Button as-child size="sm" variant="outline">
                        <a :href="linkNuovaFattura">Registra una fattura passiva <ArrowRight class="ml-1 h-4 w-4" /></a>
                    </Button>
                </div>
            </div>

            <div class="grid gap-4 lg:grid-cols-3">
                <!-- ── Form ─────────────────────────────────────────────── -->
                <div class="lg:col-span-2 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-950">
                    <form class="space-y-5" @submit.prevent="submit(false)">
                        <!-- Prima cosa visibile aprendo il form: chi registra una pila di
                             documenti lo annota subito sul cartaceo. Non è un campo — è
                             assegnato dal sistema, mai digitabile — resta previsto fino al
                             salvataggio (v. title). Stesso stile "campo disabilitato" già
                             usato sotto per Esercizio a scelta singola. -->
                        <!-- Stessa griglia a due colonne dei campi sotto, così il campo ha
                             la larghezza di "Esercizio" invece di occupare tutta la riga. -->
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div class="space-y-1.5">
                                <Label for="protocollo_previsto">Protocollo previsto</Label>
                                <div id="protocollo_previsto"
                                     class="flex h-9 items-center rounded-md border border-slate-200 bg-slate-50 px-3 text-sm text-slate-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300"
                                     title="Numero previsto: diventa definitivo al salvataggio">
                                    {{ props.prossimo_protocollo }}
                                </div>
                            </div>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <!-- Con un solo esercizio aperto (il caso normale) la scelta non esiste:
                                 il campo diventa una constatazione, non un menu. I chiusi non arrivano
                                 mai qui: il controller lista solo gli aperti e la validazione li esige. -->
                            <div class="space-y-1.5">
                                <Label for="esercizio">Esercizio *</Label>
                                <div v-if="props.esercizi.length === 1"
                                     class="flex h-9 items-center rounded-md border border-slate-200 bg-slate-50 px-3 text-sm text-slate-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300">
                                    {{ props.esercizi[0].nome }}
                                </div>
                                <vSelect
                                    v-else
                                    id="esercizio"
                                    :clearable="false"
                                    v-model="form.esercizio_id"
                                    :options="props.esercizi"
                                    :reduce="(e: Esercizio) => e.id"
                                    label="nome"
                                    placeholder="Seleziona l'esercizio"
                                />
                                <InputError :message="form.errors.esercizio_id" />
                            </div>

                            <div class="space-y-1.5">
                                <Label for="gestione">Gestione *</Label>
                                <vSelect
                                    id="gestione"
                                    :clearable="false"
                                    v-model="form.gestione_id"
                                    :options="gestioniDisponibili"
                                    :reduce="(g: Gestione) => g.id"
                                    label="nome"
                                    :disabled="!form.esercizio_id"
                                    placeholder="Seleziona la gestione"
                                />
                                <InputError :message="form.errors.gestione_id" />
                            </div>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div class="space-y-1.5">
                                <Label for="data_operazione">Data operazione *</Label>
                                <Input id="data_operazione" v-model="form.data_operazione" type="date" :max="oggi" />
                                <InputError :message="form.errors.data_operazione" />
                            </div>
                            <!-- Il rifiuto «apri il 2027» (decisione 1125): la data oltre la fine dell'esercizio in corso. Il riquadro comune, con il pulsante. -->
                            <RifiutoEsercizioDaAprire class="sm:col-span-2" :errore="fraseDaAprire(form.errors)" :condominio-id="props.condominio.id" />

                            <div class="space-y-1.5">
                                <Label for="importo">Importo *</Label>
                                <MoneyInput id="importo" v-model="form.importo" :money-options="moneyOptions" class="h-9 py-1" />
                                <InputError :message="form.errors.importo" />
                            </div>
                        </div>

                        <div class="space-y-1.5">
                            <Label for="causale">Causale *</Label>
                            <Input id="causale" v-model="form.causale" placeholder="Es. Imposta di bollo su estratto conto" maxlength="255" />
                            <p class="text-xs text-slate-500">È ciò che rende leggibile il libro giornale: scrivila come la leggeresti in assemblea.</p>
                            <InputError :message="form.errors.causale" />
                        </div>

                        <div class="space-y-1.5">
                            <Label for="capitolo">Capitolo di spesa (DARE) *</Label>
                            <vSelect
                                id="capitolo"
                                :clearable="false"
                                v-model="form.conto_id"
                                :options="capitoliDisponibili"
                                :reduce="(c: Capitolo) => c.id"
                                label="label"
                                placeholder="Su quale voce di spesa va imputato il costo?"
                            />
                            <InputError :message="form.errors.conto_id" />
                        </div>

                        <div class="space-y-1.5">
                            <Label for="cassa">Cassa / banca (AVERE) *</Label>
                            <vSelect
                                id="cassa"
                                :clearable="false"
                                v-model="form.cassa_id"
                                :options="props.casse"
                                :reduce="(c: Cassa) => c.id"
                                label="nome"
                                placeholder="Da dove escono i soldi?"
                            />
                            <InputError :message="form.errors.cassa_id" />
                        </div>

                        <div class="space-y-1.5">
                            <Label for="fornitore">Fornitore <span class="font-normal text-slate-500">(facoltativo)</span></Label>
                            <vSelect
                                id="fornitore"
                                v-model="form.fornitore_id"
                                :options="props.fornitori"
                                :reduce="(f: FornitoreOpt) => f.id"
                                label="ragione_sociale"
                                placeholder="Facoltativo: il registro di contabilità lo nomina"
                            />
                            <p class="text-xs text-slate-500">
                                Resta scritto sulla registrazione. Non apre alcuna partita: non movimenta i debiti verso fornitori e non genera scadenze.
                            </p>
                            <InputError :message="form.errors.fornitore_id" />
                        </div>

                        <div v-if="form.errors.avviso_data"
                             data-test="avviso-data"
                             class="flex items-start gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100">
                            <AlertTriangle class="mt-0.5 h-5 w-5 shrink-0" />
                            <div class="space-y-2">
                                <p class="text-sm">{{ form.errors.avviso_data }}</p>
                                <Button type="button" size="sm" variant="outline" :disabled="form.processing" data-test="conferma-data" @click="confermaData">
                                    Confermo la data e registro
                                </Button>
                            </div>
                        </div>

                        <div v-if="bloccoRitenuta"
                             class="flex items-start gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100">
                            <AlertTriangle class="mt-0.5 h-5 w-5 shrink-0" />
                            <div class="space-y-2">
                                <p class="text-sm font-semibold">
                                    «{{ fornitoreSelezionato?.ragione_sociale }}» è soggetto a ritenuta d'acconto
                                </p>
                                <p class="text-sm">
                                    Il corrispettivo va spezzato tra il netto dovuto al fornitore e la ritenuta da versare
                                    all'Erario: serve una fattura, non una regolazione immediata.
                                </p>
                                <Button as-child size="sm" variant="outline">
                                    <a :href="linkNuovaFattura">Registra una fattura passiva <ArrowRight class="ml-1 h-4 w-4" /></a>
                                </Button>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-3 pt-2">
                            <Button type="submit"
                                :disabled="!puoRegistrare || form.processing"
                                class="bg-slate-900 hover:bg-slate-800 text-white dark:bg-slate-100 dark:hover:bg-slate-200 dark:text-slate-900">
                                {{ form.processing ? 'Registrazione…' : 'Registra movimento' }}
                            </Button>
                            <Button type="button" variant="outline"
                                :disabled="!puoRegistrare || form.processing"
                                @click="submit(true)">
                                Registra e nuova
                            </Button>
                            <Button type="button" variant="outline" @click="annulla">Annulla</Button>
                            <span class="ml-auto text-xs text-slate-400">
                                <kbd class="rounded border px-1">Tab</kbd> campo successivo ·
                                <kbd class="rounded border px-1">Invio</kbd> registra ·
                                <kbd class="rounded border px-1">Esc</kbd> esci
                            </span>
                        </div>
                    </form>
                </div>

                <!-- ── Anteprima della scrittura: la pagina di giornale ───── -->
                <div class="relative overflow-hidden rounded-2xl border border-slate-800 bg-gradient-to-b from-slate-900 to-slate-950 p-6 text-slate-100 shadow-lg">

                    <div class="mb-5 flex items-center gap-2">
                        <span class="text-xs font-semibold uppercase tracking-wide">Anteprima scrittura</span>
                    </div>

                    <div class="space-y-2.5">
                        <div class="rounded-lg border-l-2 border-emerald-400/80 bg-white/[0.04] px-4 py-3">
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-[10px] font-black uppercase tracking-widest text-emerald-300">Dare</span>
                                <span class="shrink-0 text-base font-semibold tabular-nums" :class="importoValido ? 'text-white' : 'text-slate-500'">
                                    {{ importoValido ? euro(form.importo) : '—' }}
                                </span>
                            </div>
                            <p class="mt-1 truncate text-sm" :class="capitoloSelezionato ? 'text-slate-200' : 'text-slate-500 italic'">
                                {{ capitoloSelezionato?.label ?? 'Capitolo di spesa da selezionare' }}
                            </p>
                        </div>

                        <div class="rounded-lg border-l-2 border-rose-400/80 bg-white/[0.04] px-4 py-3">
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-[10px] font-black uppercase tracking-widest text-rose-300">Avere</span>
                                <span class="shrink-0 text-base font-semibold tabular-nums" :class="importoValido ? 'text-white' : 'text-slate-500'">
                                    {{ importoValido ? euro(form.importo) : '—' }}
                                </span>
                            </div>
                            <p class="mt-1 truncate text-sm" :class="cassaSelezionata ? 'text-slate-200' : 'text-slate-500 italic'">
                                {{ cassaSelezionata?.nome ?? 'Cassa da selezionare' }}
                            </p>
                        </div>
                    </div>

                    <!-- Il sigillo della partita doppia: si accende quando la scrittura è completa. -->
                    <div class="mt-4 flex items-center justify-between border-t border-dashed border-slate-700 pt-3">
                        <span class="text-[10px] font-bold uppercase tracking-widest text-slate-500">Quadratura</span>
                        <span v-if="puoRegistrare" class="flex items-center gap-1.5 text-xs font-bold text-emerald-300">
                            <span class="flex h-4 w-4 items-center justify-center rounded-full bg-emerald-500/20 text-[10px]">✓</span>
                            Dare = Avere
                        </span>
                        <span v-else class="text-xs text-slate-500">in attesa dei dati…</span>
                    </div>

                    <p class="mt-3 min-h-[2rem] text-xs leading-relaxed text-slate-400">
                        <template v-if="form.causale">«&nbsp;{{ form.causale }}&nbsp;»</template>
                        <template v-else>La causale comparirà qui e nel libro giornale.</template>
                    </p>

                    <div class="mt-4 flex items-start gap-2 rounded-lg bg-slate-800/60 p-3 text-xs text-slate-300">
                        <Info class="mt-0.5 h-3.5 w-3.5 shrink-0" />
                        <span>
                            Nessuna fattura, nessuno stato di pagamento, nessuna scadenza.
                            Un solo movimento a protocollo <span class="font-semibold">RIM</span>.
                        </span>
                    </div>
                </div>
            </div>

        </div>

        <RegolazioneImmediataGuide v-model:open="showGuideCompleta" />
    </GestionaleLayout>
</template>

<style scoped>
/*
 * Uniformità dei campi di QUESTA pagina, chiesta da Vincenzo il 17/08/2026.
 *
 * Sta qui e non in `resources/css/custom.css` di proposito: una correzione globale sul tema è stata
 * scritta e ritirata lo stesso giorno (coda ㊳), perché sistemare un componente dentro pagine che
 * restano sbagliate intorno sposta l'incoerenza invece di toglierla. Qui l'intervento è chiuso
 * dentro una schermata: `scoped` aggiunge l'attributo del componente al selettore, quindi nessuna
 * altra pagina viene toccata.
 */

/* Le tendine misuravano 35px contro i 36 dei campi nativi, con raggio 4px invece di 6. */
:deep(.vs__dropdown-toggle) {
    min-height: 2.25rem;
    border-radius: 0.375rem;
}

:deep(.vs__selected),
:deep(.vs__search) {
    font-size: 0.875rem;
}

/*
 * ⚠️ L'icona del calendario in tema scuro NON è corretta: la disegna il browser
 * (`color-scheme: normal`) per un fondo chiaro, quindi resta scura su scuro. La correzione era
 * stata scritta e poi ripristinata insieme al resto del lavoro sul tema: qui restano solo le
 * dimensioni dei campi.
 */
</style>
