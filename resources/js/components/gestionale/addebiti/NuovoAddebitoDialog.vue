<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La finestra di un addebito a una persona sola, dalle tre porte: il riquadro delle quote non assegnate del piano (`piano`: le quote di un'unità, una
 * riga per voce, ognuna da tenere o togliere e con il suo importo), l'estratto conto della persona (`persona`: un contributo, o una spesa di una sola
 * unità già fatturata), la scheda «Conguaglio» sulle spese non attribuite (`conguaglio`: quello che resta da addebitare). Il server propone la persona
 * (la proposta per prima, con il perché), l'importo, la causale, la gestione e l'esercizio; l'amministratore sceglie e registra. Gli importi si scrivono
 * in euro: il server li porta in centesimi.
 *
 * Una risposta arrivata dopo un'altra lettura (cambiata l'unità, riaperta la finestra) si scarta.
 *
 * Quando il server non propone nessuno (`nessuna_proposta`: nello stesso esercizio due delibere dell'opera con date diverse, decisione 322 con P17 del
 * progetto della 1.12.0-beta.13) la finestra lo dice con il perché, non sceglie nessuna persona e non scrive «(la proposta)»: i titolari restano fra cui
 * scegliere, e decide l'amministratore.
 *
 * Una spesa per il ritardo che si fonda su una delibera dell'assemblea, con «Gestisce le assemblee»: la delibera si sceglie con «Scegli la delibera», il
 * riferimento è la sua frase e la quota si lega alla delibera (§1.4 del progetto della tappa 2).
 *
 * La forma è quella di «Spese del ritardo» e delle finestre del programma (`components/assemblee/verbale/finestra.ts`): sotto il titolo a chi va, i gruppi
 * («Che cosa addebiti», «Chi lo paga», «Quanto e quando», «Dove») che scorrono dentro, i giorni dal calendario, il piede fisso con il riepilogo. Un errore
 * del server va sotto il campo di cui parla; quello di un campo che in quel momento non c'è resta in fondo.
 *
 * Dopo un addebito riuscito la finestra rilegge la proposta e si ricompila: il pulsante resta spento finché non si cambia qualcosa, così un secondo clic
 * non addebita di nuovo, e «Annulla» diventa «Chiudi».
 */
import { computed, nextTick, ref, watch } from 'vue';
import ScegliLaDelibera from '@/components/assemblee/ScegliLaDelibera.vue';
import { gestisceLeAssemblee } from '@/lib/assemblee/permessi';
import type { DeliberaDelMenu } from '@/types/assemblee';
import axios from 'axios';
import { AlertTriangle, Loader2 } from 'lucide-vue-next';
import { usePermission } from '@/composables/permissions';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import vSelect from 'vue-select';
import 'vue-select/dist/vue-select.css';
import CampoGiorno from '@/components/CampoGiorno.vue';
import BarraDelleScelte from '@/components/gestionale/addebiti/BarraDelleScelte.vue';
import ErroreDelCampo from '@/components/gestionale/addebiti/ErroreDelCampo.vue';
import {
    AIUTO, ARANCIO, CONTENUTO, CORPO, GRUPPO, menuFuoriDallaFinestra, menuLargoQuantoLeVoci, PIEDE, PULSANTI, restaSeNelMenu, RIEPILOGO, TESTA, TITOLO_GRUPPO,
} from '@/components/assemblee/verbale/finestra';
import { frasePerErrore } from '@/lib/gestionale/incassi/ricevute';
import { CAUSALE_ADDEBITO_MASSIMA, causaleDellAddebitoDallaSpesa } from '@/lib/causaleRiga';
import { euroTesto } from '@/lib/gestionale/debiti/rateScadute';
import { centesimiDaImporto } from '@/lib/gestionale/pianiRate/totaliPerTipo';
import { FRASE_CHI, centesimiInEuro, chiaveDove, daChiaveDove, dataDiSerie } from '@/lib/gestionale/addebiti/addebiti';
import { FRASE_BASE_BREVE, avvisiDi, erroriDellaSpesa, nomeCortoDelTipo, type CampoDellaSpesa, type Scelta } from '@/lib/gestionale/addebiti/accessori';

export type OrigineAddebito =
    | { tipo: 'piano'; pianoRateId: number; chiavi: string[] }
    | { tipo: 'persona'; anagraficaId: number }
    | { tipo: 'conguaglio'; gestioneId: number; esercizioId: number; importo: number };

