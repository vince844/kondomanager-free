<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La strada della chiusura (1.13.0-beta.3, tappa 5), come la bozza approvata: sei passi, da «Apri» a «Blocca», ognuno fatto, di adesso o dopo, con la data o
 * una riga grigia. Un solo pulsante nero, quello del passo di adesso; dopo l'approvazione, fino al blocco, «Rifai le scelte» e «Annulla l'approvazione», chiari.
 * Il pulsante è un collegamento a una pagina oppure apre la finestra del suo gesto (registrare il riparto, bloccare). La strada non c'è prima di «Apri».
 *
 * Sta sopra la tabella degli esercizi e, più bassa, sopra le schede del rendiconto (`compatta`).
 */
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { Check } from 'lucide-vue-next';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import CampoGiorno from '@/components/CampoGiorno.vue';
import InvioDellaStampaDelRiporto from '@/components/gestionale/esercizi/approvazione/InvioDellaStampaDelRiporto.vue';
import InputError from '@/components/InputError.vue';
import { Textarea } from '@/components/ui/textarea';
import { CONTENUTO, CORPO, GRUPPO, PIEDE, PULSANTI, RIEPILOGO, TESTA, TITOLO_GRUPPO, AIUTO, ARANCIO, scelta } from '@/components/assemblee/verbale/finestra';
import { giornoItaliano } from '@/lib/giorno';
import { righeDiChiLHaRicevuta } from '@/lib/gestionale/esercizi/invioDellaStampaDelRiporto';
import { MOTIVI_DELL_ANNULLAMENTO, type StradaDellaChiusura } from '@/lib/gestionale/esercizi/stradaDellaChiusura';

const props = defineProps<{ strada: StradaDellaChiusura; compatta?: boolean }>();

const PULSANTE_CHIARO = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70 disabled:cursor-not-allowed disabled:opacity-50 dark:border-border';
const PULSANTE_NERO = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200';

const aperta = ref<null | 'riparto' | 'annulla' | 'blocca' | 'rifai'>(null);
const inCorso = ref(false);
const errori = ref<Record<string, string>>({});

const classiDelCerchio = (stato: string) => (stato === 'adesso'
    ? 'border-neutral-950 bg-neutral-950 text-white dark:border-white dark:bg-white dark:text-neutral-950'
    : stato === 'fatto' ? 'border-emerald-600 bg-card text-emerald-700 dark:border-emerald-400 dark:text-emerald-300' : 'border-neutral-300 bg-card text-muted-foreground dark:border-neutral-600');
/** La riga grigia sotto il passo: la data se è fatto, altrimenti la riga che dice che cosa manca. */
const sotto = (i: number) => {
    const p = props.strada.passi[i];

    return p.stato === 'fatto' && p.data ? giornoItaliano(p.data) : p.riga;
};

/* Registra l'approvazione del riparto */
const giornoDelRiparto = ref('');
const verbaleDelRiparto = ref('');
/* Annulla l'approvazione */
const motivo = ref('');
const nota = ref('');
/* Blocca */
const conLeRigheFuori = ref(false);

/* Manda la stampa del riporto: la finestra è un componente suo, che si apre da qui */
const stampaDelRiporto = ref<InstanceType<typeof InvioDellaStampaDelRiporto> | null>(null);
const chiLHaRicevuta = computed(() => righeDiChiLHaRicevuta(props.strada.stampa_riporto_partita));

const apri = (quale: 'riparto' | 'stampa_riporto' | 'annulla' | 'blocca' | 'rifai') => {
    if (quale === 'stampa_riporto') {
        stampaDelRiporto.value?.apri();

        return;
    }
    errori.value = {};
    conLeRigheFuori.value = false;
    aperta.value = quale;
};
const chiudi = () => { aperta.value = null; };

