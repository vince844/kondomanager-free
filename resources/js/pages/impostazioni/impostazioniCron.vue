<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Automazione cloud»: se i lavori automatici partono, e cron-job.org per gli hosting che non permettono di impostare un cron.
 *
 * Nella grafica nuova, come le impostazioni generali e la posta: in alto «‹ Impostazioni» e «Guida» nera, per ultima; le tre card dello stato (il
 * pianificatore, i lavori in attesa, le email ferme), rilette ogni 15 secondi con la misura unica del server (`StatoDelPianificatore::perLaPagina()`);
 * sotto, il riquadro di cron-job.org: l'interruttore con la riga «Adesso: …», l'indirizzo segreto con «Copia» e «Nuova chiave», la nota sugli indirizzi
 * che il programma accetta. L'interruttore si salva da solo, al clic: la pagina non ha una barra con «Salva».
 */
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { BookOpen, Check, ChevronLeft, ChevronRight, Clock, Copy, Mail, RefreshCw, ShieldCheck, X } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import Alert from '@/components/Alert.vue';
import { Switch } from '@/components/ui/switch';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import SuggerimentoDellaI from '@/components/assemblee/convocazione/SuggerimentoDellaI.vue';
import CronSetupGuide from '@/components/guides/CronSetupGuide.vue';
import { ADESSO, AVVISO, PULSANTE_CHIARO, PULSANTE_NERO, RIGA, RIQUADRO, SOPRA_INTERRUTTORE, SPIEGAZIONE_RIGA, TESTA_RIQUADRO, TITOLO_RIGA }
    from '@/components/impostazioni/caselle/classi';
import { conCheCosaGira, daQuando, quantoFa } from '@/lib/pianificatore/avvisoDelPianificatore';
import { FILA_PULSANTI } from '@/lib/finestre/pulsanti';

/** Lo stato dal lettore unico (`StatoDelPianificatore::perLaPagina()`): la stessa misura della dashboard. */
type Stato = {
    vivo?: boolean;
    battito?: string | null;
    ultimo_battito?: string | null;
    sorgente?: string | null;
    arretrato?: boolean;
    lavori_in_attesa?: number;
    lavoro_piu_vecchio?: string | null;
    email_ferme?: number;
    email_ferme_dal?: string | null;
    pianificatore_interno?: boolean;
};

const props = withDefaults(defineProps<{
    enabled: boolean;
    webhookUrl?: string | null;
    allowedIps?: string[];
    lastHeartbeat?: number | null;
    lastHeartbeatSource?: string | null;
    stato?: Stato;
}>(), { webhookUrl: null, allowedIps: () => [], lastHeartbeat: null, lastHeartbeatSource: null, stato: () => ({}) });

/** Le parole della pagina: la riga di cron-job.org (il nome dell'interruttore viene dal file di lingua), l'indirizzo segreto, la nota, il pianificatore interno. */
const TESTI = {
    cronEsterno: {
        esempio: 'Per esempio: lo studio è su Altervista, che non ha il cron. Acceso, con l\'indirizzo segreto incollato in cron-job.org, la comunicazione programmata per le 9:00 si pubblica alle 9:00, anche se nessuno apre il programma.',
        spiegazione: 'Acceso: cron-job.org chiama ogni minuto l\'indirizzo segreto e fa partire i lavori, anche quelli in attesa. Spento: l\'indirizzo non risponde; i lavori li fa partire il cron del server o il pianificatore interno.',
        acceso: 'Adesso: acceso. Il programma risponde all\'indirizzo segreto qui sotto, se a chiamarlo è cron-job.org.',
        spento: 'Adesso: spento. L\'indirizzo segreto non risponde.',
    },
    indirizzo: {
        titolo: 'L\'indirizzo da dare a cron-job.org',
        spiegazione: 'In cron-job.org: «Create cronjob», incolla l\'indirizzo nel campo URL, esecuzione ogni minuto. Chi lo conosce può far partire i lavori: non darlo ad altri.',
    },
    nota: 'Il programma risponde solo agli indirizzi di cron-job.org: un altro sito che chiama l\'indirizzo segreto viene rifiutato.',
    interno: {
        spiegazione: 'Acceso: scadenze, promemoria e controllo degli aggiornamenti partono mentre usi il programma; quelli saltati a computer spento partono alla prima pagina del pannello che apri. Con cron-job.org acceso non serve.',
        acceso: 'Adesso: acceso. I lavori partono mentre usi il programma, senza un cron.',
        spento: 'Adesso: spento. I lavori li fa partire il cron del server o cron-job.org.',
    },
};

const form = useForm({ enabled: props.enabled });

/** «Impostazioni di automazione aggiornate.», dal server dopo l'interruttore e «Nuova chiave». */
const page = usePage();
const flashMessage = computed(() => (page.props as { flash?: { message?: { message: string; type: string } } } | undefined)?.flash?.message);

