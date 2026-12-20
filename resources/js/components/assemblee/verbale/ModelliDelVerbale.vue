<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La sezione «Il verbale dell'assemblea» della pagina «Modelli delle lettere» (scena 9 della bozza delle scene): il testo del programma (non si modifica, si
 * duplica) e i modelli dello studio con «vale per», chi li ha cambiati e quando; la finestra di un modello con lo stesso editor e la stessa barra del verbale,
 * due testi («Prima dei punti» e «Dopo i punti») e in mezzo la parte «Dati della sala», che il programma riempie; i nove campi; l'anteprima con un'assemblea
 * di esempio. Le regole dei modelli delle lettere: il nome è unico per «vale per». Cambiare un modello non cambia i verbali già generati.
 *
 * Nella grafica nuova della pagina (decisione 1049) è la scheda «Il verbale dell'assemblea»: le righe come quelle delle lettere, «Nuovo modello» è quello della
 * scheda (la pagina chiama `nuovo()`), salvare ed eliminare tengono la scheda aperta (`preserveState`), «Elimina» chiede la conferma con il pulsante rosso.
 */
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { Check, Copy, Loader2, Pencil, Trash2, X } from 'lucide-vue-next';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import InputError from '@/components/InputError.vue';
import MenuFiltroSelect, { type OpzioneFiltroSelect } from '@/components/MenuFiltroSelect.vue';
import EditorDelVerbale from './EditorDelVerbale.vue';
import TestoDelVerbale from './TestoDelVerbale.vue';
import { CONTENUTO_LARGO, CORPO, GRUPPO, PIEDE, PULSANTI, RIEPILOGO, TESTA, TITOLO_GRUPPO } from './finestra';
import { ETICHETTA_DELLA_SALA, PARTE_DELLA_SALA } from './stili';
import type { NodoDelVerbale } from '@/lib/assemblee/verbale/struttura';
import { testoCambiato, testoValePer } from '@/lib/gestionale/lettere/modelli';
import { PULSANTE_CHIARO, PULSANTE_NERO, SPIEGAZIONE_RIGA } from '@/components/impostazioni/caselle/classi';
import { FILA_PULSANTI, PULSANTE_ROSSO } from '@/lib/finestre/pulsanti';

export interface ModelloDelVerbaleDellaPagina {
    id: number;
    nome: string;
    prima: NodoDelVerbale;
    dopo: NodoDelVerbale;
    condominio: { id: number; nome: string } | null;
    cambiato_da: string | null;
    cambiato_il: string | null;
}
export interface SezioneDelVerbale {
    testo_del_programma: { prima: NodoDelVerbale; dopo: NodoDelVerbale };
    modelli: ModelloDelVerbaleDellaPagina[];
    campi: Record<string, string>;
}

const props = defineProps<{ verbale: SezioneDelVerbale; condomini: Array<{ id: number; nome: string }>; puoModificare: boolean; filtroCondominio: string | null }>();

/** I valori dell'anteprima: l'assemblea di esempio di Via Roma 12. */
const ESEMPIO: Record<string, string> = {
    '[condominio]': 'Condominio Via Roma 12', '[tipo]': 'ordinaria', '[giorno]': '15 dicembre 2026', '[ora]': '18:42', '[luogo]': 'la sala condominiale di Via Roma 12',
    '[convocazione]': 'seconda convocazione, essendo andata deserta la prima del 14 dicembre 2026', '[presidente]': 'la sig.ra Ida Romano', '[segretario]': 'Andrea Costa',
    '[ora_di_chiusura]': '20:55',
};
function conIlEsempio(n: NodoDelVerbale): NodoDelVerbale {
    if (n.type === 'text' && n.text) return { ...n, text: Object.entries(ESEMPIO).reduce((t, [k, v]) => t.split(k).join(v), n.text) };
    return n.content ? { ...n, content: n.content.map(conIlEsempio) } : n;
}

