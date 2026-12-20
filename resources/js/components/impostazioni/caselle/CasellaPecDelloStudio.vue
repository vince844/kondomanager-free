<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La scheda «La casella PEC» (decisioni 564, 572 e delle due schede): a che cosa serve, un avviso solo quando c'è qualcosa da fare, i campi già in vista
 * (l'indirizzo proposto dalla carta dello studio, il server, la porta, la cifratura SSL o TLS, l'utente proposto uguale all'indirizzo, la password, che non si
 * rilegge mai) e in fondo la barra con la prova (di serie verso la stessa casella) e «Salva la casella PEC». Lo stato in una parola sta nella card in alto.
 *
 * La password salvata parte solo verso il server, la porta e la cifratura per cui è scritta: cambiati, la pagina chiede di riscriverla prima che lo dica
 * il server. Con la password da ridigitare la finestra della conferma si apre sulla pagina e il gesto riparte con gli stessi dati (Coda 404).
 *
 * «Togli la casella PEC» (decisione 577), con la conferma: per un cambio di gestore, o per fermare le PEC. La casella torna «Da impostare» e «Manda le PEC»
 * lo dice. Che cosa fa il programma e che cosa resta fuori (la ricevuta di consegna da trascinare) sta nella Guida.
 *
 * Nella grafica nuova (come le impostazioni generali e le stampe): i campi con l'etichetta piccola e la «i», «Togli la casella PEC» in una riga sua in
 * fondo, e nella barra «Salva la casella PEC» nero con la spunta e «Annulla», che torna all'elenco delle impostazioni.
 */
import { computed, nextTick, ref, watch } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import MenuFiltroSelect from '@/components/MenuFiltroSelect.vue';
import { Check, Eye, EyeOff, KeyRound, LoaderCircle, Send, Trash2, TriangleAlert, X } from 'lucide-vue-next';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { Input } from '@/components/ui/input';
import InputError from '@/components/InputError.vue';
import { confermaPoiRiprova } from '@/composables/useConfermaPassword';
import EsitoDellaProva from './EsitoDellaProva.vue';
import EtichettaConEsempio from './EtichettaConEsempio.vue';
import { adessoNellOraDelloStudio, esitoDallErrore, type EsitoDellaProva as Esito } from './aiuti';
import { AVVISO_DA_FARE, BARRA, CAMPO, CAMPO_BARRA, NOTA_CAMPO, PULSANTE_CHIARO, PULSANTE_NERO, RIGA, SPIEGAZIONE_RIGA, TITOLO_RIGA } from './classi';
import type { CampoDaCorreggere, CasellaPecDelloStudio, RispostaDellaProva } from './tipi';

const props = defineProps<{ casella: CasellaPecDelloStudio }>();

const v = props.casella.valori;
const indirizzoIniziale = v.indirizzo ?? props.casella.dalla_carta ?? '';
const form = useForm({
    indirizzo: indirizzoIniziale,
    server: v.server ?? '',
    porta: v.porta ?? 465,
    cifratura: v.cifratura ?? 'ssl',
    utente: v.utente ?? indirizzoIniziale,
    password: '',
});

// Il menu dell'elenco delle segnalazioni (decisione 1050 (5)): la nota grigia a destra di ogni voce.
const CIFRATURE = [
    { value: 'ssl', label: 'SSL', nota: 'con la porta 465' },
    { value: 'tls', label: 'TLS', nota: 'con la porta 587' },
];

// L'utente e l'indirizzo della prova seguono l'indirizzo finché non li si cambia a mano (proposte 8 e 10).
const utenteSegue = ref(!v.utente || v.utente === indirizzoIniziale);
const destinatario = ref(indirizzoIniziale);
const destinatarioSegue = ref(true);
watch(() => form.indirizzo, (nuovo) => {
    if (utenteSegue.value) form.utente = nuovo;
    if (destinatarioSegue.value) destinatario.value = nuovo;
});
function utenteScritto(valore: string | number) {
    form.utente = String(valore);
    utenteSegue.value = form.utente === form.indirizzo;
}
function destinatarioScritto(valore: string | number) {
    destinatario.value = String(valore);
    destinatarioSegue.value = destinatario.value === form.indirizzo;
}
// La porta segue la cifratura quando è quella dell'altra: SSL con la 465, TLS con la 587.
function cifraturaScelta(valore: 'ssl' | 'tls') {
    form.cifratura = valore;
    if (valore === 'tls' && Number(form.porta) === 465) form.porta = 587;
    if (valore === 'ssl' && Number(form.porta) === 587) form.porta = 465;
}