interface Persona { anagrafica_id: number; nome: string; perche: string }
interface Unita { id: number; nome: string }
interface Dove { gestione_id: number; esercizio_id: number; nome: string; inizio?: string; fine?: string }
interface VoceDelPiano { chiave: string; piano_origine_id: number; conto_id: number | null; importo_cents: number; addebitato_cents: number; resta_cents: number; causale: string }
interface Spesa { riga_fattura_id: number; immobile_id: number; unita: string | null; descrizione: string; fattura: string; resta_cents: number; dove: Dove | null }
interface Proposta {
    persone?: Persona[]; unita?: Unita | Unita[]; persona?: { id: number; nome: string }; voci?: VoceDelPiano[]; spese?: Spesa[]; immobile_id?: number | null;
    causale?: string; origine?: { gestione_id: number; esercizio_id: number }; dove: { proposta: Dove | null; scelte: Dove[] }; scadenza: string; oggi: string;
    tipi?: Scelta[]; basi?: Scelta[]; avvisi?: Record<string, Record<string, string[]>>;
    /** Il nome del condominio, per le frasi di «Scegli la delibera». */
    condominio?: string;
    /** Il perché, quando il programma non propone nessuno (due delibere diverse dell'opera): la scelta è dell'amministratore. */
    nessuna_proposta?: string | null;
}

const props = defineProps<{ open: boolean; condominioId: number; origine: OrigineAddebito | null }>();
const emit = defineEmits<{ (e: 'update:open', v: boolean): void; (e: 'fatto'): void }>();

const permessi = usePermission();
const { generateRoute } = permessi;
const rotta = (nome: string) => route(generateRoute(`gestionale.addebiti.${nome}`), { condominio: props.condominioId });
const conLaDelibera = computed(() => gestisceLeAssemblee(permessi));
const delibera = ref<DeliberaDelMenu | null>(null);

const proposta = ref<Proposta | null>(null);
const errore = ref<string | null>(null);
const errori = ref<Partial<Record<CampoDellaSpesa, string>>>({});
const esito = ref<string | null>(null);
const inCorso = ref(false);
const corpo = ref<HTMLElement | null>(null);
// Il modulo com'era subito dopo l'ultimo addebito riuscito: finché resta così, non si registra di nuovo.
const registrato = ref<string | null>(null);
let numeroLettura = 0;

const modulo = ref({
    persona: null as number | null,
    unita: null as number | null,
    dove: '',
    // La data dell'addebito, che è la data della sua scrittura: dentro l'esercizio scelto.
    data: '',
    scadenza: '',
    // Dal piano: una riga per quota, da tenere o togliere.
    voci: [] as Array<VoceDelPiano & { scelta: boolean; importo: string; testo: string }>,
    // Dall'estratto conto e dal conguaglio.
    modo: 'contributo' as 'contributo' | 'spesa',
    importo: '',
    causale: '',
    spesa: null as number | null,
    natura: 'contributo' as 'contributo' | 'accessorio',
    // Una spesa per il ritardo: che cos'è e su che cosa si fonda (facoltativi con la fattura).
    tipo: '',
    base: '',
    riferimento: '',
});

async function leggi(immobileId: number | null = null) {
    const o = props.origine;
    if (!o) {
        return;
    }
    const numero = ++numeroLettura;
    errore.value = null;
    const params: Record<string, unknown> = o.tipo === 'piano' ? { piano_rate_id: o.pianoRateId, chiavi: o.chiavi }
        : o.tipo === 'persona' ? { anagrafica_id: o.anagraficaId } : { gestione_id: o.gestioneId, esercizio_id: o.esercizioId, immobile_id: immobileId ?? undefined };
    try {
        const r = (await axios.get(rotta('proposta'), { params })).data as Proposta;
        if (numero !== numeroLettura) {
            return;
        }
        proposta.value = r;
        modulo.value.persona = o.tipo === 'persona' ? (r.persona?.id ?? null) : r.nessuna_proposta ? null : (r.persone?.[0]?.anagrafica_id ?? null);
        if (immobileId === null) {
            modulo.value.dove = r.dove.proposta ? chiaveDove(r.dove.proposta) : '';
            modulo.value.data = dataDiSerie(r.oggi, r.dove.proposta?.inizio, r.dove.proposta?.fine);
            modulo.value.scadenza = r.scadenza;
            modulo.value.voci = (r.voci ?? []).map((v) => ({ ...v, scelta: v.resta_cents > 0, importo: centesimiInEuro(v.resta_cents), testo: v.causale }));
            modulo.value.unita = o.tipo === 'piano' ? ((r.unita as Unita | undefined)?.id ?? null)
                : o.tipo === 'persona' ? (((r.unita as Unita[] | undefined) ?? [])[0]?.id ?? null) : (r.immobile_id ?? null);
            if (o.tipo === 'conguaglio') {
                modulo.value.importo = centesimiInEuro(o.importo);
                modulo.value.causale = r.causale ?? '';
            }
        }
    } catch (e) {
        if (numero === numeroLettura) {
            errore.value = frasePerErrore(e, 'La proposta non si è caricata. Riprova.');
        }
    }
}

