<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * S5 — Esito: che cosa è entrato, che cosa resta da controllare, e che cosa conviene fare adesso.
 *
 * - Una riga per parte, con dentro le cose da controllare di quella parte: il conto è quello di «Da controllare» nel condominio, e gli avvisi che
 *   non chiedono niente si leggono a parte, senza contare.
 * - **L'annullamento dice sempre se è possibile e perché.** Un pulsante grigio senza spiegazione genera una email di assistenza.
 */
import { computed, nextTick, ref } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import Alert from '@/components/Alert.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import ImportGuide from '@/components/guides/ImportGuide.vue';
import BarraIcone, { type Azione } from '@/components/import/BarraIcone.vue';
import BarraImportazione from '@/components/import/BarraImportazione.vue';
import CassettoImportazione, { type StatoCassetto } from '@/components/import/CassettoImportazione.vue';
import DentroLEsito from '@/components/import/DentroLEsito.vue';
import StradaImportazione from '@/components/import/StradaImportazione.vue';
import TestaImportazione from '@/components/import/TestaImportazione.vue';
import CardNumeriElenco, { type CardNumero } from '@/components/moderazione/CardNumeriElenco.vue';
import { conCifreDiverse, conti, fatteDopo, RIGHE, sparisce, voce, type Controllo, type FattaDopo, type RigaRapporto, type Saltati } from '@/components/import/esito';
import { PULSANTE_CHIARO, PULSANTE_NERO, RIQUADRO, TESTA_RIQUADRO } from '@/components/impostazioni/caselle/classi';
import type { TonoBadge } from '@/lib/cardElenco';
import { Archive, ArrowRight, Building2, ChevronDown, CircleAlert, CircleCheck, FileDown, ListChecks, Minus, Plus, RotateCcw, Undo2, Upload } from 'lucide-vue-next';
import type { Flash } from '@/types/flash';

const props = defineProps<{
    lotto: {
        uuid: string; stato: string; condominio: string | null;
        /** L'indirizzo di «Riprendi», lo stesso dell'elenco delle importazioni ferme. */
        riprendi: string;
        condominio_id: number | null; url_condominio: string | null;
        url_controlli: string | null; url_rapporto: string | null;
        /** Dove si crea il preventivo che l'importazione non porta. Null se non c'è un esercizio aperto. */
        url_piano_conti: string | null;
        /** Dove si scrivono a mano i saldi lasciati fuori. */
        url_saldi: string | null;
        riferimento: string; completato_at: string | null;
    };
    rapporto: {
        livelli?: RigaRapporto[];
        saldi?: { scarto: string | null; quadra: boolean } | null;
        generato_il?: string;
    };
    saltati: Record<string, Saltati>;
    controlli: Controllo[];
    /**
     * Il verdetto dell'annullamento, calcolato dal server **prima** del clic. `conteggi` è per livello e conta le entità che esistono davvero,
     * non le righe del registro: il registro sopravvive alle entità.
     */
    annullamento: {
        possibile: boolean;
        motivo: string | null;
        aiuto: string | null;
        impedimenti: Record<string, number>;
        conteggi: Record<string, number>;
        condominio: string | null;
        /** Le importazioni fatte dopo nello stesso condominio: spariscono con lui, e la finestra le nomina (decisione 1445 (1)). */
        dopo?: FattaDopo[];
    };
}>();

const mostraGuida = ref(false);

// I messaggi del server: «Questa importazione è già entrata: la trovi qui.» dopo una seconda conferma (`ImportController::confermaUnaVolta()`).
const page = usePage<{ flash: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash?.message);

const num = (n: number, uno: string, piu: string) => `${n} ${n === 1 ? uno : piu}`;

const livelli = computed(() => props.rapporto.livelli ?? []);
const finita = computed(() => props.lotto.stato === 'completato');
// Ci si torna con «Indietro» del browser, dopo aver annullato: il condominio non c'è più, e non c'è niente da riprendere.
const annullata = computed(() => props.lotto.stato === 'annullato');
const sparito = computed(() => !props.lotto.condominio_id && livelli.value.length > 0 && (finita.value || annullata.value));
const titoloDi = (l: RigaRapporto) => RIGHE.find(([k]) => k === l.livello)?.[1] ?? l.etichetta;

