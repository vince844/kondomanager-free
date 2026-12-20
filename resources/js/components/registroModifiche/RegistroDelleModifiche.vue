<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il corpo della pagina del registro delle modifiche (scena 2 della bozza, §14 del progetto della tappa 1), lo stesso per il condominio e per lo studio.
 *
 * - **Le tre card** (standard 4): il mese con quante modifiche e da quante persone; l'integrità con l'ultima verifica; la conservazione, che la pagina
 *   mette nello slot `conservazione`.
 * - **I filtri** «Cerca», poi (nello studio) il condominio, «Chi», «Su che cosa», «Che cosa è successo», «Periodo»: i menu dell'elenco delle segnalazioni
 *   (`MenuFiltroSelect`), con la ricerca dentro e la «x» che azzera; la scelta «tutti» è il segnaposto del menu. **Senza ricaricare la pagina**, una visita
 *   parziale delle sole righe e del riepilogo (`only`, `preserveState`, `preserveScroll`; standard 16).
 * - Una riga senza la firma del programma ha il badge rosso «Aggiunta fuori dal programma» e la frase che lo dice.
 * - **La tabella a colonne fisse** «Quando | Chi | Su che cosa | Che cosa è cambiato | ·», con «Storia» (il cassetto della scheda) o «Apri»; la riga annullata
 *   da un ripristino con il badge «Annullata dal ripristino del …». Al telefono ogni riga va in colonna, senza scorrimento di lato.
 * - **Un dato solo** con «Prima» e «Dopo» di due righe ciascuno (decisione 1452): quello tagliato apre il cassetto con i due testi interi
 *   (`ValoreCambiato` con `taglia`). Nella «Storia» restano interi.
 * - **Le pagine delle altre tabelle** (`PagineDelRegistro.vue`): il conto delle righe, «Righe per pagina» (20, 50, 100), «Pagina 2 di 7» e le quattro
 *   frecce. Una freccia o le righe per pagina chiedono le sole righe (una visita parziale, `only: ['righe']`); un filtro cambiato torna alla prima pagina e
 *   tiene le righe per pagina.
 *
 * Con `grafica-nuova` (il registro dello studio in Impostazioni, nella cornice delle altre impostazioni) le stesse parti in riquadri a sé, come l'elenco
 * delle segnalazioni: le card con il bordo del tema; la barra dei filtri nel suo riquadro, con i menu più stretti perché stia su una riga a 1280 pixel e a
 * destra quante righe in tutto; la tabella nel suo riquadro come quella delle email dei «Registri» (l'intestazione su una fascia grigia chiara, le
 * righe divise da una linea sottile) e sotto, fuori dal riquadro, il piede delle altre pagine (`BarraPaginazioneElenco.vue`); la frase su «Stampa»
 * sotto la tabella è nella guida. Senza (il registro del condominio nel gestionale) tutto resta com'era: il gestionale prende la grafica nuova con la 2.0.
 */
import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { CalendarClock, Clock, ListFilter, Search, ShieldCheck } from 'lucide-vue-next';
import MenuFiltroSelect, { type OpzioneFiltroSelect } from '@/components/MenuFiltroSelect.vue';
import StoriaCassetto from '@/components/registroModifiche/StoriaCassetto.vue';
import ValoreCambiato from '@/components/registroModifiche/ValoreCambiato.vue';
import PagineDelRegistro from '@/components/registroModifiche/PagineDelRegistro.vue';
import BarraPaginazioneElenco from '@/components/BarraPaginazioneElenco.vue';
import { testoModifiche, type FiltriDelRegistro, type PaginaDelleRighe, type RigaDellaPagina } from '@/lib/registroModifiche/registro';
import { RIGHE_PER_PAGINA, testoRighe } from '@/lib/registroModifiche/stampa';
import { PULSANTE_CHIARO, RIQUADRO } from '@/components/impostazioni/caselle/classi';

