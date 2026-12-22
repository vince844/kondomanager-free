// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { confermaPoiRiprova } from '@/composables/useConfermaPassword';

interface EnableResponse {
  qrCode: string;
  secret: string;
}

interface ConfirmResponse {
  status: string;
  recovery_codes?: string[];
  message?: string;
}

interface RecoveryCodesResponse {
  recovery_codes: string[];
}

export function useTwoFactorAuth(initialConfirmed: boolean, codiciRimastiIniziali = 0) {
 
  const page = usePage();
  const csrfToken = ref((page.props.csrf_token as string) || '');

  const confirmed = ref(initialConfirmed);
  const qrCodeSvg = ref('');
  const secretKey = ref('');
  // La pagina si apre con il solo numero dei codici rimasti. I codici arrivano dalla risposta della conferma e di «Nuovi codici di
  // recupero», e restano qui finché non si lascia la pagina.
  const recoveryCodesList = ref<string[]>([]);
  const codiciRimasti = ref(codiciRimastiIniziali);
  const copied = ref(false);
  const passcode = ref('');
  const error = ref('');
  const verifyStep = ref(false);
  const showModal = ref(false);
  // Mentre «Nuovi codici di recupero» è in corso il pulsante lo dice e non risponde ai clic.
  const rigenerazioneInCorso = ref(false);
  // Se la richiesta dei codici nuovi fallisce (non per la password scaduta), la pagina lo dice.
  const rigenerazioneFallita = ref(false);

  // Chi lascia la pagina, o ci torna con il tasto «indietro» del browser, non deve ritrovare i codici, la chiave e il QR a video:
  // il browser può rimettere la pagina com'era, senza chiedere niente al server. La pagina chiama questa funzione.
  const dimentica = () => {
    recoveryCodesList.value = [];
    secretKey.value = '';
    qrCodeSvg.value = '';
    showModal.value = false;
    verifyStep.value = false;
    passcode.value = '';
  };

  const getHeaders = () => ({
    'Content-Type': 'application/json',
    Accept: 'application/json',
    'X-CSRF-TOKEN': csrfToken.value,
    'X-Requested-With': 'XMLHttpRequest',
  });

  // Un doppio clic non manda due volte la stessa richiesta: «rigenera» farebbe codici nuovi due volte, «disattiva» due email di avviso (Coda 412).
  let disattivazioneInCorso = false;

  // Automatically enable 2FA when modal opens and QR is not yet fetched
  watch([showModal, verifyStep, qrCodeSvg], ([modal, verify, qr]) => {
    if (modal && !verify && !qr) {
      enable();
    }
  });

  const enable = async () => {
    try {
      const response = await fetch(route('two-factor.enable'), {
        method: 'POST',
        headers: getHeaders(),
      });

      if (response.ok) {
        const data: EnableResponse = await response.json();
        qrCodeSvg.value = data.qrCode;
        secretKey.value = data.secret;
      } else if (confermaPoiRiprova(response.status, () => enable(), () => { showModal.value = false; })) {
        // La password va ridigitata (Coda 404): la finestra si apre su questa pagina e la chiamata riparte da sola.
        // Con «Annulla» la modale dell'attivazione, che senza il QR non ha niente da mostrare, si chiude: riaprendola la chiamata riparte.
        return;
      } else {
        console.error('Error enabling 2FA:', response.statusText);
      }
    } catch (error) {
      console.error('Error enabling 2FA:', error);
    }
  };

  const confirm = async () => {
    if (!passcode.value || passcode.value.length !== 6) return;

    const formattedCode = passcode.value.replace(/\s+/g, '').trim();

    try {
      const response = await fetch(route('two-factor.confirm'), {
        method: 'POST',
        headers: getHeaders(),
        body: JSON.stringify({ code: formattedCode }),
      });

      if (response.ok) {
        const data: ConfirmResponse = await response.json();
        if (data.recovery_codes) {
          recoveryCodesList.value = data.recovery_codes;
          codiciRimasti.value = data.recovery_codes.length;
        }

        confirmed.value = true;
        verifyStep.value = false;
        showModal.value = false;
        passcode.value = '';
        error.value = '';
      } else if (confermaPoiRiprova(response.status, () => confirm())) {
        // Il codice a sei cifre resta nello stato e si rimanda uguale.
        return;
      } else {
        const errorData = await response.json();
        error.value = errorData.message || trans('settings.two_factor.invalid_code');
        passcode.value = '';
        console.error('Verification error:', errorData.message);
      }
    } catch (err) {
      error.value = trans('settings.two_factor.confirm_error');
      console.error('Error confirming 2FA:', err);
    }
  };

  const regenerateRecoveryCodes = async () => {
    if (rigenerazioneInCorso.value) return;
    rigenerazioneInCorso.value = true;
    rigenerazioneFallita.value = false;
    try {
      const response = await fetch(route('two-factor.regenerate-recovery-codes'), {
        method: 'POST',
        headers: getHeaders(),
      });

      if (response.ok) {
        const data: RecoveryCodesResponse = await response.json();
        recoveryCodesList.value = data.recovery_codes || [];
        codiciRimasti.value = recoveryCodesList.value.length;
      } else if (confermaPoiRiprova(response.status, () => regenerateRecoveryCodes())) {
        return;
      } else {
        rigenerazioneFallita.value = true;
        console.error('Error regenerating codes:', response.statusText);
      }
    } catch (error) {
      rigenerazioneFallita.value = true;
      console.error('Error regenerating codes:', error);
    } finally {
      rigenerazioneInCorso.value = false;
    }
  };

  const disable = async () => {
    if (disattivazioneInCorso) return;
    disattivazioneInCorso = true;
    try {
      const response = await fetch(route('two-factor.disable'), {
        method: 'DELETE',
        headers: getHeaders(),
      });

      if (response.ok) {
        confirmed.value = false;
        recoveryCodesList.value = [];
        codiciRimasti.value = 0;
        qrCodeSvg.value = '';
        secretKey.value = '';
      } else if (confermaPoiRiprova(response.status, () => disable())) {
        return;
      } else {
        console.error('Error disabling 2FA:', response.statusText);
      }
    } catch (error) {
      console.error('Error disabling 2FA:', error);
    } finally {
      disattivazioneInCorso = false;
    }
  };

  // «Copiata» solo se il browser ha davvero copiato: senza gli appunti (una pagina in http su un indirizzo della rete) o se li rifiuta, rende false.
  const copyToClipboard = async (text: string): Promise<boolean> => {
    try {
      if (!navigator.clipboard) return false;
      await navigator.clipboard.writeText(text);
    } catch {
      return false;
    }
    copied.value = true;
    setTimeout(() => (copied.value = false), 1500);
    return true;
  };

  return {
    confirmed,
    qrCodeSvg,
    secretKey,
    recoveryCodesList,
    codiciRimasti,
    copied,
    passcode,
    error,
    verifyStep,
    showModal,
    dimentica,
    rigenerazioneInCorso,
    rigenerazioneFallita,
    enable,
    confirm,
    regenerateRecoveryCodes,
    disable,
    copyToClipboard,
  };
}