/** «Vale per», con il menu dell'elenco delle segnalazioni: tutti i condomini, o uno solo. */
const scelteValePer = computed<OpzioneFiltroSelect[]>(() => [{ value: 'tutti', label: 'Tutti i condomini' }, ...props.condomini.map((c) => ({ value: String(c.id), label: c.nome }))]);
const modelli = computed(() => props.verbale.modelli.filter((m) => !props.filtroCondominio || (props.filtroCondominio === 'tutti' ? m.condominio === null
    : m.condominio === null || String(m.condominio.id) === props.filtroCondominio)));

interface Modulo { id: number | null; nome: string; valePer: string | null; prima: NodoDelVerbale; dopo: NodoDelVerbale }
const modulo = ref<Modulo | null>(null);
const aperto = computed({ get: () => modulo.value !== null, set: (a: boolean) => { if (!a) modulo.value = null; } });
const errori = ref<Record<string, string>>({});
const inCorso = ref(false);
const copia = (nome: string) => `${nome} (copia)`;
function apri(m: Modulo) { errori.value = {}; modulo.value = JSON.parse(JSON.stringify(m)); }
const nuovo = () => apri({ id: null, nome: '', valePer: 'tutti', ...props.verbale.testo_del_programma });
const duplicaIlProgramma = () => apri({ id: null, nome: 'Verbale dello studio', valePer: 'tutti', ...props.verbale.testo_del_programma });
const modifica = (m: ModelloDelVerbaleDellaPagina) => apri({ id: m.id, nome: m.nome, valePer: m.condominio ? String(m.condominio.id) : 'tutti', prima: m.prima, dopo: m.dopo });
const duplica = (m: ModelloDelVerbaleDellaPagina) => apri({ id: null, nome: copia(m.nome), valePer: m.condominio ? String(m.condominio.id) : 'tutti', prima: m.prima, dopo: m.dopo });
const anteprima = computed(() => (modulo.value ? { prima: conIlEsempio(modulo.value.prima), dopo: conIlEsempio(modulo.value.dopo) } : null));
const salvabile = computed(() => !!modulo.value && modulo.value.nome.trim() !== '' && !!modulo.value.valePer);
function salva() {
    const m = modulo.value;
    if (!m || !salvabile.value) return;
    inCorso.value = true;
    const corpo = { nome: m.nome.trim(), prima: m.prima, dopo: m.dopo, condominio_id: m.valePer === 'tutti' ? null : Number(m.valePer) };
    const opzioni = { preserveScroll: true, preserveState: true, onSuccess: () => { modulo.value = null; }, onError: (e: Record<string, string>) => { errori.value = e; }, onFinish: () => { inCorso.value = false; } };
    if (m.id === null) router.post(route('impostazioni.stampe.modelli-verbale.store'), corpo as never, opzioni);
    else router.put(route('impostazioni.stampe.modelli-verbale.update', m.id), corpo as never, opzioni);
}
const daEliminare = ref<ModelloDelVerbaleDellaPagina | null>(null);
const conferma = computed({ get: () => daEliminare.value !== null, set: (a: boolean) => { if (!a) daEliminare.value = null; } });
/** Una richiesta sola: un doppio clic ne manderebbe una seconda, che troverebbe il modello già eliminato. */
const eliminando = ref(false);
function elimina() {
    if (!daEliminare.value || eliminando.value) return;
    eliminando.value = true;
    router.delete(route('impostazioni.stampe.modelli-verbale.destroy', daEliminare.value.id), {
        preserveScroll: true, preserveState: true, onFinish: () => { eliminando.value = false; daEliminare.value = null; },
    });
}

defineExpose({ nuovo });

const BADGE = 'inline-flex items-center rounded-md border border-border bg-muted/60 px-1.5 py-px text-xs font-medium whitespace-nowrap text-muted-foreground';
const TESTO = 'rounded-lg bg-muted/40 px-3 py-2 text-[13px] leading-relaxed text-foreground';
</script>