const mostraPassword = ref(false);
const inProva = ref(false);
const esito = ref<Esito | null>(null);
const riquadroEsito = ref<HTMLElement | null>(null);

const daImpostare = computed(() => props.casella.stato === 'da_impostare');
/** La password salvata c'è, ma con la chiave di adesso non si legge: la casella è impostata e va solo riscritta la password (Coda 881). */
const passwordIlleggibile = computed(() => !!props.casella.password_illeggibile);
const nonAndata = computed(() => props.casella.stato === 'non_andata' && props.casella.ultima_prova !== null);
const passwordRifiutata = computed(() => !esito.value && nonAndata.value && props.casella.ultima_prova?.motivo?.chiave === 'accesso');
const dallaCarta = computed(() => !!props.casella.dalla_carta && form.indirizzo.trim().toLowerCase() === props.casella.dalla_carta.toLowerCase());
/**
 * Server, porta o cifratura cambiati con la password salvata e il campo vuoto: va riscritta (Coda 311), e la pagina lo dice prima del server. Il confronto
 * è con la casella salvata adesso (la prop), non con quella dell'apertura: dopo «Salva» la salvata è la nuova.
 */
const passwordDaRiscrivere = computed(() => {
    const salvata = props.casella.valori;

    return props.casella.password_impostata && form.password === '' && (form.server.trim().toLowerCase() !== (salvata.server ?? '').trim().toLowerCase()
        || Number(form.porta) !== Number(salvata.porta) || form.cifratura !== salvata.cifratura);
});

const ID_DEL_CAMPO: Record<string, string> = {
    password: 'pec-password', porta: 'pec-porta', server: 'pec-server', utente: 'pec-utente', cifratura: 'pec-cifratura', mittente: 'pec-indirizzo',
    prova: 'pec-prova',
};

/** L'azione di un avviso porta al campo da correggere, in mezzo allo schermo: la barra in fondo non lo deve coprire. */
async function correggi(campo: CampoDaCorreggere | 'prova') {
    if (campo === 'password') form.password = '';
    await nextTick();
    const el = document.getElementById(ID_DEL_CAMPO[campo]);
    el?.scrollIntoView?.({ block: 'center' });
    el?.focus();
}

// «Togli la casella PEC»: la conferma dice che cosa succede, poi la casella torna da impostare.
const confermaTogli = ref(false);
const togliendo = ref(false);
function togli() {
    confermaTogli.value = false;
    togliendo.value = true;
    router.delete(route('admin.settings.pec.destroy'), {
        preserveScroll: true,
        onSuccess: () => {
            // Il modulo riparte vuoto, con l'indirizzo della carta dello studio proposto come la prima volta.
            const proposto = props.casella.dalla_carta ?? '';
            form.defaults({ indirizzo: proposto, server: '', porta: 465, cifratura: 'ssl', utente: proposto, password: '' });
            form.reset();
        },
        onFinish: () => { togliendo.value = false; },
    });
}

function salva() {
    form.post(route('admin.settings.pec.update'), {
        preserveScroll: true,
        onSuccess: () => form.reset('password'),
    });
}

async function provaLInvio() {
    if (!destinatario.value) return;
    await inviaProva({ ...form.data(), test_email: destinatario.value });
}