watch(() => props.open, (aperta) => {
    if (!aperta) {
        return;
    }
    proposta.value = null;
    esito.value = null;
    errori.value = {};
    modulo.value = { persona: null, unita: null, dove: '', data: '', scadenza: '', voci: [], modo: 'contributo', importo: '', causale: '', spesa: null, natura: 'contributo',
        tipo: '', base: '', riferimento: '' };
    delibera.value = null;
    registrato.value = null;
    leggi();
}, { immediate: true });

/** Nella scheda «Conguaglio» le persone dipendono dall'unità: si rileggono quando cambia. */
watch(() => modulo.value.unita, (unita, prima) => {
    if (props.open && props.origine?.tipo === 'conguaglio' && unita !== null && unita !== prima && unita !== (proposta.value?.immobile_id ?? null)) {
        leggi(unita);
    }
});

/** La spesa scelta dall'estratto conto propone il suo importo e la sua causale, e si scrive nella gestione e nell'esercizio della sua fattura. */
watch(() => modulo.value.spesa, (id) => {
    const s = (proposta.value?.spese ?? []).find((x) => x.riga_fattura_id === id);
    if (s) {
        modulo.value.importo = centesimiInEuro(s.resta_cents);
        modulo.value.causale = causaleDellAddebitoDallaSpesa(s.descrizione, s.unita);
        modulo.value.unita = s.immobile_id;
        if (s.dove) {
            modulo.value.dove = chiaveDove(s.dove);
        }
    }
});

/** Cambiato l'esercizio, la data di serie è la sua. */
watch(() => modulo.value.dove, (chiave, prima) => {
    const d = (proposta.value?.dove.scelte ?? []).find((x) => chiaveDove(x) === chiave);
    if (proposta.value && d && chiave !== prima) {
        modulo.value.data = dataDiSerie(proposta.value.oggi, d.inizio, d.fine);
    }
});

/** La base «delibera» con il permesso: la delibera si sceglie, e il riferimento è la sua frase. */
const baseDallaDelibera = computed(() => conLaDelibera.value && modulo.value.modo === 'spesa' && modulo.value.natura === 'accessorio' && modulo.value.base === 'delibera');
watch(delibera, (d) => { modulo.value.riferimento = d ? d.frase : ''; });

/** La spesa già fatturata scelta: il posto è quello della fattura, e non si cambia. */
const spesaScelta = computed<Spesa | null>(() => (props.origine?.tipo === 'persona' && modulo.value.modo === 'spesa'
    ? (proposta.value?.spese ?? []).find((x) => x.riga_fattura_id === modulo.value.spesa) ?? null : null));
const doveDellaSpesa = computed(() => spesaScelta.value?.dove ?? null);
const doveScelto = computed(() => (proposta.value?.dove.scelte ?? []).find((x) => chiaveDove(x) === modulo.value.dove) ?? null);

const unitaDellaPersona = computed<Unita[]>(() => (Array.isArray(proposta.value?.unita) ? proposta.value!.unita as Unita[] : []));
// Le voci dei menu: la riga della fattura detta per intero, e le gestioni con la loro chiave.
const speseDelMenu = computed(() => (proposta.value?.spese ?? []).map((s) => ({ id: s.riga_fattura_id,
    etichetta: `${s.unita} · ${s.descrizione || 'senza descrizione'} · fattura ${s.fattura} · da chiedere ${euroTesto(s.resta_cents)}` })));
const doveDelMenu = computed(() => (proposta.value?.dove.scelte ?? []).map((d) => ({ chiave: chiaveDove(d), nome: d.nome })));
// Il titolo: «Nuovo addebito» dall'estratto conto; dal piano e dal conguaglio il nome del pulsante che ha aperto la finestra.
const titolo = computed(() => (props.origine?.tipo === 'persona' ? 'Nuovo addebito' : 'Addebita a una persona'));
/** A chi va, per il sottotitolo e il piede: la persona dell'estratto conto, o quella scelta fra «Chi lo paga». */
const chi = computed(() => (props.origine?.tipo === 'persona' ? proposta.value?.persona?.nome ?? null
    : (proposta.value?.persone ?? []).find((p) => p.anagrafica_id === modulo.value.persona)?.nome ?? null));