interface Scelta { valore: string; nome: string }
interface Riepilogo {
    mese: { nome: string; modifiche: number; frase: string };
    integrita: { stato: 'mai' | 'integro' | 'non_torna'; parola: string; frase: string };
}

const props = defineProps<{
    righe: PaginaDelleRighe;
    riepilogo: Riepilogo;
    scelte: { chi: Scelta[]; aree: Scelta[]; azioni: Scelta[]; mesi: Scelta[]; condomini: Scelta[] };
    filtri: FiltriDelRegistro;
    delloStudio: boolean;
    graficaNuova?: boolean;
}>();

const f = ref({
    chi: props.filtri.chi ?? '',
    area: props.filtri.area ?? '',
    azione: props.filtri.azione ?? '',
    mese: props.filtri.mese,
    cerca: props.filtri.cerca ?? '',
    condominio: props.filtri.condominio !== null ? String(props.filtri.condominio) : '',
});

/** I filtri nell'indirizzo: solo quelli scelti; le righe per pagina solo se non sono quelle di serie. */
const parametri = (perPagina: number = props.righe.per_page) => ({
    ...Object.fromEntries(Object.entries({ ...f.value }).filter(([, v]) => v !== '' && v !== null)),
    ...(perPagina && perPagina !== RIGHE_PER_PAGINA[0] ? { per_page: perPagina } : {}),
});

/** Un filtro cambiato: le righe, il riepilogo e i filtri, dalla prima pagina (senza `page`), con le stesse righe per pagina. */
function applica() {
    router.get(window.location.pathname, parametri(), {
        only: ['righe', 'riepilogo', 'filtri'], preserveState: true, preserveScroll: true, replace: true,
    });
}

/** Le pagine: le sole righe, con i filtri di adesso. Le righe per pagina cambiate tornano alla prima pagina. */
const opzioniDellaPagina = { only: ['righe'], preserveState: true, preserveScroll: true, replace: true };
const vaiAllaPagina = (pagina: number) => router.get(window.location.pathname, { ...parametri(), page: pagina }, opzioniDellaPagina);
const cambiaRighePerPagina = (righe: number) => router.get(window.location.pathname, parametri(righe), opzioniDellaPagina);

/** Le voci di un menu, senza quella «tutti» (il valore vuoto): «tutti» è il segnaposto, e la «x» ci torna. */
const opzioni = (lista: Scelta[]): OpzioneFiltroSelect[] => lista.filter((s) => s.valore !== '').map((s) => ({ value: s.valore, label: s.nome }));
/** Il nome della voce «tutti» che manda il server («Tutti», «Tutto», «Tutti i condomini»), per il segnaposto. */
const tutti = (lista: Scelta[], riserva: string) => lista.find((s) => s.valore === '')?.nome ?? riserva;

let attesa: ReturnType<typeof setTimeout> | null = null;
watch(() => [f.value.chi, f.value.area, f.value.azione, f.value.mese, f.value.condominio], () => applica());
watch(() => f.value.cerca, () => {
    if (attesa) clearTimeout(attesa);
    attesa = setTimeout(() => applica(), 350);
});

// Sul telefono i cinque menu in colonna prendevano tutto lo schermo: nella grafica nuova stanno chiusi sotto «Filtri», che dice quanti sono accesi.
const menuAperti = ref(false);
const menuAccesi = computed(() => [f.value.condominio, f.value.chi, f.value.area, f.value.azione].filter((v) => v !== '' && v !== null).length);
const sulTelefono = computed(() => (props.graficaNuova && !menuAperti.value ? 'max-sm:hidden' : ''));

// Il cassetto della «Storia» della riga scelta: uno solo per la pagina.
const storia = ref<{ tipo: string; id: number | null } | null>(null);
const cassettoAperto = ref(false);
function apriStoria(r: RigaDellaPagina) {
    storia.value = r.storia;
    cassettoAperto.value = true;
}

