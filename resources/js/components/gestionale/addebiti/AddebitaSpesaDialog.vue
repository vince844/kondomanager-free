<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Spese del ritardo»: una spesa per il ritardo (sollecito, spese legali, altro) pagata dal condominio senza una riga sull'unità, a una persona o a
 * tante insieme (dall'elenco «Rate scadute»: la cifra uguale per tutti, la base scritta una volta, una rata per persona). Il server propone per ognuno
 * l'unità su cui si scrive, le gestioni di oggi con le loro voci, i tipi, le basi e gli avvisi di ogni coppia; l'amministratore sceglie il tipo, la
 * base, la voce che riceve il denaro quando è versato. Niente è già scelto. Gli importi si scrivono in euro: il server li porta in centesimi; il piede
 * li legge come il server solo per dire quanto si sta per addebitare.
 *
 * Con la base «una delibera dell'assemblea» e «Gestisce le assemblee», la delibera si sceglie con «Scegli la delibera»: il riferimento è la sua frase, e
 * ogni quota addebitata si lega alla delibera (§1.4 del progetto della tappa 2).
 *
 * La forma è quella delle finestre del programma (`components/assemblee/verbale/finestra.ts`): in alto sotto il titolo la persona, il contenuto a gruppi
 * che scorre dentro, il piede fisso con il riepilogo e i pulsanti. Un errore del server va sotto il campo di cui parla.
 *
 * Dopo un addebito riuscito i campi restano pieni: il pulsante si spegne finché non si cambia qualcosa, così un secondo clic non addebita di nuovo, e
 * «Annulla» diventa «Chiudi».
 */
import { CAUSALE_ADDEBITO_MASSIMA } from '@/lib/causaleRiga';
import { computed, nextTick, ref, watch } from 'vue';
import axios from 'axios';
import { AlertTriangle, Loader2 } from 'lucide-vue-next';
import vSelect from 'vue-select';
import 'vue-select/dist/vue-select.css';
import { usePermission } from '@/composables/permissions';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import CampoGiorno from '@/components/CampoGiorno.vue';
import BarraDelleScelte from '@/components/gestionale/addebiti/BarraDelleScelte.vue';
import ErroreDelCampo from '@/components/gestionale/addebiti/ErroreDelCampo.vue';
import {
    AIUTO, ARANCIO, CONTENUTO, CORPO, GRUPPO, menuFuoriDallaFinestra, menuLargoQuantoLeVoci, PIEDE, PULSANTI, restaSeNelMenu, RIEPILOGO, TESTA, TITOLO_GRUPPO,
} from '@/components/assemblee/verbale/finestra';
import { frasePerErrore } from '@/lib/gestionale/incassi/ricevute';
import {
    FRASE_BASE_BREVE, FRASE_GIA_FATTURATA, avvisiDi, causaleDiSerie, erroriDellaSpesa, nomeCortoDelTipo, type CampoDellaSpesa, type Scelta,
} from '@/lib/gestionale/addebiti/accessori';
import { centesimiDaImporto } from '@/lib/gestionale/pianiRate/totaliPerTipo';
import { euroTesto } from '@/lib/gestionale/debiti/rateScadute';
import ScegliLaDelibera from '@/components/assemblee/ScegliLaDelibera.vue';
import { gestisceLeAssemblee } from '@/lib/assemblee/permessi';
import type { DeliberaDelMenu } from '@/types/assemblee';

interface PersonaDellaSpesa { anagrafica_id: number; nome: string; immobile_id: number | null; unita: string | null; perche: string | null }
interface Voce { id: number; nome: string; entrata: boolean }
interface Gestione { gestione_id: number; esercizio_id: number; nome: string; voci: Voce[] }
interface Proposta {
    persone: PersonaDellaSpesa[]; dove: { proposta: number | null; scelte: Gestione[] }; tipi: Scelta[]; basi: Scelta[];
    avvisi: Record<string, Record<string, string[]>>; oggi: string;
    /** Il nome del condominio, per le frasi di «Scegli la delibera». */
    condominio?: string;
}

const props = defineProps<{
    open: boolean; condominioId: number;
    /** Le persone scelte; null, tutte quelle dei filtri dell'elenco, che il server rilegge. */
    persone: number[] | null; filtri?: Record<string, unknown>;
}>();
const emit = defineEmits<{ (e: 'update:open', v: boolean): void; (e: 'fatto'): void }>();

const permessi = usePermission();
const { generateRoute } = permessi;
const conLaDelibera = computed(() => gestisceLeAssemblee(permessi));
const delibera = ref<DeliberaDelMenu | null>(null);
const proposta = ref<Proposta | null>(null);
const errore = ref<string | null>(null);
const errori = ref<Partial<Record<CampoDellaSpesa, string>>>({});
const esito = ref<string | null>(null);
const inCorso = ref(false);
const corpo = ref<HTMLElement | null>(null);
let numeroLettura = 0;

const vuoto = () => ({ tipo: '', base: '', riferimento: '', importo: '', causale: '', gestione: null as number | null, voce: null as number | null, scadenza: '' });
// I campi che la finestra mostra: l'errore di un altro campo resta in fondo.
const CAMPI_MOSTRATI = new Set<CampoDellaSpesa>(['tipo', 'importo', 'causale', 'scadenza', 'base', 'riferimento', 'delibera', 'gestione', 'voce']);
const modulo = ref(vuoto());
// Il modulo com'era quando l'ultimo addebito è riuscito: finché resta così, è già registrato.
const registrato = ref<string | null>(null);

async function leggi() {
    const numero = ++numeroLettura;
    errore.value = null;
    try {
        const params = props.persone !== null ? { persone: props.persone } : { tutte: 1, filtri: props.filtri ?? {} };
        const r = (await axios.get(route(generateRoute('gestionale.addebiti.spese.proposta'), { condominio: props.condominioId }), { params })).data as Proposta;
        if (numero !== numeroLettura) {
            return;
        }
        proposta.value = r;
        modulo.value = { ...vuoto(), gestione: r.dove.proposta, scadenza: r.oggi };
        delibera.value = null;
    } catch (e) {
        if (numero === numeroLettura) {
            errore.value = frasePerErrore(e, 'La proposta non si è caricata. Riprova.');
        }
    }
}

watch(() => props.open, (aperta) => {
    if (aperta) {
        proposta.value = null;
        esito.value = null;
        errori.value = {};
        registrato.value = null;
        leggi();
    }
}, { immediate: true });

// La causale proposta segue il tipo, finché l'amministratore non la scrive lui.
watch(() => modulo.value.tipo, (tipo, prima) => {
    const vecchia = causaleDiSerie(prima, proposta.value?.tipi ?? []);
    if (modulo.value.causale === '' || modulo.value.causale === vecchia) {
        modulo.value.causale = causaleDiSerie(tipo, proposta.value?.tipi ?? []);
    }
});

/** La base «delibera» con il permesso: la delibera si sceglie, e il riferimento è la sua frase. */
const baseDallaDelibera = computed(() => conLaDelibera.value && modulo.value.base === 'delibera');
watch(delibera, (d) => { modulo.value.riferimento = d ? d.frase : ''; });
const gestione = computed(() => proposta.value?.dove.scelte.find((g) => g.gestione_id === modulo.value.gestione) ?? null);
watch(() => modulo.value.gestione, () => { modulo.value.voce = null; });
// Le voci del menu della voce: il nome, e «(entrata)» per una voce di entrata.
const vociDelMenu = computed(() => (gestione.value?.voci ?? []).map((v) => ({ id: v.id, etichetta: `${v.nome}${v.entrata ? ' (entrata)' : ''}` })));
// Le basi nel menu, con l'iniziale maiuscola.
const basiDelMenu = computed(() => (proposta.value?.basi ?? []).map((b) => ({ valore: b.valore, etichetta: b.nome.charAt(0).toUpperCase() + b.nome.slice(1) })));
const conUnita = computed(() => (proposta.value?.persone ?? []).filter((p) => p.immobile_id !== null));
const senzaUnita = computed(() => (proposta.value?.persone ?? []).filter((p) => p.immobile_id === null));
// Sotto il titolo la persona, quando è una; con più persone l'elenco ha il suo gruppo «A chi va».
const sola = computed(() => {
    const persone = proposta.value?.persone ?? [];
    if (persone.length === 1) return persone[0];

    return conUnita.value.length === 1 ? conUnita.value[0] : null;
});
const conLElenco = computed(() => (proposta.value?.persone ?? []).length > 1 || senzaUnita.value.length > 0);
const avvisi = computed(() => avvisiDi(proposta.value?.avvisi, modulo.value.tipo, modulo.value.base));
const pronto = computed(() => {
    const m = modulo.value;

    return conUnita.value.length > 0 && m.tipo !== '' && m.base !== '' && m.importo.trim() !== '' && m.causale.trim() !== '' && gestione.value !== null && m.voce !== null && m.scadenza !== ''
        && (!baseDallaDelibera.value || delibera.value !== null);
});
// La barra delle scelte con i nomi corti dei tipi.
const sceltaDelTipo = computed(() => (proposta.value?.tipi ?? []).map((t) => ({ valore: t.valore, etichetta: nomeCortoDelTipo(t), intero: t.nome })));
const comEOra = computed(() => JSON.stringify([modulo.value, delibera.value?.id ?? null]));
const appenaRegistrato = computed(() => registrato.value === comEOra.value);
// Solo per il piede: la cifra scritta, letta come la legge il server.
const centesimi = computed(() => centesimiDaImporto(modulo.value.importo));

async function registra() {
    const g = gestione.value;
    if (!g || !pronto.value || appenaRegistrato.value) {
        return;
    }
    errore.value = null;
    errori.value = {};
    esito.value = null;
    inCorso.value = true;
    const m = modulo.value;
    const inviato = comEOra.value;
    try {
        const r = (await axios.post(route(generateRoute('gestionale.addebiti.store'), { condominio: props.condominioId }), {
            gestione_id: g.gestione_id, esercizio_id: g.esercizio_id,
            ...(baseDallaDelibera.value && delibera.value ? { delibera_id: delibera.value.id } : {}),
            voci: conUnita.value.map((p) => ({ anagrafica_id: p.anagrafica_id, immobile_id: p.immobile_id, importo: m.importo, causale: m.causale, scadenza: m.scadenza,
                natura: 'accessorio', tipo_accessorio: m.tipo, base: m.base, riferimento: m.riferimento || null, conto_id: m.voce })),
        })).data;
        esito.value = r.messaggio;
        registrato.value = inviato;
        emit('fatto');
    } catch (e) {
        const { campi, resto } = erroriDellaSpesa(e, CAMPI_MOSTRATI);
        errori.value = campi;
        errore.value = resto ?? (Object.keys(campi).length ? null : frasePerErrore(e, 'La spesa non è stata addebitata. Riprova.'));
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
        <DialogContent :class="[CONTENUTO, 'sm:max-w-[592px]']" data-testid="finestra-spesa" @open-auto-focus.prevent @interact-outside="restaSeNelMenu">
            <DialogHeader :class="[TESTA, 'gap-0.5']">
                <DialogTitle class="text-base" data-testid="titolo-finestra">Spese del ritardo</DialogTitle>
                <DialogDescription class="text-xs" data-testid="a-chi">
                    <template v-if="!proposta">{{ errore ? '' : 'Un momento…' }}</template>
                    <template v-else-if="sola">A <strong class="font-semibold text-slate-900 dark:text-white">{{ sola.nome }}</strong><template v-if="sola.unita"> · {{ sola.unita }}</template></template>
                    <template v-else-if="conUnita.length">A {{ conUnita.length }} persone: una rata ciascuna, la stessa cifra</template>
                    <template v-else>Nessuna di queste persone ha un'unità</template>
                </DialogDescription>
            </DialogHeader>

            <div ref="corpo" :class="[CORPO, 'min-w-0']">
                <div v-if="proposta" data-testid="modulo-spesa">
                    <div v-if="conLElenco" :class="GRUPPO" data-testid="persone-spesa">
                        <p :class="TITOLO_GRUPPO">A chi va</p>
                        <div class="max-h-32 space-y-1 overflow-y-auto text-xs">
                            <p v-for="p in conUnita" :key="p.anagrafica_id"><strong>{{ p.nome }}</strong> · {{ p.unita }}</p>
                            <p v-for="p in senzaUnita" :key="p.anagrafica_id" class="text-amber-700 dark:text-amber-400" data-testid="senza-unita"><strong>{{ p.nome }}</strong>: {{ p.perche }}</p>
                        </div>
                    </div>

                    <div :class="GRUPPO">
                        <p :class="TITOLO_GRUPPO" data-testid="titolo-gruppo">La spesa</p>
                        <BarraDelleScelte v-model="modulo.tipo" legenda="La spesa" :scelte="sceltaDelTipo" :invalida="!!errori.tipo" data-testid="tipo" />
                        <ErroreDelCampo :testo="errori.tipo" data-testid="errore-tipo" />
                        <p :class="AIUTO" data-testid="gia-fatturata">{{ FRASE_GIA_FATTURATA }}</p>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-[130px_minmax(0,1fr)_140px]">
                            <label class="block min-w-0">
                                <span :class="etichetta"><span data-testid="etichetta-importo">{{ conUnita.length > 1 ? 'Importo per persona' : 'Importo' }}</span><span class="sr-only"> in euro</span></span>
                                <span class="relative block">
                                    <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-sm text-slate-500 dark:text-slate-400" aria-hidden="true">€</span>
                                    <Input v-model="modulo.importo" inputmode="decimal" autocomplete="off" class="h-9 pl-7 text-sm" :class="errori.importo ? bordoErrore : ''"
                                        :aria-invalid="!!errori.importo" data-testid="importo" />
                                </span>
                            </label>
                            <label class="block min-w-0"><span :class="etichetta">Causale</span>
                                <Input v-model="modulo.causale" :maxlength="CAUSALE_ADDEBITO_MASSIMA" class="h-9 text-sm" :class="errori.causale ? bordoErrore : ''" :aria-invalid="!!errori.causale" data-testid="causale" />
                            </label>
                            <div class="min-w-0"><span :class="etichetta">Scadenza</span>
                                <CampoGiorno v-model="modulo.scadenza" aria-label="Scadenza" class="h-9 text-sm" data-testid="scadenza" />
                            </div>
                        </div>
                        <!-- Gli errori di questa riga sotto la riga, ognuno su una riga sua, allineato al suo campo. -->
                        <ErroreDelCampo :testo="errori.importo" data-testid="errore-importo" />
                        <ErroreDelCampo :testo="errori.causale" class="sm:pl-[142px]" data-testid="errore-causale" />
                        <ErroreDelCampo :testo="errori.scadenza" class="sm:justify-end" data-testid="errore-scadenza" />
                    </div>

                    <div :class="GRUPPO">
                        <p :class="TITOLO_GRUPPO" data-testid="titolo-gruppo">Su che cosa si fonda</p>
                        <!-- La colonna della base larga quanto la voce più lunga, il riferimento il resto. -->
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-[234px_minmax(0,1fr)] sm:gap-2">
                            <div class="menu-campo min-w-0 text-sm" :class="errori.base ? bordoErroreMenu : ''" data-testid="base">
                                <label class="sr-only" for="base-della-spesa">Su che cosa si fonda</label>
                                <v-select input-id="base-della-spesa" v-model="modulo.base" :options="basiDelMenu" label="etichetta" :reduce="(b: Scelta) => b.valore"
                                    :searchable="false" :clearable="false" placeholder="Scegli la base" append-to-body :calculate-position="menuLargoQuantoLeVoci"
                                    class="w-full min-w-0 [&_[class*=dropdown-toggle]]:min-h-9! [&_input]:px-0!" />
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
                        <p v-for="a in avvisi" :key="a" :class="ARANCIO" data-testid="avviso"><AlertTriangle class="mt-px h-3.5 w-3.5 shrink-0" />{{ a }}</p>
                    </div>

                    <div :class="GRUPPO">
                        <p :class="TITOLO_GRUPPO" data-testid="titolo-gruppo">Dove va il denaro</p>
                        <!-- Una riga ciascuna: il nome della gestione con il suo esercizio si legge per intero. -->
                        <div class="grid grid-cols-1 gap-3">
                            <div class="menu-campo min-w-0 text-sm" :class="errori.gestione ? bordoErroreMenu : ''" data-testid="gestione">
                                <label :class="etichetta" for="gestione-della-spesa">Gestione</label>
                                <v-select input-id="gestione-della-spesa" :model-value="modulo.gestione" :options="proposta.dove.scelte" label="nome" :reduce="(g: Gestione) => g.gestione_id"
                                    :searchable="false" :clearable="false" append-to-body :calculate-position="menuFuoriDallaFinestra" class="w-full min-w-0 [&_[class*=dropdown-toggle]]:min-h-9!"
                                    @update:model-value="(v: number) => (modulo.gestione = v)" />
                            </div>
                            <div class="menu-campo min-w-0 text-sm" :class="errori.voce ? bordoErroreMenu : ''" data-testid="voce">
                                <label :class="etichetta" for="voce-della-spesa" title="La voce che riceve il denaro quando è versato">Voce<span class="sr-only"> che riceve il denaro quando è versato</span></label>
                                <v-select input-id="voce-della-spesa" :model-value="modulo.voce" :options="vociDelMenu" label="etichetta" :reduce="(v: { id: number }) => v.id"
                                    :searchable="false" :clearable="false" placeholder="Scegli la voce" append-to-body :calculate-position="menuFuoriDallaFinestra"
                                    class="w-full min-w-0 [&_[class*=dropdown-toggle]]:min-h-9!" @update:model-value="(v: number) => (modulo.voce = v)">
                                    <template #no-options>La gestione non ha voci.</template>
                                </v-select>
                            </div>
                        </div>
                        <ErroreDelCampo :testo="errori.gestione" data-testid="errore-gestione" />
                        <ErroreDelCampo :testo="errori.voce" data-testid="errore-voce" />
                        <p v-if="!proposta.dove.scelte.length" :class="ARANCIO" data-testid="senza-esercizio"><AlertTriangle class="mt-px h-3.5 w-3.5 shrink-0" />Non c'è un esercizio aperto che contiene oggi: la spesa si addebita in un esercizio aperto.</p>
                    </div>
                </div>
                <p v-if="esito" class="pb-3 text-xs text-emerald-800 dark:text-emerald-300" data-testid="esito">{{ esito }}</p>
                <ErroreDelCampo :testo="errore" class="py-3" data-testid="errore" />
            </div>

            <div :class="PIEDE">
                <p :class="RIEPILOGO" data-testid="riepilogo-spesa">
                    <Loader2 v-if="inCorso" class="h-3.5 w-3.5 shrink-0 animate-spin" data-testid="lavoro-in-corso" />
                    <span v-if="proposta && conUnita.length === 1">Un addebito<template v-if="centesimi > 0"> di <strong class="text-slate-900 dark:text-white">{{ euroTesto(centesimi) }}</strong></template> a {{ conUnita[0].nome }}</span>
                    <span v-else-if="proposta && conUnita.length > 1 && centesimi > 0">{{ conUnita.length }} addebiti di {{ euroTesto(centesimi) }}: in tutto <strong class="text-slate-900 dark:text-white">{{ euroTesto(centesimi * conUnita.length) }}</strong></span>
                    <span v-else-if="proposta && conUnita.length > 1">{{ conUnita.length }} addebiti, una rata per persona</span>
                    <span v-else-if="proposta">Nessun addebito</span>
                </p>
                <div :class="PULSANTI">
                    <Button variant="outline" data-testid="annulla-spesa" @click="emit('update:open', false)">{{ appenaRegistrato ? 'Chiudi' : 'Annulla' }}</Button>
                    <Button :disabled="inCorso || !pronto || appenaRegistrato" data-testid="registra-spesa" @click="registra">Addebita la spesa</Button>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
