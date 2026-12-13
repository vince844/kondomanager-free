<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Una tabella con alcune unità» (Coda 1016, decisioni 1275 e 1276), costruita sulla bozza approvata `docs/design/tabella_con_alcune_unita_bozza.html`.
 * Un componente solo, con due usi:
 * - `contesto = 'voce'`: si apre sopra la finestra della voce di spesa. «Crea e usa» salva la tabella e dice alla voce quale è nata (`creata`), **senza
 *   cambiare pagina**: la richiesta è una chiamata JSON, e ciò che è già scritto nella finestra della voce resta com'è;
 * - `contesto = 'pagina'`: dalla pagina «Tabelle». Il pulsante è «Crea», e il server apre i millesimi della tabella nuova, come «Duplica».
 *
 * **I valori li calcola il server.** Qui si mostra la stessa regola come anteprima (`lib/gestionale/tabelle/tabellaConAlcuneUnita.ts`); la pagina manda
 * le unità, la tabella di partenza, il modo, «Riporta a 1000» e il nome. Quanto paga ognuno si calcola con lo stesso metodo del motore di riparto (i resti
 * maggiori), per unità: con due titolari nella stessa unità il motore può spostare un centesimo da un'unità all'altra.
 * La tabella che c'è già (stesse unità e stessi valori, uno per uno) la dice il server (`controlla`).
 *
 * Su uno schermo da portatile (1280 × 720) il corpo scorre e i pulsanti restano in vista. L'altezza è fissa: se la finestra crescesse con l'anteprima, le
 * caselle si sposterebbero sotto il puntatore mentre si spuntano le unità, e un clic prenderebbe quella accanto.
 */
import axios from 'axios';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import vSelect from 'vue-select';
import { Check, TriangleAlert, Info } from 'lucide-vue-next';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { usePermission } from '@/composables/permissions';
import {
    euro, fraseRiportaAZero, fraseSenzaMillesimi, gruppiDelleUnita, nomeLibero, nomeProposto, percentuali, ripartisciInCentesimi, scorciatoie, sommaInTesto, valoriDelleUnita,
    type ModoDeiValori, type TabellaDellaFinestra, type UnitaDellaFinestra,
} from '@/lib/gestionale/tabelle/tabellaConAlcuneUnita';

const props = withDefaults(defineProps<{
    open: boolean;
    condominioId: number;
    contesto: 'voce' | 'pagina';
    /** L'importo della voce che si sta scrivendo, in centesimi; 0 o assente: l'anteprima si fa su € 100,00. */
    importoCentesimi?: number;
}>(), { importoCentesimi: 0 });
const emit = defineEmits<{
    'update:open': [boolean];
    /** La tabella che la voce deve usare: nata adesso, o quella che c'era già (`esistente`). */
    creata: [{ id: number; nome: string; esistente: boolean }];
}>();

const IMPORTO_DI_ESEMPIO = 10000;

const { generateRoute } = usePermission();
const percorso = (nome: string, parametri: Record<string, number> = {}) => route(generateRoute(`gestionale.${nome}`), { condominio: props.condominioId, ...parametri });

// ─── I dati del condominio ──────────────────────────────────────────────────────────────────────────────────

const caricamento = ref<'in_corso' | 'pronto' | 'errore'>('in_corso');
const unita = ref<UnitaDellaFinestra[]>([]);
const tabelle = ref<TabellaDellaFinestra[]>([]);
/** I nomi di tutte le tabelle del condominio, di ogni unità di misura: il nome proposto non ne ripete uno. */
const nomiUsati = ref<string[]>([]);

// ─── La scelta ──────────────────────────────────────────────────────────────────────────────────────────────

const selezionate = ref<number[]>([]);
const modo = ref<ModoDeiValori>('millesimi');
const tabellaId = ref<number | null>(null);
const riporta = ref(false);
/**
 * Il nome che l'amministratore ha scritto a mano, o `null`: finché è `null`, il nome è quello proposto dalle unità e le segue. Svuotando la casella il
 * nome torna a seguirle quando si esce dalla casella (non prima: la casella vuota si deve vedere vuota mentre si scrive).
 */