// Le due barre dell'estratto conto, e il tipo di una spesa per il ritardo con i nomi corti.
const scelteDelModo = computed(() => [
    { valore: 'contributo', etichetta: 'Un contributo', testid: 'modo-contributo' },
    { valore: 'spesa', etichetta: 'Una spesa già fatturata', spenta: !(proposta.value?.spese ?? []).length, testid: 'modo-spesa' },
]);
const scelteDellaNatura = [
    { valore: 'contributo', etichetta: 'Spesa dell\'unità', testid: 'natura-contributo' },
    { valore: 'accessorio', etichetta: 'Spesa per il ritardo', intero: 'Spesa per il ritardo (sollecito, legale)', testid: 'natura-accessorio' },
];
const sceltaDelTipo = computed(() => (proposta.value?.tipi ?? []).map((t) => ({ valore: t.valore, etichetta: nomeCortoDelTipo(t), intero: t.nome })));
const basiDelMenu = computed(() => (proposta.value?.basi ?? []).map((b) => ({ valore: b.valore, etichetta: b.nome.charAt(0).toUpperCase() + b.nome.slice(1) })));
const spesaPerIlRitardo = computed(() => props.origine?.tipo === 'persona' && modulo.value.modo === 'spesa' && modulo.value.natura === 'accessorio');
// Per il piede: quanti addebiti e quanto, con le cifre scritte lette come le legge il server.
const daAddebitare = computed(() => {
    const cifre = (props.origine?.tipo === 'piano' ? modulo.value.voci.filter((v) => v.scelta).map((v) => v.importo) : [modulo.value.importo]).map(centesimiDaImporto);

    return { quanti: cifre.length, totale: cifre.every((c) => c > 0) ? cifre.reduce((s, c) => s + c, 0) : 0 };
});
/** I campi che la finestra mostra adesso: l'errore di un altro campo resta in fondo. Dal piano importo e causale sono per voce, e restano in fondo. */
function campiMostrati(): Set<CampoDellaSpesa> {
    const mostrati: CampoDellaSpesa[] = ['data', 'scadenza', 'gestione'];
    if (props.origine?.tipo !== 'piano') mostrati.push('importo', 'causale');
    if (props.origine?.tipo !== 'persona') mostrati.push('persona');
    if (props.origine?.tipo === 'persona' && modulo.value.modo === 'spesa') mostrati.push('spesa');
    if (spesaPerIlRitardo.value) mostrati.push('tipo', 'base', 'riferimento', 'delibera');

    return new Set(mostrati);
}

function vociDaMandare(): Array<Record<string, unknown>> {
    const o = props.origine;
    const m = modulo.value;
    const base = { anagrafica_id: m.persona, scadenza: m.scadenza };
    if (o?.tipo === 'piano') {
        return m.voci.filter((v) => v.scelta).map((v) => ({ ...base, immobile_id: m.unita, importo: v.importo, causale: v.testo, chiave: v.chiave,
            piano_origine_id: v.piano_origine_id, conto_id: v.conto_id }));
    }
    if (o?.tipo === 'conguaglio') {
        return [{ ...base, immobile_id: m.unita, importo: m.importo, causale: m.causale, gestione_origine_id: o.gestioneId, esercizio_origine_id: o.esercizioId }];
    }
    if (m.modo === 'spesa') {
        return [{ ...base, immobile_id: m.unita, importo: m.importo, causale: m.causale, riga_fattura_id: m.spesa, natura: m.natura,
            // Il tipo, la base e il riferimento di una spesa per il ritardo, solo quelli scelti: con la fattura sono facoltativi.
            ...(m.natura === 'accessorio' ? Object.fromEntries(Object.entries({ tipo_accessorio: m.tipo, base: m.base, riferimento: m.riferimento }).filter(([, v]) => v !== '')) : {}) }];
    }

    return [{ ...base, immobile_id: m.unita, importo: m.importo, causale: m.causale }];
}

const pronto = computed(() => {
    const m = modulo.value;
    const dove = daChiaveDove(m.dove);
    if (!dove || m.persona === null || m.unita === null || !m.scadenza || !m.data) {
        return false;
    }
    if (props.origine?.tipo === 'piano') {
        return m.voci.some((v) => v.scelta && v.importo.trim() !== '' && v.testo.trim() !== '');
    }
    if (props.origine?.tipo === 'persona' && m.modo === 'spesa' && m.spesa === null) {
        return false;
    }
    if (baseDallaDelibera.value && delibera.value === null) {
        return false;
    }

    return m.importo.trim() !== '' && m.causale.trim() !== '';
});

const comEOra = computed(() => JSON.stringify([modulo.value, delibera.value?.id ?? null]));
const appenaRegistrato = computed(() => registrato.value === comEOra.value);

