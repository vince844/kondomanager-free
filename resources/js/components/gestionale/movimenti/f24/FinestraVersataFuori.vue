<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La finestra «Versata fuori dal programma» di una delega in bozza: le ritenute già versate con l'F24 di un altro programma o della banca.
 *
 * Si spuntano le ritenute (fornitore, codice tributo, mese, giorno del pagamento, cifra); quelle non spuntate restano nella bozza. La data del
 * versamento è obbligatoria, il riferimento dell'F24 facoltativo. L'uscita dalla banca: «Da registrare» (di serie, con il conto) scrive il
 * versamento; «È già nel programma» non scrive niente. Con la data in un esercizio chiuso, o fuori da ogni esercizio, resta solo la seconda, e la
 * finestra dice perché. Il riepilogo in fondo dice la cifra, il giorno e che cosa scrive.
 *
 * Il server (`f24.versata-fuori`) rifà tutti i controlli; la chiave della finestra fa sì che un doppio invio non scriva due volte.
 */
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import vSelect from 'vue-select';
import 'vue-select/dist/vue-select.css';
import { Check } from 'lucide-vue-next';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import CampoGiorno from '@/components/CampoGiorno.vue';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import {
    AIUTO, ARANCIO, CONTENUTO, CORPO, GRUPPO, menuFuoriDallaFinestra, PIEDE, PULSANTI, restaSeNelMenu, RIEPILOGO, TESTA, TITOLO_GRUPPO,
} from '@/components/assemblee/verbale/finestra';
import { usePermission } from '@/composables/permissions';
import RifiutoEsercizioDaAprire from '@/components/gestionale/esercizi/RifiutoEsercizioDaAprire.vue';
import { fraseDaAprire } from '@/lib/gestionale/esercizi/esercizioDaAprire';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { oggiLocale } from '@/lib/giorno';
import { ritenuteDellaDelega, motivoUscitaNonRegistrabile, type EsercizioDellaFinestra } from '@/lib/gestionale/f24/versataFuori';

interface Banca { id: number; cassa_id: number; nome: string; tipo: string }

const props = defineProps<{
    open: boolean;
    condominioId: number;
    delega: any;
    banche: Banca[];
    esercizi: EsercizioDellaFinestra[];
}>();
const emit = defineEmits<{ (e: 'update:open', v: boolean): void }>();

const { generateRoute } = usePermission();
const { euro } = useCurrencyFormatter();

const ritenute = computed(() => ritenuteDellaDelega(props.delega));

const chiave = () => (globalThis.crypto?.randomUUID?.() ?? 'xxxxxxxx-xxxx-4xxx-8xxx-xxxxxxxxxxxx'.replace(/x/g, () => Math.floor(Math.random() * 16).toString(16)));

const form = useForm({
    pagamenti: [] as number[],
    // La data parte vuota: il giorno del versamento fatto fuori lo sa solo chi l'ha fatto, e quello della scadenza di solito non lo è.
    data_versamento: '',
    protocollo: '',
    uscita: 'da_registrare' as 'da_registrare' | 'gia_nel_programma',
    conto_corrente_id: (props.banche[0]?.id ?? null) as number | null,
    idempotency_key: chiave(),
});

const errore = ref<string | null>(null);

watch(() => props.open, (aperta) => {
    if (!aperta) return;
    form.clearErrors();
    form.pagamenti = [];
    form.data_versamento = '';
    form.protocollo = '';
    form.uscita = 'da_registrare';
    form.conto_corrente_id = props.banche[0]?.id ?? null;
    form.idempotency_key = chiave();
}, { immediate: true });

const scelta = (id: number) => form.pagamenti.includes(id);
const cambia = (id: number) => {
    form.pagamenti = scelta(id) ? form.pagamenti.filter((p) => p !== id) : [...form.pagamenti, id];
};

const totale = computed(() => ritenute.value.filter((r) => scelta(r.pagamentoId)).reduce((s, r) => s + r.importo, 0));

/** Con la data in un esercizio chiuso, o fuori da ogni esercizio, l'uscita non si registra: resta «È già nel programma». */
const bloccoUscita = computed(() => motivoUscitaNonRegistrabile(props.esercizi, form.data_versamento));
watch(bloccoUscita, (motivo) => {
    if (motivo) form.uscita = 'gia_nel_programma';
}, { immediate: true });