const nomeScritto = ref<string | null>(null);
const errori = reactive<Record<string, string>>({});
const lavoro = ref(false);
const esistente = ref<{ id: number; nome: string } | null>(null);

const nome = computed(() => nomeScritto.value ?? nomeLibero(nomeProposto(unitaScelte.value, unita.value), nomiUsati.value));
const tabellaScelta = computed(() => tabelle.value.find((t) => t.id === tabellaId.value) ?? null);
const unitaScelte = computed(() => unita.value.filter((u) => selezionate.value.includes(u.id)));
const ids = computed(() => unitaScelte.value.map((u) => u.id));
const gruppi = computed(() => gruppiDelleUnita(unita.value));
const brevi = computed(() => scorciatoie(unita.value));
/** Senza palazzine e senza scale c'è un gruppo solo, e «Senza scala» non direbbe niente. */
const conITitoli = computed(() => unita.value.some((u) => u.palazzina !== null || u.scala !== null));

watch(() => props.open, async (aperta) => {
    if (!aperta) return;
    selezionate.value = [];
    modo.value = 'millesimi';
    riporta.value = false;
    nomeScritto.value = null;
    esistente.value = null;
    Object.keys(errori).forEach((k) => delete errori[k]);
    caricamento.value = 'in_corso';
    try {
        const { data } = await axios.get(percorso('tabelle.con-alcune-unita.dati'));
        unita.value = data.unita;
        tabelle.value = data.tabelle;
        nomiUsati.value = data.nomi ?? [];
        tabellaId.value = data.predefinita ?? data.tabelle[0]?.id ?? null;
        // Senza nessuna tabella in millesimi non c'è da dove prendere i valori: si parte dalle parti uguali.
        if (tabellaId.value === null) modo.value = 'uguali';
        caricamento.value = 'pronto';
    } catch {
        caricamento.value = 'errore';
    }
}, { immediate: true });

// ─── Le unità ───────────────────────────────────────────────────────────────────────────────────────────────

function alterna(id: number, spuntata: boolean) {
    selezionate.value = spuntata ? [...new Set([...selezionate.value, id])] : selezionate.value.filter((i) => i !== id);
}

/** Una scorciatoia spunta il gruppo (senza toglierne altre); «Nessuna» le toglie tutte. */
function scegliGruppo(chiave: string) {
    const s = brevi.value.find((x) => x.chiave === chiave);
    if (!s) return;
    selezionate.value = chiave === 'nessuna' ? [] : [...new Set([...selezionate.value, ...s.unita])];
}

const gruppoSpuntato = (chiave: string) => {
    const s = brevi.value.find((x) => x.chiave === chiave);

    return !!s && s.unita.length > 0 && s.unita.every((id) => selezionate.value.includes(id));
};

const valoreDiPartenza = (id: number) => tabellaScelta.value?.valori[String(id)] ?? null;

// ─── Il valore, il nome, l'anteprima ────────────────────────────────────────────────────────────────────────

const calcolo = computed(() => valoriDelleUnita(ids.value, modo.value, riporta.value, tabellaScelta.value));
const valoriInOrdine = computed(() => ids.value.map((id) => calcolo.value.valori[id]));

const frasePerSenzaMillesimi = computed(() => {
    if (modo.value !== 'millesimi' || calcolo.value.senzaValore.length === 0) return null;
    const nomi = unitaScelte.value.filter((u) => calcolo.value.senzaValore.includes(u.id)).map((u) => u.nome);

    return fraseSenzaMillesimi(nomi, tabellaScelta.value?.nome ?? '');
});

/** Un valore piccolo che «Riporta a 1000» porterebbe a zero non pagherebbe niente: si dice con il nome dell'unità, come fa il server (scettico 2b, M3). */
const frasePerRiportaAZero = computed(() => {
    if (calcolo.value.azzerate.length === 0) return null;

    return fraseRiportaAZero(unitaScelte.value.filter((u) => calcolo.value.azzerate.includes(u.id)).map((u) => u.nome));
});

