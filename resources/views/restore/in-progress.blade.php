{{--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
--}}
{{--
  Pagina 503 mostrata durante un ripristino a chiunque NON stia guidando il
  ripristino. DEVE essere autosufficiente: durante l'import il database
  (sessioni, cache, impostazioni) è a metà sovrascrittura, quindi niente
  auth(), niente query, niente Inertia. Solo HTML + JS vanilla.

  Due volti, decisi da $stuck (calcolato dal middleware leggendo lo stato su
  file): ripristino in corso (spinner + meta-refresh) oppure ripristino
  fallito/in stallo (pagina di recupero con log copiabile e pulsanti).

  Il log della pagina non ha la versione né il messaggio d'errore: la pagina è
  per chiunque. Arrivano con la risposta di «Riprendi» (password giusta) e degli
  step (token), e la pagina li scrive nel log se il ripristino si ferma di nuovo
  (Coda 343).

  Fermo nel backup di sicurezza il ripristino non ha toccato il database: la
  frase sotto il titolo e la nota sotto «Sblocca» lo dicono, al posto di «il
  database potrebbe essere incompleto». Se dopo «Riprendi» il ripristino si
  ferma di nuovo, lo script le riscrive con la fase nuova; se la risposta di
  «Riprendi» non arriva, o è un errore del server, tornano quelle generiche.
--}}
@php
    $locale = $locale ?? 'it';
    // La durata del token della finestra dei backup (`backup.stale_after_hours`): la nomina la frase della password
    // che non si può verificare, come la risposta del recupero.
    $ore = (int) ($oreDelToken ?? 2);
    // Fermo (o in stallo) nel backup di sicurezza: il database non è stato toccato.
    $fermoPrimaDelDatabase = ($failedPhase ?? null) === 'safety_backup';

    $T = [
        'it' => [
            'running_title' => 'Ripristino in corso',
            'running_body' => "È in corso il ripristino di un backup. L'applicazione è temporaneamente non disponibile e tornerà accessibile automaticamente al termine.",
            'running_hint' => 'Questa pagina si aggiorna da sola ogni 30 secondi. Non chiudere né ricaricare manualmente il ripristino.',
            'failed_title' => 'Ripristino non riuscito',
            'failed_body' => "Il ripristino del backup si è interrotto prima di completarsi. Il database potrebbe trovarsi in uno stato incompleto: puoi provare a completarlo oppure sbloccare l'applicazione.",
            'failed_body_untouched' => "Il ripristino del backup si è fermato durante il backup di sicurezza, prima di toccare il database: puoi provare a riprenderlo oppure sbloccare l'applicazione.",
            'details' => 'Dettagli tecnici',
            'copy' => 'Copia il log',
            'copied' => 'Copiato negli appunti',
            'log_intro' => "Se il problema si ripete, copia questo log e inviacelo per l'assistenza.",
            'password_label' => 'Password del tuo account',
            'password_ph' => 'Conferma con la tua password',
            'resume' => 'Riprendi il ripristino',
            'abort' => "Sblocca l'applicazione",
            'abort_note' => 'Il database potrebbe restare incompleto. Sblocca solo se sai come sistemarlo (es. un nuovo ripristino).',
            'abort_note_untouched' => "Il ripristino non ha toccato il database: sbloccando, il gestionale riparte con i dati che aveva.",
            'working' => 'Attendere…',
            'need_password' => 'Inserisci la password del tuo account.',
            'auth_failed' => 'Password non corretta.',
            'auth_unavailable' => "Per questo ripristino la password non si può verificare: copia il log e inviacelo per l'assistenza. Se la finestra dei backup da cui è partito è ancora aperta, e dall'avvio ".($ore === 1 ? "non è passata più di un'ora" : "non sono passate più di {$ore} ore").", puoi riprenderlo o sbloccare l'applicazione da lì.",
            'generic_error' => 'Operazione non riuscita. Riprova.',
            'too_many' => 'Troppi tentativi: attendi un minuto e riprova.',
            'resume_progress' => 'Ripristino in corso…',
            'failed_again' => "Il ripristino si è fermato di nuovo. Nei dettagli tecnici ora trovi anche la versione e il messaggio d'errore.",
        ],
        'en' => [
            'running_title' => 'Restore in progress',
            'running_body' => 'A backup is being restored. The application is temporarily unavailable and will come back automatically when the restore completes.',
            'running_hint' => 'This page refreshes every 30 seconds. Do not close or reload the restore manually.',
            'failed_title' => 'Restore failed',
            'failed_body' => 'The backup restore stopped before completing. The database may be in an incomplete state: you can try to finish it or unlock the application.',
            'failed_body_untouched' => 'The backup restore stopped during the safety backup, before touching the database: you can try to resume it or unlock the application.',
            'details' => 'Technical details',
            'copy' => 'Copy log',
            'copied' => 'Copied to clipboard',
            'log_intro' => 'If the problem persists, copy this log and send it to us for support.',
            'password_label' => 'Your account password',
            'password_ph' => 'Confirm with your password',
            'resume' => 'Resume the restore',
            'abort' => 'Unlock the application',
            'abort_note' => 'The database may stay incomplete. Only unlock if you know how to fix it (e.g. a new restore).',
            'abort_note_untouched' => 'The restore did not touch the database: unlocking brings the application back with the data it had.',
            'working' => 'Please wait…',
            'need_password' => 'Enter your account password.',
            'auth_failed' => 'Wrong password.',
            'auth_unavailable' => 'The password cannot be checked for this restore: copy the log and send it to us for support. If the backups window it was started from is still open, and no more than '.($ore === 1 ? 'an hour has' : "{$ore} hours have").' passed since it started, you can resume it or unlock the application from there.',
            'generic_error' => 'The operation failed. Please try again.',
            'too_many' => 'Too many attempts: wait a minute and try again.',
            'resume_progress' => 'Restore in progress…',
            'failed_again' => 'The restore stopped again. The technical details now also show the version and the error message.',
        ],
        'es' => [
            'running_title' => 'Restauración en curso',
            'running_body' => 'Se está restaurando una copia de seguridad. La aplicación no está disponible temporalmente y volverá automáticamente cuando termine la restauración.',
            'running_hint' => 'Esta página se actualiza sola cada 30 segundos. No cierres ni recargues la restauración manualmente.',
            'failed_title' => 'La restauración ha fallado',
            'failed_body' => 'La restauración de la copia se detuvo antes de completarse. La base de datos podría quedar incompleta: puedes intentar terminarla o desbloquear la aplicación.',
            'failed_body_untouched' => 'La restauración de la copia se detuvo durante la copia de seguridad previa, antes de modificar la base de datos: puedes intentar reanudarla o desbloquear la aplicación.',
            'details' => 'Detalles técnicos',
            'copy' => 'Copiar registro',
            'copied' => 'Copiado al portapapeles',
            'log_intro' => 'Si el problema continúa, copia este registro y envíanoslo para soporte.',
            'password_label' => 'Contraseña de tu cuenta',
            'password_ph' => 'Confirma con tu contraseña',
            'resume' => 'Reanudar la restauración',
            'abort' => 'Desbloquear la aplicación',
            'abort_note' => 'La base de datos podría quedar incompleta. Desbloquea solo si sabes cómo arreglarlo (p. ej. una nueva restauración).',
            'abort_note_untouched' => 'La restauración no modificó la base de datos: al desbloquear, la aplicación vuelve con los datos que tenía.',
            'working' => 'Espera…',
            'need_password' => 'Introduce la contraseña de tu cuenta.',
            'auth_failed' => 'Contraseña incorrecta.',
            'auth_unavailable' => 'No se puede verificar la contraseña para esta restauración: copia el registro y envíanoslo para soporte. Si la ventana de copias de seguridad donde se inició sigue abierta, y no '.($ore === 1 ? 'ha pasado más de una hora' : "han pasado más de {$ore} horas").' desde el inicio, puedes reanudarla o desbloquear la aplicación desde allí.',
            'generic_error' => 'La operación ha fallado. Inténtalo de nuevo.',
            'too_many' => 'Demasiados intentos: espera un minuto y vuelve a intentarlo.',
            'resume_progress' => 'Restauración en curso…',
            'failed_again' => 'La restauración se ha detenido de nuevo. Los detalles técnicos ahora también muestran la versión y el mensaje de error.',
        ],
        'pt' => [
            'running_title' => 'Restauro em curso',
            'running_body' => 'Está a ser restaurado um backup. A aplicação está temporariamente indisponível e voltará automaticamente quando o restauro terminar.',
            'running_hint' => 'Esta página atualiza-se sozinha a cada 30 segundos. Não feche nem recarregue o restauro manualmente.',
            'failed_title' => 'O restauro falhou',
            'failed_body' => 'O restauro do backup parou antes de concluir. A base de dados pode ficar incompleta: pode tentar terminá-lo ou desbloquear a aplicação.',
            'failed_body_untouched' => 'O restauro do backup parou durante a cópia de segurança prévia, antes de alterar a base de dados: pode tentar retomá-lo ou desbloquear a aplicação.',
            'details' => 'Detalhes técnicos',
            'copy' => 'Copiar registo',
            'copied' => 'Copiado para a área de transferência',
            'log_intro' => 'Se o problema persistir, copie este registo e envie-nos para suporte.',
            'password_label' => 'Palavra-passe da sua conta',
            'password_ph' => 'Confirme com a sua palavra-passe',
            'resume' => 'Retomar o restauro',
            'abort' => 'Desbloquear a aplicação',
            'abort_note' => 'A base de dados pode ficar incompleta. Desbloqueie apenas se souber como resolver (ex. um novo restauro).',
            'abort_note_untouched' => 'O restauro não alterou a base de dados: ao desbloquear, a aplicação volta com os dados que tinha.',
            'working' => 'Aguarde…',
            'need_password' => 'Introduza a palavra-passe da sua conta.',
            'auth_failed' => 'Palavra-passe incorreta.',
            'auth_unavailable' => 'Não é possível verificar a palavra-passe para este restauro: copie o registo e envie-nos para suporte. Se a janela das cópias de segurança onde foi iniciado ainda estiver aberta, e não '.($ore === 1 ? 'tiver passado mais de uma hora' : "tiverem passado mais de {$ore} horas").' desde o início, pode retomá-lo ou desbloquear a aplicação a partir daí.',
            'generic_error' => 'A operação falhou. Tente novamente.',
            'too_many' => 'Demasiadas tentativas: aguarde um minuto e tente novamente.',
            'resume_progress' => 'Restauro em curso…',
            'failed_again' => 'O restauro parou novamente. Os detalhes técnicos mostram agora também a versão e a mensagem de erro.',
        ],
    ];

    $t = $T[$locale] ?? $T['it'];

    $failedAtStr = ! empty($failedAt) ? date('Y-m-d H:i:s', (int) $failedAt) : '—';
    $log = "KondoManager restore log\n"
        ."uuid: ".($restoreUuid ?? '—')."\n"
        ."failed_phase: ".($failedPhase ?? '—')."\n"
        ."failed_at: ".$failedAtStr;
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  @unless($stuck)
  <meta http-equiv="refresh" content="30">
  @endunless
  <title>{{ $stuck ? $t['failed_title'] : $t['running_title'] }} — KondoManager</title>
  <style>
    /* La veste della pagina dell'esito del ripristino (decisioni 1050 e 1053 (4)): il fondo grigio chiaro, il quadratino «Km»,
       la card bianca, l'icona del colore dello stato con il titolo accanto, i pulsanti piccoli. Niente carattere da macchina da
       scrivere e niente scritte sotto i 12 pixel. Il tema scuro segue quello del computer: la pagina non legge le impostazioni. */
    :root {
      color-scheme: light dark;
      --fondo: #f8fafc; --card: #fff; --bordo: #e5e5e5; --testo: #0a0a0a; --grigio: #737373; --tenue: #fafafa;
      --nero: #0a0a0a; --su-nero: #fff; --chiaro-bordo: #d4d4d4;
      --rosso-fondo: #fff1f2; --rosso-bordo: #fecdd3; --rosso: #be123c;
      --neutro-fondo: #f5f5f5; --neutro-bordo: #e5e5e5; --neutro: #404040; --verde: #047857;
    }
    @media (prefers-color-scheme: dark) {
      :root {
        --fondo: #09090b; --card: #111113; --bordo: #27272a; --testo: #fafafa; --grigio: #a1a1aa; --tenue: #18181b;
        --nero: #fafafa; --su-nero: #0a0a0a; --chiaro-bordo: #3f3f46;
        --rosso-fondo: rgba(76, 5, 25, .45); --rosso-bordo: #881337; --rosso: #fda4af;
        --neutro-fondo: #18181b; --neutro-bordo: #3f3f46; --neutro: #d4d4d8; --verde: #6ee7b7;
      }
    }
    * { box-sizing: border-box; }
    body {
      margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center;
      font-family: Inter, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; font-size: 14px;
      background: var(--fondo); color: var(--testo); padding: 2.5rem 1rem;
    }
    .colonna { width: 100%; max-width: 32rem; display: flex; flex-direction: column; gap: 1.25rem; }
    .logo {
      align-self: center; width: 2.25rem; height: 2.25rem; border-radius: .5rem; background: var(--nero); color: var(--su-nero);
      display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: .95rem; font-family: Arial, sans-serif;
    }
    .card {
      background: var(--card); border: 1px solid var(--bordo); border-radius: .75rem; padding: 1.5rem 1.75rem;
      box-shadow: 0 1px 2px rgba(0, 0, 0, .05);
    }
    @media (max-width: 480px) { .card { padding: 1.5rem 1.25rem; } }
    .testa { display: flex; align-items: center; gap: .75rem; }
    .icona {
      width: 2.75rem; height: 2.75rem; flex-shrink: 0; border-radius: .75rem; border: 1px solid;
      display: flex; align-items: center; justify-content: center;
    }
    .icona.rossa { background: var(--rosso-fondo); border-color: var(--rosso-bordo); color: var(--rosso); }
    .icona.grigia { background: var(--neutro-fondo); border-color: var(--neutro-bordo); color: var(--neutro); }
    h1 { margin: 0; min-width: 0; font-size: 1.25rem; font-weight: 600; letter-spacing: -.01em; color: var(--testo); }
    .frase { margin: .75rem 0 0; font-size: 14px; line-height: 1.6; color: var(--grigio); }
    .spinner {
      width: 1.25rem; height: 1.25rem; border: 2px solid var(--neutro-bordo); border-top-color: var(--neutro);
      border-radius: 50%; animation: gira 1s linear infinite;
    }
    @keyframes gira { to { transform: rotate(360deg); } }
    .hint { margin: 1.25rem 0 0; padding-top: 1rem; border-top: 1px solid var(--bordo); font-size: 13px; line-height: 1.5; color: var(--grigio); }
    .riquadro { margin-top: 1.25rem; border: 1px solid var(--bordo); border-radius: .5rem; background: var(--tenue); padding: .75rem .875rem; }
    .riquadro h2 { margin: 0; font-size: 13px; font-weight: 600; color: var(--testo); }
    .riquadro pre {
      margin: .5rem 0 0; white-space: pre-wrap; overflow-wrap: anywhere; font-family: inherit;
      font-size: 13px; line-height: 1.5; color: var(--testo); max-height: 9rem; overflow: auto;
    }
    .riga { margin-top: .75rem; display: flex; flex-wrap: wrap; align-items: center; gap: .5rem .75rem; }
    .log-intro { margin: 0; font-size: 12px; line-height: 1.4; color: var(--grigio); }
    .field { margin-top: 1.25rem; }
    .field label { display: block; font-size: 13px; font-weight: 500; color: var(--testo); margin-bottom: .375rem; }
    .field input {
      width: 100%; height: 2.25rem; padding: 0 .75rem; border: 1px solid var(--bordo); border-radius: .5rem;
      background: var(--card); color: var(--testo); font-size: 14px; font-family: inherit;
    }
    .field input::placeholder { color: var(--grigio); }
    .field input:focus { outline: none; border-color: var(--testo); }
    .abort-note { margin: .75rem 0 0; font-size: 12px; line-height: 1.5; color: var(--grigio); }
    .msg { margin-top: .75rem; font-size: 13px; line-height: 1.5; }
    .msg:empty { display: none; }
    .msg.err { color: var(--rosso); }
    .msg.ok { color: var(--verde); }
    .piede { margin-top: 1.5rem; padding-top: 1rem; border-top: 1px solid var(--bordo); display: flex; flex-wrap: wrap; justify-content: flex-end; gap: .5rem; }
    /* Pulsanti alti 30 pixel, come nelle finestre (decisione 1050 (6)). */
    .btn {
      display: inline-flex; align-items: center; justify-content: center; gap: .375rem; height: 30px; padding: 0 .625rem;
      border-radius: .5rem; font-size: 12px; font-weight: 600; font-family: inherit; white-space: nowrap; cursor: pointer;
      border: 1px solid transparent;
    }
    .btn:disabled { opacity: .5; cursor: not-allowed; }
    .btn.nero { background: var(--nero); color: var(--su-nero); }
    .btn.chiaro { background: var(--card); color: var(--testo); border-color: var(--chiaro-bordo); }
    .btn.chiaro:hover:not(:disabled) { background: var(--tenue); }
    .btn.rosso { color: var(--rosso); }
  </style>