const registra = computed(() => form.uscita === 'da_registrare');
const giorno = computed(() => (form.data_versamento ? form.data_versamento.split('-').reverse().join('/') : '—'));

const puoSegnare = computed(() => form.pagamenti.length > 0 && !!form.data_versamento && (!registra.value || !!form.conto_corrente_id) && !form.processing);

const segna = () => {
    if (!puoSegnare.value) return;
    errore.value = null;
    form.transform((dati) => ({
        ...dati,
        protocollo: dati.protocollo.trim() === '' ? null : dati.protocollo.trim(),
        conto_corrente_id: dati.uscita === 'da_registrare' ? dati.conto_corrente_id : null,
    })).post(route(generateRoute('gestionale.f24.versata-fuori'), { condominio: props.condominioId, delega: props.delega.id }), {
        preserveScroll: true,
        onSuccess: () => emit('update:open', false),
    });
};

const etichetta = 'mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400';
const erroreCampo = 'mt-1 truncate text-xs text-rose-700 dark:text-rose-400';
const sceltaUscita = (attiva: boolean) => ['min-h-8 rounded-md px-3 py-1 text-sm font-medium transition-colors disabled:cursor-not-allowed disabled:opacity-40', attiva
    ? 'bg-slate-900 text-white shadow-sm dark:bg-white dark:text-slate-900' : 'text-slate-700 hover:bg-white dark:text-slate-300 dark:hover:bg-slate-800'];
</script>