const manda = (url: string, dati: Record<string, unknown>) => {
    inCorso.value = true;
    router.post(url, dati, {
        preserveScroll: true,
        onSuccess: chiudi,
        onError: (e) => { errori.value = e as Record<string, string>; },
        onFinish: () => { inCorso.value = false; },
    });
};
const registraIlRiparto = () => manda(props.strada.indirizzi.riparto, { data_delibera: giornoDelRiparto.value, numero_verbale: verbaleDelRiparto.value || null });
const annulla = () => manda(props.strada.indirizzi.annulla, { motivo: motivo.value, nota: nota.value || null });
const blocca = () => manda(props.strada.indirizzi.blocca, { con_le_righe_fuori: conLeRigheFuori.value });
const rifai = () => manda(props.strada.indirizzi.rifai, {});

const bloccaSpento = computed(() => props.strada.con_le_righe_fuori && !conLeRigheFuori.value);
const nomeDelRifiuto = computed(() => errori.value.rifiuto ?? errori.value.data_delibera ?? errori.value.motivo ?? null);
</script>

<template>
    <section class="rounded-xl border border-border bg-card shadow-2xs" :class="compatta ? 'p-3' : 'p-4'" data-testid="strada-della-chiusura">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border pb-3" data-testid="testa-della-strada">
            <h2 class="text-[13px] font-semibold text-foreground" data-testid="titolo-della-strada">La chiusura {{ strada.esercizio.il.replace(/^il /, 'del ') }}</h2>
            <div class="flex flex-wrap items-center gap-2" data-testid="pulsanti-della-strada">
                <button v-for="s in strada.secondarie" :key="s.chiave" type="button" :class="PULSANTE_CHIARO" :data-azione="s.chiave" @click="apri(s.chiave)">{{ s.etichetta }}</button>
                <Link v-if="strada.azione.tipo === 'link'" :href="strada.azione.href ?? '#'" prefetch :class="PULSANTE_NERO" data-azione="passo-di-adesso">{{ strada.azione.etichetta }}</Link>
                <button v-else type="button" :class="PULSANTE_NERO" data-azione="passo-di-adesso" @click="apri(strada.azione.chiave === 'blocca' ? 'blocca' : 'riparto')">{{ strada.azione.etichetta }}</button>
            </div>
        </div>

        <!-- I sei passi: in fila dal tablet in su, in colonna al telefono -->
        <ol class="mt-5 grid gap-3 sm:grid-cols-6 sm:gap-0" aria-label="I passi della chiusura">
            <li v-for="(p, i) in strada.passi" :key="p.chiave" :data-passo="p.chiave" :data-stato="p.stato" class="relative flex min-w-0 gap-2.5 sm:flex-col sm:items-center sm:gap-0 sm:text-center">
                <span v-if="i > 0" class="absolute top-[15px] -left-1/2 right-1/2 hidden h-0.5 sm:block" :class="p.stato !== 'dopo' ? 'bg-emerald-600 dark:bg-emerald-400' : 'bg-neutral-300 dark:bg-neutral-700'" aria-hidden="true" />
                <span class="relative z-10 flex size-[30px] shrink-0 items-center justify-center rounded-full border-2 text-xs font-medium" :class="classiDelCerchio(p.stato)" data-testid="cerchio">
                    <Check v-if="p.stato === 'fatto'" class="size-3.5" aria-hidden="true" />
                    <template v-else>{{ i + 1 }}</template>
                </span>
                <span class="min-w-0 sm:mt-1.5">
                    <span class="block text-xs break-words" :class="p.stato === 'adesso' ? 'font-semibold text-foreground' : 'text-muted-foreground'">{{ p.nome }}</span>
                    <span class="block text-xs break-words text-muted-foreground" data-testid="riga-del-passo">{{ sotto(i) }}</span>
                </span>
            </li>
        </ol>

        <p v-if="strada.altro_anno" class="mt-3 text-xs text-muted-foreground" data-testid="altro-anno">{{ strada.altro_anno }}</p>

    <InvioDellaStampaDelRiporto v-if="strada.indirizzi.stampa_riporto" ref="stampaDelRiporto" :indirizzi="strada.indirizzi.stampa_riporto" />

    <!-- Registra l'approvazione del riparto -->
    <Dialog :open="aperta === 'riparto'" @update:open="(v: boolean) => { if (!v) chiudi(); }">
        <DialogContent :class="CONTENUTO" data-testid="finestra-riparto">
            <DialogHeader :class="TESTA">
                <DialogTitle class="text-base">Registra l'approvazione del riparto</DialogTitle>
                <DialogDescription class="text-xs">Il giorno in cui l'assemblea ha approvato lo stato di riparto {{ strada.esercizio.il.replace(/^il /, 'del ') }}. Non cambia una cifra.</DialogDescription>
            </DialogHeader>
            <div :class="CORPO">
                <div :class="GRUPPO">
                    <p :class="TITOLO_GRUPPO">La delibera</p>
                    <CampoGiorno v-model="giornoDelRiparto" class="h-9 text-sm" aria-label="Giorno della delibera del riparto" data-testid="campo-giorno-del-riparto" />
                    <input v-model="verbaleDelRiparto" type="text" placeholder="Numero del verbale (facoltativo)" class="h-9 w-full rounded-lg border border-neutral-300 bg-card px-2.5 text-sm dark:border-border" data-testid="campo-verbale-del-riparto" />
                    <InputError :message="nomeDelRifiuto ?? undefined" />
                    <p :class="AIUTO">Con il riparto approvato il conguaglio si può riportare: «Riporta il conguaglio».</p>
                </div>
            </div>
            <div :class="PIEDE">
                <p :class="RIEPILOGO"></p>
                <div :class="PULSANTI">
                    <button type="button" :class="PULSANTE_CHIARO" @click="chiudi">Annulla</button>
                    <button type="button" :class="PULSANTE_NERO" :disabled="inCorso || !giornoDelRiparto" data-azione="conferma-riparto" @click="registraIlRiparto">Registra</button>
                </div>
            </div>
        </DialogContent>
    </Dialog>

    <!-- Rifai le scelte -->
    <Dialog :open="aperta === 'rifai'" @update:open="(v: boolean) => { if (!v) chiudi(); }">
        <DialogContent :class="CONTENUTO" data-testid="finestra-rifai">
            <DialogHeader :class="TESTA">
                <DialogTitle class="text-base">Rifai le scelte</DialogTitle>
                <DialogDescription class="text-xs">{{ strada.esercizio.il.charAt(0).toUpperCase() + strada.esercizio.il.slice(1) }} torna terminato; i saldi del nuovo esercizio scritti dal riporto si tolgono e li riscrive il nuovo clic.</DialogDescription>
            </DialogHeader>
            <div :class="CORPO">
                <div :class="GRUPPO">
                    <p class="text-xs text-foreground">Le scelte che avevi fatto ripartono da dove erano: le rivedi nella pagina «Approva» prima di riportare di nuovo il conguaglio.</p>
                    <InputError :message="nomeDelRifiuto ?? undefined" />
                </div>
            </div>
            <div :class="PIEDE">
                <p :class="RIEPILOGO"></p>
                <div :class="PULSANTI">
                    <button type="button" :class="PULSANTE_CHIARO" @click="chiudi">Chiudi</button>
                    <button type="button" :class="PULSANTE_NERO" :disabled="inCorso" data-azione="conferma-rifai" @click="rifai">Rifai le scelte</button>
                </div>
            </div>
        </DialogContent>
    </Dialog>

    <!-- Annulla l'approvazione -->
    <Dialog :open="aperta === 'annulla'" @update:open="(v: boolean) => { if (!v) chiudi(); }">
        <DialogContent :class="CONTENUTO" data-testid="finestra-annulla">
            <DialogHeader :class="TESTA">
                <DialogTitle class="text-base">Annulla l'approvazione</DialogTitle>
                <DialogDescription class="text-xs">{{ strada.esercizio.il.charAt(0).toUpperCase() + strada.esercizio.il.slice(1) }} torna terminato e il conguaglio riportato si toglie dal nuovo esercizio.</DialogDescription>
            </DialogHeader>
            <div :class="CORPO">
                <div :class="GRUPPO">
                    <p :class="TITOLO_GRUPPO">Perché</p>
                    <div class="grid gap-1.5">
                        <button v-for="m in MOTIVI_DELL_ANNULLAMENTO" :key="m.valore" type="button" :class="scelta(motivo === m.valore)" class="text-left" :data-motivo="m.valore" @click="motivo = m.valore">
                            <span class="block font-semibold">{{ m.etichetta }}</span><span class="block font-normal">{{ m.sotto }}</span>
                        </button>
                    </div>
                    <Textarea v-model="nota" rows="2" placeholder="Una nota, se serve" data-testid="nota-dell-annullamento" />
                    <InputError :message="nomeDelRifiuto ?? undefined" />
                </div>
                <div v-if="chiLHaRicevuta.length" :class="GRUPPO" data-testid="stampa-del-riporto-gia-partita">
                    <p :class="TITOLO_GRUPPO">La stampa del riporto</p>
                    <p v-for="(r, i) in chiLHaRicevuta" :key="i" class="text-xs text-foreground">{{ r }}</p>
                    <p :class="AIUTO">L'annullamento non la ritira: chi l'ha ricevuta ha le cifre dell'approvazione che si annulla. Dopo la nuova approvazione puoi mandare la stampa nuova.</p>
                </div>
                <div v-if="strada.con_un_riporto.length" :class="GRUPPO" data-testid="chi-aveva-un-riporto">
                    <p :class="TITOLO_GRUPPO">Chi aveva un riporto</p>
                    <ul class="grid gap-0.5 text-xs text-foreground">
                        <li v-for="(p, i) in strada.con_un_riporto" :key="i">{{ p.nome }}<template v-if="p.unita">, {{ p.unita }}</template></li>
                    </ul>
                    <p :class="AIUTO">Il loro saldo di riporto si toglie; se un piano rate lo ha già preso, l'annullamento si ferma e te lo dice.</p>
                </div>
            </div>
            <div :class="PIEDE">
                <p :class="RIEPILOGO"></p>
                <div :class="PULSANTI">
                    <button type="button" :class="PULSANTE_CHIARO" @click="chiudi">Chiudi</button>
                    <button type="button" :class="PULSANTE_NERO" :disabled="inCorso || !motivo" data-azione="conferma-annulla" @click="annulla">Annulla l'approvazione</button>
                </div>
            </div>
        </DialogContent>
    </Dialog>

    <!-- Blocca -->
    <Dialog :open="aperta === 'blocca'" @update:open="(v: boolean) => { if (!v) chiudi(); }">
        <DialogContent :class="CONTENUTO" data-testid="finestra-blocca">
            <DialogHeader :class="TESTA">
                <DialogTitle class="text-base">Blocca {{ strada.esercizio.il }}</DialogTitle>
                <DialogDescription class="text-xs">Da bloccato l'esercizio non cambia più, e l'approvazione non si annulla.</DialogDescription>
            </DialogHeader>
            <div :class="CORPO">
                <div :class="GRUPPO">
                    <p v-if="strada.blocco.frase" class="text-xs text-foreground" data-testid="frase-del-blocco">{{ strada.blocco.frase }}</p>
                    <div v-if="strada.con_le_righe_fuori" :class="ARANCIO" data-testid="righe-fuori-del-blocco">
                        <div class="space-y-1.5">
                            <p class="font-semibold">Restano fuori dal riporto</p>
                            <ul class="grid gap-0.5"><li v-for="(f, i) in strada.fuori" :key="i">{{ f.nome }}, {{ f.unita }}: {{ f.frase }}</li></ul>
                            <label class="flex cursor-pointer items-start gap-2">
                                <input v-model="conLeRigheFuori" type="checkbox" class="mt-0.5 size-4 accent-neutral-950 dark:accent-white" data-testid="conferma-righe-fuori" />
                                <span>Blocco lo stesso: da bloccato queste righe non si potranno più riportare.</span>
                            </label>
                        </div>
                    </div>
                    <InputError :message="nomeDelRifiuto ?? undefined" />
                </div>
            </div>
            <div :class="PIEDE">
                <p :class="RIEPILOGO"></p>
                <div :class="PULSANTI">
                    <button type="button" :class="PULSANTE_CHIARO" @click="chiudi">Annulla</button>
                    <button type="button" :class="PULSANTE_NERO" :disabled="inCorso || bloccaSpento" data-azione="conferma-blocca" @click="blocca">Blocca</button>
                </div>
            </div>
        </DialogContent>
    </Dialog>
    </section>
</template>