</head>
<body>
  <main class="colonna">
    <span class="logo" aria-label="KondoManager">Km</span>
    <div class="card">
    @if($stuck)
      <div class="testa">
        <span class="icona rossa" aria-hidden="true">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>
        </span>
        <h1>{{ $t['failed_title'] }}</h1>
      </div>
      <p class="frase" id="failedBody">{{ $fermoPrimaDelDatabase ? $t['failed_body_untouched'] : $t['failed_body'] }}</p>

      <section class="riquadro">
        <h2>{{ $t['details'] }}</h2>
        <pre id="restoreLog">{{ $log }}</pre>
        <div class="riga">
          <button type="button" class="btn chiaro" id="copyBtn">{{ $t['copy'] }}</button>
          <p class="log-intro">{{ $t['log_intro'] }}</p>
        </div>
      </section>

      <div class="field">
        <label for="accpwd">{{ $t['password_label'] }}</label>
        <input type="password" id="accpwd" autocomplete="current-password" placeholder="{{ $t['password_ph'] }}">
      </div>
      <p class="abort-note" id="abortNote">{{ $fermoPrimaDelDatabase ? $t['abort_note_untouched'] : $t['abort_note'] }}</p>

      <div class="msg" id="msg" role="status"></div>

      <div class="piede">
        <button type="button" class="btn chiaro rosso" id="abortBtn">{{ $t['abort'] }}</button>
        <button type="button" class="btn nero" id="resumeBtn">{{ $t['resume'] }}</button>
      </div>
    @else
      <div class="testa">
        <span class="icona grigia" aria-hidden="true"><span class="spinner"></span></span>
        <h1>{{ $t['running_title'] }}</h1>
      </div>
      <p class="frase">{{ $t['running_body'] }}</p>
      <p class="hint">{{ $t['running_hint'] }}</p>
    @endif
    </div>
  </main>

  @if($stuck)
  <script>
    (function () {
      var T = @json($t);
      var URL_RESUME = @json(url('ripristino/riprendi'));
      var URL_ABORT  = @json(url('ripristino/annulla'));
      var URL_STEP   = @json(url('ripristino/step'));
      var URL_RESULT = @json(url('ripristino/esito'));

      var pwd = document.getElementById('accpwd');
      var msg = document.getElementById('msg');
      var resumeBtn = document.getElementById('resumeBtn');
      var abortBtn = document.getElementById('abortBtn');
      var copyBtn = document.getElementById('copyBtn');
      var logEl = document.getElementById('restoreLog');
      var bodyEl = document.getElementById('failedBody');
      var noteEl = document.getElementById('abortNote');
      var token = null;

      function setMsg(text, kind) { msg.textContent = text || ''; msg.className = 'msg' + (kind ? ' ' + kind : ''); }
      function busy(on) { resumeBtn.disabled = on; abortBtn.disabled = on; }

      // Il log completo, dalla risposta di chi ha il token o la password: versione ed errore compresi.
      function scriviLog(r) {
        if (!r || !logEl) return;
        var at = r.failed_at ? new Date(r.failed_at * 1000).toISOString().replace('T', ' ').slice(0, 19) : '—';
        logEl.textContent = 'KondoManager restore log\n'
          + 'uuid: ' + (r.uuid || '—') + '\n'
          + 'version: ' + (r.app_version || '—') + '\n'
          + 'failed_phase: ' + (r.failed_phase || r.phase || '—') + '\n'
          + 'failed_at: ' + at + '\n'
          + 'error: ' + (r.error || '—');
      }

      // La frase sotto il titolo e la nota sotto «Sblocca» seguono lo stato che il server ha appena dato: «il database
      // non è stato toccato» solo per un ripristino fermo nel backup di sicurezza; in corso, o fermo più avanti, le
      // frasi generiche.
      function scriviTesti(r) {
        var fermoPrima = !!r && r.phase === 'failed' && r.failed_phase === 'safety_backup';
        bodyEl.textContent = fermoPrima ? T.failed_body_untouched : T.failed_body;
        noteEl.textContent = fermoPrima ? T.abort_note_untouched : T.abort_note;
      }

      copyBtn && copyBtn.addEventListener('click', function () {
        var txt = document.getElementById('restoreLog').textContent;
        navigator.clipboard.writeText(txt).then(function () {
          copyBtn.textContent = T.copied;
          setTimeout(function () { copyBtn.textContent = T.copy; }, 2000);
        }).catch(function () {});
      });

      function post(url, body, headers) {
        return fetch(url, {
          method: 'POST',
          headers: Object.assign({ 'Accept': 'application/json', 'Content-Type': 'application/json' }, headers || {}),
          body: JSON.stringify(body || {})
        });
      }

      // Guida gli step successivi col token restituito da "riprendi", finché
      // il ripristino completa o fallisce di nuovo.
      function drive() {
        post(URL_STEP, {}, { 'X-Restore-Token': token }).then(function (r) {
          return r.ok ? r.json() : Promise.reject(r);
        }).then(function (data) {
          var phase = data && data.restore && data.restore.phase;
          if (phase === 'completed') { window.location.assign(URL_RESULT); return; }
          // Fermo di nuovo: la pagina resta, con il log completo, invece di ricaricarsi senza.
          if (phase === 'failed') { scriviLog(data.restore); scriviTesti(data.restore); busy(false); setMsg(T.failed_again, 'err'); return; }
          if (!phase) { window.location.reload(); return; }
          setMsg(T.resume_progress, 'ok');
          setTimeout(drive, 1200);
        }).catch(function () { window.location.reload(); });
      }

      resumeBtn.addEventListener('click', function () {
        if (!pwd.value) { setMsg(T.need_password, 'err'); pwd.focus(); return; }
        busy(true); setMsg(T.working, null);
        post(URL_RESUME, { account_password: pwd.value }).then(function (r) {
          if (r.status === 429) { busy(false); setMsg(T.too_many, 'err'); return null; }
          // 409: per questo ripristino la password non si può verificare (resta la finestra dei backup, con il token).
          if (r.status === 409) { busy(false); setMsg(T.auth_unavailable, 'err'); return null; }
          if (r.status === 422 || r.status === 403) { busy(false); setMsg(T.auth_failed, 'err'); return null; }
          // Una sola richiesta di «Riprendi» rifà il backup di sicurezza e può arrivare a togliere il database: con un
          // errore del server, o senza una risposta leggibile (sotto), la pagina non sa fin dove è arrivata, e torna alle
          // frasi generiche. Un 4xx viene prima di ogni azione: le frasi restano.
          if (!r.ok) { busy(false); if (r.status >= 500) scriviTesti(null); setMsg(T.generic_error, 'err'); return null; }
          return r.json();
        }).then(function (data) {
          if (!data) return;
          token = data.token;
          scriviTesti(data.restore);
          setMsg(T.resume_progress, 'ok');
          drive();
        }).catch(function () { busy(false); scriviTesti(null); setMsg(T.generic_error, 'err'); });
      });

      abortBtn.addEventListener('click', function () {
        if (!pwd.value) { setMsg(T.need_password, 'err'); pwd.focus(); return; }
        busy(true); setMsg(T.working, null);
        post(URL_ABORT, { account_password: pwd.value }).then(function (r) {
          if (r.status === 429) { busy(false); setMsg(T.too_many, 'err'); return; }
          if (r.status === 409) { busy(false); setMsg(T.auth_unavailable, 'err'); return; }
          if (r.status === 422 || r.status === 403) { busy(false); setMsg(T.auth_failed, 'err'); return; }
          if (!r.ok) { busy(false); setMsg(T.generic_error, 'err'); return; }
          window.location.assign('/');
        }).catch(function () { busy(false); setMsg(T.generic_error, 'err'); });
      });
    })();
  </script>
  @endif
</body>
</html>