<template>
    <div>
    <ul class="divide-y divide-border border-t border-border" data-testid="tipo-verbale">
        <!-- Il testo del programma: non si modifica, si duplica. -->
        <li class="space-y-2 bg-muted/30 px-4 py-3.5 md:px-5" data-testid="programma-verbale">
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-sm font-semibold text-foreground">Testo del programma</span>
                <span :class="BADGE">Non si modifica</span>
                <button v-if="puoModificare" type="button" :class="[PULSANTE_CHIARO, 'ml-auto']" data-testid="duplica-programma-verbale" @click="duplicaIlProgramma">
                    <Copy class="size-3.5 shrink-0" aria-hidden="true" /> Duplica
                </button>
            </div>
            <p :class="SPIEGAZIONE_RIGA">Il testo di partenza. Per cambiarlo, duplicalo: diventa un modello dello studio.</p>
            <div :class="[TESTO, 'space-y-2']">
                <TestoDelVerbale :documento="verbale.testo_del_programma.prima" />
                <p :class="[PARTE_DELLA_SALA, 'text-xs']"><span :class="ETICHETTA_DELLA_SALA">Dati della sala</span><span class="block">… qui i dati della sala e i punti …</span></p>
                <TestoDelVerbale :documento="verbale.testo_del_programma.dopo" />
            </div>
        </li>
        <!-- I modelli dello studio. -->
        <li v-for="m in modelli" :key="m.id" class="space-y-2 px-4 py-3.5 md:px-5" data-testid="modello-verbale">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-start">
                <div class="min-w-0 flex-1 space-y-0.5">
                    <p class="text-sm font-semibold text-foreground">{{ m.nome }}</p>
                    <p class="flex flex-wrap items-center gap-x-2 text-xs text-muted-foreground">
                        <span>{{ testoValePer(m.condominio) }}</span>
                        <template v-if="testoCambiato(m)"><span aria-hidden="true">·</span><span>{{ testoCambiato(m) }}</span></template>
                    </p>
                </div>
                <div v-if="puoModificare" class="flex flex-wrap items-center gap-1.5">
                    <button type="button" :class="PULSANTE_CHIARO" @click="modifica(m)"><Pencil class="size-3.5 shrink-0" aria-hidden="true" /> Modifica</button>
                    <button type="button" :class="PULSANTE_CHIARO" @click="duplica(m)"><Copy class="size-3.5 shrink-0" aria-hidden="true" /> Duplica</button>
                    <button type="button" :class="[PULSANTE_CHIARO, 'text-red-600 dark:text-red-400']" @click="daEliminare = m"><Trash2 class="size-3.5 shrink-0" aria-hidden="true" /> Elimina</button>
                </div>
            </div>
            <TestoDelVerbale :documento="m.prima" :class="[TESTO, 'line-clamp-3']" />
        </li>
        <li v-if="modelli.length === 0" class="px-4 py-6 text-center text-[13px] text-muted-foreground md:px-5" data-testid="nessun-modello-verbale">
            {{ filtroCondominio ? 'Nessun modello dello studio con questo filtro.' : 'Ancora nessun modello dello studio: «Duplica» il testo del programma, o «Nuovo modello».' }}
        </li>
    </ul>

        <Dialog v-model:open="aperto">
            <DialogContent :class="CONTENUTO_LARGO" data-testid="finestra-modello-verbale" @open-auto-focus.prevent>
                <DialogHeader :class="TESTA">
                    <DialogTitle>{{ modulo?.id ? 'Modifica il modello' : 'Nuovo modello del verbale' }}</DialogTitle>
                    <DialogDescription>Il testo si riempie con i dati dell'assemblea; il verbale generato resta da correggere.</DialogDescription>
                </DialogHeader>
                <div v-if="modulo" :class="CORPO">
                    <section :class="GRUPPO">
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="space-y-1.5">
                                <Label for="nome-modello-verbale" class="text-xs">Nome del modello</Label>
                                <Input id="nome-modello-verbale" v-model="modulo.nome" class="h-9 rounded-lg border-border text-sm shadow-none" data-testid="nome-modello-verbale" />
                                <InputError :message="errori.nome" />
                            </div>
                            <div class="space-y-1.5">
                                <Label for="vale-per-modello-verbale" class="text-xs">Vale per</Label>
                                <MenuFiltroSelect id="vale-per-modello-verbale" v-model="modulo.valePer" :options="scelteValePer" placeholder="Scegli per quali condomini"
                                    placeholder-ricerca="Cerca un condominio…" testo-vuoto="Nessun condominio trovato" :searchable="scelteValePer.length > 8" :clearable="false"
                                    altezza-media :errore="Boolean(errori.condominio_id)" aria-label="Vale per" data-testid="vale-per-modello-verbale" />
                                <InputError :message="errori.condominio_id" />
                            </div>
                        </div>
                    </section>
                    <section :class="GRUPPO">
                        <p :class="TITOLO_GRUPPO">Prima dei punti</p>
                        <EditorDelVerbale v-model="modulo.prima" etichetta="Il testo prima dei punti" />
                        <InputError :message="errori.prima" />
                        <p :class="[PARTE_DELLA_SALA, 'text-xs text-slate-700 dark:text-slate-300']" data-testid="dati-della-sala-del-modello"><span :class="ETICHETTA_DELLA_SALA">Dati della sala</span>
                            <span class="block">Li mette il programma: la costituzione, i punti con la discussione e i voti con nomi e millesimi, le dichiarazioni, le note del presidente. Nel modello
                                non si scrivono.</span></p>
                        <p :class="TITOLO_GRUPPO">Dopo i punti</p>
                        <EditorDelVerbale v-model="modulo.dopo" etichetta="Il testo dopo i punti" />
                        <InputError :message="errori.dopo" />
                    </section>
                    <section :class="GRUPPO" data-testid="campi-del-verbale">
                        <p :class="TITOLO_GRUPPO">I campi, che si riempiono dall'assemblea</p>
                        <ul class="space-y-0.5 text-xs text-slate-700 dark:text-slate-300">
                            <li v-for="(cosa, campo) in verbale.campi" :key="campo"><b class="font-semibold">{{ campo }}</b> {{ cosa }}</li>
                        </ul>
                    </section>
                    <section v-if="anteprima" :class="GRUPPO" data-testid="anteprima-del-modello">
                        <p :class="TITOLO_GRUPPO">Anteprima, con l'assemblea di Via Roma 12 del 15/12/2026</p>
                        <TestoDelVerbale :documento="anteprima.prima" :vuoto="''" />
                        <p class="text-xs text-slate-500 dark:text-slate-400">… qui i dati della sala e i punti …</p>
                        <TestoDelVerbale :documento="anteprima.dopo" :vuoto="''" />
                    </section>
                </div>
                <div :class="PIEDE">
                    <p :class="RIEPILOGO" role="status"><Loader2 v-if="inCorso" class="h-3.5 w-3.5 shrink-0 animate-spin" aria-hidden="true" />
                        <span>Cambiare un modello non cambia i verbali già generati.</span></p>
                    <div :class="PULSANTI">
                        <button type="button" :class="[PULSANTE_NERO, 'px-3']" :disabled="!salvabile || inCorso" data-testid="salva-modello-verbale" @click="salva"><Check class="size-3.5 shrink-0" aria-hidden="true" /> Salva il modello</button>
                        <button type="button" :class="[PULSANTE_CHIARO, 'px-3']" @click="modulo = null"><X class="size-3.5 shrink-0" aria-hidden="true" /> Annulla</button>
                    </div>
                </div>
            </DialogContent>
        </Dialog>
        <!-- «Elimina»: la conferma in una finestra, come per le lettere. -->
        <Dialog v-model:open="conferma">
            <DialogContent class="sm:max-w-md" data-testid="conferma-elimina-verbale">
                <DialogHeader>
                    <DialogTitle>Eliminare «{{ daEliminare?.nome ?? '' }}»?</DialogTitle>
                    <DialogDescription>I verbali già generati non cambiano.</DialogDescription>
                </DialogHeader>
                <div :class="FILA_PULSANTI">
                    <button type="button" :class="PULSANTE_ROSSO" :disabled="eliminando" data-testid="elimina-conferma-verbale" @click="elimina">
                        <Trash2 class="size-3.5 shrink-0" aria-hidden="true" /> Elimina il modello
                    </button>
                    <button type="button" :class="[PULSANTE_CHIARO, 'px-3']" @click="daEliminare = null"><X class="size-3.5 shrink-0" aria-hidden="true" /> Annulla</button>
                </div>
            </DialogContent>
        </Dialog>
    </div>
</template>