async function registra() {
    const dove = daChiaveDove(modulo.value.dove);
    if (!dove || appenaRegistrato.value) {
        return;
    }
    errore.value = null;
    errori.value = {};
    esito.value = null;
    inCorso.value = true;
    const mostrati = campiMostrati();
    try {
        const r = (await axios.post(rotta('store'), { ...dove, data: modulo.value.data, voci: vociDaMandare(),
            ...(baseDallaDelibera.value && delibera.value ? { delibera_id: delibera.value.id } : {}) })).data;
        esito.value = r.messaggio;
        emit('fatto');
        if (props.origine?.tipo === 'persona') {
            // Le spese da chiedere sono cambiate: si rileggono, con la stessa persona.
            modulo.value = { ...modulo.value, importo: '', causale: '', spesa: null };
        }
        await leggi();
        await nextTick();
        registrato.value = comEOra.value;
    } catch (e) {
        const { campi, resto } = erroriDellaSpesa(e, mostrati);
        errori.value = campi;
        errore.value = resto ?? (Object.keys(campi).length ? null : frasePerErrore(e, 'L\'addebito non è stato registrato. Riprova.'));
    } finally {
        inCorso.value = false;
        await nextTick();
        corpo.value?.querySelector('[data-testid="esito"], [data-testid="errore"], [data-testid^="errore-"]')?.scrollIntoView?.({ block: 'nearest' });
    }
}

const etichetta = 'mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300';
const bordoErrore = 'border-rose-500 dark:border-rose-500';
const bordoErroreMenu = '[&_[class*=dropdown-toggle]]:border-rose-500!';
</script>