function uscitoDalNome() {
    if ((nomeScritto.value ?? 'x').trim() === '') nomeScritto.value = null;
}

const base = computed(() => (props.importoCentesimi > 0 ? props.importoCentesimi : IMPORTO_DI_ESEMPIO));
const titoloAnteprima = computed(() => (props.importoCentesimi > 0 ? `Quanto paga ognuno, su ${euro(base.value)} della voce` : `Quanto paga ognuno, su ${euro(base.value)}`));
const anteprima = computed(() => {
    const pagano = ripartisciInCentesimi(base.value, valoriInOrdine.value);
    const quote = percentuali(valoriInOrdine.value);

    return unitaScelte.value.map((u, i) => ({ id: u.id, nome: u.nome, proprietari: u.proprietari.join(', '), valore: valoriInOrdine.value[i], quota: quote[i], paga: pagano[i] }));
});
const totaleDelleQuote = computed(() => sommaInTesto(valoriInOrdine.value, calcolo.value.decimali));

const quanteScelte = computed(() => (ids.value.length === 0 ? 'nessuna unità scelta' : ids.value.length === 1 ? '1 unità scelta' : `${ids.value.length} unità scelte`));

// ─── La tabella che c'è già: la dice il server ──────────────────────────────────────────────────────────────

const payload = () => ({
    unita: ids.value, modo: modo.value, tabella_partenza_id: tabellaId.value, riporta_a_1000: riporta.value,
});

let sequenza = 0;
let attesa: ReturnType<typeof setTimeout> | null = null;
watch([ids, modo, tabellaId, riporta], () => {
    esistente.value = null;
    if (attesa) clearTimeout(attesa);
    const questa = ++sequenza;
    if (!props.open || ids.value.length === 0 || frasePerSenzaMillesimi.value !== null || frasePerRiportaAZero.value !== null) return;
    attesa = setTimeout(async () => {
        try {
            const { data } = await axios.post(percorso('tabelle.con-alcune-unita.controlla'), payload());
            // Una risposta in ritardo, di una scelta già cambiata, non vale.
            if (questa === sequenza) esistente.value = data.esistente ?? null;
        } catch {
            if (questa === sequenza) esistente.value = null;
        }
    }, 250);
});
onBeforeUnmount(() => { if (attesa) clearTimeout(attesa); });

// ─── Crea e usa ─────────────────────────────────────────────────────────────────────────────────────────────

const puoCreare = computed(() => ids.value.length > 0 && nome.value.trim() !== '' && frasePerSenzaMillesimi.value === null && frasePerRiportaAZero.value === null && !lavoro.value
    && (modo.value === 'uguali' || tabellaScelta.value !== null));

function chiudi() {
    emit('update:open', false);
}

/**
 * Finché la creazione è in corso la finestra non si chiude (Esc, clic fuori, croce): la tabella nascerebbe senza che la voce la prenda (scettico 2b, B6).
 * Il pulsante «Annulla» è già spento.
 */
function cambiaApertura(aperta: boolean) {
    if (!aperta && lavoro.value) return;
    emit('update:open', aperta);
}

/** La frase per un errore che non porta un testo nostro (sessione scaduta, rete caduta): sempre in italiano, e mai «non ho cambiato niente» se non lo so. */
function fraseDelGuasto(risposta?: { status?: number; data?: { message?: string } }): string {
    if (!risposta) return 'Non so se la tabella è nata: guarda fra le tabelle prima di riprovare.';
    if (risposta.status === 401 || risposta.status === 419) return 'La sessione è scaduta: ricarica la pagina e accedi di nuovo, poi riprova.';
    // Il messaggio del server è nostro solo se è in italiano: un testo inglese (pagina di errore, proxy) non si mostra.
    const messaggio = risposta.data?.message;
    if (messaggio && /^Non sono riuscito/.test(messaggio)) return messaggio;

    return 'Non sono riuscito a creare la tabella. Guarda fra le tabelle prima di riprovare.';
}