// Un livello **saltato** (il file non c'era, o i saldi lasciati fuori per scelta) non è quello a cui l'importazione si è fermata.
const fermata = computed(() => livelli.value.find((l) => !l.riuscito && !l.saltato));

// ── Le cose da controllare: le stesse di «Da controllare» nel condominio, senza quelle già a posto ──
const voci = (stato: Controllo['stato']) => props.controlli.filter((c) => c.stato === stato).map((c) => voce(c, livelli.value.map((l) => l.livello)));
const daControllare = computed(() => voci('aperto'));
const daSapere = computed(() => voci('nota'));

// ── L'elenco ──
interface Riga {
    k: string; titolo: string; stato: StatoCassetto; prima: string; conto: string; badge: string; tono: TonoBadge;
    creati: number; giaPresenti: number; ripetuti: number;
    perche: RigaRapporto['prerequisiti_mancanti']; totale: { scarto: string; quadra: boolean; entrati: boolean } | null;
    controllare: ReturnType<typeof voce>[]; note: ReturnType<typeof voce>[];
}

const NIENTE: Saltati = { gia: 0, ripetuti: 0, fuori: 0 };
/** Nei file non c'era: niente da scrivere, o il file proprio non è stato caricato. */
const vuoto = (l: RigaRapporto) => !l.per_scelta && (l.saltato || (l.riuscito && !l.creati && !l.uniti && !l.saltati));
/** Se però c'è una cosa da controllare (il foglio delle tabelle senza nomi), la riga resta: altrimenti sarebbe contata e non si troverebbe. */
const nonNeiFile = (l: RigaRapporto) => vuoto(l) && !daControllare.value.some((v) => v.riga === l.livello);

const righe = computed<Riga[]>(() => RIGHE.flatMap(([k, titolo]) => {
    const l = livelli.value.find((x) => x.livello === k);
    if (!l || nonNeiFile(l)) return [];

    const s = props.saltati[k] ?? NIENTE;
    const fermo = !l.riuscito && !l.saltato;
    const controllare = daControllare.value.filter((v) => v.riga === k);
    const note = daSapere.value.filter((v) => v.riga === k);
    const perche = l.per_scelta ? l.prerequisiti_mancanti : [];
    const saldi = k === 'saldi' ? props.rapporto.saldi : null;
    // Senza il totale nel file non c'è scarto: allora a dirlo è la cosa da controllare dei saldi.
    const totale = saldi?.scarto ? { scarto: saldi.scarto, quadra: saldi.quadra, entrati: l.riuscito } : null;
    const nonTorna = !!totale && !totale.quadra;

    const [badge, tono]: [string, TonoBadge] = fermo ? ['fermato', 'rosso']
        : l.per_scelta ? ['lasciati fuori', 'ambra']
            // Saldi con una cifra diversa da quella già in archivio (Coda 1040): le stesse parole del rapporto in PDF.
            : conCifreDiverse(l) ? ['cifre diverse, da controllare', 'ambra']
            : l.creati && s.fuori ? ['in parte', 'ambra']
                : l.creati ? ['completo', 'verde']
                    : vuoto(l) || (s.fuori && !l.uniti && !s.gia) ? [['soggetti', 'unita', 'tabelle'].includes(k) ? 'non entrate' : 'non entrati', 'ambra'] : ['già in archivio', 'neutro'];

    return [{
        k, titolo, badge, tono, perche, totale, controllare, note,
        stato: fermo || nonTorna ? 'errori' : perche.length || controllare.length ? 'avviso' : 'pronto',
        prima: l.per_scelta || (fermo && !l.creati) ? '' : conti(l, s),
        conto: perche.length ? 'vedi perché'
            : controllare.length ? `${controllare.length} da controllare`
                : totale ? `scarto ${totale.scarto}` : note.length ? num(note.length, 'nota', 'note') : '',
        creati: l.creati, giaPresenti: l.uniti + s.gia, ripetuti: s.ripetuti,
    }];
}));

