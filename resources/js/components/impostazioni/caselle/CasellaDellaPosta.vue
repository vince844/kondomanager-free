<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La scheda «La posta dello studio» (decisioni 572 e delle due schede): a che cosa serve, un avviso solo quando c'è qualcosa da fare, i campi di sempre già in
 * vista e in fondo la barra con «Prova l'invio» e «Salva la posta», che resta a portata mentre si scorre. Lo stato in una parola sta nella card in alto, non qui.
 *
 * Il modulo è quello di sempre (Coda 311): i campi ricevuti, la password vuota, che con il campo vuoto resta quella salvata e parte solo verso il suo
 * server. La prova usa i valori che si vedono, anche non salvati, e non li salva; con la password da ridigitare la finestra della conferma si apre sulla
 * pagina e la prova riparte con gli stessi dati (Coda 404). Dove la posta la prepara chi gestisce l'installazione il modulo non c'è.
 *
 * La password salvata che non si legge più, perché la chiave dell'installazione è cambiata (Coda 760), si dice in testa, con il pulsante che porta al campo.
 *
 * Nella grafica nuova (come le impostazioni generali e le stampe): righe separate da una linea, l'interruttore piccolo con la riga «Adesso: …», i campi
 * con l'etichetta piccola e la «i», e nella barra «Salva la posta» nero con la spunta e «Annulla», che torna all'elenco delle impostazioni.
 */