<template>
    <Dialog :open="open" @update:open="(v: boolean) => emit('update:open', v)">
        <!-- All'apertura il cursore non va in un menu, che prendendolo si aprirebbe da sé. -->
        <DialogContent :class="[CONTENUTO, 'sm:max-w-[592px]']" data-testid="finestra-addebito" @open-auto-focus.prevent @interact-outside="restaSeNelMenu">
            <DialogHeader :class="[TESTA, 'gap-0.5']">
                <DialogTitle class="text-base" data-testid="titolo-finestra">{{ titolo }}</DialogTitle>
                <DialogDescription class="text-xs" data-testid="a-chi">
                    <template v-if="!proposta">{{ errore ? '' : 'Un momento…' }}</template>
                    <template v-else-if="chi">A <strong class="font-semibold text-slate-900 dark:text-white">{{ chi }}</strong> · fuori dal riparto, con la sua scadenza</template>
                    <template v-else>Fuori dal riparto, con la sua scadenza</template>
                </DialogDescription>
            </DialogHeader>

            <div ref="corpo" :class="[CORPO, 'min-w-0']">
                <div v-if="proposta" data-testid="modulo-addebito">
                    <div :class="GRUPPO">
                        <p :class="TITOLO_GRUPPO" data-testid="titolo-gruppo">Che cosa addebiti</p>

                        <!-- Dal piano: le quote non assegnate di un'unità, una riga per voce -->
                        <div v-if="origine?.tipo === 'piano'" class="space-y-2" data-testid="voci">
                            <p class="text-xs text-slate-500 dark:text-slate-400">Unità: <strong class="text-slate-900 dark:text-slate-100">{{ (proposta.unita as Unita).nome }}</strong></p>
                            <div v-for="v in modulo.voci" :key="v.chiave" class="space-y-1.5 rounded-lg border border-slate-200 p-2.5 text-xs dark:border-slate-700" data-testid="voce">
                                <div class="flex flex-wrap items-center gap-2">
                                    <Checkbox :model-value="v.scelta" :disabled="v.resta_cents === 0" :aria-label="`Addebita: ${v.causale}`" @update:model-value="(x: any) => (v.scelta = !!x)" />
                                    <span class="min-w-0 flex-1">{{ v.causale }}</span>
                                    <span class="relative block">
                                        <span class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-500" aria-hidden="true">€</span>
                                        <Input v-model="v.importo" inputmode="decimal" autocomplete="off" :disabled="!v.scelta" class="h-8 w-[110px] pl-6 text-xs" aria-label="Importo da addebitare" />
                                    </span>
                                </div>
                                <p class="pl-6 text-slate-500 dark:text-slate-400" data-testid="resta">
                                    Quota non assegnata {{ euroTesto(v.importo_cents) }}<template v-if="v.addebitato_cents">, già addebitati {{ euroTesto(v.addebitato_cents) }}</template>: si addebitano al più {{ euroTesto(v.resta_cents) }}.
                                </p>
                                <label class="block pl-6"><span :class="etichetta">Causale</span>
                                    <Input v-model="v.testo" :disabled="!v.scelta" :maxlength="CAUSALE_ADDEBITO_MASSIMA" class="h-8 text-xs" /></label>
                            </div>
                        </div>

                        <!-- Dall'estratto conto: un contributo, o una spesa di una sola unità già fatturata -->
                        <template v-else-if="origine?.tipo === 'persona'">
                            <BarraDelleScelte v-model="modulo.modo" legenda="Che cosa addebiti" :scelte="scelteDelModo" />
                            <template v-if="modulo.modo === 'spesa'">
                                <div class="menu-campo min-w-0 text-sm" :class="errori.spesa ? bordoErroreMenu : ''" data-testid="spesa">
                                    <label :class="etichetta" for="spesa-dell-addebito">La riga della fattura</label>
                                    <v-select input-id="spesa-dell-addebito" :model-value="modulo.spesa" :options="speseDelMenu" label="etichetta" :reduce="(s: { id: number }) => s.id"
                                        :searchable="false" :clearable="false" placeholder="Scegli la riga della fattura" append-to-body :calculate-position="menuFuoriDallaFinestra"
                                        class="w-full min-w-0 [&_[class*=dropdown-toggle]]:min-h-9!" @update:model-value="(v: number) => (modulo.spesa = v)" />
                                </div>
                                <ErroreDelCampo :testo="errori.spesa" data-testid="errore-spesa" />
                                <p :class="AIUTO" data-testid="frase-della-spesa">Esce dalle spese anticipate per l'unità: il conguaglio la conta chiesta una volta sola.</p>
                                <BarraDelleScelte v-model="modulo.natura" legenda="La natura della spesa" :scelte="scelteDellaNatura" />
                                <template v-if="modulo.natura === 'accessorio'">
                                    <BarraDelleScelte v-model="modulo.tipo" legenda="Che spesa per il ritardo" :scelte="sceltaDelTipo" :invalida="!!errori.tipo" data-testid="tipo" />
                                    <ErroreDelCampo :testo="errori.tipo" data-testid="errore-tipo" />
                                </template>
                            </template>
                            <div v-else class="menu-campo min-w-0 text-sm" data-testid="unita">
                                <label :class="etichetta" for="unita-dell-addebito">Unità</label>
                                <v-select input-id="unita-dell-addebito" :model-value="modulo.unita" :options="unitaDellaPersona" label="nome" :reduce="(u: Unita) => u.id"
                                    :searchable="false" :clearable="false" append-to-body :calculate-position="menuFuoriDallaFinestra" class="w-full min-w-0 [&_[class*=dropdown-toggle]]:min-h-9!"
                                    @update:model-value="(v: number) => (modulo.unita = v)" />
                            </div>
                            <p v-if="!unitaDellaPersona.length" :class="ARANCIO" data-testid="senza-unita"><AlertTriangle class="mt-px h-3.5 w-3.5 shrink-0" />{{ proposta.persona?.nome }} non è e non è stato titolare di un'unità di questo condominio: un addebito va a chi ha un'unità.</p>
                        </template>

                        <!-- Dal conguaglio: quello che resta delle spese non attribuite -->
                        <div v-else class="menu-campo min-w-0 text-sm" data-testid="unita">
                            <label :class="etichetta" for="unita-dell-addebito">Unità</label>
                            <v-select input-id="unita-dell-addebito" :model-value="modulo.unita" :options="(proposta.unita as Unita[])" label="nome" :reduce="(u: Unita) => u.id"
                                :searchable="false" :clearable="false" placeholder="Scegli l'unità" append-to-body :calculate-position="menuFuoriDallaFinestra"
                                class="w-full min-w-0 [&_[class*=dropdown-toggle]]:min-h-9!" @update:model-value="(v: number) => (modulo.unita = v)" />
                        </div>
                    </div>

                    <!-- Una spesa per il ritardo fatturata: su che cosa si fonda, come in «Spese del ritardo» -->
                    <div v-if="spesaPerIlRitardo" :class="GRUPPO" data-testid="base-della-spesa">
                        <p :class="TITOLO_GRUPPO" data-testid="titolo-gruppo">Su che cosa si fonda</p>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-[234px_minmax(0,1fr)] sm:gap-2">
                            <div class="menu-campo min-w-0 text-sm" :class="errori.base ? bordoErroreMenu : ''" data-testid="base">
                                <label class="sr-only" for="base-dell-addebito">Su che cosa si fonda</label>
                                <v-select input-id="base-dell-addebito" :model-value="modulo.base || null" :options="basiDelMenu" label="etichetta" :reduce="(b: Scelta) => b.valore"
                                    :searchable="false" :clearable="false" placeholder="Scegli la base" append-to-body :calculate-position="menuLargoQuantoLeVoci"
                                    class="w-full min-w-0 [&_[class*=dropdown-toggle]]:min-h-9! [&_input]:px-0!" @update:model-value="(v: string) => (modulo.base = v)" />
                            </div>
                            <Input v-if="!baseDallaDelibera" v-model="modulo.riferimento" maxlength="255" class="h-9 min-w-0 text-sm" :class="errori.riferimento ? bordoErrore : ''"
                                aria-label="Il riferimento (l'articolo, la data e il verbale, il numero del provvedimento)" placeholder="Riferimento: articolo, verbale, provvedimento"
                                :aria-invalid="!!errori.riferimento" data-testid="riferimento" />
                        </div>
                        <div v-if="baseDallaDelibera" class="space-y-1" data-testid="base-dalla-delibera">
                            <ScegliLaDelibera v-model="delibera" :condominio-id="condominioId" :condominio-nome="proposta.condominio ?? ''" ruolo="base" per-questo="questa spesa" />
                            <p :class="AIUTO">Il riferimento è la frase della delibera.</p>
                        </div>
                        <ErroreDelCampo :testo="errori.base" data-testid="errore-base" />
                        <ErroreDelCampo :testo="errori.riferimento" data-testid="errore-riferimento" />
                        <ErroreDelCampo :testo="errori.delibera" data-testid="errore-delibera" />
                        <p :class="AIUTO" data-testid="base-si-legge">{{ FRASE_BASE_BREVE }}</p>
                        <p v-for="a in avvisiDi(proposta.avvisi, modulo.tipo, modulo.base)" :key="a" :class="ARANCIO" data-testid="avviso"><AlertTriangle class="mt-px h-3.5 w-3.5 shrink-0" />{{ a }}</p>
                    </div>

                    <!-- Chi lo paga: la proposta per prima, con il perché -->
                    <fieldset v-if="origine?.tipo !== 'persona'" :class="GRUPPO" data-testid="persone">
                        <legend class="sr-only">Chi lo paga</legend>
                        <p :class="TITOLO_GRUPPO" data-testid="titolo-gruppo" aria-hidden="true">Chi lo paga</p>
                        <p v-if="!(proposta.persone ?? []).length" class="text-xs" data-testid="nessuna-persona">L'unità non ha e non ha avuto un proprietario, un nudo proprietario o un usufruttuario: aggiungi il titolare all'unità.</p>
                        <p v-else-if="proposta.nessuna_proposta" :class="ARANCIO" data-testid="nessuna-proposta">
                            <AlertTriangle class="mt-px h-3.5 w-3.5 shrink-0" /><span><strong>Nessuna persona proposta.</strong> {{ proposta.nessuna_proposta }}</span>
                        </p>
                        <label v-for="(p, i) in proposta.persone" :key="p.anagrafica_id" class="flex cursor-pointer items-start gap-2.5 rounded-lg border px-3 py-2"
                            :class="modulo.persona === p.anagrafica_id ? 'border-slate-900 dark:border-slate-200' : 'border-slate-200 dark:border-slate-700'" data-testid="persona">
                            <input v-model="modulo.persona" type="radio" name="chi-paga-l-addebito" :value="p.anagrafica_id" class="mt-0.5 h-4 w-4 shrink-0 accent-slate-900 dark:accent-white" />
                            <span class="min-w-0">
                                <span class="block text-sm font-semibold text-slate-900 dark:text-slate-100">{{ p.nome }}<span v-if="i === 0 && !proposta.nessuna_proposta" class="font-normal text-slate-500 dark:text-slate-400"> (la proposta)</span></span> <span class="block text-xs text-slate-500 dark:text-slate-400">{{ p.perche }}</span>
                            </span>
                        </label>
                        <ErroreDelCampo :testo="errori.persona" data-testid="errore-persona" />
                        <p :class="AIUTO">{{ FRASE_CHI }}</p>
                    </fieldset>

                    <div :class="GRUPPO">
                        <p :class="TITOLO_GRUPPO" data-testid="titolo-gruppo">Quanto e quando</p>
                        <div v-if="origine?.tipo !== 'piano'" class="grid grid-cols-1 gap-3 sm:grid-cols-[130px_minmax(0,1fr)]">
                            <label class="block min-w-0">
                                <span :class="etichetta">Importo<span class="sr-only"> in euro</span></span>
                                <span class="relative block">
                                    <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-sm text-slate-500 dark:text-slate-400" aria-hidden="true">€</span>
                                    <Input v-model="modulo.importo" inputmode="decimal" autocomplete="off" class="h-9 pl-7 text-sm" :class="errori.importo ? bordoErrore : ''"
                                        :aria-invalid="!!errori.importo" data-testid="importo" />
                                </span>
                            </label>
                            <label class="block min-w-0"><span :class="etichetta">Causale</span>
                                <Input v-model="modulo.causale" :maxlength="CAUSALE_ADDEBITO_MASSIMA" class="h-9 text-sm" :class="errori.causale ? bordoErrore : ''" :aria-invalid="!!errori.causale" data-testid="causale" />
                            </label>
                        </div>
                        <ErroreDelCampo :testo="errori.importo" data-testid="errore-importo" />
                        <ErroreDelCampo :testo="errori.causale" class="sm:pl-[142px]" data-testid="errore-causale" />
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div class="min-w-0"><span :class="etichetta">Data dell'addebito</span>
                                <CampoGiorno v-model="modulo.data" :min="doveScelto?.inizio" :max="doveScelto?.fine" aria-label="Data dell'addebito" class="h-9 text-sm" data-testid="data" />
                            </div>
                            <div class="min-w-0"><span :class="etichetta">Scadenza</span>
                                <CampoGiorno v-model="modulo.scadenza" aria-label="Scadenza" class="h-9 text-sm" data-testid="scadenza" />
                            </div>
                        </div>
                        <ErroreDelCampo :testo="errori.data" data-testid="errore-data" />
                        <ErroreDelCampo :testo="errori.scadenza" class="sm:justify-end" data-testid="errore-scadenza" />
                        <p :class="AIUTO" data-testid="aiuto-date">La data è quella della scrittura nell'esercizio; la scadenza è il giorno entro cui versa.</p>
                    </div>

                    <div :class="GRUPPO">
                        <p :class="TITOLO_GRUPPO" data-testid="titolo-gruppo">Dove</p>
                        <!-- Tutta la riga: il nome della gestione con il suo esercizio si legge per intero. -->
                        <div class="menu-campo min-w-0 text-sm" :class="errori.gestione ? bordoErroreMenu : ''" data-testid="dove">
                            <label :class="etichetta" for="gestione-dell-addebito">Gestione</label>
                            <v-select input-id="gestione-dell-addebito" :model-value="modulo.dove || null" :options="doveDelMenu" label="nome" :reduce="(d: { chiave: string }) => d.chiave"
                                :searchable="false" :clearable="false" :disabled="!!doveDellaSpesa" append-to-body :calculate-position="menuFuoriDallaFinestra"
                                class="w-full min-w-0 [&_[class*=dropdown-toggle]]:min-h-9!" @update:model-value="(v: string) => (modulo.dove = v)" />
                        </div>
                        <ErroreDelCampo :testo="errori.gestione" data-testid="errore-gestione" />
                        <p v-if="doveDellaSpesa" :class="AIUTO" data-testid="dove-della-spesa">La spesa è della fattura {{ spesaScelta?.fattura }}: l'addebito si scrive in {{ doveDellaSpesa.nome }}, l'esercizio della fattura.</p>
                        <p v-if="!proposta.dove.scelte.length" :class="ARANCIO" data-testid="senza-esercizio"><AlertTriangle class="mt-px h-3.5 w-3.5 shrink-0" />Non c'è un esercizio aperto: l'addebito si registra in un esercizio aperto.</p>
                    </div>
                </div>
                <p v-if="esito" class="pb-3 text-xs text-emerald-800 dark:text-emerald-300" data-testid="esito">{{ esito }}</p>
                <ErroreDelCampo :testo="errore" class="py-3" data-testid="errore" />
            </div>

            <div :class="PIEDE">
                <p :class="RIEPILOGO" data-testid="riepilogo-addebito">
                    <Loader2 v-if="inCorso" class="h-3.5 w-3.5 shrink-0 animate-spin" data-testid="lavoro-in-corso" />
                    <span v-if="proposta && daAddebitare.quanti === 1">Un addebito<template v-if="daAddebitare.totale > 0"> di <strong class="text-slate-900 dark:text-white">{{ euroTesto(daAddebitare.totale) }}</strong></template><template v-if="chi"> a {{ chi }}</template></span>
                    <span v-else-if="proposta && daAddebitare.quanti > 1">{{ daAddebitare.quanti }} addebiti<template v-if="chi"> a {{ chi }}</template><template v-if="daAddebitare.totale > 0">: in tutto <strong class="text-slate-900 dark:text-white">{{ euroTesto(daAddebitare.totale) }}</strong></template></span>
                    <span v-else-if="proposta">Nessun addebito: scegli almeno una voce</span>
                </p>
                <div :class="PULSANTI">
                    <Button variant="outline" data-testid="annulla-addebito" @click="emit('update:open', false)">{{ appenaRegistrato ? 'Chiudi' : 'Annulla' }}</Button>
                    <Button :disabled="inCorso || !pronto || appenaRegistrato" data-testid="registra-addebito" @click="registra">Registra l'addebito</Button>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