const senzaDati = computed(() => livelli.value.filter(nonNeiFile));
const rimediNonNeiFile = computed(() => senzaDati.value.filter((l) => l.livello !== 'capitoli').flatMap((l) => l.prerequisiti_mancanti.map((p) => p.rimedio)));
const nonArrivate = computed(() => (finita.value || annullata.value ? [] : RIGHE.filter(([k]) => !livelli.value.some((l) => l.livello === k)).map(([, titolo]) => titolo)));

// All'inizio è tutto chiuso: sono le righe a dire dove c'è qualcosa.
const aperti = ref<Record<string, boolean>>({});
const apri = (k: string) => (aperti.value = { ...aperti.value, [k]: !aperti.value[k] });

// ── Le card dei numeri: un clic scende alla prima riga di cui parlano, e la apre ──
const somma = (c: 'creati' | 'giaPresenti' | 'ripetuti') => righe.value.reduce((t, r) => t + r[c], 0);
const aggiornati = computed(() => livelli.value.reduce((t, l) => t + l.uniti, 0));
const restano = computed(() => daControllare.value.length);
// In un condominio appena creato non c'era niente: ciò che non è entrato era scritto in due file.
const soloRipetuti = computed(() => !somma('giaPresenti') && somma('ripetuti') > 0);

const card = computed<CardNumero[]>(() => [
    { chiave: 'creati', etichetta: 'Nuovi in archivio', numero: somma('creati'), attiva: false, icona: Plus },
    soloRipetuti.value
        ? { chiave: 'ripetuti', etichetta: 'Ripetuti nei file', numero: somma('ripetuti'), attiva: false, icona: Archive }
        : {
            chiave: 'gia', etichetta: 'C\'erano già', numero: somma('giaPresenti'), attiva: false, icona: Archive,
            nota: aggiornati.value ? num(aggiornati.value, 'aggiornato', 'aggiornati') : undefined, coloreNota: 'text-muted-foreground',
        },
    { chiave: 'controllare', etichetta: 'Da controllare', numero: restano.value, attiva: false, icona: ListChecks, colore: 'text-amber-700 dark:text-amber-300' },
]);

const elenco = ref<HTMLElement | null>(null);

async function porta(chiave: string) {
    const r = righe.value.find((x) => (chiave === 'controllare' ? x.controllare.length : chiave === 'gia' ? x.giaPresenti : chiave === 'ripetuti' ? x.ripetuti : x.creati) > 0);
    if (!r) return;
    if (r.conto) aperti.value = { ...aperti.value, [r.k]: true };
    await nextTick();
    const riga = elenco.value?.querySelector<HTMLElement>(`[data-riga="${r.k}"]`);
    riga?.scrollIntoView?.({ behavior: 'smooth', block: 'start' });
    riga?.querySelector('button')?.focus({ preventScroll: true });
}

// ── La barra ──
const titoloEsito = computed(() => (finita.value ? 'Importazione completata' : annullata.value ? 'Importazione annullata' : 'Importazione interrotta'));
const sottoEsito = computed(() => {
    if (sparito.value) return 'Il condominio non è più in archivio';
    if (!finita.value) return fermata.value ? `Si è fermata a «${titoloDi(fermata.value)}»` : '';

    return restano.value ? `${num(restano.value, 'cosa', 'cose')} da controllare prima del primo piano rate` : 'Niente da controllare';
});

const icona = computed(() => (finita.value ? CircleCheck : annullata.value ? Undo2 : CircleAlert));
const coloreIcona = computed(() => (finita.value ? 'text-emerald-600 dark:text-emerald-400' : annullata.value ? 'text-muted-foreground' : 'text-rose-600 dark:text-rose-300'));

/** Che cosa si può fare adesso: pulsanti sul computer, icone in fondo allo schermo su telefono e tablet. */
const azioni = computed<Azione[]>(() => [
    props.annullamento.possibile && { chiave: 'annulla', nome: 'Annulla', intero: 'Annulla l\'importazione', icona: Undo2, altro: true },
    props.lotto.url_rapporto && { chiave: 'rapporto', nome: 'Rapporto', intero: 'Rapporto (PDF)', icona: FileDown, href: props.lotto.url_rapporto, fuori: 'nuova scheda' },
    { chiave: 'importa', nome: 'Importa', intero: 'Importa un altro condominio', icona: Upload, href: route('import.index'), altro: true },
    props.lotto.url_controlli && restano.value > 0
        && { chiave: 'controlla', nome: 'Controlla', intero: `Da controllare (${restano.value})`, icona: ListChecks, href: props.lotto.url_controlli, fuori: 'qui', numero: restano.value },
    props.lotto.url_condominio && { chiave: 'condominio', nome: 'Condominio', intero: 'Vai al condominio', icona: Building2, href: props.lotto.url_condominio, nera: finita.value },
    !finita.value && !annullata.value && { chiave: 'riprendi', nome: 'Riprendi', intero: 'Riprendi', icona: RotateCcw, href: props.lotto.riprendi, nera: true },
].filter((a) => !!a) as Azione[]);