/** L'interruttore si salva al clic. */
const cambiaCronEsterno = () => {
    form.post(route('impostazioni.cron.update'), { preserveScroll: true });
};

const mostraGuida = ref(false);
const finestraChiave = ref(false);
const copiato = ref(false);

/** «Nuova chiave»: l'indirizzo di adesso smette di funzionare, e la pagina torna con quello nuovo. */
const creaChiaveNuova = () => {
    useForm({}).post(route('impostazioni.cron.regenerate'), { preserveScroll: true });
    finestraChiave.value = false;
};

const copiaIndirizzo = () => {
    if (!props.webhookUrl) return;
    navigator.clipboard.writeText(props.webhookUrl);
    copiato.value = true;
    setTimeout(() => (copiato.value = false), 2000);
};

const secondi = ref(Math.floor(Date.now() / 1000));
let orologio: ReturnType<typeof setInterval> | null = null;
let rilettura: ReturnType<typeof setInterval> | null = null;

onMounted(() => {
    orologio = setInterval(() => { secondi.value = Math.floor(Date.now() / 1000); }, 1000);
    rilettura = setInterval(() => {
        router.reload({ only: ['lastHeartbeat', 'lastHeartbeatSource', 'stato'], preserveScroll: true, preserveState: true });
    }, 15000);
});

onUnmounted(() => {
    if (orologio) clearInterval(orologio);
    if (rilettura) clearInterval(rilettura);
});

// Le tre card dello stato, con la misura unica del server: vivo sotto i 10 minuti, arretrato oltre i 15.
const adesso = computed(() => new Date(secondi.value * 1000));
const daData = (iso?: string | null) => (iso ? new Date(iso) : null);

const cardDelPianificatore = computed(() => {
    if (props.stato.vivo) {
        const conChe = conCheCosaGira(props.stato.sorgente ?? null);
        const giro = quantoFa(daData(props.stato.battito) ?? adesso.value, adesso.value);

        return { valore: 'Attivo', nota: `ultimo giro ${giro}${conChe ? `, ${conChe}` : ''}` };
    }
    // Con il pianificatore interno acceso il server non lo dice fermo: gira a ogni pagina di chi lavora.
    if (props.stato.pianificatore_interno) return { valore: 'Attivo', nota: 'parte alla prossima pagina che apri (pianificatore interno)' };

    const ultimo = daData(props.stato.ultimo_battito ?? props.stato.battito);

    return { valore: 'Fermo', nota: ultimo ? `ultimo giro ${quantoFa(ultimo, adesso.value)}` : 'non ha mai girato' };
});

const cardDeiLavori = computed(() => {
    const quanti = Number(props.stato.lavori_in_attesa ?? 0);
    if (quanti === 0) return { quanti, nota: 'niente è rimasto indietro' };

    const uno = quanti === 1;
    const vecchio = daData(props.stato.lavoro_piu_vecchio);
    const piuVecchio = vecchio ? `; il più vecchio ${daQuando(vecchio, adesso.value)}` : '';
    if (!props.stato.vivo && !props.stato.pianificatore_interno) {
        return { quanti, nota: `${uno ? 'aspetta' : 'aspettano'} il pianificatore, che non gira${piuVecchio}` };
    }
    if (props.stato.arretrato) return { quanti, nota: `${uno ? 'aspetta da tempo: non parte' : 'aspettano da tempo: non partono'}${piuVecchio}` };

    return { quanti, nota: uno ? 'parte fra poco' : 'partono fra poco' };
});

const cardDelleEmailFerme = computed(() => {
    const quanti = Number(props.stato.email_ferme ?? 0);
    if (quanti === 0) return { quanti, nota: 'nessuna email ferma' };
    const dal = daData(props.stato.email_ferme_dal);

    return { quanti, nota: `da decidere in «Da fare»${dal ? `, ${daQuando(dal, adesso.value)}` : ''}` };
});

/** Lo zero in grigio: non c'è niente da fare. «Fermo» in ambra, come prima: c'è da fare. */
const coloreDelNumero = (quanti: number) => (quanti === 0 ? 'text-muted-foreground' : 'text-foreground');
const coloreDelPianificatore = computed(() => (cardDelPianificatore.value.valore === 'Fermo' ? 'text-amber-700 dark:text-amber-400' : 'text-foreground'));
</script>

