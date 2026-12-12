import{a as p,g as y,h as v}from"./chunk-BD3SOZFI.js";var b=!1,m=null,l=null;function t(a){return a.replace(/&/g,"&amp;").replace(/</g,"&lt;").replace(/>/g,"&gt;").replace(/"/g,"&quot;").replace(/'/g,"&#39;")}p(t,"escape_legal_html");function w(){if(b)return;b=!0;let a=document.getElementById("legal_reacceptance_form");a&&a.addEventListener("submit",async c=>{c.preventDefault();let n=document.getElementById("reaccept_terms_checkbox"),_=document.getElementById("reaccept_privacy_checkbox"),s=document.getElementById("legal_reacceptance_error"),e=document.getElementById("legal_reacceptance_submit_btn");if(!n?.checked||!_?.checked){s&&(s.textContent="Check both the Terms acceptance and Privacy Policy acknowledgment boxes to continue.",s.hidden=!1);return}s&&(s.hidden=!0),e&&(e.disabled=!0);try{await y({terms_accepted:!0,privacy_acknowledged:!0,terms_version_id:m?.published_terms?.id,privacy_version_id:m?.published_privacy?.id});let r=document.getElementById("legal_reacceptance_overlay");r&&(r.hidden=!0),l?.show_toast("Updated Terms and Privacy Policy accepted."),await l?.refresh_app_state()}catch(r){let i=r instanceof Error?r.message:"Could not save your agreement.";s&&(s.textContent=i,s.hidden=!1),l?.show_toast(i,!0)}finally{e&&(e.disabled=!1)}});let d=document.getElementById("legal_reacceptance_logout_btn");d&&d.addEventListener("click",async()=>{let c=document.getElementById("legal_reacceptance_overlay");c&&(c.hidden=!0),await l?.sign_out_user()});let o=document.getElementById("settings_legal_consent_center");o&&o.addEventListener("click",async c=>{let n=c.target.closest("[data-optional-consent-toggle]");if(!n)return;let _=n.dataset.optionalConsentToggle??"",s=n.dataset.nextGranted==="1";n.disabled=!0;try{await v(_,s),l?.show_toast(s?"Optional consent granted.":"Optional consent withdrawn."),await l?.refresh_app_state()}catch(e){l?.show_toast(e instanceof Error?e.message:"Could not update consent.",!0)}finally{n.disabled=!1}})}p(w,"bind_legal_ui_events_once");function k(a,d){m=a,l=d,w();let o=document.getElementById("legal_reacceptance_overlay");if(o)if(a?.requires_reacceptance){let e=document.getElementById("legal_reacceptance_summary");if(e){let h=a.published_terms?.version??"1.0.0",f=a.published_privacy?.version??"1.0.0",g=a.published_terms?.summary_of_changes??"",u=a.published_privacy?.summary_of_changes??"";e.innerHTML=`<strong>Terms v${t(h)}</strong> &amp; <strong>Privacy Policy v${t(f)}</strong> are now active.`+(g?`<br><span class="whisper_note">Terms update: ${t(g)}</span>`:"")+(u?`<br><span class="whisper_note">Privacy update: ${t(u)}</span>`:"")}let r=document.getElementById("reaccept_terms_checkbox"),i=document.getElementById("reaccept_privacy_checkbox");o.hidden&&(r&&(r.checked=!1),i&&(i.checked=!1)),o.hidden=!1}else o.hidden=!0;let c=document.getElementById("settings_legal_consent_center");if(!c||!a)return;let n=a.latest_agreement,_=n?`<p class="settings_row_hint">Latest accepted: <strong>Terms v${t(n.terms_version)}</strong> &amp; <strong>Privacy v${t(n.privacy_version)}</strong> on ${t(n.accepted_at)} PHT (${t(n.acceptance_method)}).</p>`:'<p class="settings_row_hint">No recorded Terms/Privacy acceptance yet. Please review and accept the latest versions.</p>',s=a.active_consents.map(e=>{let r=e.is_granted?'<span class="status_badge is_accent">Granted</span>':`<span class="status_badge">${t(e.consent_status)}</span>`,i=e.withdrawn_at?`Withdrawn: ${t(e.withdrawn_at)} PHT`:e.recorded_at?`Recorded: ${t(e.recorded_at)} PHT (Policy v${t(e.policy_version)})`:"Not enabled";return`
        <div class="settings_inset_row" style="align-items:flex-start;gap:12px;">
          <div class="settings_row_copy">
            <div class="inline_group wrap_group">
              <strong class="settings_row_label">${t(e.label)}</strong>
              ${r}
            </div>
            <p class="settings_row_hint">${t(e.purpose)}</p>
            <p class="whisper_note">${t(e.lawful_basis)} \xB7 ${i}</p>
          </div>
          <button type="button" class="secondary_outline_button compact_pill_button"
            data-optional-consent-toggle="${t(e.consent_type)}"
            data-next-granted="${e.is_granted?"0":"1"}">
            ${e.is_granted?"Withdraw":"Grant"}
          </button>
        </div>
      `}).join("");c.innerHTML=`
    <div class="settings_inset_list settings_padded_form">
      <div class="settings_row_copy">
        <strong class="settings_row_label">Your Recorded Agreements &amp; Optional Consents</strong>
        ${_}
      </div>
      ${s}
      <div class="inline_group wrap_group" style="margin-top:8px;">
        <a href="/terms" target="_blank" rel="noopener" class="inline_legal_link">Full Terms (/terms)</a>
        <a href="/privacy" target="_blank" rel="noopener" class="inline_legal_link">Privacy Policy (/privacy)</a>
        <a href="/cookie-policy" target="_blank" rel="noopener" class="inline_legal_link">Cookie Policy</a>
        <a href="/delete-account.html" target="_blank" rel="noopener" class="inline_legal_link">Delete Account &amp; Data</a>
      </div>
    </div>
  `}p(k,"render_and_sync_legal_compliance_ui");export{k as render_and_sync_legal_compliance_ui};