/** Un solo dato cambiato: il nome del dato e, sotto, «Prima» e «Dopo» su due righe (decisione 1008: prima il valore di una volta era barrato). */
const unCampo = (r: RigaDellaPagina) => (r.azione === 'modificata' || r.azione === 'ripristinata') && r.campi.length === 1 ? r.campi[0] : null;

const coloreIntegrita = computed(() => ({
    integro: 'text-emerald-700 dark:text-emerald-400',
    non_torna: 'text-rose-700 dark:text-rose-400',
    mai: 'text-muted-foreground',
}[props.riepilogo.integrita.stato]));

/** Le classi che cambiano con la grafica nuova: le card, la barra dei filtri, la tabella e le sue intestazioni, le larghezze dei menu. */
const CARD_DI_PRIMA = 'flex flex-col rounded-xl border border-slate-200 bg-white px-4 py-3.5 dark:border-slate-800 dark:bg-slate-950';
const card = computed(() => (props.graficaNuova ? [RIQUADRO, 'relative flex flex-col px-4 py-3.5'] : CARD_DI_PRIMA));
const testaCard = computed(() => (props.graficaNuova
    ? 'flex items-center gap-1.5 text-xs font-medium text-muted-foreground'
    : 'flex items-center gap-1.5 text-xs font-semibold text-slate-500 dark:text-slate-400'));
const intestazione = (prima: boolean) => (props.graficaNuova
    ? ['h-10 pr-3 text-left text-xs font-semibold whitespace-nowrap text-slate-500 dark:text-slate-400', prima ? 'pl-4' : 'pl-3']
    : ['whitespace-nowrap py-2 text-left', prima ? 'px-4' : 'px-3']);
/** Le celle: nella grafica nuova come la tabella delle email dei «Registri», con più aria sopra e sotto. */
const cella = computed(() => (props.graficaNuova
    ? { prima: 'py-3 pr-3 pl-4', mezzo: 'px-3 py-3', ultima: 'py-3 pr-4 pl-3', riga: 'border-t border-slate-100 align-top dark:border-slate-800' }
    : { prima: 'px-4 py-2.5', mezzo: 'px-3 py-2.5', ultima: 'px-3 py-2.5', riga: 'border-t border-slate-100 align-top dark:border-slate-800' }));
const larghezza = computed(() => (props.graficaNuova
    ? { cerca: 'sm:min-w-[180px]', condominio: 'sm:w-[190px]', chi: 'sm:w-[150px]', area: 'sm:w-[175px]', azione: 'sm:w-[210px]', mese: 'sm:w-[165px]' }
    : { cerca: 'sm:min-w-[180px]', condominio: 'sm:w-[215px]', chi: 'sm:w-[185px]', area: 'sm:w-[185px]', azione: 'sm:w-[215px]', mese: 'sm:w-[185px]' }));

const PULSANTE_DI_PRIMA = 'inline-flex h-7 w-[84px] items-center justify-center rounded-md border border-slate-200 bg-white text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800';
/** «Storia» e «Apri» di ogni riga, larghi uguali; nella grafica nuova i pulsanti chiari di 30 pixel. */
const pulsante = computed(() => (props.graficaNuova ? [PULSANTE_CHIARO, 'w-[72px]'] : PULSANTE_DI_PRIMA));
</script>