// ── Annullare ──
const chiede = ref(false);
const perche = ref(false);
const annulla = useForm({});
const siPerde = computed(() => sparisce(props.annullamento.conteggi));
const dopo = computed(() => fatteDopo(props.annullamento.dopo ?? []));
const annullaTutto = () => annulla.delete(route('import.annulla', { uuid: props.lotto.uuid }), { onFinish: () => (chiede.value = false) });
</script>

<template>
    <Head title="Esito dell'importazione" />

    <AppLayout :breadcrumbs="[]" sfondo="grigio">
        <div class="mx-auto w-full max-w-7xl space-y-5 px-4 pt-4 pb-8 sm:px-6 md:pt-6">
            <TestaImportazione titolo="Esito dell'importazione" indietro @guida="mostraGuida = true" />

            <Alert v-if="flashMessage" :message="flashMessage.message" :type="flashMessage.type" />

            <section :class="RIQUADRO" data-testid="i-passi">
                <StradaImportazione :passo="4" :uuid="annullata ? undefined : props.lotto.uuid" :esito="finita ? 'completata' : annullata ? undefined : 'interrotta'" />
            </section>

            <!-- Su telefono e tablet in fondo ci sono le icone, e com'è andata si legge qui. Se si è fermata lo dice già il riquadro qui sotto. -->
            <section v-if="!fermata || annullata" :class="[RIQUADRO, 'flex items-center gap-2.5 px-4 py-3 md:px-5 lg:hidden']" data-testid="esito-in-alto">
                <component :is="icona" class="size-5 shrink-0" :class="coloreIcona" aria-hidden="true" />
                <div class="min-w-0 leading-snug">
                    <h2 class="text-[13px] font-semibold text-foreground">{{ titoloEsito }}</h2>
                    <p v-if="sottoEsito" class="text-xs break-words text-muted-foreground tabular-nums">{{ sottoEsito }}</p>
                </div>
            </section>

            <!-- Quando si è fermata, il perché viene prima di tutto. -->
            <section v-if="fermata" :class="[RIQUADRO, 'space-y-2 px-4 py-3.5 md:px-5']" data-testid="dove-si-e-fermata">
                <h2 class="text-sm font-semibold text-foreground">Si è fermata a «{{ titoloDi(fermata) }}»</h2>
                <div
                    v-for="(m, i) in [...fermata.prerequisiti_mancanti.map((p) => ({ messaggio: p.cosa_manca, rimedio: p.rimedio, riga: null })), ...fermata.rilievi]"
                    :key="i"
                    class="flex gap-2 rounded-md border border-border bg-muted/30 px-3 py-2 text-[13px] leading-snug"
                >
                    <CircleAlert class="mt-0.5 size-3.5 shrink-0 text-rose-600 dark:text-rose-300" aria-hidden="true" />
                    <div class="min-w-0 break-words">
                        <p class="font-medium text-foreground"><template v-if="m.riga">Riga {{ m.riga }}: </template>{{ m.messaggio }}</p>
                        <p v-if="m.rimedio" class="mt-0.5 text-xs text-muted-foreground">{{ m.rimedio }}</p>
                    </div>
                </div>
                <p v-if="!annullata" class="text-xs text-muted-foreground">Quello che era già entrato resta: non è stato annullato niente.</p>
            </section>

            <CardNumeriElenco :card="card" nome="esito" aria-label="Vai a" porta @scegli="porta" />

            <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_340px]">
                <div class="min-w-0 space-y-5">
                    <section ref="elenco" :class="[RIQUADRO, 'divide-y divide-border']" data-testid="cosa-e-entrato">
                        <div :class="TESTA_RIQUADRO"><h2 class="text-sm font-semibold text-foreground">{{ sparito ? 'Cosa era entrato' : 'Cosa è entrato' }}</h2></div>

                        <CassettoImportazione
                            v-for="r in righe"
                            :key="r.k"
                            class="scroll-mt-6"
                            :data-riga="r.k"
                            :nome="r.k"
                            :stato="r.stato"
                            :titolo="r.titolo"
                            :prima="r.prima"
                            :conto="r.conto"
                            :badge="r.badge"
                            :tono="r.tono"
                            :aperto="!!aperti[r.k]"
                            @apri="apri(r.k)"
                        >
                            <DentroLEsito :perche="r.perche" :url-saldi="props.lotto.url_saldi" :totale="r.totale" :controllare="r.controllare" :note="r.note" />
                        </CassettoImportazione>

                        <!--
                            «Non nei file» non è un errore: il modello compilabile a mano il preventivo non lo chiede apposta, e chi non carica i
                            millesimi ha scelto di non caricarli. Si dice che cosa manca, e da dove si passa.
                        -->
                        <div v-if="senzaDati.length" class="flex gap-3 px-4 py-3 md:px-5" data-testid="non-nei-file">
                            <span class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-border bg-muted/40 text-muted-foreground"><Minus class="size-4" aria-hidden="true" /></span>
                            <div class="min-w-0 flex-1 text-xs leading-snug text-muted-foreground">
                                <h3 class="text-[13px] font-semibold">Non nei file</h3>
                                <p class="mt-0.5 break-words">{{ senzaDati.map(titoloDi).join(', ') }}</p>
                                <p v-if="senzaDati.some((l) => l.livello === 'capitoli')" class="mt-1">
                                    I capitoli di spesa li crei dal piano dei conti: non è un errore tuo.
                                    <Link v-if="props.lotto.url_piano_conti" :href="props.lotto.url_piano_conti" class="font-medium text-foreground underline underline-offset-2">Vai al piano dei conti</Link>
                                </p>
                                <p v-for="(t, i) in rimediNonNeiFile" :key="i" class="mt-1 break-words">{{ t }}</p>
                            </div>
                        </div>

                        <div v-if="nonArrivate.length" class="flex gap-3 px-4 py-3 md:px-5" data-testid="non-arrivate">
                            <span class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-border bg-muted/40 text-muted-foreground"><Minus class="size-4" aria-hidden="true" /></span>
                            <div class="min-w-0 flex-1 text-xs leading-snug text-muted-foreground">
                                <h3 class="text-[13px] font-semibold">Non ci sono arrivato</h3>
                                <p class="mt-0.5 break-words">{{ nonArrivate.join(', ') }}</p>
                            </div>
                        </div>
                    </section>

                    <!-- Non si può annullare: il perché si apre. Mai un pulsante grigio senza spiegazione. -->
                    <section v-if="!sparito && !props.annullamento.possibile && props.annullamento.motivo" :class="[RIQUADRO, 'px-4 py-3 text-[13px] leading-snug md:px-5']" data-testid="non-si-annulla">
                        <button
                            type="button"
                            class="inline-flex cursor-pointer items-center gap-1 rounded-sm text-left font-medium text-foreground underline-offset-2 hover:underline"
                            :aria-expanded="perche ? 'true' : 'false'"
                            aria-controls="perche-non-si-annulla"
                            @click="perche = !perche"
                        >
                            Non si può annullare: perché?
                            <ChevronDown class="size-3.5 shrink-0 text-muted-foreground transition-transform" :class="{ 'rotate-180': perche }" aria-hidden="true" />
                        </button>
                        <div v-if="perche" id="perche-non-si-annulla" class="mt-1.5 break-words">
                            <p class="font-medium text-foreground">{{ props.annullamento.motivo }}</p>
                            <p v-if="props.annullamento.aiuto" class="mt-0.5 text-xs text-muted-foreground">{{ props.annullamento.aiuto }}</p>
                            <ul v-if="Object.keys(props.annullamento.impedimenti).length" class="mt-1.5 list-inside list-disc text-xs text-foreground tabular-nums">
                                <li v-for="(quante, cosa) in props.annullamento.impedimenti" :key="cosa">{{ cosa }}: {{ quante }}</li>
                            </ul>
                        </div>
                    </section>
                </div>

                <section :class="[RIQUADRO, 'min-w-0']" data-testid="questa-importazione">
                    <div :class="TESTA_RIQUADRO"><h2 class="text-sm font-semibold text-foreground">Questa importazione</h2></div>
                    <dl class="space-y-1 px-4 pb-3.5 text-[13px] leading-snug md:px-5">
                        <div v-if="props.lotto.condominio" class="flex items-baseline justify-between gap-3">
                            <dt class="text-muted-foreground">Condominio</dt><dd class="min-w-0 text-right font-medium break-words text-foreground">{{ props.lotto.condominio }}</dd>
                        </div>
                        <div v-if="props.lotto.completato_at" class="flex items-baseline justify-between gap-3">
                            <dt class="text-muted-foreground">{{ finita || annullata ? 'Finita il' : 'Interrotta il' }}</dt><dd class="text-right font-medium text-foreground tabular-nums">{{ props.lotto.completato_at }}</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-3">
                            <dt class="text-muted-foreground">Lotto</dt><dd class="text-right font-medium text-foreground tabular-nums">{{ props.lotto.riferimento }}</dd>
                        </div>
                    </dl>
                </section>
            </div>

            <BarraIcone :azioni="azioni" @scegli="chiede = true" />

            <BarraImportazione class="max-lg:hidden">
                <div class="flex min-w-0 flex-1 items-center gap-2.5" data-testid="esito">
                    <component :is="icona" class="size-5 shrink-0" :class="coloreIcona" aria-hidden="true" />
                    <div class="min-w-0 leading-snug">
                        <h2 class="text-[13px] font-semibold text-foreground">{{ titoloEsito }}</h2>
                        <p v-if="sottoEsito" class="text-xs break-words text-muted-foreground tabular-nums">{{ sottoEsito }}</p>
                    </div>
                </div>
                <div class="flex flex-wrap gap-2" data-testid="prossimi-passi">
                    <component
                        :is="!a.href ? 'button' : a.fuori ? 'a' : Link"
                        v-for="a in azioni"
                        :key="a.chiave"
                        :type="a.href ? undefined : 'button'"
                        :href="a.href"
                        :target="a.fuori === 'nuova scheda' ? '_blank' : undefined"
                        :class="a.nera ? PULSANTE_NERO : PULSANTE_CHIARO"
                        @click="!a.href && (chiede = true)"
                    >
                        <component :is="a.icona" v-if="a.chiave !== 'condominio'" class="size-3.5 shrink-0" aria-hidden="true" />
                        {{ a.intero }}
                        <ArrowRight v-if="a.chiave === 'condominio' && a.nera" class="size-3.5 shrink-0" aria-hidden="true" />
                    </component>
                </div>
            </BarraImportazione>
        </div>

        <ConfirmDialog
            v-model="chiede"
            title="Annullare l'importazione?"
            confirm-text="Annulla l'importazione"
            cancel-text="Lascia stare"
            variant="destructive"
            :loading="annulla.processing"
            @confirm="annullaTutto"
        >
            <span class="block text-foreground">Sparisce «{{ props.annullamento.condominio ?? props.lotto.condominio }}»{{ siPerde.length ? ', con:' : '.' }}</span>
            <span v-if="siPerde.length" class="block text-foreground tabular-nums">
                <span v-for="x in siPerde" :key="x" class="mt-1 block" data-sparisce>• {{ x }}</span>
            </span>
            <span v-if="dopo" class="mt-2 block text-foreground tabular-nums" data-testid="fatte-dopo">
                <span class="block">{{ dopo.titolo }}</span>
                <span v-for="(x, i) in dopo.righe" :key="i" class="mt-1 block" data-sparisce-dopo>• {{ x }}</span>
            </span>
            <span class="mt-2 block">Le persone restano in rubrica se sono anche in un altro condominio o se hanno un accesso al programma. Non si torna indietro: per riaverli dovrai importare di nuovo i file.</span>
        </ConfirmDialog>

        <ImportGuide v-model:open="mostraGuida" />
    </AppLayout>
</template>
