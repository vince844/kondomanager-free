<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Per quanto tempo si tengono le righe del registro delle modifiche (1.12.0-beta.13, §11 del progetto, decisione 518 (1)): la card «Conservazione» delle
 * pagine del registro. Carica da sé il suo stato (`GET registro-modifiche/conservazione`) e dice «10 anni» e «le righe del 2026 si tolgono da sole nel
 * 2036»; se un condominio ha la cancellazione sospesa, anche la frase della decisione 558: «La cancellazione è ferma per tutto lo studio finché è sospesa
 * Via Roma 12 (dal 03/03/2035: causa Rossi).».
 *
 * Con `cambia` (il registro dello studio in Impostazioni, nella grafica nuova) e solo a chi può cambiare la durata (l'amministratore), «Cambia» nell'angolo
 * della card apre la finestra della durata: prima era una carta sotto la tabella, e per passare da 10 a 15 anni si scorreva tutta la pagina. Nella finestra
 * il menu 10 / 15 / 20 anni con la «i» dell'esempio, la riga «Adesso: 10 anni», i condomini eliminati con la cancellazione sospesa e il loro «Togli la
 * sospensione» (la pagina del loro registro non c'è più); in fondo «Annulla» e «Salva la durata». Salvata, la finestra si chiude, la card dice «Salvato:
 * le righe si tengono 15 anni.» ed emette `cambiata`: il salvataggio è una riga del registro, e la pagina rilegge le righe.
 *
 * Nel registro del condominio la card dice la durata, senza «Cambia»: la pagina passa ancora `forma="riquadro"`, che non cambia niente.
 */
import { computed, onMounted, ref } from 'vue';
import axios from 'axios';
import { Check, LoaderCircle, RotateCw, X } from 'lucide-vue-next';
import MenuFiltroSelect from '@/components/MenuFiltroSelect.vue';
import InputError from '@/components/InputError.vue';
import SuggerimentoDellaI from '@/components/assemblee/convocazione/SuggerimentoDellaI.vue';
import { AIUTO, CONTENUTO, CORPO, GRUPPO, PIEDE, PULSANTI, TESTA, TITOLO_GRUPPO } from '@/components/assemblee/verbale/finestra';
import { FILA_PULSANTI, PULSANTE_CHIARO, PULSANTE_SCURO } from '@/lib/finestre/pulsanti';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Skeleton } from '@/components/ui/skeleton';
import { usePermission } from '@/composables/permissions';
import {
    DESCRIZIONE_DURATA, ETICHETTA_DURATA, annoDellaFrase, esempioDellaDurata, fraseDelleSospensioni, messaggioDiErrore, rigaAdesso, testoDegliAnni,
    type SospensioneAttiva, type StatoConservazione,
} from '@/lib/registroModifiche/casiSpeciali';

const props = withDefaults(defineProps<{ condominioId?: number | null; cambia?: boolean; forma?: 'riquadro' }>(), {
    condominioId: null, cambia: false, forma: 'riquadro',
});
const emit = defineEmits<{ (e: 'cambiata', stato: StatoConservazione): void }>();

const { generateRoute } = usePermission();

const stato = ref<StatoConservazione | null>(null);
const errore = ref('');
const scelta = ref<number | null>(null);
const salvando = ref(false);
const salvato = ref('');
const erroreSalvataggio = ref('');
const finestraAperta = ref(false);

const puoCambiare = computed(() => props.cambia && !!stato.value?.puo_cambiare);
/** Le durate, nel menu dell'elenco delle segnalazioni: il valore è il numero degli anni, scritto. */
const opzioni = computed(() => (stato.value?.scelte ?? []).map((anni) => ({ value: String(anni), label: testoDegliAnni(anni) })));
const cambiata = computed(() => stato.value !== null && scelta.value !== null && scelta.value !== stato.value.anni);
const esempio = computed(() => stato.value ? esempioDellaDurata(stato.value.anni, annoDellaFrase(stato.value.frase)) : '');
const fraseSospensioni = computed(() => fraseDelleSospensioni(stato.value?.sospensioni ?? []));

// I condomini eliminati con la cancellazione sospesa (nella finestra, solo all'amministratore): la loro sospensione si toglie da qui.
const eliminati = ref<SospensioneAttiva[]>([]);
const daTogliere = ref<SospensioneAttiva | null>(null);
const motivo = ref('');
const erroreMotivo = ref('');
const togliendo = ref(false);

async function caricaEliminati() {
    try {
        const { data } = await axios.get<{ sospensioni?: SospensioneAttiva[] }>(route(generateRoute('registro-modifiche.sospensioni.eliminati')));
        eliminati.value = data.sospensioni ?? [];
    } catch {
        eliminati.value = [];
    }
}

function apriTogli(s: SospensioneAttiva) {
    daTogliere.value = s;
    motivo.value = '';
    erroreMotivo.value = '';
}

async function togli() {
    if (!daTogliere.value || togliendo.value) return;
    if (motivo.value.trim() === '') {
        erroreMotivo.value = 'Scrivi perché togli la sospensione.';
        return;
    }
    togliendo.value = true;
    erroreMotivo.value = '';
    try {
        const { data } = await axios.delete<{ sospensioni?: SospensioneAttiva[] }>(
            route(generateRoute('registro-modifiche.sospensioni.togli'), { condominio_id: daTogliere.value.condominio_id }), { data: { motivo: motivo.value } });
        eliminati.value = data.sospensioni ?? [];
        daTogliere.value = null;
        await carica();
    } catch (e) {
        erroreMotivo.value = messaggioDiErrore(e, 'motivo');
    } finally {
        togliendo.value = false;
    }
}

let caricati = false;
async function carica() {
    errore.value = '';
    try {
        const parametri = props.condominioId ? { condominio: props.condominioId } : {};
        const { data } = await axios.get<StatoConservazione>(route(generateRoute('registro-modifiche.conservazione.mostra'), parametri));
        stato.value = data;
        scelta.value = data.anni;
        if (props.cambia && data.puo_cambiare && !caricati) {
            caricati = true;
            await caricaEliminati();
        }
    } catch (e) {
        errore.value = messaggioDiErrore(e);
    }
}

/** «Cambia»: la finestra parte dalla durata salvata, senza i messaggi di prima. */
function apriFinestra() {
    scelta.value = stato.value?.anni ?? null;
    erroreSalvataggio.value = '';
    salvato.value = '';
    finestraAperta.value = true;
}

async function salva() {
    if (!cambiata.value || salvando.value) return;
    salvando.value = true;
    salvato.value = '';
    erroreSalvataggio.value = '';
    try {
        const { data } = await axios.put<StatoConservazione>(route(generateRoute('registro-modifiche.conservazione.cambia')), { anni: scelta.value });
        stato.value = { ...data, sospensione: stato.value?.sospensione, sospensioni: data.sospensioni ?? stato.value?.sospensioni };
        scelta.value = data.anni;
        salvato.value = `Salvato: le righe si tengono ${data.adesso}.`;
        finestraAperta.value = false;
        emit('cambiata', data);
    } catch (e) {
        erroreSalvataggio.value = messaggioDiErrore(e, 'anni');
    } finally {
        salvando.value = false;
    }
}

onMounted(carica);
</script>

<template>
    <!-- La card «Conservazione»: la durata e la frase, la sospensione se c'è; nel registro dello studio «Cambia» nell'angolo. -->
    <div data-testid="conservazione-riquadro">
        <template v-if="stato">
            <button v-if="puoCambiare" type="button" :class="[PULSANTE_CHIARO, 'absolute top-3 right-3']" data-testid="cambia-durata" @click="apriFinestra">
                Cambia
            </button>
            <div class="text-xl font-bold tabular-nums" data-testid="durata-adesso">{{ stato.adesso }}</div>
            <div class="mt-0.5 text-xs text-muted-foreground">{{ stato.frase }}</div>
            <div v-if="fraseSospensioni" class="mt-1 text-xs font-medium text-amber-700 dark:text-amber-400" data-testid="conservazione-sospesa">
                {{ fraseSospensioni }}
            </div>
            <p v-if="salvato" class="mt-1 flex items-center gap-1 text-xs font-medium text-emerald-700 dark:text-emerald-400" role="status" data-testid="salvato">
                <Check class="size-3.5 shrink-0" aria-hidden="true" />{{ salvato }}
            </p>
        </template>
        <div v-else-if="errore" class="flex flex-wrap items-center gap-2 text-xs text-muted-foreground" data-testid="conservazione-errore">
            <span>{{ errore }}</span>
            <button v-if="cambia" type="button" :class="PULSANTE_CHIARO" @click="carica"><RotateCw class="size-3.5" aria-hidden="true" />Riprova</button>
        </div>
        <div v-else class="space-y-2"><Skeleton class="h-6 w-20" /><Skeleton class="h-3 w-48" /></div>
    </div>

    <!-- La finestra di «Cambia», ancorata in alto: la durata e, se ce ne sono, i condomini eliminati con la cancellazione sospesa. All'apertura il fuoco
         resta sulla finestra: sul menu lo aprirebbe da solo, sulla «i» aprirebbe il suo suggerimento. -->
    <Dialog v-if="puoCambiare" :open="finestraAperta" @update:open="(v: boolean) => (finestraAperta = v)">
        <DialogContent :class="CONTENUTO" data-testid="finestra-durata" @open-auto-focus.prevent>
            <DialogHeader :class="TESTA">
                <DialogTitle>{{ ETICHETTA_DURATA }}</DialogTitle>
                <DialogDescription>{{ DESCRIZIONE_DURATA }}</DialogDescription>
            </DialogHeader>

            <div :class="CORPO">
                <section v-if="stato" :class="GRUPPO" data-testid="conservazione-scelta">
                    <div class="flex items-center gap-1.5">
                        <label for="durata-del-registro" :class="TITOLO_GRUPPO">La durata</label>
                        <SuggerimentoDellaI :testo="esempio" testid="esempio-durata" />
                    </div>
                    <div class="w-full max-w-xs" data-testid="durata">
                        <MenuFiltroSelect
                            id="durata-del-registro"
                            :model-value="scelta === null ? null : String(scelta)"
                            :options="opzioni"
                            :searchable="false"
                            :clearable="false"
                            :disabled="salvando"
                            altezza-media
                            placeholder="Scegli la durata"
                            :aria-label="ETICHETTA_DURATA"
                            @update:model-value="(v) => { if (v) scelta = Number(v); }"
                        />
                    </div>
                    <p :class="AIUTO" data-testid="adesso">{{ rigaAdesso(stato) }}</p>
                    <p v-if="erroreSalvataggio" class="text-xs text-red-600 dark:text-red-400" aria-live="polite" data-testid="errore-salvataggio">{{ erroreSalvataggio }}</p>
                </section>

                <!-- I condomini eliminati con la cancellazione sospesa: la pagina del loro registro non c'è più, la sospensione si toglie da qui. -->
                <section v-if="eliminati.length" :class="GRUPPO" data-testid="eliminati">
                    <h3 :class="TITOLO_GRUPPO">Condomini eliminati con la cancellazione sospesa</h3>
                    <p :class="AIUTO">Il condominio non c'è più, ma le sue righe restano finché non togli la sospensione.</p>
                    <ul class="divide-y divide-border rounded-lg border border-border">
                        <li v-for="e in eliminati" :key="e.condominio_id" class="flex flex-wrap items-center gap-3 px-3 py-2" :data-testid="`eliminato-${e.condominio_id}`">
                            <div class="min-w-0 flex-1 text-xs">
                                <div class="text-sm font-medium">{{ e.nome }}</div>
                                <div class="text-muted-foreground">sospesa dal {{ e.dal }} da {{ e.da }}<template v-if="e.motivo">: {{ e.motivo }}</template></div>
                            </div>
                            <button type="button" :class="PULSANTE_CHIARO" @click="apriTogli(e)">Togli la sospensione</button>
                        </li>
                    </ul>
                </section>
            </div>

            <div :class="PIEDE">
                <div :class="PULSANTI">
                    <button type="button" :class="PULSANTE_SCURO" :disabled="!cambiata || salvando" data-testid="salva-durata" @click="salva">
                        <LoaderCircle v-if="salvando" class="size-3.5 animate-spin" aria-hidden="true" />
                        <Check v-else class="size-3.5" aria-hidden="true" />
                        Salva la durata
                    </button>
                    <button type="button" :class="PULSANTE_CHIARO" data-testid="annulla-durata" @click="finestraAperta = false">
                        <X class="size-3.5 shrink-0" aria-hidden="true" />
                        Annulla
                    </button>
                </div>
            </div>
        </DialogContent>
    </Dialog>

    <Dialog :open="daTogliere !== null" @update:open="(v: boolean) => { if (!v) daTogliere = null }">
        <DialogContent class="sm:max-w-lg">
            <form class="space-y-4" @submit.prevent="togli">
                <DialogHeader class="space-y-2 text-left">
                    <DialogTitle>Togli la sospensione</DialogTitle>
                    <DialogDescription>
                        {{ daTogliere?.nome }}, condominio eliminato: cancellazione sospesa dal {{ daTogliere?.dal }}<template v-if="daTogliere?.motivo">: {{ daTogliere?.motivo }}</template>.
                        Tolta la sospensione, le sue righe più vecchie della durata si tolgono la notte dopo; la fine della sospensione è una riga del registro.
                    </DialogDescription>
                </DialogHeader>
                <div class="grid gap-2">
                    <Label for="motivo-eliminato" class="text-xs font-semibold">Perché la togli</Label>
                    <Textarea id="motivo-eliminato" v-model="motivo" rows="3" maxlength="1000" placeholder="causa chiusa con la sentenza del …" class="rounded-lg border-border bg-card shadow-none" data-testid="motivo-eliminato" />
                    <InputError :message="erroreMotivo" />
                </div>
                <div :class="FILA_PULSANTI">
                    <!-- Pulsanti piccoli anche nelle finestre (decisione 1050 (6)). -->
                    <button type="submit" :class="PULSANTE_SCURO" :disabled="togliendo">
                        <LoaderCircle v-if="togliendo" class="size-3.5 animate-spin" aria-hidden="true" />
                        <Check v-else class="size-3.5 shrink-0" aria-hidden="true" />
                        Togli la sospensione
                    </button>
                    <button type="button" :class="PULSANTE_CHIARO" @click="daTogliere = null">
                        <X class="size-3.5 shrink-0" aria-hidden="true" />
                        Annulla
                    </button>
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
