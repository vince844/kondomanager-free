<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La «Guida» della pagina «Configurazione email», nel cassetto (decisione 572, proposta 13): le indicazioni sulla posta dello studio, compresi i due
 * riquadri che stavano dentro la card (una casella di un grande fornitore, gli altri fornitori) e la posta del server, e la parte sulla casella PEC, con chi
 * tratta i dati per conto dello studio. Dalla decisione 577: la ricevuta PEC che il programma legge e archivia, «Togli la casella PEC», e la posta mai
 * provata che ha un consiglio e non si ferma. Dalla 1.12.0-beta.13 anche «I promemoria per email»: quello delle convocazioni da spedire. Dalla
 * 1.12.0-beta.16 la posta dell'hosting, la funzione mail() di PHP per gli hosting condivisi (Coda 720).
 */
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { BellRing, CheckCircle2, ChevronRight, Globe, Key, Mail, MailCheck, MousePointerClick, Server, ShieldCheck, Terminal } from 'lucide-vue-next';

defineProps<{
    open: boolean;
}>();

defineEmits(['update:open']);
</script>

<template>
  <Sheet :open="open" @update:open="$emit('update:open', $event)">
    <SheetContent class="sm:max-w-2xl overflow-y-auto w-full sm:w-[600px] p-0" data-testid="guida-caselle">
      <div class="px-6 py-8">
        <SheetHeader class="mb-7">
          <div class="flex items-center gap-3 mb-2">
            <div class="rounded-lg bg-neutral-950 p-2 text-white dark:bg-white dark:text-neutral-950">
              <Mail class="size-5" aria-hidden="true" />
            </div>
            <SheetTitle class="text-xl font-bold tracking-tight">Guida: le caselle di posta dello studio</SheetTitle>
          </div>
          <SheetDescription class="text-sm text-muted-foreground">
            Come si imposta e si prova la posta dello studio, da cui partono le email ai condòmini, e la casella PEC, da cui partono le convocazioni e le lettere a chi è
            in ritardo che mandi per PEC.
          </SheetDescription>
        </SheetHeader>

        <div class="space-y-8 text-sm text-slate-700 dark:text-slate-300">

          <!-- La posta: come si manda -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2">
              <Server class="w-5 h-5 text-slate-900 dark:text-white" /> La posta dello studio: come si manda
            </h3>
            <div class="grid gap-3 mb-4">
              <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800 flex items-start gap-3">
                <CheckCircle2 class="w-5 h-5 text-slate-900 dark:text-white mt-0.5 shrink-0" />
                <div>
                  <h4 class="font-bold text-slate-900 dark:text-white mb-1">Un server di posta (SMTP), il consigliato</h4>
                  <p class="text-sm text-slate-600 dark:text-slate-400 leading-relaxed">
                    Si collega direttamente al server del tuo gestore posta (Aruba, Gmail, Outlook, SMTP2GO, ecc.), con cifratura SSL/TLS. Il programma registra ogni messaggio che il server accetta, e senza un server lo segna come non partito; «accettato» non vuol dire «consegnato». Riduce il rischio che notifiche e ricevute finiscano nella posta indesiderata.
                  </p>
                </div>
              </div>

              <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800 flex items-start gap-3" data-testid="guida-posta-hosting">
                <Globe class="w-5 h-5 text-slate-900 dark:text-white mt-0.5 shrink-0" />
                <div>
                  <h4 class="font-bold text-slate-900 dark:text-white mb-1">La posta dell'hosting, su Altervista e simili</h4>
                  <ul class="list-disc pl-5 space-y-1 text-sm text-slate-600 dark:text-slate-400 leading-relaxed">
                    <li><strong>Quando:</strong> l'hosting blocca i server di posta esterni.</li>
                    <li><strong>Mittente:</strong> l'indirizzo del sito (su Altervista l'«Alias Mail» del pannello). Uno di un altro dominio rischia lo spam.</li>
                    <li><strong>Risposte:</strong> all'email dello studio di Impostazioni › Stampe.</li>
                    <li><strong>Il limite:</strong> l'hosting dice se ha preso l'email, non se è arrivata. La prima volta guarda anche nello spam.</li>
                    <li><strong>I dati:</strong> Altervista aggiunge a ogni email il nome del sito e l'IP di chi l'ha fatta partire.</li>
                  </ul>
                </div>
              </div>

              <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800 flex items-start gap-3">
                <Terminal class="w-5 h-5 text-slate-900 dark:text-white mt-0.5 shrink-0" />
                <div>
                  <h4 class="font-bold text-slate-900 dark:text-white mb-1">La posta del server (Sendmail), solo su un server dedicato</h4>
                  <p class="text-sm text-slate-600 dark:text-slate-400 leading-relaxed">
                    Usa il programma di posta del server dove gira KondoManager. Va scelta solo se il server è un VPS o un server dedicato con Postfix o Exim installato
                    e i record SPF e DKIM impostati nel DNS del dominio del mittente. Su un hosting condiviso come Altervista i server di posta esterni sono bloccati: usa la posta dell'hosting.
                  </p>
                </div>
              </div>
            </div>
          </section>

          <!-- I dati dei gestori più diffusi, compresi i due riquadri che stavano nella card -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2">
              <Key class="w-5 h-5 text-slate-900 dark:text-white" /> I dati dei gestori più diffusi
            </h3>
            <p class="mb-3">
              I dati della posta in uscita dei gestori più usati dagli studi di amministrazione condominiale:
            </p>

            <div class="space-y-3">
              <div class="p-3 border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900">
                <h4 class="font-bold text-slate-800 dark:text-slate-200 text-sm mb-1">Aruba, posta e PEC</h4>
                <p class="text-xs text-slate-600 dark:text-slate-400">Host: <span class="font-semibold text-slate-900 dark:text-white">smtps.aruba.it</span> | Porta: <span class="font-semibold text-slate-900 dark:text-white">465</span> (SSL) o <span class="font-semibold text-slate-900 dark:text-white">587</span> (TLS)</p>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Utente: il tuo indirizzo email completo (es. <span class="font-semibold text-slate-900 dark:text-white">info@studiocondominio.it</span>).</p>
              </div>

              <div class="p-3 border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900">
                <h4 class="font-bold text-slate-800 dark:text-slate-200 text-sm mb-1">Gmail e Google Workspace, va bene per tutti</h4>
                <p class="text-xs text-slate-600 dark:text-slate-400">Host: <span class="font-semibold text-slate-900 dark:text-white">smtp.gmail.com</span> | Porta: <span class="font-semibold text-slate-900 dark:text-white">587</span> (TLS)</p>
                <p class="text-xs text-slate-900 dark:text-white mt-0.5 font-medium">
                  Attiva la verifica in due passaggi e genera una <strong>password per le app</strong> nella sicurezza dell'account Google: va scritta al posto della
                  tua password solita. Funziona su qualsiasi hosting, senza impostare il DNS.
                </p>
              </div>

              <div class="p-3 border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900 flex items-start gap-2">
                <Globe class="w-4 h-4 text-slate-900 dark:text-white mt-0.5 shrink-0" />
                <div>
                  <h4 class="font-bold text-slate-800 dark:text-slate-200 text-sm mb-1">Gli altri fornitori (SMTP2GO, Brevo, Mailgun)</h4>
                  <p class="text-xs text-slate-600 dark:text-slate-400">Host: <span class="font-semibold text-slate-900 dark:text-white">mail.smtp2go.com</span> | Porta: <span class="font-semibold text-slate-900 dark:text-white">2525</span> o <span class="font-semibold text-slate-900 dark:text-white">587</span> (TLS)</p>
                  <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Chiedono di verificare il dominio del mittente con i record DNS (SPF e DKIM): scegli
                    questa strada solo se hai un dominio tuo e l'accesso al suo pannello DNS. Sono adatti a tanti invii, con il resoconto di quelli consegnati.</p>
                </div>
              </div>
            </div>
          </section>

          <!-- Per non finire nella posta indesiderata -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2">
              <ShieldCheck class="w-5 h-5 text-slate-900 dark:text-white" /> Per non finire nella posta indesiderata
            </h3>
            <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
              <ul class="space-y-2">
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Indirizzo del mittente:</strong> dipende dal gestore.
                  Con una casella di posta (Aruba, Gmail) è l'indirizzo della casella con cui ti autentichi (con Gmail, anche un alias che hai aggiunto nell'account).</span></li>
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Nome utente:</strong> Con un servizio di invio (SMTP2GO, Brevo, Mailgun) il nome utente è quello che ti dà il servizio, anche quando ha la forma di un indirizzo email: il mittente dev'essere un indirizzo, o un dominio, che hai verificato nel pannello del servizio, altrimenti il servizio rifiuta l'invio anche se server e password sono giusti.</span></li>
              </ul>
            </div>
          </section>

          <!-- Usare la pagina: le schede, la barra in fondo, la prova -->
          <section data-testid="guida-usare-la-pagina">
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2">
              <MousePointerClick class="w-5 h-5 text-slate-900 dark:text-white" /> Usare la pagina
            </h3>
            <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
              <ul class="space-y-2">
                <!-- prova: resources/js/pages/impostazioni/impostazioniMail.vue:131 «data-testid="scheda-posta"» -->
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Le due schede:</strong> «La posta dello studio» e «La casella PEC»; si aprono anche dalle card in alto. Ognuna si salva per sé, e ciò che hai scritto in una resta passando all'altra.</span></li>
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>La barra in fondo:</strong> i campi sono già lì; cambi e salvi dalla barra in fondo, dove c'è anche «Prova l'invio». «Annulla», accanto a «Salva», torna all'elenco delle impostazioni senza salvare.</span></li>
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Pulsante di prova:</strong> Prima di salvare la configurazione, digita il tuo indirizzo personale ed esegui il test per verificare la connessione immediata.</span></li>
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Se la prova fallisce:</strong> il motivo è scritto sotto la prova e, se la prova arriva all'invio, anche in «Registri», scheda «Email».</span></li>
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Cambio di gestore:</strong> Con un gestore nuovo scrivi i suoi dati e salva: prendono il posto dei vecchi, e la prova fatta con i dati di prima non vale per i nuovi.</span></li>
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Mai provata:</strong> dopo un aggiornamento la posta che va da tempo risulta «Da provare», con il consiglio «Fai una prova quando puoi: gli invii continuano.». Non è un allarme: le email partono lo stesso.</span></li>
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>«Storia»</strong>, in alto, dice chi ha cambiato che cosa e quando.</span></li>
              </ul>
            </div>
          </section>

          <!-- La password che non si legge più (Coda 760) -->
          <section data-testid="guida-password-illeggibile">
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2">
              <Key class="w-5 h-5 text-slate-900 dark:text-white" /> La password non si legge più
            </h3>
            <div class="divide-y divide-slate-200 rounded-xl border border-slate-200 bg-slate-50 dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-800/50">
              <div class="px-4 py-3">
                <b class="block text-slate-900 dark:text-white mb-0.5">Che cosa vuol dire</b>
                La chiave dell'installazione è cambiata, per esempio dopo un trasloco su un altro computer: la password salvata era cifrata con quella di prima.
              </div>
              <div class="px-4 py-3">
                <!-- prova: app/Providers/MailConfigServiceProvider.php:257 «return SegretoCifrato::decifra($encrypted);» -->
                <b class="block text-slate-900 dark:text-white mb-0.5">Che cosa succede</b>
                Il programma non la manda al server di posta, che può rifiutare le email finché non la riscrivi. La casella PEC dice «Da riscrivere», e le PEC non partono.
              </div>
              <div class="px-4 py-3">
                <b class="block text-slate-900 dark:text-white mb-0.5">Che cosa fare</b>
                Posta: «Riscrivi la password», scrivi quella della casella e «Salva la posta»; poi «Prova l'invio». PEC: nella scheda «La casella PEC», «Riscrivi la password», scrivila e salva.
              </div>
              <div class="px-4 py-3">
                <!-- prova: app/Http/Controllers/Auth/AuthenticatedSessionController.php:69 «TogliLaVerificaSeIlSegretoNonSiLegge» -->
                <b class="block text-slate-900 dark:text-white mb-0.5">La verifica in due passaggi</b>
                Dipende dalla stessa chiave. Chi ce l'ha attiva entra con la password: il programma toglie la verifica, lo avvisa per email (se la posta funziona) e si può riattivare.
              </div>
            </div>
          </section>

          <!-- La casella PEC (scena 2 della bozza) -->
          <section data-testid="guida-pec">
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2">
              <MailCheck class="w-5 h-5 text-slate-900 dark:text-white" /> La casella PEC
            </h3>
            <div class="divide-y divide-slate-200 rounded-xl border border-slate-200 bg-slate-50 dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-800/50">
              <div class="px-4 py-3">
                <!-- prova: app/Services/Posta/CaselleDelloStudio.php:72 «le convocazioni e le lettere per PEC partono da qui» -->
                <b class="block text-slate-900 dark:text-white mb-0.5">A che cosa serve</b>
                Le convocazioni delle assemblee e le lettere a chi è in ritardo che scegli di mandare per PEC: sollecito, diffida, messa in mora.
                <!-- prova: resources/js/components/assemblee/convocazione/SchedaConvocazione.vue:252 «Manda le PEC» -->
                <!-- prova: resources/js/components/gestionale/lettere/LettereDialog.vue:893 «Manda {{ conteggi.pec }} PEC» -->
                Le convocazioni partono con «Manda le PEC», nel passo «Convocazione» dell'assemblea; le lettere con «Manda N PEC», nella finestra delle lettere.
                Una PEC per condòmino, ognuna segnata nel registro degli invii.
              </div>
              <div class="px-4 py-3">
                <b class="block text-slate-900 dark:text-white mb-0.5">Dove trovi i dati</b>
                Nelle istruzioni del tuo gestore PEC, alla voce «posta in uscita» o «SMTP»: il nome del server, la porta e la cifratura. Utente e password sono quelli con
                cui entri nella casella.
              </div>
              <div class="px-4 py-3">
                <b class="block text-slate-900 dark:text-white mb-0.5">La prova</b>
                Mandala alla stessa casella PEC. Se nella casella arrivano la ricevuta di accettazione e quella di consegna, la casella è pronta per le convocazioni e
                per le lettere.
              </div>
              <div class="px-4 py-3">
                <!-- prova: resources/js/components/gestionale/lettere/RegistroLettere.vue:308 «Trascina qui la ricevuta di consegna (.eml)» -->
                <b class="block text-slate-900 dark:text-white mb-0.5">Le ricevute</b>
                Restano nella casella PEC: il programma non la legge. Per ogni convocazione e per ogni lettera salvi la ricevuta di consegna e la trascini sulla sua riga
                (della convocazione, o della lettera nella corrispondenza della persona); il programma ne legge il giorno e l'ora, e la archivia sulla riga, da dove si
                scarica.
              </div>
              <div class="px-4 py-3">
                <b class="block text-slate-900 dark:text-white mb-0.5">Togli la casella PEC</b>
                Per un cambio di gestore, o per fermare le PEC: «Togli la casella PEC», nella riga in fondo ai campi della sua scheda, chiede conferma. La casella torna «Da impostare» e
                «Manda le PEC» lo dice; le PEC già partite restano.
              </div>
              <div class="px-4 py-3">
                <b class="block text-slate-900 dark:text-white mb-0.5">Chi tratta i dati</b>
                Il gestore della PEC, come quello della posta, tratta i dati dei condòmini per conto dello studio: va nominato responsabile del trattamento.
              </div>
            </div>
          </section>

          <!-- I promemoria per email, sotto le caselle -->
          <section data-testid="guida-promemoria">
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2">
              <BellRing class="w-5 h-5 text-slate-900 dark:text-white" /> I promemoria per email
            </h3>
            <div class="divide-y divide-slate-200 rounded-xl border border-slate-200 bg-slate-50 dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-800/50">
              <div class="px-4 py-3">
                <!-- prova: app/Services/Assemblee/Convocazione/PromemoriaDellaConvocazione.php:88 «public function giorni(CarbonImmutable $limite): array» -->
                <b class="block text-slate-900 dark:text-white mb-0.5">Promemoria per email delle convocazioni da spedire</b>
                A chi ha preparato l'assemblea, due giorni lavorativi prima del giorno limite del compito «Spedire la convocazione entro il …» e la mattina di quel giorno, se restano avvisi da spedire.
                L'email dice quanti avvisi restano e per quale mezzo, e ha il pulsante che porta alla convocazione.
              </div>
              <div class="px-4 py-3">
                <!-- prova: app/Settings/MailSettings.php:27 «public bool $promemoria_convocazioni = true;» -->
                <!-- prova: app/Http/Controllers/Impostazioni/MailSettingsController.php:83 «public function promemoria(Request $request, MailSettings $settings)» -->
                <b class="block text-slate-900 dark:text-white mb-0.5">L'interruttore</b>
                Acceso di serie; si spegne qui, con il suo interruttore, anche dove la posta la prepara chi gestisce l'installazione. Si salva da solo, appena lo muovi: non serve «Salva».
              </div>
              <div class="px-4 py-3">
                <!-- prova: app/Services/Assemblee/Convocazione/PromemoriaDellaConvocazione.php:136 «if (EmissioneRicevute::senzaServerPosta()) {» -->
                <b class="block text-slate-900 dark:text-white mb-0.5">Senza la posta</b>
                Senza un server di posta non parte, e non dà errori: il compito resta in «Da fare».
              </div>
            </div>
          </section>

        </div>
      </div>
    </SheetContent>
  </Sheet>
</template>