<template>
    <Dialog :open="open" @update:open="$emit('update:open', $event)">
        <DialogContent :class="[CONTENUTO, 'sm:max-w-[640px]']" data-testid="finestra-versata-fuori" @open-auto-focus.prevent @interact-outside="restaSeNelMenu">
            <DialogHeader :class="TESTA">
                <DialogTitle>Versata fuori dal programma</DialogTitle>
                <DialogDescription>Per le ritenute che hai già versato con un altro F24.</DialogDescription>
            </DialogHeader>

            <div :class="[CORPO, 'min-w-0']">
                <div :class="GRUPPO">
                    <p :class="TITOLO_GRUPPO">Quali ritenute</p>
                    <button
                        v-for="r in ritenute"
                        :key="r.pagamentoId"
                        type="button"
                        class="flex w-full min-w-0 items-center gap-3 rounded-lg border px-3 py-2.5 text-left transition-colors"
                        :class="scelta(r.pagamentoId)
                            ? 'border-slate-900 bg-white dark:border-slate-200 dark:bg-slate-950'
                            : 'border-slate-200 bg-white hover:border-slate-300 dark:border-slate-700 dark:bg-slate-950'"
                        :aria-pressed="scelta(r.pagamentoId)"
                        :data-testid="`ritenuta-${r.pagamentoId}`"
                        @click="cambia(r.pagamentoId)"
                    >
                        <span
                            class="flex h-4 w-4 shrink-0 items-center justify-center rounded border"
                            :class="scelta(r.pagamentoId) ? 'border-slate-900 bg-slate-900 text-white dark:border-white dark:bg-white dark:text-slate-900' : 'border-slate-300 dark:border-slate-600'"
                        >
                            <Check v-if="scelta(r.pagamentoId)" class="h-3 w-3" />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-semibold text-slate-900 dark:text-slate-100">{{ r.fornitore }}</span>
                            <span class="block truncate text-xs text-slate-500 dark:text-slate-400">{{ r.dettaglio }}</span>
                        </span>
                        <span class="shrink-0 text-sm font-semibold text-slate-900 dark:text-slate-100">{{ euro(r.importo) }}</span>
                    </button>
                    <p :class="AIUTO">Quelle non spuntate restano da versare, in questa delega.</p>
                    <p v-if="form.errors.pagamenti" :class="erroreCampo" data-testid="errore-pagamenti">{{ form.errors.pagamenti }}</p>
                </div>

                <div :class="GRUPPO">
                    <p :class="TITOLO_GRUPPO">Il versamento già fatto</p>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-[1fr_1.6fr]">
                        <label class="block min-w-0"><span :class="etichetta">Data del versamento</span>
                            <CampoGiorno v-model="form.data_versamento" :max="oggiLocale()" class="h-9 text-sm" data-testid="data-versamento-fuori" />
                            <span v-if="form.errors.data_versamento" :class="erroreCampo" class="block">{{ form.errors.data_versamento }}</span>
                        </label>
                        <label class="block min-w-0"><span :class="etichetta">Riferimento dell'F24 (facoltativo)</span>
                            <Input v-model="form.protocollo" maxlength="40" placeholder="Protocollo telematico…" class="h-9" data-testid="protocollo-fuori" />
                            <span v-if="form.errors.protocollo" :class="erroreCampo" class="block" data-testid="errore-protocollo">{{ form.errors.protocollo }}</span>
                        </label>
                    </div>
                </div>

                <div :class="GRUPPO">
                    <p :class="TITOLO_GRUPPO">L'uscita dalla banca</p>
                    <div class="inline-flex flex-wrap gap-1 rounded-lg border border-slate-200 bg-white p-1 dark:border-slate-700 dark:bg-slate-950" role="radiogroup">
                        <button type="button" role="radio" :aria-checked="registra" :class="sceltaUscita(registra)" :disabled="!!bloccoUscita"
                            data-testid="uscita-da-registrare" @click="form.uscita = 'da_registrare'">Da registrare</button>
                        <button type="button" role="radio" :aria-checked="!registra" :class="sceltaUscita(!registra)"
                            data-testid="uscita-gia-nel-programma" @click="form.uscita = 'gia_nel_programma'">È già nel programma</button>
                    </div>
                    <p v-if="bloccoUscita" :class="ARANCIO" data-testid="uscita-bloccata">{{ bloccoUscita }}</p>
                    <template v-if="registra">
                        <p v-if="totale" :class="AIUTO">Si chiude il debito verso l'Erario e il conto scende di {{ euro(totale) }} alla data del versamento.</p>
                        <div class="menu-campo min-w-0" data-testid="conto-fuori">
                            <span :class="etichetta">Conto di addebito</span>
                            <v-select append-to-body :calculate-position="menuFuoriDallaFinestra" v-model="form.conto_corrente_id" :options="props.banche" label="nome"
                                :reduce="(b: Banca) => b.id" :clearable="false" :searchable="props.banche.length > 8" placeholder="Scegli il conto"
                                class="w-full min-w-0 [&_.vs__selected]:truncate" />
                            <span v-if="form.errors.conto_corrente_id" :class="erroreCampo" class="block">{{ form.errors.conto_corrente_id }}</span>
                        </div>
                    </template>
                    <p v-else-if="totale" :class="AIUTO" data-testid="frase-gia-nel-programma">
                        Il programma non scrive niente. Il debito verso l'Erario resta di {{ euro(totale) }} finché non lo chiude la registrazione che avevi fatto.
                    </p>
                    <p v-if="form.errors.uscita" :class="erroreCampo" data-testid="errore-uscita">{{ form.errors.uscita }}</p>
                </div>

                <p v-if="form.errors.stato_delega || form.errors.versata_fuori || errore" class="pb-3 text-xs text-rose-700 dark:text-rose-400" data-testid="errore-finestra">
                    {{ form.errors.stato_delega || form.errors.versata_fuori || errore }}
                </p>
                <!-- Il rifiuto «apri il 2027» (decisione 1125): l'uscita con una data oltre la fine dell'esercizio in corso. Il riquadro comune, con il pulsante. -->
                <RifiutoEsercizioDaAprire solo-rifiuto class="mb-3" :errore="fraseDaAprire(form.errors)" :condominio-id="condominioId" />
            </div>

            <div :class="PIEDE">
                <p :class="RIEPILOGO" data-testid="riepilogo-fuori">
                    <span v-if="!totale">Spunta le ritenute che hai già versato.</span>
                    <span v-else-if="!form.data_versamento">Scrivi la data del versamento di <strong class="text-slate-900 dark:text-white">{{ euro(totale) }}</strong>.</span>
                    <span v-else><strong class="text-slate-900 dark:text-white">{{ euro(totale) }}</strong>
                        versati il {{ giorno }}, {{ registra ? 'uscita dal conto' : 'senza registrazioni' }}</span>
                </p>
                <div :class="PULSANTI">
                    <Button variant="outline" @click="$emit('update:open', false)">Chiudi</Button>
                    <Button :disabled="!puoSegnare" data-testid="segna-versata" @click="segna">{{ form.processing ? 'Un momento…' : 'Segna come versata' }}</Button>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