<template>
    <AppLayout :breadcrumbs="[]" sfondo="grigio">
        <Head :title="trans('impostazioni.header.cron_settings_title')" />

        <div class="mx-auto w-full max-w-7xl space-y-5 px-4 pt-4 pb-8 sm:px-6 md:pt-6">
            <h1 class="sr-only">{{ trans('impostazioni.header.cron_settings_title') }}</h1>

            <!-- In alto: «‹ Impostazioni» a sinistra, «Guida» nera a destra. -->
            <div class="sm:min-h-[38px] flex flex-wrap items-center justify-between gap-2">
                <Link href="/impostazioni" data-azione="impostazioni" :class="PULSANTE_CHIARO">
                    <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
                    <span>{{ trans('impostazioni.label.settings') }}</span>
                </Link>
                <button type="button" data-azione="guida" :class="PULSANTE_NERO" @click="mostraGuida = true">
                    <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
                    <span>Guida</span>
                </button>
            </div>

            <Alert v-if="flashMessage" :message="flashMessage.message" :type="flashMessage.type" />

            <!-- Le card in alto: lo stato di adesso, riletto ogni 15 secondi. -->
            <div class="grid gap-3 sm:grid-cols-3" data-testid="stato-del-pianificatore">
                <div :class="[RIQUADRO, 'min-w-0 px-4 py-3.5']" data-card="pianificatore">
                    <p class="flex items-center gap-1.5 text-xs font-medium text-muted-foreground"><RefreshCw class="size-3.5 shrink-0" aria-hidden="true" /> Pianificatore</p>
                    <p class="mt-1 text-lg font-semibold" :class="coloreDelPianificatore" data-valore>{{ cardDelPianificatore.valore }}</p>
                    <p class="text-[13px] leading-snug text-muted-foreground">{{ cardDelPianificatore.nota }}</p>
                </div>
                <div :class="[RIQUADRO, 'min-w-0 px-4 py-3.5']" data-card="lavori">
                    <p class="flex items-center gap-1.5 text-xs font-medium text-muted-foreground"><Clock class="size-3.5 shrink-0" aria-hidden="true" /> Lavori in attesa</p>
                    <p class="mt-1 text-lg font-semibold tabular-nums" :class="coloreDelNumero(cardDeiLavori.quanti)" data-valore>{{ cardDeiLavori.quanti }}</p>
                    <p class="text-[13px] leading-snug text-muted-foreground">{{ cardDeiLavori.nota }}</p>
                </div>
                <div :class="[RIQUADRO, 'min-w-0 px-4 py-3.5']" data-card="email">
                    <p class="flex items-center gap-1.5 text-xs font-medium text-muted-foreground"><Mail class="size-3.5 shrink-0" aria-hidden="true" /> Email ferme</p>
                    <p class="mt-1 text-lg font-semibold tabular-nums" :class="coloreDelNumero(cardDelleEmailFerme.quanti)" data-valore>{{ cardDelleEmailFerme.quanti }}</p>
                    <p class="text-[13px] leading-snug text-muted-foreground">{{ cardDelleEmailFerme.nota }}</p>
                </div>
            </div>

            <!-- cron-job.org: l'interruttore, l'indirizzo segreto quando è acceso, la nota sugli indirizzi accettati. -->
            <section :class="RIQUADRO" data-testid="riquadro-cron-job">
                <div :class="TESTA_RIQUADRO">
                    <h2 class="text-sm font-semibold text-foreground">cron-job.org</h2>
                    <p class="text-xs text-muted-foreground">Per gli hosting che non permettono di impostare un cron. Si salva da solo, al clic.</p>
                </div>

                <div :class="[RIGA, 'border-t border-border']" data-riga="cron-esterno">
                    <div :class="SOPRA_INTERRUTTORE">
                        <div class="min-w-0 flex-1">
                            <div class="mb-1 flex items-center gap-1.5">
                                <!-- Il nome dal file di lingua, letto qui e non in TESTI (lì si leggerebbe prima che le traduzioni arrivino): lo cita uguale il passo
                                     «cron-job.org» dell'installazione (`installer.php`, `webhook_step1`). -->
                                <label for="interruttore-cron-esterno" :class="TITOLO_RIGA">{{ trans('impostazioni.dialogs.enable_external_scheduler_title') }}</label>
                                <SuggerimentoDellaI :testo="TESTI.cronEsterno.esempio" testid="info-cron-esterno" />
                            </div>
                            <p :class="SPIEGAZIONE_RIGA">{{ TESTI.cronEsterno.spiegazione }}</p>
                        </div>
                        <Switch id="interruttore-cron-esterno" v-model="form.enabled" size="sm" class="mt-0.5 shrink-0" data-testid="interruttore-cron-esterno"
                            :disabled="form.processing" @update:model-value="cambiaCronEsterno" />
                    </div>
                    <p :class="ADESSO" data-testid="adesso-cron-esterno">{{ form.enabled ? TESTI.cronEsterno.acceso : TESTI.cronEsterno.spento }}</p>
                </div>

                <div v-if="props.enabled && props.webhookUrl" :class="[RIGA, 'border-t border-border']" data-riga="indirizzo-segreto">
                    <div class="mb-1 flex flex-wrap items-center gap-2">
                        <label for="indirizzo-segreto" :class="TITOLO_RIGA">{{ TESTI.indirizzo.titolo }}</label>
                        <span class="rounded-md border border-amber-200 bg-amber-50 px-1.5 py-px text-xs font-medium text-amber-800 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-300"
                            data-testid="badge-segreto">Segreto</span>
                    </div>
                    <p :class="SPIEGAZIONE_RIGA">{{ TESTI.indirizzo.spiegazione }}</p>
                    <div class="mt-2.5 flex flex-col gap-2 sm:flex-row sm:items-center">
                        <input id="indirizzo-segreto" readonly :value="props.webhookUrl" data-testid="indirizzo-segreto"
                            class="h-[30px] min-w-0 flex-1 rounded-lg border border-border bg-muted/40 px-2.5 text-[13px] text-foreground focus:border-foreground focus:outline-none"
                            @focus="($event.target as HTMLInputElement).select()" />
                        <div class="flex gap-2">
                            <button type="button" :class="PULSANTE_CHIARO" data-azione="copia-indirizzo" @click="copiaIndirizzo">
                                <Check v-if="copiato" class="size-3.5 shrink-0" aria-hidden="true" />
                                <Copy v-else class="size-3.5 shrink-0" aria-hidden="true" />
                                <span>{{ copiato ? 'Copiato' : 'Copia' }}</span>
                            </button>
                            <button type="button" :class="PULSANTE_CHIARO" data-azione="nuova-chiave" @click="finestraChiave = true">
                                <RefreshCw class="size-3.5 shrink-0" aria-hidden="true" />
                                <span>Nuova chiave</span>
                            </button>
                        </div>
                    </div>
                </div>

                <div :class="[RIGA, 'border-t border-border']">
                    <p :class="AVVISO" data-testid="nota-indirizzi">
                        <ShieldCheck class="mt-px size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                        <span>{{ TESTI.nota }}</span>
                    </p>
                </div>
            </section>

            <!-- Il pianificatore interno: qui si legge com'è, si cambia nelle impostazioni generali (decisione 1042: l'interruttore verrà qui, con una rotta
                 sua del server). Il dato è quello delle card, riletto ogni 15 secondi. -->
            <section :class="RIQUADRO" data-testid="riquadro-pianificatore-interno">
                <div :class="TESTA_RIQUADRO">
                    <h2 class="text-sm font-semibold text-foreground">Pianificatore interno</h2>
                    <p class="text-xs text-muted-foreground">Per chi lavora su questo computer, senza un cron. Si cambia nelle impostazioni generali.</p>
                </div>
                <div :class="[RIGA, 'border-t border-border']" data-riga="pianificatore-interno">
                    <p :class="SPIEGAZIONE_RIGA">{{ TESTI.interno.spiegazione }}</p>
                    <p :class="ADESSO" data-testid="adesso-pianificatore-interno">{{ props.stato.pianificatore_interno ? TESTI.interno.acceso : TESTI.interno.spento }}</p>
                    <Link href="/impostazioni/generali#pianificatore-interno" :class="[PULSANTE_CHIARO, 'mt-2.5']" data-azione="cambia-pianificatore-interno">
                        <span>Cambialo nelle impostazioni generali</span>
                        <ChevronRight class="size-3.5 shrink-0" aria-hidden="true" />
                    </Link>
                </div>
            </section>
        </div>

        <!-- «Nuova chiave»: la conferma in una finestra; l'indirizzo di adesso smette di funzionare. -->
        <Dialog :open="finestraChiave" @update:open="(v: boolean) => (finestraChiave = v)">
            <DialogContent class="sm:max-w-md" data-testid="finestra-nuova-chiave">
                <DialogHeader class="text-left">
                    <DialogTitle>Crea una chiave nuova</DialogTitle>
                    <DialogDescription>
                        L'indirizzo segreto di adesso smette di funzionare. Dopo, in cron-job.org, metti quello nuovo al posto del vecchio.
                    </DialogDescription>
                </DialogHeader>
                <div :class="FILA_PULSANTI">
                    <button type="button" :class="[PULSANTE_NERO, 'px-3']" data-testid="conferma-nuova-chiave" @click="creaChiaveNuova">
                        <RefreshCw class="size-3.5 shrink-0" aria-hidden="true" /> Crea la chiave nuova
                    </button>
                    <button type="button" :class="[PULSANTE_CHIARO, 'px-3']" @click="finestraChiave = false"><X class="size-3.5 shrink-0" aria-hidden="true" /> Annulla</button>
                </div>
            </DialogContent>
        </Dialog>

        <CronSetupGuide v-model:open="mostraGuida" />
    </AppLayout>
</template>