async function inviaProva(corpo: Record<string, unknown>) {
    inProva.value = true;
    esito.value = null;
    const verso = String(corpo.test_email ?? '');
    try {
        const risposta = await axios.post(route('admin.settings.pec.prova'), corpo);
        if (risposta.data?.success) {
            esito.value = { andata: true, quando: risposta.data.prova?.quando ?? adessoNellOraDelloStudio(), destinatario: verso, motivo: null, testo: null,
                suggerimento: null };
        }
    } catch (errore: unknown) {
        const e = errore as { response?: { status?: number; data?: RispostaDellaProva } };
        if (confermaPoiRiprova(e.response?.status, () => inviaProva(corpo))) return;
        esito.value = esitoDallErrore(e.response?.status, e.response?.data, verso);
    } finally {
        inProva.value = false;
    }
    // Il pulsante della prova sta in fondo allo schermo, l'esito in fondo ai campi: lo si porta in vista.
    await nextTick();
    riquadroEsito.value?.scrollIntoView?.({ block: 'nearest' });
    router.reload({ only: ['caselle', 'invii'] });
}

defineExpose({ form, esito, destinatario, provaLInvio, inProva, utenteScritto, destinatarioScritto, cifraturaScelta });
</script>

<template>
    <div data-testid="casella-pec">
        <div class="px-4 pt-3.5 md:px-5">
            <p :class="SPIEGAZIONE_RIGA">Per le convocazioni delle assemblee e le lettere a chi è in ritardo che scegli di mandare per PEC (sollecito, diffida, messa in mora). Le email normali non partono mai da qui.</p>
        </div>

        <form data-testid="modulo-pec" @submit.prevent="salva">
            <div v-if="passwordIlleggibile || (nonAndata && !esito)" class="flex flex-col gap-2.5 px-4 pt-3 md:px-5">
                <div v-if="passwordIlleggibile" :class="AVVISO_DA_FARE">
                    <p class="flex items-start gap-1.5" role="status" data-testid="password-illeggibile">
                        <TriangleAlert class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" /> La password salvata non si legge più: la chiave di questa installazione è cambiata. Scrivila di nuovo e salva.
                    </p>
                    <button type="button" :class="PULSANTE_CHIARO" data-testid="riscrivi-password-pec" @click="correggi('password')">Riscrivi la password</button>
                </div>

                <EsitoDellaProva v-if="nonAndata && !esito && casella.ultima_prova" casella="pec" :andata="false" :quando="casella.ultima_prova.quando"
                    :destinatario="casella.ultima_prova.destinatario" :motivo="casella.ultima_prova.motivo" :testo="casella.ultima_prova.testo"
                    :puo-riprovare="!!destinatario" @correggi="correggi" @riprova="provaLInvio" />
                <p v-if="nonAndata && !esito" class="text-xs text-muted-foreground">La prova non andata è anche una riga dello storico delle email,
                    in «Registri», scheda «Email», con il testo del server.</p>
            </div>

            <div class="mt-3.5 flex flex-col gap-3.5 border-t border-border" :class="RIGA" data-riga="campi-pec">
                <div>
                    <EtichettaConEsempio per="pec-indirizzo" testo="Indirizzo PEC"
                        esempio="Esempio: andrea.costa@pec.studiocosta.it. È il mittente delle convocazioni e delle lettere per PEC: il condòmino lo vede nella PEC che riceve." />
                    <Input id="pec-indirizzo" v-model="form.indirizzo" type="email" autocomplete="off" :class="CAMPO" />
                    <InputError :message="form.errors.indirizzo" />
                    <p :class="NOTA_CAMPO" data-testid="pec-indirizzo-nota">
                        <template v-if="dallaCarta">Preso dalla carta dello studio (Impostazioni › Stampe). È il mittente delle convocazioni e delle lettere per PEC.</template>
                        <template v-else>È il mittente delle convocazioni e delle lettere per PEC.</template>
                    </p>
                </div>
                <div class="grid grid-cols-1 gap-x-4 gap-y-3.5 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                    <div>
                        <EtichettaConEsempio per="pec-server" testo="Server di posta in uscita"
                            esempio="Esempio: smtps.pec.ilgestore.it. Lo trovi nelle istruzioni del gestore PEC, alla voce «posta in uscita» o «SMTP»." />
                        <Input id="pec-server" v-model="form.server" type="text" autocomplete="off" :class="CAMPO" />
                        <InputError :message="form.errors.server" />
                    </div>
                    <div>
                        <EtichettaConEsempio per="pec-porta" testo="Porta" esempio="Esempio: quasi tutti i gestori PEC usano la 465 con SSL. Se il tuo gestore dice 587, scegli TLS." />
                        <Input id="pec-porta" v-model="form.porta" inputmode="numeric" :class="[CAMPO, 'tabular-nums']" />
                        <InputError :message="form.errors.porta" />
                    </div>
                </div>
                <div class="grid grid-cols-1 gap-x-4 gap-y-3.5 sm:grid-cols-2">
                    <div data-testid="cifratura-pec">
                        <EtichettaConEsempio per="pec-cifratura" testo="Cifratura" esempio="Esempio: la 465 con SSL. La PEC non parte senza cifratura: per questo «Nessuna» non c'è." />
                        <MenuFiltroSelect id="pec-cifratura" :options="CIFRATURE" :searchable="false" :clearable="false" altezza-media
                            :errore="!!form.errors.cifratura" :model-value="form.cifratura"
                            @update:model-value="(v) => { if (v === 'ssl' || v === 'tls') cifraturaScelta(v) }" />
                        <InputError :message="form.errors.cifratura" />
                    </div>
                    <div>
                        <EtichettaConEsempio per="pec-utente" testo="Utente" esempio="Esempio: di solito è l'indirizzo PEC intero, andrea.costa@pec.studiocosta.it." />
                        <Input id="pec-utente" :model-value="form.utente" type="text" autocomplete="off" :class="CAMPO" @update:model-value="utenteScritto" />
                        <InputError :message="form.errors.utente" />
                        <p v-if="form.utente !== '' && form.utente === form.indirizzo" :class="NOTA_CAMPO">Si propone uguale all'indirizzo.</p>
                    </div>
                </div>
                <div>
                    <EtichettaConEsempio per="pec-password" testo="Password" />
                    <div class="relative">
                        <Input id="pec-password" v-model="form.password" :type="mostraPassword ? 'text' : 'password'" autocomplete="new-password"
                            :class="[CAMPO, 'pr-10', passwordRifiutata || passwordDaRiscrivere ? 'border-rose-500 ring-2 ring-rose-200 dark:ring-rose-900' : '']"
                            :placeholder="casella.password_impostata && !passwordRifiutata ? 'Lascia vuoto per tenere quella salvata' : 'Scrivi la password della casella PEC'" />
                        <button type="button" class="absolute top-2.5 right-3 text-muted-foreground hover:text-foreground"
                            :aria-label="mostraPassword ? 'Nascondi la password' : 'Mostra la password'" @click="mostraPassword = !mostraPassword">
                            <EyeOff v-if="mostraPassword" class="size-4" /><Eye v-else class="size-4" />
                        </button>
                    </div>
                    <InputError :message="form.errors.password" />
                    <div class="mt-1.5 flex flex-wrap items-center gap-2 text-xs text-muted-foreground" data-testid="stato-password-pec">
                        <span :class="casella.password_impostata
                            ? 'inline-flex items-center gap-1 rounded-md border border-emerald-200 bg-emerald-50 px-2 py-0.5 font-medium text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300'
                            : 'inline-flex items-center gap-1 rounded-md border border-amber-200 bg-amber-50 px-2 py-0.5 font-medium text-amber-800 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-300'">
                            <KeyRound class="size-3" aria-hidden="true" /> {{ casella.password_impostata ? 'Impostata' : passwordIlleggibile ? 'Da riscrivere' : 'Da impostare' }}
                        </span>
                        <span v-if="passwordRifiutata">Quella salvata non è stata accettata: scrivine una nuova.</span>
                        <span v-else-if="passwordDaRiscrivere" class="text-rose-700 dark:text-rose-300" data-testid="password-da-riscrivere">
                            Hai cambiato server, porta o cifratura: riscrivi la password.
                        </span>
                        <span v-else-if="casella.password_impostata">Non si rilegge mai. Se cambi server, porta o cifratura, va riscritta.</span>
                    </div>
                </div>
                <div v-if="esito" ref="riquadroEsito" class="scroll-mb-40">
                    <EsitoDellaProva casella="pec" :andata="esito.andata" :quando="esito.quando" :destinatario="esito.destinatario" :motivo="esito.motivo"
                        :testo="esito.testo" :puo-riprovare="!esito.andata && !!destinatario" @correggi="correggi" @riprova="provaLInvio" />
                </div>
            </div>

            <!-- «Togli la casella PEC», in una riga sua: per un cambio di gestore, o per fermare le PEC. Da impostare non c'è niente da togliere. -->
            <div v-if="!daImpostare || passwordIlleggibile" class="flex flex-col gap-2 border-t border-border sm:flex-row sm:items-center sm:justify-between sm:gap-6"
                :class="RIGA" data-riga="togli-pec">
                <div class="min-w-0 flex-1">
                    <span :class="[TITOLO_RIGA, 'mb-0.5 block']">Togli la casella PEC</span>
                    <p :class="SPIEGAZIONE_RIGA">Per un cambio di gestore, o per fermare le PEC: la casella torna da impostare, e le PEC già partite restano.</p>
                </div>
                <button type="button" :class="[PULSANTE_CHIARO, 'text-red-600 hover:bg-red-50 hover:text-red-700 dark:text-red-400 dark:hover:bg-red-950/40']" :disabled="togliendo"
                    data-testid="togli-pec" @click="confermaTogli = true"><Trash2 class="size-3.5 shrink-0" aria-hidden="true" /> Togli la casella PEC</button>
            </div>

            <!-- La barra: a sinistra la prova, a destra «Salva la casella PEC» e «Annulla». Resta in fondo allo schermo mentre si scorrono i campi (dal tablet in su). -->
            <div :class="BARRA" data-testid="barra-pec">
                <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                    <div class="shrink-0 [&>*]:mb-0">
                        <EtichettaConEsempio per="pec-prova" testo="Prova l'invio a"
                            esempio="Esempio: la stessa casella PEC. Ci arrivano la ricevuta di accettazione e quella di consegna, e vedi che il gestore ha preso la prova." />
                    </div>
                    <Input id="pec-prova" :model-value="destinatario" type="email" aria-label="Indirizzo della prova" :class="CAMPO_BARRA"
                        @update:model-value="destinatarioScritto" @keydown.enter.prevent="provaLInvio" />
                    <button type="button" :class="PULSANTE_CHIARO" :disabled="inProva || !destinatario" data-testid="prova-pec" @click="provaLInvio">
                        <LoaderCircle v-if="inProva" class="size-3.5 shrink-0 animate-spin" aria-hidden="true" /><Send v-else class="size-3.5 shrink-0" aria-hidden="true" /> Prova l'invio
                    </button>
                    <div class="flex gap-2 sm:ml-auto">
                        <button type="submit" :class="[PULSANTE_NERO, 'flex-[1.6] px-3 sm:flex-none']" :disabled="form.processing" data-testid="salva-pec">
                            <LoaderCircle v-if="form.processing" class="size-3.5 shrink-0 animate-spin" aria-hidden="true" /><Check v-else class="size-3.5 shrink-0" aria-hidden="true" /> Salva la casella PEC
                        </button>
                        <Link href="/impostazioni" :class="[PULSANTE_CHIARO, 'flex-1 px-3 sm:flex-none']" data-azione="annulla-pec">
                            <X class="size-3.5 shrink-0" aria-hidden="true" /> Annulla
                        </Link>
                    </div>
                </div>
                <p class="text-xs text-muted-foreground">Di serie la prova va alla stessa casella PEC. Usa i valori che vedi, anche se non li hai salvati, e non li salva.
                    Le convocazioni e le lettere per PEC usano questa casella da quando salvi.</p>
            </div>
        </form>
        <ConfirmDialog v-model="confermaTogli" title="Togliere la casella PEC dello studio?" confirm-text="Togli la casella PEC" cancel-text="Annulla" variant="destructive"
            description="La casella torna «Da impostare»: le convocazioni e le lettere per PEC non partono, e «Manda le PEC» lo dice, finché non la imposti di nuovo. Le PEC già partite e le loro ricevute restano. Il cambio è una riga della «Storia»."
            @confirm="togli" />
    </div>
</template>