<template>
    <div class="space-y-4">
        <!-- Le tre card -->
        <div class="grid grid-cols-1 md:grid-cols-3" :class="graficaNuova ? 'gap-3' : 'gap-3.5'" data-testid="card-registro">
            <div :class="card" data-testid="card-mese">
                <span :class="testaCard"><Clock class="h-3.5 w-3.5" /> {{ riepilogo.mese.nome }}</span>
                <span class="mt-1 text-xl font-bold tabular-nums text-slate-900 dark:text-white">{{ testoModifiche(riepilogo.mese.modifiche) }}</span>
                <span class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ riepilogo.mese.frase }}</span>
            </div>
            <div :class="card" data-testid="card-integrita">
                <span :class="testaCard"><ShieldCheck class="h-3.5 w-3.5" /> Integrità</span>
                <span class="mt-1 text-xl font-bold" :class="coloreIntegrita">{{ riepilogo.integrita.parola }}</span>
                <span class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ riepilogo.integrita.frase }}</span>
            </div>
            <div :class="card" data-testid="card-conservazione">
                <span :class="testaCard"><CalendarClock class="h-3.5 w-3.5" /> Conservazione</span>
                <!-- La conservazione: la durata delle righe e la frase «le righe del 2026 si tolgono da sole nel 2036». -->
                <slot name="conservazione">
                    <span class="mt-1 text-xl font-bold text-slate-900 dark:text-white">Tutte le righe</span>
                    <span class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">nessuna riga si toglie da sola</span>
                </slot>
            </div>
        </div>

        <!-- Nella grafica nuova la barra e la tabella in due riquadri; nel registro del condominio in uno solo, com'era. -->
        <div :class="graficaNuova ? 'space-y-4' : 'rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-950'">
            <!-- I filtri, senza ricaricare la pagina: la barra e i menu dell'elenco delle segnalazioni. -->
            <div :class="graficaNuova ? [RIQUADRO, 'px-3.5 py-2.5'] : 'border-b border-border px-3.5 py-2.5'" data-testid="barra-filtri">
                <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center" data-testid="filtri">
                    <!-- Sul telefono, nella grafica nuova, restano la ricerca e «Filtri» con il numero di quelli accesi: i menu si aprono da lì. -->
                    <div class="flex items-center gap-2 sm:contents">
                        <div class="relative w-full min-w-0 flex-1" :class="larghezza.cerca" data-testid="filtro-cerca">
                            <Search class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                            <input v-model="f.cerca" type="search" placeholder="Cerca nel registro…" aria-label="Cerca"
                                class="h-8 w-full rounded-md border border-border bg-card pr-2.5 pl-8 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none" />
                        </div>
                        <button v-if="graficaNuova" type="button" data-testid="apri-filtri" :aria-expanded="menuAperti ? 'true' : 'false'"
                            class="inline-flex h-8 shrink-0 cursor-pointer items-center gap-1.5 rounded-md border border-border bg-card px-2.5 text-xs font-medium text-foreground transition-colors hover:bg-muted sm:hidden"
                            @click="menuAperti = !menuAperti">
                            <ListFilter class="size-3.5 shrink-0" aria-hidden="true" /><span>Filtri</span>
                            <span v-if="menuAccesi > 0" class="text-muted-foreground tabular-nums" data-testid="filtri-accesi">{{ menuAccesi }}</span>
                        </button>
                    </div>
                    <div v-if="delloStudio" class="w-full" :class="[larghezza.condominio, sulTelefono]" data-testid="filtro-condominio">
                        <MenuFiltroSelect :model-value="f.condominio || null" :options="opzioni(scelte.condomini)" :placeholder="tutti(scelte.condomini, 'Tutti i condomini')"
                            placeholder-ricerca="Cerca un condominio…" testo-vuoto="Nessun condominio trovato" :searchable="scelte.condomini.length > 8" clearable aria-label="Condominio"
                            @update:model-value="(v) => (f.condominio = v ?? '')" />
                    </div>
                    <div class="w-full" :class="[larghezza.chi, sulTelefono]" data-testid="filtro-chi">
                        <MenuFiltroSelect :model-value="f.chi || null" :options="opzioni(scelte.chi)" :placeholder="`Chi: ${tutti(scelte.chi, 'Tutti').toLowerCase()}`"
                            placeholder-ricerca="Cerca una persona…" testo-vuoto="Nessuna persona trovata" :searchable="scelte.chi.length > 8" clearable aria-label="Chi"
                            @update:model-value="(v) => (f.chi = v ?? '')" />
                    </div>
                    <div class="w-full" :class="[larghezza.area, sulTelefono]" data-testid="filtro-area">
                        <MenuFiltroSelect :model-value="f.area || null" :options="opzioni(scelte.aree)" :placeholder="`Su che cosa: ${tutti(scelte.aree, 'Tutto').toLowerCase()}`"
                            :searchable="false" clearable aria-label="Su che cosa" @update:model-value="(v) => (f.area = v ?? '')" />
                    </div>
                    <div class="w-full" :class="[larghezza.azione, sulTelefono]" data-testid="filtro-azione">
                        <MenuFiltroSelect :model-value="f.azione || null" :options="opzioni(scelte.azioni)" :placeholder="`Che cosa è successo: ${tutti(scelte.azioni, 'Tutto').toLowerCase()}`"
                            :searchable="false" clearable aria-label="Che cosa è successo" @update:model-value="(v) => (f.azione = v ?? '')" />
                    </div>
                    <!-- Il periodo c'è sempre: un mese o «Tutti i mesi». -->
                    <div class="w-full" :class="[larghezza.mese, sulTelefono]" data-testid="filtro-mese">
                        <MenuFiltroSelect :model-value="f.mese" :options="opzioni(scelte.mesi)" placeholder="Periodo" placeholder-ricerca="Cerca un mese…" testo-vuoto="Nessun mese trovato"
                            :searchable="scelte.mesi.length > 8" :clearable="false" aria-label="Periodo" @update:model-value="(v) => { if (v) f.mese = v; }" />
                    </div>
                    <!-- Nella grafica nuova quante righe in tutto, a destra della barra (prima era in fondo alla tabella). -->
                    <span v-if="graficaNuova" class="text-xs whitespace-nowrap text-muted-foreground tabular-nums sm:ml-auto" data-testid="conto-righe">{{ testoRighe(righe.total) }}</span>
                </div>
            </div>

            <div :class="graficaNuova ? [RIQUADRO, 'overflow-hidden'] : ''" data-testid="riquadro-tabella">
                <p v-if="righe.data.length === 0" class="px-4 py-8 text-center text-sm text-slate-500 dark:text-slate-400" data-testid="nessuna-riga">
                    Nessuna riga con questi filtri. Prova un altro periodo, o «Tutti i mesi».
                </p>

                <template v-else>
                    <!-- La tabella a colonne fisse (dal tablet in su) -->
                    <table class="hidden w-full table-fixed text-sm md:table" data-testid="tabella-registro">
                        <colgroup>
                            <col class="w-[118px]" /><col class="w-[150px]" /><col /><col class="w-[45%]" /><col class="w-[100px]" />
                        </colgroup>
                        <thead :class="graficaNuova ? 'border-b border-border bg-neutral-50 dark:bg-neutral-900' : 'bg-slate-50 text-xs font-semibold text-slate-500 dark:bg-slate-900/60 dark:text-slate-400'">
                            <tr>
                                <th :class="intestazione(true)">Quando</th>
                                <th :class="intestazione(false)">Chi</th>
                                <th :class="intestazione(false)">Su che cosa</th>
                                <th :class="intestazione(false)">Che cosa è cambiato</th>
                                <th :class="graficaNuova ? 'h-10 pr-4 pl-3' : 'px-3 py-2'"><span class="sr-only">Azioni</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="r in righe.data" :key="r.id" :class="cella.riga" data-testid="riga-registro">
                                <td :class="cella.prima" class="tabular-nums text-slate-700 dark:text-slate-300">
                                    <span class="block">{{ r.avvenuta_il.slice(0, 10) }}</span><span class="block text-xs text-slate-500 dark:text-slate-400">{{ r.avvenuta_il.slice(11) }}</span>
                                </td>
                                <td :class="cella.mezzo">
                                    <span v-if="r.autore.tipo === 'programma'" class="inline-flex items-center rounded-md border border-border bg-muted px-2 py-px text-xs font-medium text-foreground/80">Il programma</span>
                                    <template v-else>
                                        <span class="block break-words text-slate-900 dark:text-slate-100">{{ r.autore.nome }}</span>
                                        <span v-if="r.autore.ruolo" class="mt-0.5 inline-flex items-center rounded-md border border-border bg-muted px-2 py-px text-xs font-medium text-foreground/80" data-testid="ruolo">{{ r.autore.ruolo }}</span>
                                    </template>
                                </td>
                                <td :class="cella.mezzo">
                                    <span class="block break-words text-slate-900 dark:text-slate-100">{{ r.oggetto.nome }}</span>
                                    <span v-if="delloStudio && r.condomini.length" class="block text-xs text-slate-500 dark:text-slate-400">{{ r.condomini.join(', ') }}</span>
                                </td>
                                <td :class="cella.mezzo" class="text-slate-800 dark:text-slate-200">
                                    <!-- Un dato solo: «Dato cambiato:» e il nome sopra, piccoli (decisione 1009); sotto «Prima» e «Dopo» su due righe, senza il valore barrato (1008). -->
                                    <template v-if="unCampo(r)">
                                        <ValoreCambiato :etichetta="unCampo(r)!.etichetta" :prima="unCampo(r)!.prima" :dopo="unCampo(r)!.dopo" :segreto="unCampo(r)!.segreto"
                                            taglia :sottotitolo="r.oggetto.nome" />
                                    </template>
                                    <span v-else class="break-words">{{ r.cambiato }}</span>
                                    <span v-if="r.perche" class="mt-0.5 block text-xs text-slate-500 dark:text-slate-400">Perché: {{ r.perche }}</span>
                                    <span v-if="r.nota" class="mt-0.5 block text-xs text-slate-500 dark:text-slate-400">{{ r.nota }}</span>
                                    <!-- I segni della riga su una riga loro, sotto il valore: attaccati al valore si leggevano come parte del dato (prova a video, 19/11). -->
                                    <div v-if="r.annullata_dal_ripristino_del || r.fuori_dal_programma" class="mt-1.5 space-y-1" data-testid="segni-della-riga">
                                        <div v-if="r.annullata_dal_ripristino_del">
                                            <span class="inline-flex items-center rounded-md border border-orange-200 bg-orange-50 px-2 py-px text-xs font-medium text-orange-800 dark:border-orange-800 dark:bg-orange-950/40 dark:text-orange-300" data-testid="annullata">Annullata dal ripristino del {{ r.annullata_dal_ripristino_del }}</span>
                                        </div>
                                        <template v-if="r.fuori_dal_programma">
                                            <div>
                                                <span class="inline-flex items-center rounded-md border border-rose-200 bg-rose-50 px-2 py-px text-xs font-medium text-rose-800 dark:border-rose-900 dark:bg-rose-950/20 dark:text-rose-300" data-testid="fuori-dal-programma">Aggiunta fuori dal programma</span>
                                            </div>
                                            <p class="text-xs text-rose-800 dark:text-rose-300" data-testid="fuori-dal-programma-frase">Questa riga non ha la firma del programma: è stata aggiunta o cambiata fuori dal programma, per esempio direttamente nel database.</p>
                                        </template>
                                    </div>
                                </td>
                                <td :class="cella.ultima" class="text-right">
                                    <a v-if="r.apri" :href="r.apri" :class="pulsante" data-testid="apri-riga">Apri</a>
                                    <button v-else-if="r.storia" type="button" :class="pulsante" data-testid="storia-riga" @click="apriStoria(r)">Storia</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <!-- Al telefono: una riga sotto l'altra, senza scorrimento di lato -->
                    <ul class="divide-y divide-slate-100 md:hidden dark:divide-slate-800" data-testid="elenco-registro">
                        <li v-for="r in righe.data" :key="`t-${r.id}`" class="space-y-1 px-4 py-3 text-sm">
                            <div class="flex flex-wrap items-center gap-x-2 text-xs text-slate-500 dark:text-slate-400">
                                <span class="tabular-nums">{{ r.avvenuta_il }}</span><span>·</span><span>{{ r.autore.tipo === 'programma' ? 'Il programma' : r.autore.nome }}</span>
                            </div>
                            <p class="break-words font-medium text-slate-900 dark:text-slate-100">{{ r.oggetto.nome }}</p>
                            <div v-if="unCampo(r)" class="text-slate-700 dark:text-slate-300">
                                <ValoreCambiato :etichetta="unCampo(r)!.etichetta" :prima="unCampo(r)!.prima" :dopo="unCampo(r)!.dopo" :segreto="unCampo(r)!.segreto"
                                    taglia :sottotitolo="r.oggetto.nome" />
                            </div>
                            <p v-else class="break-words text-slate-700 dark:text-slate-300">{{ r.cambiato }}</p>
                            <p v-if="r.perche" class="text-xs text-slate-500 dark:text-slate-400">Perché: {{ r.perche }}</p>
                            <span v-if="r.annullata_dal_ripristino_del" class="inline-flex items-center rounded-md border border-orange-200 bg-orange-50 px-2 py-px text-xs font-medium text-orange-800 dark:border-orange-800 dark:bg-orange-950/40 dark:text-orange-300">Annullata dal ripristino del {{ r.annullata_dal_ripristino_del }}</span>
                            <template v-if="r.fuori_dal_programma">
                                <span class="inline-flex items-center rounded-md border border-rose-200 bg-rose-50 px-2 py-px text-xs font-medium text-rose-800 dark:border-rose-900 dark:bg-rose-950/20 dark:text-rose-300" data-testid="fuori-dal-programma">Aggiunta fuori dal programma</span>
                                <p class="text-xs text-rose-800 dark:text-rose-300">Questa riga non ha la firma del programma: è stata aggiunta o cambiata fuori dal programma, per esempio direttamente nel database.</p>
                            </template>
                            <div class="pt-1">
                                <a v-if="r.apri" :href="r.apri" :class="pulsante">Apri</a>
                                <button v-else-if="r.storia" type="button" :class="pulsante" @click="apriStoria(r)">Storia</button>
                            </div>
                        </li>
                    </ul>

                    <!-- Le pagine, come nelle altre tabelle -->
                    <PagineDelRegistro v-if="!graficaNuova" :pagina="righe.current_page" :pagine="righe.last_page" :per-pagina="righe.per_page" :totale="righe.total"
                        @pagina="vaiAllaPagina" @per-pagina="cambiaRighePerPagina" />
                </template>
            </div>

            <!-- Nella grafica nuova il piede delle altre pagine, sotto il riquadro: le righe per pagina e le frecce. -->
            <BarraPaginazioneElenco v-if="graficaNuova && righe.data.length" :meta="righe" :righe="RIGHE_PER_PAGINA" aria-label="Pagine del registro"
                data-testid="pagine-registro" @cambia-pagina="vaiAllaPagina" @cambia-righe="cambiaRighePerPagina" />
        </div>
        <!-- Nella grafica nuova questa frase è nella guida. -->
        <p v-if="!graficaNuova" class="text-xs text-slate-500 dark:text-slate-400">
            «Stampa» apre la finestra per scegliere il periodo dal … al … e i filtri, e dice quante righe usciranno prima del PDF, con l'impronta: per
            un'impugnazione o per il passaggio di consegne. I filtri e le pagine non ricaricano la pagina.
        </p>

        <StoriaCassetto v-if="storia" v-model:open="cassettoAperto" :tipo="storia.tipo" :id="storia.id" />
    </div>
</template>