import { computed, nextTick, ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import MenuFiltroSelect from '@/components/MenuFiltroSelect.vue';
import { Check, Eye, EyeOff, Globe, KeyRound, Lightbulb, LoaderCircle, Send, Server, Terminal, TriangleAlert, X } from 'lucide-vue-next';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import InputError from '@/components/InputError.vue';
import SuggerimentoDellaI from '@/components/assemblee/convocazione/SuggerimentoDellaI.vue';
import { confermaPoiRiprova } from '@/composables/useConfermaPassword';
import EsitoDellaProva from './EsitoDellaProva.vue';
import EtichettaConEsempio from './EtichettaConEsempio.vue';
import { adessoNellOraDelloStudio, esitoDallErrore, mittenteFuoriDalSito, type EsitoDellaProva as Esito } from './aiuti';
import { ADESSO, AVVISO, AVVISO_DA_FARE, BARRA, CAMPO, CAMPO_BARRA, NOTA_CAMPO, PULSANTE_CHIARO, PULSANTE_NERO, RIGA, SOPRA_INTERRUTTORE, SPIEGAZIONE_RIGA,
    TITOLO_RIGA } from './classi';
import type { CampoDaCorreggere, CasellaDellaPosta, ImpostazioniDellaPosta, RispostaDellaProva } from './tipi';

const props = defineProps<{
    settings: ImpostazioniDellaPosta;
    passwordSet?: boolean;
    /** La password salvata c'è, ma con la chiave di adesso non si legge (Coda 760). */
    passwordIlleggibile?: boolean;
    casella: CasellaDellaPosta;
    /** L'indirizzo proposto per la prova: quello di chi è collegato. */
    destinatarioDiSerie?: string;
}>();

const form = useForm({
    mail_enabled: props.settings?.mail_enabled ?? false,
    mail_driver: props.settings?.mail_driver ?? 'smtp',
    mail_host: props.settings?.mail_host ?? '',
    mail_port: props.settings?.mail_port ?? '',
    mail_username: props.settings?.mail_username ?? '',
    mail_password: '',
    mail_encryption: props.settings?.mail_encryption ?? 'tls',
    mail_from_address: props.settings?.mail_from_address ?? '',
    mail_from_name: props.settings?.mail_from_name ?? '',
});

// Il menu dell'elenco delle segnalazioni (decisione 1050 (5)): la nota grigia a destra di ogni voce.
const CIFRATURE = [
    { value: 'tls', label: 'TLS', nota: 'con la porta 587' },
    { value: 'ssl', label: 'SSL', nota: 'con la porta 465' },
    { value: 'null', label: 'Nessuna', nota: 'solo su una rete interna' },
];

const MODI = [
    { valore: 'smtp', titolo: 'Un server di posta (SMTP)', testo: 'Consigliato: il server della tua casella, con utente e password.', icona: Server },
    { valore: 'phpmail', titolo: 'La posta dell\'hosting', testo: 'Per Altervista e simili, che bloccano i server esterni.', icona: Globe },
    { valore: 'sendmail', titolo: 'La posta del server (Sendmail)', testo: 'Solo su un server dedicato, con la posta già preparata da chi lo gestisce.', icona: Terminal },
];

const mostraPassword = ref(false);
const destinatario = ref(props.destinatarioDiSerie ?? '');
const inProva = ref(false);
const esito = ref<Esito | null>(null);
const riquadroEsito = ref<HTMLElement | null>(null);

const smtp = computed(() => form.mail_driver === 'smtp');
/** La posta dell'hosting (la funzione mail() di PHP, Coda 720): solo il mittente; l'avviso se è di un altro dominio rispetto al sito. */
const hosting = computed(() => form.mail_driver === 'phpmail');
const fuoriDalSito = computed(() => hosting.value && mittenteFuoriDalSito(form.mail_from_address, typeof window === 'undefined' ? '' : window.location.hostname));
const nonAndata = computed(() => props.casella.stato === 'non_andata' && props.casella.ultima_prova !== null);
/** La password salvata non è stata accettata: il campo si segna, e la riga sotto lo dice. */
const passwordRifiutata = computed(() => !esito.value && nonAndata.value && props.casella.ultima_prova?.motivo?.chiave === 'accesso');
/** La password da scrivere di nuovo si dice solo dove c'è un campo per farlo: casella accesa e server SMTP. */
const passwordDaScrivereDiNuovo = computed(() => !!props.passwordIlleggibile && form.mail_enabled && smtp.value);
const adessoDelloInterruttore = computed(() => form.mail_enabled
    ? 'Adesso: accesa. Le email partono da questa casella.'
    : 'Adesso: spenta. Le email partono con la posta preparata sul server, se c\'è; se non c\'è, restano scritte nel registro del programma.');

const ID_DEL_CAMPO: Record<string, string> = {
    password: 'posta-password', porta: 'posta-porta', server: 'posta-server', utente: 'posta-utente', cifratura: 'posta-cifratura',
    mittente: 'posta-mittente', prova: 'posta-prova',
};

/** L'azione di un avviso porta al campo da correggere, in mezzo allo schermo: la barra in fondo non lo deve coprire. */
async function correggi(campo: CampoDaCorreggere | 'prova') {
    if (campo === 'password') form.mail_password = '';
    await nextTick();
    const el = document.getElementById(ID_DEL_CAMPO[campo]);
    el?.scrollIntoView?.({ block: 'center' });
    el?.focus();
}

function salva() {
    form.post(route('admin.settings.mail.update'), {
        preserveScroll: true,
        onSuccess: () => form.reset('mail_password'),
    });
}

async function provaLInvio() {
    if (!destinatario.value) return;
    // Il corpo si compone una volta: la prova rifatta dopo la conferma della password manda gli stessi dati.
    await inviaProva({ ...form.data(), test_email: destinatario.value });
}

async function inviaProva(corpo: Record<string, unknown>) {
    inProva.value = true;
    esito.value = null;
    const verso = String(corpo.test_email ?? '');
    try {
        const risposta = await axios.post(route('admin.settings.mail.test'), corpo);
        if (risposta.data?.success) {
            esito.value = { andata: true, quando: adessoNellOraDelloStudio(), destinatario: verso, motivo: null, testo: null, suggerimento: null };
        }
    } catch (errore: unknown) {
        const e = errore as { response?: { status?: number; data?: RispostaDellaProva } };
        // La password va ridigitata (Coda 404): la finestra si apre su questa pagina e la prova riparte da sola.
        if (confermaPoiRiprova(e.response?.status, () => inviaProva(corpo))) return;
        esito.value = esitoDallErrore(e.response?.status, e.response?.data, verso);
    } finally {
        inProva.value = false;
    }
    // Il pulsante della prova sta in fondo allo schermo, l'esito in fondo ai campi: lo si porta in vista.
    await nextTick();
    riquadroEsito.value?.scrollIntoView?.({ block: 'nearest' });
    // La card in alto segue la prova ricordata dal server.
    router.reload({ only: ['caselle', 'invii'] });
}

defineExpose({ form, esito, destinatario, provaLInvio, inProva });
</script>

<template>
    <div data-testid="casella-posta">
        <div class="flex flex-col gap-2.5 px-4 pt-3.5 md:px-5" :class="casella.sola_lettura ? 'pb-4' : ''">
            <p :class="SPIEGAZIONE_RIGA">Per le email normali: avvisi di rata, solleciti, ricevute, comunicazioni, inviti al portale.</p>
            <p v-if="casella.sola_lettura" :class="AVVISO" data-testid="posta-pronta">{{ casella.adesso }}</p>
            <p v-else-if="casella.consiglio" :class="AVVISO" data-testid="consiglio-casella">
                <Lightbulb class="mt-px size-3.5 shrink-0" aria-hidden="true" /> {{ casella.consiglio }}
            </p>
        </div>

        <form v-if="!casella.sola_lettura" data-testid="modulo-posta" @submit.prevent="salva">
            <div v-if="passwordDaScrivereDiNuovo || (nonAndata && !esito && casella.ultima_prova)" class="flex flex-col gap-2.5 px-4 pt-3 md:px-5">
                <div v-if="passwordDaScrivereDiNuovo" :class="AVVISO_DA_FARE">
                    <p class="flex items-start gap-1.5" role="status" data-testid="password-illeggibile">
                        <TriangleAlert class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" /> La password salvata non si legge più: la chiave di questa installazione è cambiata. Scrivila di nuovo e salva.
                    </p>
                    <button type="button" :class="PULSANTE_CHIARO" data-testid="riscrivi-password-posta" @click="correggi('password')">Riscrivi la password</button>
                </div>

                <EsitoDellaProva v-if="nonAndata && !esito && casella.ultima_prova" casella="posta" :andata="false" :quando="casella.ultima_prova.quando"
                    :destinatario="casella.ultima_prova.destinatario" :motivo="casella.ultima_prova.motivo" :testo="casella.ultima_prova.testo"
                    :puo-riprovare="!!destinatario" @correggi="correggi" @riprova="provaLInvio" />
            </div>

            <div class="mt-3.5 border-t border-border" :class="RIGA" data-riga="posta-accesa">
                <div :class="SOPRA_INTERRUTTORE">
                    <div class="min-w-0 flex-1">
                        <div class="mb-1 flex items-center gap-1.5">
                            <label for="posta-accesa" :class="TITOLO_RIGA">Manda la posta da questa casella</label>
                            <SuggerimentoDellaI testid="info-posta-accesa"
                                testo="Esempio: spenta su un'installazione nuova, un avviso di rata non parte e resta scritto nel registro del programma; utile finché fai le prove." />
                        </div>
                        <p :class="SPIEGAZIONE_RIGA">Spenta, il programma usa la posta preparata sul server da chi l'ha installato, se c'è; se non c'è,
                            le email non partono e restano scritte nel registro del programma.</p>
                    </div>
                    <Switch id="posta-accesa" v-model="form.mail_enabled" size="sm" class="mt-0.5 shrink-0" />
                </div>
                <p :class="ADESSO" data-testid="adesso-interruttore">{{ adessoDelloInterruttore }}</p>
            </div>

            <template v-if="form.mail_enabled">
                <div class="border-t border-border" :class="RIGA" data-riga="come-si-manda">
                    <div class="mb-2 flex items-center gap-1.5">
                        <span :class="TITOLO_RIGA">Come si manda</span>
                        <SuggerimentoDellaI testo="Esempio: con una casella del tuo dominio, come segreteria@studiocosta.it, scegli «Un server di posta»." />
                    </div>
                    <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-3" role="radiogroup" aria-label="Come si manda">
                        <button v-for="m in MODI" :key="m.valore" type="button" role="radio" :aria-checked="form.mail_driver === m.valore" :data-testid="`modo-${m.valore}`"
                            :class="['flex items-start gap-2.5 rounded-lg border bg-card px-3 py-2.5 text-left transition-colors',
                                form.mail_driver === m.valore ? 'border-foreground ring-1 ring-foreground' : 'border-border hover:bg-muted/40']"
                            @click="form.mail_driver = m.valore">
                            <component :is="m.icona" class="mt-0.5 size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                            <span class="min-w-0">
                                <b class="block text-[13px] font-semibold text-foreground">{{ m.titolo }}</b>
                                <span class="mt-0.5 block text-xs leading-snug text-muted-foreground">{{ m.testo }}</span>
                            </span>
                        </button>
                    </div>
                </div>

                <div class="flex flex-col gap-3.5 border-t border-border" :class="RIGA" data-riga="campi-posta">
                    <template v-if="smtp">
                        <div class="grid grid-cols-1 gap-x-4 gap-y-3.5 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                            <div>
                                <EtichettaConEsempio per="posta-server" testo="Server di posta in uscita"
                                    esempio="Esempio: smtp.studiocosta.it. Lo trovi nelle istruzioni della tua casella, alla voce «posta in uscita» o «SMTP»." />
                                <Input id="posta-server" v-model="form.mail_host" type="text" autocomplete="off" :class="CAMPO" />
                                <InputError :message="form.errors.mail_host" />
                            </div>
                            <div>
                                <EtichettaConEsempio per="posta-porta" testo="Porta" esempio="Esempio: 587 con TLS, oppure 465 con SSL." />
                                <Input id="posta-porta" v-model="form.mail_port" inputmode="numeric" :class="[CAMPO, 'tabular-nums']" />
                                <InputError :message="form.errors.mail_port" />
                            </div>
                        </div>
                        <div class="grid grid-cols-1 gap-x-4 gap-y-3.5 sm:grid-cols-2">
                            <div>
                                <EtichettaConEsempio per="posta-utente" testo="Utente" esempio="Esempio: di solito è l'indirizzo intero, segreteria@studiocosta.it." />
                                <Input id="posta-utente" v-model="form.mail_username" type="text" autocomplete="off" :class="CAMPO" />
                            </div>
                            <div>
                                <EtichettaConEsempio per="posta-password" testo="Password" />
                                <div class="relative">
                                    <Input id="posta-password" v-model="form.mail_password" :type="mostraPassword ? 'text' : 'password'" autocomplete="new-password"
                                        :class="[CAMPO, 'pr-10', passwordRifiutata ? 'border-rose-500 ring-2 ring-rose-200 dark:ring-rose-900' : '']"
                                        :placeholder="passwordSet ? 'Lascia vuoto per tenere quella salvata' : 'Scrivi la password della casella'" />
                                    <button type="button" class="absolute top-2.5 right-3 text-muted-foreground hover:text-foreground"
                                        :aria-label="mostraPassword ? 'Nascondi la password' : 'Mostra la password'" @click="mostraPassword = !mostraPassword">
                                        <EyeOff v-if="mostraPassword" class="size-4" /><Eye v-else class="size-4" />
                                    </button>
                                </div>
                                <InputError :message="form.errors.mail_password" />
                                <div class="mt-1.5 flex flex-wrap items-center gap-2 text-xs text-muted-foreground" data-testid="stato-password-posta">
                                    <span :class="passwordSet
                                        ? 'inline-flex items-center gap-1 rounded-md border border-emerald-200 bg-emerald-50 px-2 py-0.5 font-medium text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300'
                                        : 'inline-flex items-center gap-1 rounded-md border border-amber-200 bg-amber-50 px-2 py-0.5 font-medium text-amber-800 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-300'">
                                        <KeyRound class="size-3" aria-hidden="true" /> {{ passwordSet ? 'Impostata' : passwordIlleggibile ? 'Da riscrivere' : 'Da impostare' }}
                                    </span>
                                    <span v-if="passwordRifiutata">Quella salvata non è stata accettata: scrivine una nuova.</span>
                                    <span v-else-if="passwordSet">Non si rilegge mai: per cambiarla, scrivine una nuova.</span>
                                </div>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 gap-x-4 gap-y-3.5 sm:grid-cols-2">
                            <div data-testid="cifratura-posta">
                                <EtichettaConEsempio per="posta-cifratura" testo="Cifratura" esempio="Esempio: con la porta 587 si sceglie TLS, con la 465 SSL." />
                                <MenuFiltroSelect id="posta-cifratura" :options="CIFRATURE" :searchable="false" :clearable="false" altezza-media
                                    :model-value="form.mail_encryption ?? 'null'" @update:model-value="(v) => { if (v) form.mail_encryption = v }" />
                            </div>
                            <div>
                                <EtichettaConEsempio per="posta-mittente" testo="Indirizzo del mittente"
                                    esempio="Esempio: segreteria@studiocosta.it. È l'indirizzo che il condòmino vede quando riceve l'avviso di rata." />
                                <Input id="posta-mittente" v-model="form.mail_from_address" type="email" :class="CAMPO" />
                                <InputError :message="form.errors.mail_from_address" />
                            </div>
                        </div>
                    </template>
                    <div v-else-if="hosting">
                        <p :class="[AVVISO, 'mb-3.5']" data-testid="avviso-hosting">L'hosting dice se ha preso l'email, non se è arrivata. Altervista vi aggiunge l'indirizzo IP di chi l'ha fatta partire.</p>
                        <EtichettaConEsempio per="posta-mittente" testo="Indirizzo del mittente"
                            esempio="Esempio: nomedeltuosito@altervista.org, che attivi nel pannello di Altervista alla voce «Alias Mail»." />
                        <Input id="posta-mittente" v-model="form.mail_from_address" type="email" :class="CAMPO" />
                        <InputError :message="form.errors.mail_from_address" />
                        <p v-if="fuoriDalSito" class="mt-1 flex items-start gap-1.5 text-xs text-amber-700 dark:text-amber-400" data-testid="mittente-fuori-dal-sito">
                            <TriangleAlert class="mt-px size-3.5 shrink-0" aria-hidden="true" /> Con un indirizzo che non è del sito le email rischiano lo spam o di essere scartate.
                        </p>
                        <p v-else :class="NOTA_CAMPO" data-testid="riga-mittente-hosting">
                            Quello del tuo sito, per esempio nomedeltuosito@altervista.org.
                            {{ casella.risposte_allo_studio ? 'Le risposte vanno allo studio.' : 'Per le risposte allo studio, scrivi la sua email in Impostazioni › Stampe.' }}
                        </p>
                    </div>
                    <div v-else>
                        <EtichettaConEsempio per="posta-mittente" testo="Indirizzo del mittente"
                            esempio="Esempio: segreteria@studiocosta.it. È l'indirizzo che il condòmino vede quando riceve l'avviso di rata." />
                        <Input id="posta-mittente" v-model="form.mail_from_address" type="email" :class="CAMPO" />
                        <InputError :message="form.errors.mail_from_address" />
                    </div>

                    <div>
                        <EtichettaConEsempio per="posta-nome" testo="Nome del mittente"
                            esempio="Esempio: «Studio Costa, amministrazioni». È il nome che il condòmino vede accanto all'indirizzo." />
                        <Input id="posta-nome" v-model="form.mail_from_name" type="text" :class="CAMPO" />
                    </div>

                    <div v-if="esito" ref="riquadroEsito" class="scroll-mb-40">
                        <EsitoDellaProva casella="posta" :hosting="hosting" :andata="esito.andata" :quando="esito.quando" :destinatario="esito.destinatario" :motivo="esito.motivo"
                            :testo="esito.testo" :suggerimento="esito.suggerimento" :puo-riprovare="!esito.andata && !!destinatario" @correggi="correggi" @riprova="provaLInvio" />
                    </div>
                </div>
            </template>

            <!-- La barra: a sinistra la prova, a destra «Salva la posta» e «Annulla». Resta in fondo allo schermo mentre si scorrono i campi (dal tablet in su). -->
            <div :class="[BARRA, 'mt-0.5']" data-testid="barra-posta">
                <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                    <template v-if="form.mail_enabled">
                        <label for="posta-prova" class="shrink-0 text-xs font-medium text-muted-foreground">Prova l'invio a</label>
                        <Input id="posta-prova" v-model="destinatario" type="email" :class="CAMPO_BARRA" @keydown.enter.prevent="provaLInvio" />
                        <button type="button" :class="PULSANTE_CHIARO" :disabled="inProva || !destinatario" data-testid="prova-posta" @click="provaLInvio">
                            <LoaderCircle v-if="inProva" class="size-3.5 shrink-0 animate-spin" aria-hidden="true" /><Send v-else class="size-3.5 shrink-0" aria-hidden="true" /> Prova l'invio
                        </button>
                    </template>
                    <div class="flex gap-2 sm:ml-auto">
                        <button type="submit" :class="[PULSANTE_NERO, 'flex-[1.6] px-3 sm:flex-none']" :disabled="form.processing" data-testid="salva-posta">
                            <LoaderCircle v-if="form.processing" class="size-3.5 shrink-0 animate-spin" aria-hidden="true" /><Check v-else class="size-3.5 shrink-0" aria-hidden="true" /> Salva la posta
                        </button>
                        <Link href="/impostazioni" :class="[PULSANTE_CHIARO, 'flex-1 px-3 sm:flex-none']" data-azione="annulla-posta">
                            <X class="size-3.5 shrink-0" aria-hidden="true" /> Annulla
                        </Link>
                    </div>
                </div>
                <p class="text-xs text-muted-foreground">{{ form.mail_enabled ? 'La prova usa i valori che vedi, anche se non li hai salvati, e non li salva. ' : '' }}Le modifiche valgono da quando salvi{{ smtp && form.mail_enabled ? '; la password salvata parte solo verso questo server' : '' }}.</p>
            </div>
        </form>
    </div>
</template>