function mostraErrori(e: Record<string, string | string[]>) {
    Object.keys(errori).forEach((k) => delete errori[k]);
    for (const [campo, messaggio] of Object.entries(e)) errori[campo.startsWith('unita.') ? 'unita' : campo] = Array.isArray(messaggio) ? messaggio[0] : messaggio;
}

async function crea() {
    if (!puoCreare.value) return;
    lavoro.value = true;
    Object.keys(errori).forEach((k) => delete errori[k]);
    const dati = { ...payload(), nome: nome.value.trim() };

    if (props.contesto === 'pagina') {
        // Dalla pagina «Tabelle» il server risponde con la pagina dei millesimi della tabella nuova.
        router.post(percorso('tabelle.con-alcune-unita.store'), dati, {
            preserveScroll: true,
            onError: (e) => mostraErrori(e as Record<string, string>),
            onFinish: () => { lavoro.value = false; },
        });

        return;
    }

    try {
        // Dalla voce: una chiamata JSON, e la pagina e la finestra della voce restano dove sono.
        const { data } = await axios.post(percorso('tabelle.con-alcune-unita.store'), dati, { headers: { Accept: 'application/json' } });
        emit('creata', { id: data.id, nome: data.nome, esistente: false });
        chiudi();
    } catch (e: unknown) {
        const risposta = (e as { response?: { status?: number; data?: { errors?: Record<string, string[]>; message?: string } } }).response;
        if (risposta?.status === 422 && risposta.data?.errors) mostraErrori(risposta.data.errors);
        else errori.generale = fraseDelGuasto(risposta);
    } finally {
        lavoro.value = false;
    }
}

/** Invio nella casella del nome fa quello che fa il pulsante principale: con la tabella che c'è già usa quella, e non ne crea una copia. */
function confermaDaTastiera() {
    if (lavoro.value) return;
    if (esistente.value) usaQuellaCheCe();
    else crea();
}

function usaQuellaCheCe() {
    if (!esistente.value || lavoro.value) return;
    if (props.contesto === 'pagina') {
        router.visit(percorso('tabelle.quote.index', { tabella: esistente.value.id }));

        return;
    }
    emit('creata', { id: esistente.value.id, nome: esistente.value.nome, esistente: true });
    chiudi();
}

const BOTTONE_NERO = 'h-[30px] gap-1.5 bg-neutral-950 text-white hover:bg-neutral-800 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200';
</script>

