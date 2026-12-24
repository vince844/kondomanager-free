<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La scheda «Impostazioni» del condominio: le scelte che valgono solo per questo condominio, una sezione per argomento. Oggi «Il recupero dei crediti», con
 * due righe con l'interruttore, nella forma delle impostazioni generali (a sinistra il titolo, una frase che si accende, con la «i» e la spiegazione di acceso e
 * spento; a destra l'interruttore): «Una rata nuova non fa tornare indietro» e «Il programma suggerisce la prossima azione». Sotto ogni riga «Adesso: …» dice
 * con un esempio che cosa succede con l'interruttore com'è, e cambia appena lo si muove, prima di salvare; «di serie» compare solo lì. «Salva» manda le due
 * scelte insieme, e si accende quando qualcosa cambia. Chi non modifica il condominio vede gli interruttori, fermi. Il pulsante «Guida» dell'intestazione apre
 * la guida della pagina nel cassetto laterale.
 *
 * La sezione «Le assemblee»: «Una testa sola per chi ha anche una comproprietà», spento di serie (due teste: le comunioni nate da titoli diversi restano
 * distinte anche nell'assemblea; acceso è la scelta del condominio con una regola sua), con la riga
 * «Adesso: …» che il server scrive con un esempio vero del condominio per le due posizioni; ferma mentre un'assemblea è in corso. Ha il suo «Salva», con la
 * sua rotta.
 *
 * La sezione «Il portale dei condòmini» (1505): «I condòmini vedono la loro posizione», spento di serie (nessuna cifra nel portale), con
 * «Adesso: …» che il server scrive con un esempio vero; e «Il conto per i bonifici», il menu con «Nessuno» e i conti delle casse di questo condominio,
 * grigio a interruttore spento. Ha il suo «Salva», con la sua rotta: il server rifiuta un conto che non è di questo condominio. Dalla 1.13.0-beta.6 anche
 * «I condòmini possono usare il loro credito» (1614) e «I condòmini possono segnalare i bonifici» (1615), accesi di serie.
 */
import { computed, ref, watch } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import GestionaleLayout from '@/layouts/GestionaleLayout.vue';
import StrutturaLayout from '@/layouts/gestionale/StrutturaLayout.vue';
import PageHeaderGuide from '@/components/PageHeaderGuide.vue';
import Alert from '@/components/Alert.vue';
import MenuFiltroSelect from '@/components/MenuFiltroSelect.vue';
import ImpostazioniCondominioGuide from '@/components/guides/ImpostazioniCondominioGuide.vue';
import { Button } from '@/components/ui/button';
import { Switch } from '@/components/ui/switch';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { usePermission } from '@/composables/permissions';
import { useGiroFlash } from '@/composables/useGiroFlash';
import { Building2, Info, Lightbulb, Loader2, Settings2 } from 'lucide-vue-next';
import type { Building } from '@/types/buildings';
import type { Flash } from '@/types/flash';

interface Impostazioni { recupero_salita: 'avanti' | 'ricomincia'; recupero_suggerisce_azione: boolean }
/** Le teste nel caso misto: la scelta, il perché è ferma, la riga «Adesso» per le due posizioni. */
interface Assemblee { teste: 'una_testa' | 'due_teste'; ferma: string | null; adesso: { una_testa: string; due_teste: string } }
/**
 * Una gestione di «Le gestioni che si pagano a parte» (1.13.0-beta.6, Coda 1054): spenta, entra nella cifra unica del palazzo; accesa, ha una
 * cifra e un bonifico suoi, sul suo conto (`null`: il conto del palazzo).
 */
interface GestioneDelPortale { id: number; nome: string; a_parte: boolean; conto_corrente_id: number | null }
/** Il portale dei condòmini: l'interruttore, il conto scelto, i conti delle casse del condominio, la riga «Adesso» per le due posizioni. */
interface Portale {
    mostra_situazione: boolean; conto_corrente_id: number | null; conti: { value: string; label: string }[]; adesso: { spento: string; acceso: string };
    /** Le gestioni dell'esercizio in corso e quelle già a parte. Opzionale per i dati di prima. */
    gestioni?: GestioneDelPortale[];
    /** I conti per una gestione a parte: solo le casse bancarie attive con un IBAN. Senza, i conti di sopra (i dati di prima). */
    conti_a_parte?: { value: string; label: string }[];
    /** «I condòmini possono usare il loro credito» (1614), acceso di serie. Opzionale per i dati di prima. */
    usa_credito?: boolean;
    /** «I condòmini possono segnalare i bonifici» (1615), acceso di serie. Opzionale per i dati di prima. */
    segnalazioni?: boolean;
}

const props = defineProps<{
    condominio: Building; condomini: Building[]; esercizio: any;
    impostazioni: Impostazioni;
    /** La riga delle impostazioni, per la «Storia» (1.12.0-beta.13): vuota finché non sono state salvate la prima volta. */
    impostazioni_id?: number | null;
    /** Chi modifica il condominio salva; gli altri vedono. */
    puo_modificare: boolean;
    /** La sezione «Le assemblee». */
    assemblee?: Assemblee;
    /** La sezione «Il portale dei condòmini». */
    portale?: Portale;
}>();

const { generateRoute, generatePath } = usePermission();
const page = usePage<{ flash?: { message?: Flash }; errors?: Record<string, string> }>();
const flashMessage = computed(() => page.props.flash?.message);
const giroFlash = useGiroFlash();
const errori = computed(() => Object.values(page.props.errors ?? {}).filter((m) => typeof m === 'string'));

const scelte = ref<Impostazioni>({ ...props.impostazioni });
const cambiate = computed(() => scelte.value.recupero_salita !== props.impostazioni.recupero_salita
    || scelte.value.recupero_suggerisce_azione !== props.impostazioni.recupero_suggerisce_azione);
const inCorso = ref(false);

/** Gli interruttori della sezione, accesi di serie: la salita va avanti, e il programma suggerisce la prossima azione. */
const salitaAvanti = computed({
    get: () => scelte.value.recupero_salita === 'avanti',
    set: (acceso: boolean) => { if (props.puo_modificare) scelte.value.recupero_salita = acceso ? 'avanti' : 'ricomincia'; },
});
const suggerisce = computed({
    get: () => scelte.value.recupero_suggerisce_azione,
    set: (acceso: boolean) => { if (props.puo_modificare) scelte.value.recupero_suggerisce_azione = acceso; },
});

/** Le due righe: il titolo che si accende, l'esempio della «i», la spiegazione di acceso e spento, e la riga «Adesso» per ognuna delle due posizioni. */
const RIGHE = [
    {
        chiave: 'salita' as const,
        titolo: 'Una rata nuova non fa tornare indietro',
        esempio: 'Per esempio: a ottobre hai mandato un sollecito per le rate fino a settembre, il termine è passato, e a novembre scade una rata nuova.',
        spiegazione: 'Acceso: dopo una lettera le rate che scadono dopo non fanno tornare indietro la prossima azione; dopo il sollecito la diffida, dopo la diffida il fascicolo per il legale. Spento: per le rate scadute dopo la lettera il programma suggerisce di nuovo la stessa lettera.',
        acceso: 'Adesso: con un sollecito di ottobre, il termine passato e una rata nuova a novembre, il programma suggerisce «Manda la diffida», che chiede anche la rata nuova.',
        spento: 'Adesso: con un sollecito di ottobre, il termine passato e una rata nuova a novembre, il programma suggerisce «Manda un sollecito» per la rata nuova.',
    },
    {
        chiave: 'azione' as const,
        titolo: 'Il programma suggerisce la prossima azione',
        esempio: 'Per esempio: nel riquadro «Sei mesi per agire» della dashboard del condominio, accanto a ogni persona con rate scadute.',
        spiegazione: 'Acceso: ogni persona ha un pulsante con l\'azione suggerita, e le altre nel menu accanto. Spento: ogni persona ha «Scegli l\'azione», con tutte le azioni e nessuna evidenziata.',
        acceso: 'Adesso: per Rossi, con il sollecito spedito e il termine passato, c\'è il pulsante «Manda la diffida», con la freccia per le altre azioni.',
        spento: 'Adesso: per Rossi c\'è «Scegli l\'azione», con tutte le azioni possibili e nessuna evidenziata.',
    },
];

const acceso = (chiave: 'salita' | 'azione') => (chiave === 'salita' ? salitaAvanti.value : suggerisce.value);
/** «Adesso: …» con l'interruttore com'è; acceso è la scelta di serie, e lo dice. */
const adesso = (r: (typeof RIGHE)[number]) => (acceso(r.chiave) ? `${r.acceso} Di serie.` : r.spento);

function salva() {
    if (!cambiate.value || inCorso.value) return;
    inCorso.value = true;
    router.post(route(generateRoute('gestionale.impostazioni.update'), { condominio: props.condominio.id }), { ...scelte.value }, {
        preserveScroll: true,
        onFinish: () => { inCorso.value = false; },
    });
}

// Le assemblee: una testa o due teste nel caso misto, la scelta del condominio.
const unaTesta = ref(props.assemblee?.teste === 'una_testa');
const testeCambiate = computed(() => props.assemblee !== undefined && unaTesta.value !== (props.assemblee.teste === 'una_testa'));
const testeFerme = computed(() => !props.puo_modificare || !!props.assemblee?.ferma);
const testeInCorso = ref(false);
const ESEMPIO_TESTE = 'Per esempio: Moretti Franco ha l\'Int. 11 da solo e l\'Int. 10 a metà con Moretti Elisa. Due teste, di serie: Franco per l\'Int. 11, e l\'Int. 10 a parte; una testa: contano una volta, con le due unità.';
const adessoDelleTeste = computed(() => (!props.assemblee ? '' : unaTesta.value ? props.assemblee.adesso.una_testa : `${props.assemblee.adesso.due_teste} Di serie.`));
function salvaLeTeste() {
    if (!testeCambiate.value || testeInCorso.value || testeFerme.value) return;
    testeInCorso.value = true;
    router.patch(route(generateRoute('gestionale.assemblee.teste'), { condominio: props.condominio.id }), { assemblee_teste: unaTesta.value ? 'una_testa' : 'due_teste' }, {
        preserveScroll: true,
        onFinish: () => { testeInCorso.value = false; },
    });
}

// Il portale dei condòmini: l'interruttore delle cifre e il conto per i bonifici, la scelta del condominio.
const NESSUN_CONTO = 'nessuno';
const portaleAcceso = ref(props.portale?.mostra_situazione ?? false);
const contoScelto = ref<string | null>(props.portale?.conto_corrente_id != null ? String(props.portale.conto_corrente_id) : NESSUN_CONTO);
const opzioniDeiConti = computed(() => [{ value: NESSUN_CONTO, label: 'Nessuno (il portale non mostra l\'IBAN)' }, ...(props.portale?.conti ?? [])]);
const contoDaSalvare = computed(() => (contoScelto.value === null || contoScelto.value === NESSUN_CONTO ? null : Number(contoScelto.value)));
// «Le gestioni che si pagano a parte»: una riga per gestione, con l'interruttore e il conto. Il conto della gestione si sceglie solo se è a parte;
// spenta, il menu dice «Il conto del palazzo» ed è fermo.
const CONTO_DEL_PALAZZO = 'palazzo';
const opzioniDelContoDellaGestione = computed(() => [{ value: CONTO_DEL_PALAZZO, label: 'Il conto del palazzo' }, ...(props.portale?.conti_a_parte ?? props.portale?.conti ?? [])]);
const gestioniScelte = ref((props.portale?.gestioni ?? []).map((g) => ({
    id: g.id, nome: g.nome, a_parte: g.a_parte, conto: g.a_parte && g.conto_corrente_id != null ? String(g.conto_corrente_id) : CONTO_DEL_PALAZZO,
})));
// Spenta, la gestione torna al conto del palazzo: il menu lo dice, e non resta un conto scelto che non vale.
watch(() => gestioniScelte.value.map((g) => g.a_parte), () => {
    for (const g of gestioniScelte.value) if (!g.a_parte) g.conto = CONTO_DEL_PALAZZO;
});
const gestioniDaSalvare = computed(() => gestioniScelte.value.map((g) => ({
    id: g.id, a_parte: g.a_parte, conto_corrente_id: g.a_parte && g.conto !== CONTO_DEL_PALAZZO && g.conto !== null ? Number(g.conto) : null,
})));
const gestioniCambiate = computed(() => gestioniDaSalvare.value.some((g, i) => {
    const prima = props.portale?.gestioni?.[i];
    return prima !== undefined && (g.a_parte !== prima.a_parte || g.conto_corrente_id !== (prima.a_parte ? prima.conto_corrente_id : null));
}));
// Il credito e le segnalazioni dal portale (1614 e 1615): accesi di serie, come il portale di prima.
const usaCredito = ref(props.portale?.usa_credito ?? true);
const segnalazioni = ref(props.portale?.segnalazioni ?? true);
const ESEMPIO_CREDITO = 'Per esempio: Anna ha € 150,00 di credito sull\'ordinaria e la rata 1 da € 100,00. Acceso, legge «Coperta dal tuo credito» e la compensi tu; se hai già chiesto anche la rata 2 di marzo, da € 100,00, il credito non basta per tutte e due e ti chiede di usarlo per la rata 1. Spento, vede € 100,00 da versare e il credito a parte.';
const ESEMPIO_SEGNALAZIONI = 'Per esempio: uno studio che registra gli incassi dall\'estratto conto e non vuole i compiti «Verifica incasso» lo spegne: i condòmini vedono cifre, IBAN e causale, ma non segnalano.';
const portaleCambiato = computed(() => props.portale !== undefined
    && (portaleAcceso.value !== props.portale.mostra_situazione || contoDaSalvare.value !== props.portale.conto_corrente_id || gestioniCambiate.value
        || usaCredito.value !== (props.portale.usa_credito ?? true) || segnalazioni.value !== (props.portale.segnalazioni ?? true)));
const erroreDelleGestioni = computed(() => {
    const errori = page.props.errors ?? {};
    const chiave = Object.keys(errori).find((k) => k.startsWith('gestioni'));
    return chiave ? errori[chiave] : null;
});
const portaleInCorso = ref(false);
const ESEMPIO_PORTALE = 'Per esempio: con l\'interruttore acceso un condòmino apre «La mia posizione» e vede le sue rate, i suoi versamenti e il suo estratto conto in PDF.';
const adessoDelPortale = computed(() => (!props.portale ? '' : portaleAcceso.value ? props.portale.adesso.acceso : props.portale.adesso.spento));
const erroreDelConto = computed(() => page.props.errors?.portale_conto_corrente_id ?? null);
function salvaIlPortale() {
    if (!portaleCambiato.value || portaleInCorso.value || !props.puo_modificare) return;
    portaleInCorso.value = true;
    router.patch(route(generateRoute('gestionale.impostazioni.portale'), { condominio: props.condominio.id }), {
        portale_mostra_situazione: portaleAcceso.value,
        portale_conto_corrente_id: contoDaSalvare.value,
        portale_usa_credito: usaCredito.value,
        portale_segnalazioni: segnalazioni.value,
        // Le gestioni solo se la pagina le ha: chi non le manda non le cambia.
        ...(gestioniScelte.value.length > 0 ? { gestioni: gestioniDaSalvare.value } : {}),
    }, {
        preserveScroll: true,
        onFinish: () => { portaleInCorso.value = false; },
    });
}

// La guida che si apre di lato dal pulsante «Guida» dell'intestazione, come nelle altre pagine.
const mostraGuida = ref(false);

const pageGuides = [
    { title: 'Valgono solo qui', description: 'Ogni condominio ha le sue impostazioni: cambiarle qui non tocca gli altri condomini né le impostazioni generali dello studio.', icon: Building2, colorVariant: 'blue' as const },
    { title: 'Suggerimenti, non azioni', description: 'Le scelte cambiano che cosa il programma ti suggerisce nel riquadro «Sei mesi per agire». Nessuna lettera parte da sola: la scelta resta tua.', icon: Lightbulb, colorVariant: 'amber' as const },
    { title: 'Di serie', description: 'Senza toccare niente sono accesi «Una rata nuova non fa tornare indietro», «Il programma suggerisce la prossima azione» e, per il portale, «I condòmini possono usare il loro credito» e «I condòmini possono segnalare i bonifici». Li cambi quando vuoi, con «Salva».', icon: Settings2, colorVariant: 'emerald' as const },
];

const breadcrumbs = computed(() => [
    { title: 'Gestionale', href: generatePath('gestionale/:condominio', { condominio: props.condominio.id }) },
    { title: 'Struttura', href: generatePath('gestionale/:condominio/struttura', { condominio: props.condominio.id }) },
    { title: 'Impostazioni' },
]);

</script>

<template>
    <Head title="Impostazioni del condominio" />
    <GestionaleLayout>
        <div class="px-6 py-8 space-y-4">
            <PageHeaderGuide
                :storia="props.impostazioni_id ? { tipo: 'impostazioni_condominio', id: props.impostazioni_id } : null"
                page-title="Impostazioni del condominio"
                page-subtitle="Le scelte che valgono solo per questo condominio: che cosa il programma ti suggerisce, e che cosa i condòmini vedono nel portale. Da solo non manda niente."
                :guides="pageGuides"
                :breadcrumbs="(breadcrumbs as any)"
                :video-url="null"
                :condominio="props.condominio"
                :condomini="props.condomini"
                has-text-guide
                text-guide-title="Guida"
                @open-text-guide="mostraGuida = true"
            />

            <div class="w-full">
                <StrutturaLayout>
                    <div class="container mx-auto p-0 mt-4 space-y-6">
                        <div v-if="flashMessage"><Alert :key="giroFlash" :message="flashMessage.message" :type="flashMessage.type" /></div>

                        <!-- Il recupero dei crediti -->
                        <section class="bg-white dark:bg-slate-950 border border-slate-200 dark:border-slate-800/80 rounded-xl shadow-sm p-6 lg:p-8 text-sm" data-testid="sezione-recupero">
                            <h3 class="text-base font-bold text-slate-900 dark:text-white">Il recupero dei crediti</h3>
                            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 max-w-3xl" data-testid="descrizione-sezione">
                                Come il programma legge le lettere già mandate e che cosa ti suggerisce per le persone con rate scadute, nel riquadro «Sei mesi per agire»
                                della dashboard del condominio. In tutti e due i modi una rata ancora nella tolleranza del condominio non cambia la prossima azione.
                            </p>

                            <div class="mt-6 space-y-4">
                                <div v-for="r in RIGHE" :key="r.chiave">
                                    <!-- Come le righe delle impostazioni generali: a sinistra il titolo e la spiegazione, a destra l'interruttore. -->
                                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border rounded-lg p-4 dark:border-slate-800" data-testid="riga-interruttore">
                                        <div class="flex-1">
                                            <div class="flex items-center gap-1.5 mb-1">
                                                <label :for="`interruttore-${r.chiave}`" class="block text-sm font-medium leading-none text-slate-900 dark:text-white" data-testid="titolo-scelta">{{ r.titolo }}</label>
                                                <TooltipProvider :delay-duration="200">
                                                    <Tooltip>
                                                        <TooltipTrigger as-child>
                                                            <span tabindex="0" role="img" :aria-label="r.esempio" :data-testid="`info-${r.chiave}`"
                                                                class="inline-flex items-center cursor-help rounded focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-400 text-muted-foreground transition-colors hover:text-foreground">
                                                                <Info class="h-3.5 w-3.5" />
                                                            </span>
                                                        </TooltipTrigger>
                                                        <TooltipContent><p>{{ r.esempio }}</p></TooltipContent>
                                                    </Tooltip>
                                                </TooltipProvider>
                                            </div>
                                            <p class="text-sm text-muted-foreground" data-testid="spiegazione">{{ r.spiegazione }}</p>
                                            <!-- Che cosa succede con l'interruttore com'è: cambia appena lo si muove, prima di salvare. -->
                                            <p class="mt-2 rounded-md bg-slate-50 px-2.5 py-1.5 text-xs leading-snug text-slate-700 dark:bg-slate-800/50 dark:text-slate-300"
                                                data-testid="adesso">{{ adesso(r) }}</p>
                                        </div>
                                        <Switch v-if="r.chiave === 'salita'" :id="`interruttore-${r.chiave}`" v-model="salitaAvanti" :disabled="!puo_modificare" data-testid="interruttore-salita" />
                                        <Switch v-else :id="`interruttore-${r.chiave}`" v-model="suggerisce" :disabled="!puo_modificare" data-testid="interruttore-azione" />
                                    </div>
                                </div>
                            </div>

                            <ul v-if="errori.length" class="mt-4 text-xs text-rose-700 dark:text-rose-300 list-disc pl-4" data-testid="errori">
                                <li v-for="m in errori" :key="m">{{ m }}</li>
                            </ul>

                            <div class="mt-6 flex flex-col gap-2 border-t border-slate-100 pt-4 dark:border-slate-800 sm:flex-row sm:items-center sm:justify-between">
                                <p class="text-xs text-slate-500 dark:text-slate-400">
                                    <template v-if="puo_modificare">Valgono solo per questo condominio, da quando salvi.</template>
                                    <template v-else>Le cambia chi può modificare il condominio.</template>
                                </p>
                                <Button v-if="puo_modificare" size="sm" class="h-9 w-full sm:w-auto" :disabled="!cambiate || inCorso" data-testid="salva" @click="salva">
                                    <Loader2 v-if="inCorso" class="mr-1 h-4 w-4 animate-spin" /> Salva
                                </Button>
                            </div>
                        </section>

                        <!-- Le assemblee: le teste nel caso misto -->
                        <section v-if="assemblee" class="bg-white dark:bg-slate-950 border border-slate-200 dark:border-slate-800/80 rounded-xl shadow-sm p-6 lg:p-8 text-sm" data-testid="sezione-assemblee">
                            <h3 class="text-base font-bold text-slate-900 dark:text-white">Le assemblee</h3>
                            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 max-w-3xl">Come la sala conta le teste di questo condominio. Vale solo qui.</p>
                            <div class="mt-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4 border rounded-lg p-4 dark:border-slate-800" data-testid="riga-teste">
                                <div class="flex-1">
                                    <div class="flex items-center gap-1.5 mb-1">
                                        <label for="interruttore-teste" class="block text-sm font-medium leading-none text-slate-900 dark:text-white" data-testid="titolo-teste">Una testa sola per chi ha anche una comproprietà</label>
                                        <TooltipProvider :delay-duration="200">
                                            <Tooltip>
                                                <TooltipTrigger as-child>
                                                    <span tabindex="0" role="img" :aria-label="ESEMPIO_TESTE" data-testid="info-teste"
                                                        class="inline-flex items-center cursor-help rounded focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-400 text-muted-foreground transition-colors hover:text-foreground">
                                                        <Info class="h-3.5 w-3.5" />
                                                    </span>
                                                </TooltipTrigger>
                                                <TooltipContent><p>{{ ESEMPIO_TESTE }}</p></TooltipContent>
                                            </Tooltip>
                                        </TooltipProvider>
                                    </div>
                                    <p class="text-sm text-muted-foreground">Spento, di serie: due teste, la persona per le sue unità e l'unità in comproprietà a parte. Acceso: una testa.</p>
                                    <p class="mt-2 rounded-md bg-slate-50 px-2.5 py-1.5 text-xs leading-snug text-slate-700 dark:bg-slate-800/50 dark:text-slate-300" data-testid="adesso-teste">{{ adessoDelleTeste }}</p>
                                    <p v-if="assemblee.ferma" class="mt-2 text-xs text-amber-800 dark:text-amber-300" data-testid="ferma-teste">{{ assemblee.ferma }} La sala conta con la regola fermata all'apertura.</p>
                                </div>
                                <Switch id="interruttore-teste" v-model="unaTesta" :disabled="testeFerme" data-testid="interruttore-teste" />
                            </div>
                            <ul class="mt-4 list-disc space-y-0.5 pl-4 text-xs text-slate-600 dark:text-slate-400" data-testid="da-sapere">
                                <li>Le comunioni nate da titoli diversi restano distinte anche nell'assemblea: chi ha un'unità da solo e un'altra in comproprietà conta due volte, una per titolo.</li>
                                <li>Una persona, una testa; un'unità in comproprietà, un rappresentante (art. 67 c. 2 disp. att.).</li>
                                <li>Di serie due teste. Se il regolamento del condominio ha una regola sua, una testa sola, accendi l'interruttore.</li>
                                <li>Il cambio resta nel registro delle modifiche.</li>
                            </ul>
                            <div class="mt-6 flex flex-col gap-2 border-t border-slate-100 pt-4 dark:border-slate-800 sm:flex-row sm:items-center sm:justify-between">
                                <p class="text-xs text-slate-500 dark:text-slate-400">Vale solo per questo condominio, da quando salvi.</p>
                                <Button v-if="puo_modificare" size="sm" class="h-9 w-full sm:w-auto" :disabled="!testeCambiate || testeInCorso || testeFerme" data-testid="salva-teste" @click="salvaLeTeste">
                                    <Loader2 v-if="testeInCorso" class="mr-1 h-4 w-4 animate-spin" /> Salva
                                </Button>
                            </div>
                        </section>

                        <!-- Il portale dei condòmini: le cifre del portale e il conto per i bonifici -->
                        <section v-if="portale" class="bg-white dark:bg-slate-950 border border-slate-200 dark:border-slate-800/80 rounded-xl shadow-sm p-6 lg:p-8 text-sm" data-testid="sezione-portale">
                            <h3 class="text-base font-bold text-slate-900 dark:text-white">Il portale dei condòmini</h3>
                            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 max-w-3xl">Che cosa vedono i condòmini di questo condominio sul portale. Vale solo qui.</p>
                            <div class="mt-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4 border rounded-lg p-4 dark:border-slate-800" data-testid="riga-portale-posizione">
                                <div class="flex-1">
                                    <div class="flex items-center gap-1.5 mb-1">
                                        <label for="interruttore-portale" class="block text-sm font-medium leading-none text-slate-900 dark:text-white" data-testid="titolo-portale">I condòmini vedono la loro posizione</label>
                                        <TooltipProvider :delay-duration="200">
                                            <Tooltip>
                                                <TooltipTrigger as-child>
                                                    <span tabindex="0" role="img" :aria-label="ESEMPIO_PORTALE" data-testid="info-portale"
                                                        class="inline-flex items-center cursor-help rounded focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-400 text-muted-foreground transition-colors hover:text-foreground">
                                                        <Info class="h-3.5 w-3.5" />
                                                    </span>
                                                </TooltipTrigger>
                                                <TooltipContent><p>{{ ESEMPIO_PORTALE }}</p></TooltipContent>
                                            </Tooltip>
                                        </TooltipProvider>
                                    </div>
                                    <p class="text-sm text-muted-foreground">Spento, di serie: nel portale non c'è nessuna cifra. Acceso: ognuno vede le sue rate, i suoi versamenti e il suo estratto conto, e solo i suoi.</p>
                                    <p class="mt-2 rounded-md bg-slate-50 px-2.5 py-1.5 text-xs leading-snug text-slate-700 dark:bg-slate-800/50 dark:text-slate-300" data-testid="adesso-portale">{{ adessoDelPortale }}</p>
                                </div>
                                <Switch id="interruttore-portale" v-model="portaleAcceso" :disabled="!puo_modificare" data-testid="interruttore-portale" />
                            </div>
                            <div class="mt-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4 border rounded-lg p-4 dark:border-slate-800"
                                :class="{ 'opacity-60': !portaleAcceso }" data-testid="riga-portale-conto">
                                <div class="flex-1">
                                    <label for="conto-portale" class="block text-sm font-medium leading-none text-slate-900 dark:text-white mb-1">Il conto per i bonifici</label>
                                    <p class="text-sm text-muted-foreground">Il condòmino lo vede in «Da pagare adesso», da copiare. Non cambia il conto predefinito.</p>
                                    <p v-if="erroreDelConto" class="mt-2 text-xs text-rose-700 dark:text-rose-300" data-testid="errore-conto">{{ erroreDelConto }}</p>
                                </div>
                                <div class="w-full sm:w-96" data-testid="menu-conto">
                                    <MenuFiltroSelect id="conto-portale" v-model="contoScelto" :options="opzioniDeiConti" :searchable="false" :clearable="false"
                                        :disabled="!portaleAcceso || !puo_modificare" aria-label="Il conto per i bonifici" />
                                </div>
                            </div>
                            <!-- Il credito e le segnalazioni dal portale (1.13.0-beta.6, 1614 e 1615) -->
                            <div class="mt-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4 border rounded-lg p-4 dark:border-slate-800"
                                :class="{ 'opacity-60': !portaleAcceso }" data-testid="riga-portale-credito">
                                <div class="flex-1">
                                    <div class="flex items-center gap-1.5 mb-1">
                                        <label for="interruttore-credito" class="block text-sm font-medium leading-none text-slate-900 dark:text-white">I condòmini possono usare il loro credito</label>
                                        <TooltipProvider :delay-duration="200">
                                            <Tooltip>
                                                <TooltipTrigger as-child>
                                                    <span tabindex="0" role="img" :aria-label="ESEMPIO_CREDITO" data-testid="info-credito"
                                                        class="inline-flex items-center cursor-help rounded focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-400 text-muted-foreground transition-colors hover:text-foreground">
                                                        <Info class="h-3.5 w-3.5" />
                                                    </span>
                                                </TooltipTrigger>
                                                <TooltipContent><p>{{ ESEMPIO_CREDITO }}</p></TooltipContent>
                                            </Tooltip>
                                        </TooltipProvider>
                                    </div>
                                    <p class="text-sm text-muted-foreground">Acceso, di serie: la cifra da versare toglie già il credito di ogni gestione e, quando il credito paga tutte le rate da versare adesso, il condòmino ti chiede di usarlo; quando copre tutte le rate già chieste di quella gestione non ti arriva nessuna richiesta, e le compensi tu. Spento: la cifra resta intera e il credito si vede a parte; come usarlo lo decidi tu, secondo quello che decide l'assemblea.</p>
                                </div>
                                <Switch id="interruttore-credito" v-model="usaCredito" :disabled="!portaleAcceso || !puo_modificare" data-testid="interruttore-credito" />
                            </div>
                            <div class="mt-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4 border rounded-lg p-4 dark:border-slate-800"
                                :class="{ 'opacity-60': !portaleAcceso }" data-testid="riga-portale-segnalazioni">
                                <div class="flex-1">
                                    <div class="flex items-center gap-1.5 mb-1">
                                        <label for="interruttore-segnalazioni" class="block text-sm font-medium leading-none text-slate-900 dark:text-white">I condòmini possono segnalare i bonifici</label>
                                        <TooltipProvider :delay-duration="200">
                                            <Tooltip>
                                                <TooltipTrigger as-child>
                                                    <span tabindex="0" role="img" :aria-label="ESEMPIO_SEGNALAZIONI" data-testid="info-segnalazioni"
                                                        class="inline-flex items-center cursor-help rounded focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-400 text-muted-foreground transition-colors hover:text-foreground">
                                                        <Info class="h-3.5 w-3.5" />
                                                    </span>
                                                </TooltipTrigger>
                                                <TooltipContent><p>{{ ESEMPIO_SEGNALAZIONI }}</p></TooltipContent>
                                            </Tooltip>
                                        </TooltipProvider>
                                    </div>
                                    <p class="text-sm text-muted-foreground">Acceso, di serie: il condòmino segnala il bonifico dal portale e in «Da fare» trovi il compito «Verifica incasso». Spento: vede cifre, IBAN e causale da copiare, ma dal portale non parte nessuna richiesta.</p>
                                </div>
                                <Switch id="interruttore-segnalazioni" v-model="segnalazioni" :disabled="!portaleAcceso || !puo_modificare" data-testid="interruttore-segnalazioni" />
                            </div>
                            <!-- Le gestioni che si pagano a parte (1.13.0-beta.6, Coda 1054) -->
                            <div v-if="gestioniScelte.length > 0" class="mt-4 border rounded-lg p-4 dark:border-slate-800" :class="{ 'opacity-60': !portaleAcceso }" data-testid="gestioni-a-parte">
                                <p class="block text-sm font-medium leading-none text-slate-900 dark:text-white mb-1">Le gestioni che si pagano a parte</p>
                                <p class="text-sm text-muted-foreground">Di serie il condòmino versa tutto in un bonifico solo. Una gestione a parte ha una cifra e un bonifico suoi.</p>
                                <p v-if="erroreDelleGestioni" class="mt-2 text-xs text-rose-700 dark:text-rose-300" data-testid="errore-gestioni">{{ erroreDelleGestioni }}</p>
                                <ul class="mt-3 divide-y divide-slate-100 dark:divide-slate-800">
                                    <li v-for="g in gestioniScelte" :key="g.id" class="flex flex-col gap-2 py-2.5 sm:flex-row sm:items-center sm:justify-between" :data-testid="`gestione-a-parte-${g.id}`">
                                        <div class="flex min-w-0 flex-1 items-center gap-3">
                                            <Switch :id="`a-parte-${g.id}`" v-model="g.a_parte" :disabled="!portaleAcceso || !puo_modificare" :aria-label="`${g.nome}: si paga a parte`" :data-testid="`interruttore-a-parte-${g.id}`" />
                                            <label :for="`a-parte-${g.id}`" class="min-w-0 text-sm text-slate-900 dark:text-white">
                                                <span class="block truncate">{{ g.nome }}</span>
                                                <span v-if="g.a_parte" class="block text-xs text-muted-foreground">Si paga a parte</span>
                                            </label>
                                        </div>
                                        <div class="w-full sm:w-96">
                                            <MenuFiltroSelect :id="`conto-a-parte-${g.id}`" v-model="g.conto" :options="opzioniDelContoDellaGestione" :searchable="false" :clearable="false"
                                                :disabled="!g.a_parte || !portaleAcceso || !puo_modificare" :aria-label="`Il conto di ${g.nome}`" />
                                        </div>
                                    </li>
                                </ul>
                            </div>
                            <ul class="mt-4 list-disc space-y-0.5 pl-4 text-xs text-slate-600 dark:text-slate-400" data-testid="da-sapere-portale">
                                <li>Il portale intero si spegne nelle impostazioni generali: questo interruttore vale solo per le cifre di questo condominio.</li>
                                <li>Senza un conto scelto, «Da pagare adesso» non mostra nessun IBAN.</li>
                                <li>Spente le segnalazioni, quelle già in verifica restano: le chiudi come sempre.</li>
                                <li v-if="gestioniScelte.length > 0">Un fondo che sta nello stesso conto non serve segnarlo a parte: il giroconto lo fai dopo l'incasso.</li>
                                <li>Il cambio resta nel registro delle modifiche.</li>
                            </ul>
                            <div class="mt-6 flex flex-col gap-2 border-t border-slate-100 pt-4 dark:border-slate-800 sm:flex-row sm:items-center sm:justify-between">
                                <p class="text-xs text-slate-500 dark:text-slate-400">Vale solo per questo condominio, da quando salvi.</p>
                                <Button v-if="puo_modificare" size="sm" class="h-9 w-full sm:w-auto" :disabled="!portaleCambiato || portaleInCorso" data-testid="salva-portale" @click="salvaIlPortale">
                                    <Loader2 v-if="portaleInCorso" class="mr-1 h-4 w-4 animate-spin" /> Salva
                                </Button>
                            </div>
                        </section>
                    </div>
                </StrutturaLayout>
            </div>
        </div>
        <ImpostazioniCondominioGuide v-model:open="mostraGuida" />
    </GestionaleLayout>
</template>
