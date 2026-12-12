import {
  submit_legal_document_acceptance,
  submit_optional_consent_change,
} from './micro_recon_api_client.js';
import type { UserLegalComplianceSnapshot } from './micro_recon_api_types.js';

export interface LegalComplianceUiCallbacks {
  show_toast: (message: string, is_error?: boolean) => void;
  refresh_app_state: () => Promise<void>;
  sign_out_user: () => Promise<void>;
}

let is_bound = false;
let latest_snapshot: UserLegalComplianceSnapshot | null = null;
let active_callbacks: LegalComplianceUiCallbacks | null = null;

function escape_legal_html(raw: string): string {
  return raw
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

function bind_legal_ui_events_once(): void {
  if (is_bound) {
    return;
  }
  is_bound = true;

  const reaccept_form = document.getElementById('legal_reacceptance_form') as HTMLFormElement | null;
  if (reaccept_form) {
    reaccept_form.addEventListener('submit', async (event) => {
      event.preventDefault();
      const terms_cb = document.getElementById('reaccept_terms_checkbox') as HTMLInputElement | null;
      const privacy_cb = document.getElementById('reaccept_privacy_checkbox') as HTMLInputElement | null;
      const err_box = document.getElementById('legal_reacceptance_error') as HTMLParagraphElement | null;
      const submit_btn = document.getElementById('legal_reacceptance_submit_btn') as HTMLButtonElement | null;

      if (!terms_cb?.checked || !privacy_cb?.checked) {
        if (err_box) {
          err_box.textContent = 'Check both the Terms acceptance and Privacy Policy acknowledgment boxes to continue.';
          err_box.hidden = false;
        }
        return;
      }
      if (err_box) {
        err_box.hidden = true;
      }
      if (submit_btn) {
        submit_btn.disabled = true;
      }
      try {
        await submit_legal_document_acceptance({
          terms_accepted: true,
          privacy_acknowledged: true,
          terms_version_id: latest_snapshot?.published_terms?.id,
          privacy_version_id: latest_snapshot?.published_privacy?.id,
        });
        const overlay = document.getElementById('legal_reacceptance_overlay');
        if (overlay) {
          overlay.hidden = true;
        }
        active_callbacks?.show_toast('Updated Terms and Privacy Policy accepted.');
        await active_callbacks?.refresh_app_state();
      } catch (error) {
        const msg = error instanceof Error ? error.message : 'Could not save your agreement.';
        if (err_box) {
          err_box.textContent = msg;
          err_box.hidden = false;
        }
        active_callbacks?.show_toast(msg, true);
      } finally {
        if (submit_btn) {
          submit_btn.disabled = false;
        }
      }
    });
  }

  const decline_btn = document.getElementById('legal_reacceptance_logout_btn') as HTMLButtonElement | null;
  if (decline_btn) {
    decline_btn.addEventListener('click', async () => {
      const overlay = document.getElementById('legal_reacceptance_overlay');
      if (overlay) {
        overlay.hidden = true;
      }
      await active_callbacks?.sign_out_user();
    });
  }

  const consent_center = document.getElementById('settings_legal_consent_center');
  if (consent_center) {
    consent_center.addEventListener('click', async (event) => {
      const toggle_btn = (event.target as HTMLElement).closest<HTMLButtonElement>('[data-optional-consent-toggle]');
      if (!toggle_btn) {
        return;
      }
      const consent_type = toggle_btn.dataset.optionalConsentToggle ?? '';
      const next_granted = toggle_btn.dataset.nextGranted === '1';
      toggle_btn.disabled = true;
      try {
        await submit_optional_consent_change(consent_type, next_granted);
        active_callbacks?.show_toast(next_granted ? 'Optional consent granted.' : 'Optional consent withdrawn.');
        await active_callbacks?.refresh_app_state();
      } catch (error) {
        active_callbacks?.show_toast(
          error instanceof Error ? error.message : 'Could not update consent.',
          true
        );
      } finally {
        toggle_btn.disabled = false;
      }
    });
  }
}

export function render_and_sync_legal_compliance_ui(
  snapshot: UserLegalComplianceSnapshot | null,
  callbacks: LegalComplianceUiCallbacks
): void {
  latest_snapshot = snapshot;
  active_callbacks = callbacks;
  bind_legal_ui_events_once();

  // 1. Re-acceptance modal when published versions supersede user's latest acceptance
  const overlay = document.getElementById('legal_reacceptance_overlay');
  if (overlay) {
    if (snapshot?.requires_reacceptance) {
      const summary_el = document.getElementById('legal_reacceptance_summary');
      if (summary_el) {
        const terms_ver = snapshot.published_terms?.version ?? '1.0.0';
        const privacy_ver = snapshot.published_privacy?.version ?? '1.0.0';
        const terms_sum = snapshot.published_terms?.summary_of_changes ?? '';
        const privacy_sum = snapshot.published_privacy?.summary_of_changes ?? '';
        summary_el.innerHTML =
          `<strong>Terms v${escape_legal_html(terms_ver)}</strong> &amp; <strong>Privacy Policy v${escape_legal_html(privacy_ver)}</strong> are now active.` +
          (terms_sum ? `<br><span class="whisper_note">Terms update: ${escape_legal_html(terms_sum)}</span>` : '') +
          (privacy_sum ? `<br><span class="whisper_note">Privacy update: ${escape_legal_html(privacy_sum)}</span>` : '');
      }
      const terms_cb = document.getElementById('reaccept_terms_checkbox') as HTMLInputElement | null;
      const privacy_cb = document.getElementById('reaccept_privacy_checkbox') as HTMLInputElement | null;
      if (overlay.hidden) {
        if (terms_cb) terms_cb.checked = false;
        if (privacy_cb) privacy_cb.checked = false;
      }
      overlay.hidden = false;
    } else {
      overlay.hidden = true;
    }
  }

  // 2. Settings -> Legal Consent & Agreement History center
  const consent_center = document.getElementById('settings_legal_consent_center');
  if (!consent_center || !snapshot) {
    return;
  }

  const latest = snapshot.latest_agreement;
  const agreement_html = latest
    ? `<p class="settings_row_hint">Latest accepted: <strong>Terms v${escape_legal_html(latest.terms_version)}</strong> &amp; <strong>Privacy v${escape_legal_html(latest.privacy_version)}</strong> on ${escape_legal_html(latest.accepted_at)} PHT (${escape_legal_html(latest.acceptance_method)}).</p>`
    : `<p class="settings_row_hint">No recorded Terms/Privacy acceptance yet. Please review and accept the latest versions.</p>`;

  const consents_html = snapshot.active_consents
    .map((consent) => {
      const status_badge = consent.is_granted
        ? '<span class="status_badge is_accent">Granted</span>'
        : `<span class="status_badge">${escape_legal_html(consent.consent_status)}</span>`;
      const timestamp_line = consent.withdrawn_at
        ? `Withdrawn: ${escape_legal_html(consent.withdrawn_at)} PHT`
        : consent.recorded_at
        ? `Recorded: ${escape_legal_html(consent.recorded_at)} PHT (Policy v${escape_legal_html(consent.policy_version)})`
        : 'Not enabled';
      return `
        <div class="settings_inset_row" style="align-items:flex-start;gap:12px;">
          <div class="settings_row_copy">
            <div class="inline_group wrap_group">
              <strong class="settings_row_label">${escape_legal_html(consent.label)}</strong>
              ${status_badge}
            </div>
            <p class="settings_row_hint">${escape_legal_html(consent.purpose)}</p>
            <p class="whisper_note">${escape_legal_html(consent.lawful_basis)} · ${timestamp_line}</p>
          </div>
          <button type="button" class="secondary_outline_button compact_pill_button"
            data-optional-consent-toggle="${escape_legal_html(consent.consent_type)}"
            data-next-granted="${consent.is_granted ? '0' : '1'}">
            ${consent.is_granted ? 'Withdraw' : 'Grant'}
          </button>
        </div>
      `;
    })
    .join('');

  consent_center.innerHTML = `
    <div class="settings_inset_list settings_padded_form">
      <div class="settings_row_copy">
        <strong class="settings_row_label">Your Recorded Agreements &amp; Optional Consents</strong>
        ${agreement_html}
      </div>
      ${consents_html}
      <div class="inline_group wrap_group" style="margin-top:8px;">
        <a href="/terms" target="_blank" rel="noopener" class="inline_legal_link">Full Terms (/terms)</a>
        <a href="/privacy" target="_blank" rel="noopener" class="inline_legal_link">Privacy Policy (/privacy)</a>
        <a href="/cookie-policy" target="_blank" rel="noopener" class="inline_legal_link">Cookie Policy</a>
        <a href="/delete-account.html" target="_blank" rel="noopener" class="inline_legal_link">Delete Account &amp; Data</a>
      </div>
    </div>
  `;
}