<template>
  <Dialog :open="open" @update:open="cambiaApertura">
    <DialogContent class="flex h-[780px] max-h-[calc(100vh-2rem)] flex-col gap-0 p-0 sm:max-w-[640px]" data-test="alcune-unita-finestra">
      <DialogHeader class="px-6 pb-3 pt-6">
        <DialogTitle>Una tabella con alcune unità</DialogTitle>
        <DialogDescription>Per una spesa che serve solo ad alcune unità: il tetto dei box, la colonna di una scala.</DialogDescription>
      </DialogHeader>

      <!-- Il corpo scorre; l'intestazione e i pulsanti restano in vista, anche su uno schermo da 1280 × 720. -->
      <div class="min-h-0 flex-1 overflow-y-auto" data-test="alcune-unita-corpo">
        <p v-if="caricamento === 'in_corso'" class="px-6 py-4 text-sm text-slate-500 dark:text-slate-400" data-test="alcune-unita-carico">Carico le unità…</p>
        <p v-else-if="caricamento === 'errore'" class="px-6 py-4 text-sm text-red-600" data-test="alcune-unita-errore-carico">Non riesco a leggere le unità del condominio. Chiudi la finestra e riprova.</p>
        <p v-else-if="unita.length === 0" class="px-6 py-4 text-sm text-slate-500 dark:text-slate-400" data-test="alcune-unita-vuoto">Il condominio non ha ancora unità: aggiungile prima di fare una tabella.</p>

        <template v-else>
          <!-- Le unità -->
          <section class="border-t border-slate-200 px-6 py-3 dark:border-slate-800">
            <p class="mb-1.5 text-sm font-medium text-slate-900 dark:text-slate-100">Le unità</p>
            <div class="flex flex-wrap gap-1.5" data-test="alcune-unita-scorciatoie">
              <button v-for="s in brevi" :key="s.chiave" type="button" :data-test="`scorciatoia-${s.chiave}`"
                      class="inline-flex h-[26px] items-center rounded-md border px-2.5 text-xs transition-colors"
                      :class="gruppoSpuntato(s.chiave) ? 'border-neutral-950 bg-neutral-950 text-white dark:border-white dark:bg-white dark:text-neutral-950' : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-300 dark:hover:bg-slate-900'"
                      @click="scegliGruppo(s.chiave)">{{ s.etichetta }}</button>
            </div>
            <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">Una scorciatoia spunta il gruppo; poi si toglie o si aggiunge una alla volta.</p>

            <div class="mt-2 max-h-[240px] overflow-y-auto rounded-md" data-test="alcune-unita-elenco">
              <template v-for="g in gruppi" :key="g.chiave">
                <p v-if="conITitoli" class="mb-1 mt-2 text-xs font-semibold text-slate-500 first:mt-0 dark:text-slate-400" data-test="gruppo-titolo">{{ g.titolo }}</p>
                <label v-for="u in g.unita" :key="u.id" :data-test="`unita-${u.id}`"
                       class="grid cursor-pointer grid-cols-[20px_minmax(0,1fr)_minmax(0,1fr)_90px] items-center gap-2 rounded-md px-1.5 py-1 text-xs"
                       :class="selezionate.includes(u.id) ? 'bg-slate-100 dark:bg-slate-900' : ''">
                  <Checkbox :model-value="selezionate.includes(u.id)" @update:model-value="(v: boolean | 'indeterminate') => alterna(u.id, v === true)" />
                  <span class="truncate text-slate-900 dark:text-slate-100">{{ u.nome }}</span>
                  <span class="truncate text-slate-500 dark:text-slate-400">{{ u.proprietari.join(', ') }}</span>
                  <span class="text-right tabular-nums text-slate-500 dark:text-slate-400" data-test="unita-millesimi">{{ valoreDiPartenza(u.id) ?? '—' }}</span>
                </label>
              </template>
            </div>
            <p class="mt-1.5 text-right text-xs text-slate-500 dark:text-slate-400" data-test="alcune-unita-conto">
              <template v-if="tabellaScelta">A destra i millesimi di «{{ tabellaScelta.nome }}» · </template>{{ quanteScelte }}
            </p>
            <p v-if="errori.unita" class="mt-1 text-xs font-medium text-red-600" data-test="errore-unita">{{ errori.unita }}</p>
          </section>

          <!-- Il valore di ognuna -->
          <section class="border-t border-slate-200 px-6 py-3 dark:border-slate-800">
            <p class="mb-1.5 text-sm font-medium text-slate-900 dark:text-slate-100">Il valore di ognuna</p>

            <div class="mb-1.5 flex items-start gap-2.5 rounded-lg border px-2.5 py-2" :class="modo === 'millesimi' ? 'border-neutral-950 dark:border-white' : 'border-slate-300 dark:border-slate-700'">
              <button type="button" role="radio" :aria-checked="modo === 'millesimi'" aria-label="I loro millesimi" data-test="modo-millesimi"
                      class="mt-0.5 h-3.5 w-3.5 shrink-0 rounded-full border border-slate-400" :class="modo === 'millesimi' ? 'border-[4px] border-neutral-950 dark:border-white' : ''"
                      @click="modo = 'millesimi'" />
              <div class="min-w-0 flex-1 text-sm">
                <div class="flex flex-wrap items-center gap-1.5">
                  <span>I loro millesimi di</span>
                  <v-select v-if="tabelle.length > 0" input-id="alcune-unita-tabella" :options="tabelle" label="nome" :model-value="tabellaId" :reduce="(t: TabellaDellaFinestra) => t.id"
                            :clearable="false" :searchable="false" class="min-w-[170px] text-xs" data-test="tabella-di-partenza"
                            @update:model-value="(v: number) => { tabellaId = v; modo = 'millesimi'; }" />
                  <span v-else class="text-xs text-slate-500">nessuna tabella in millesimi</span>
                </div>
                <p class="text-xs text-slate-500 dark:text-slate-400">Proposto: chi ha più millesimi paga di più (art. 1123 c.c.).</p>
              </div>
            </div>

            <div class="mb-1.5 flex items-start gap-2.5 rounded-lg border px-2.5 py-2" :class="modo === 'uguali' ? 'border-neutral-950 dark:border-white' : 'border-slate-300 dark:border-slate-700'">
              <button type="button" role="radio" :aria-checked="modo === 'uguali'" aria-label="In parti uguali" data-test="modo-uguali"
                      class="mt-0.5 h-3.5 w-3.5 shrink-0 rounded-full border border-slate-400" :class="modo === 'uguali' ? 'border-[4px] border-neutral-950 dark:border-white' : ''"
                      @click="modo = 'uguali'" />
              <div class="min-w-0 flex-1 text-sm">
                <div>In parti uguali</div>
                <p class="text-xs text-slate-500 dark:text-slate-400">1 a testa.</p>
                <p v-if="modo === 'uguali'" class="mt-1.5 flex items-start gap-1.5 rounded-md bg-amber-50 px-2.5 py-1.5 text-xs text-amber-800 dark:bg-amber-950/40 dark:text-amber-300" data-test="avviso-parti-uguali">
                  <TriangleAlert class="mt-0.5 h-3.5 w-3.5 shrink-0" />
                  <span>In parti uguali solo se lo prevede il regolamento o un accordo di tutti i condòmini. Altrimenti la spesa si divide secondo i millesimi (art. 1123 c.c.).</span>
                </p>
              </div>
            </div>

            <!-- Una card come le due sopra, con la casella quadrata: si aggiunge a quella scelta, non è la terza alternativa (per questo sta un po' staccata). -->
            <label class="mt-3 flex cursor-pointer items-start gap-2.5 rounded-lg border px-2.5 py-2" :class="riporta ? 'border-neutral-950 dark:border-white' : 'border-slate-300 dark:border-slate-700'" data-test="card-riporta-a-1000">
              <Checkbox v-model="riporta" class="mt-0.5 h-3.5 w-3.5 shrink-0" data-test="riporta-a-1000" />
              <span class="min-w-0 flex-1 text-sm">
                Riporta a 1000
                <span class="block text-xs text-slate-500 dark:text-slate-400">Il calcolo non cambia, se non di qualche centesimo: serve a leggere millesimi che sommano 1000 nelle stampe.</span>
              </span>
            </label>

            <p v-if="frasePerRiportaAZero" class="mt-2 flex items-start gap-1.5 rounded-md bg-amber-50 px-2.5 py-1.5 text-xs text-amber-800 dark:bg-amber-950/40 dark:text-amber-300" data-test="avviso-riporta-a-zero">
              <TriangleAlert class="mt-0.5 h-3.5 w-3.5 shrink-0" />
              <span>{{ frasePerRiportaAZero }}</span>
            </p>

            <p v-if="frasePerSenzaMillesimi" class="mt-2 flex items-start gap-1.5 rounded-md bg-amber-50 px-2.5 py-1.5 text-xs text-amber-800 dark:bg-amber-950/40 dark:text-amber-300" data-test="avviso-senza-millesimi">
              <TriangleAlert class="mt-0.5 h-3.5 w-3.5 shrink-0" />
              <span>{{ frasePerSenzaMillesimi }}</span>
            </p>
          </section>

          <!-- La tabella che c'è già -->
          <section v-if="esistente" class="border-t border-slate-200 px-6 py-3 dark:border-slate-800">
            <p class="flex items-start gap-1.5 rounded-md bg-blue-50 px-2.5 py-2 text-xs text-blue-800 dark:bg-blue-950/40 dark:text-blue-300" data-test="tabella-gia-presente">
              <Info class="mt-0.5 h-3.5 w-3.5 shrink-0" />
              <span>C'è già la tabella «{{ esistente.nome }}» con queste unità e questi valori. Usala, così l'elenco delle tabelle non si riempie di copie.</span>
            </p>
          </section>

          <!-- Il nome -->
          <section class="border-t border-slate-200 px-6 py-3 dark:border-slate-800">
            <label for="alcune-unita-nome" class="mb-1.5 block text-sm font-medium text-slate-900 dark:text-slate-100">Nome della tabella</label>
            <Input id="alcune-unita-nome" :model-value="nome" maxlength="255" data-test="alcune-unita-nome" @update:model-value="nomeScritto = String($event)" @blur="uscitoDalNome" @keydown.enter.prevent="confermaDaTastiera" />
            <p v-if="errori.nome" class="mt-1 text-xs font-medium text-red-600" data-test="errore-nome">{{ errori.nome }}</p>
          </section>

          <!-- Quanto paga ognuno -->
          <section v-if="anteprima.length > 0" class="border-t border-slate-200 px-6 py-3 dark:border-slate-800" data-test="anteprima">
            <p class="mb-1.5 text-sm font-medium text-slate-900 dark:text-slate-100" data-test="anteprima-titolo">{{ titoloAnteprima }}</p>
            <div class="grid grid-cols-[minmax(0,1fr)_56px_72px] sm:grid-cols-[minmax(0,1fr)_80px_70px_90px] gap-1.5 border-b border-slate-200 py-1 text-xs text-slate-500 dark:border-slate-800 dark:text-slate-400">
              <span>Unità</span><span class="text-right">Valore</span><span class="hidden text-right sm:block">Quota</span><span class="text-right">Paga</span>
            </div>
            <div v-for="r in anteprima" :key="r.id" class="grid grid-cols-[minmax(0,1fr)_56px_72px] sm:grid-cols-[minmax(0,1fr)_80px_70px_90px] gap-1.5 py-0.5 text-xs" data-test="anteprima-riga">
              <span class="break-words sm:truncate">{{ r.nome }}<template v-if="r.proprietari"> · {{ r.proprietari }}</template></span>
              <span class="text-right tabular-nums" data-test="anteprima-valore">{{ r.valore }}</span>
              <span class="hidden text-right tabular-nums sm:block">{{ r.quota }}</span>
              <span class="text-right tabular-nums" data-test="anteprima-paga">{{ euro(r.paga) }}</span>
            </div>
            <div class="grid grid-cols-[minmax(0,1fr)_56px_72px] sm:grid-cols-[minmax(0,1fr)_80px_70px_90px] gap-1.5 border-t border-slate-200 pt-1 text-xs font-medium dark:border-slate-800" data-test="anteprima-totale">
              <span>Totale</span><span class="text-right tabular-nums">{{ totaleDelleQuote }}</span><span class="hidden text-right tabular-nums sm:block">100 %</span>
              <span class="text-right tabular-nums" data-test="anteprima-totale-euro">{{ euro(anteprima.reduce((s, r) => s + r.paga, 0)) }}</span>
            </div>
          </section>

          <p v-if="errori.generale" class="px-6 pb-3 text-xs font-medium text-red-600" data-test="errore-generale">{{ errori.generale }}</p>
        </template>
      </div>

      <DialogFooter class="border-t border-slate-200 px-6 py-3 dark:border-slate-800">
        <Button type="button" variant="outline" class="h-[30px]" :disabled="lavoro" data-test="alcune-unita-annulla" @click="chiudi">Annulla</Button>
        <template v-if="esistente">
          <Button type="button" variant="outline" class="h-[30px]" :disabled="!puoCreare" data-test="alcune-unita-crea-lo-stesso" @click="crea">Crea lo stesso</Button>
          <Button type="button" :class="BOTTONE_NERO" :disabled="lavoro" data-test="alcune-unita-usa" @click="usaQuellaCheCe">
            <Check class="h-4 w-4" />Usa «{{ esistente.nome }}»
          </Button>
        </template>
        <Button v-else type="button" :class="BOTTONE_NERO" :disabled="!puoCreare" data-test="alcune-unita-conferma" @click="crea">
          <Check class="h-4 w-4" />{{ contesto === 'voce' ? 'Crea e usa' : 'Crea' }}
        </Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>

<style src="vue-select/dist/vue-select.css"></style>
