import{d as R,e as j}from"./chunk-3GVORHBV.js";import{a as b,r as f,s as D}from"./chunk-BD3SOZFI.js";var z={overview:{title:"Overview",subtitle:"Live site statistics, 7-day request activity, system health, and safety switches."},reports:{title:"Reports & queue",subtitle:"Review disputed clips, guard safety aborts, GCash top-ups, spot proposals, and load payouts."},logs:{title:"Error & event logs",subtitle:"Real-time API errors, access warnings, and admin audit events captured from SQLite."},users:{title:"Users, spots & AI zones",subtitle:"Inspect member accounts, outdoor spot health, and Gemini + Mapbox restricted zones."},legal:{title:"Legal versions & user consents",subtitle:"Publish versioned Terms/Privacy updates, inspect acceptance counts, and audit immutable records."}};function n(o){return o.replace(/&/g,"&amp;").replace(/</g,"&lt;").replace(/>/g,"&gt;").replace(/"/g,"&quot;").replace(/'/g,"&#39;")}b(n,"escape_admin_html");function s(o){let w=document.getElementById(o);if(!w)throw new Error(`Missing admin dashboard element: ${o}`);return w}b(s,"get_required_element");function J(o){let w=s("admin_dashboard_backdrop"),I=s("open_admin_dashboard_nav_button"),U=s("open_admin_dashboard_panel_button"),P=s("close_admin_dashboard_button"),K=s("admin_dash_back_to_map_button"),T=s("admin_dash_refresh_button"),E=null,L="overview",M="all",A="",B="",H=!1;function S(t){L=z[t]?t:"overview";let e=z[L];s("admin_dash_stage_title").textContent=e.title,s("admin_dash_stage_subtitle").textContent=e.subtitle,document.querySelectorAll("[data-admin-dash-nav]").forEach(_=>{let p=_.dataset.adminDashNav===L;_.classList.toggle("is_active",p),p?_.setAttribute("aria-current","page"):_.removeAttribute("aria-current")}),document.querySelectorAll("[data-admin-dash-pane]").forEach(_=>{_.hidden=_.dataset.adminDashPane!==L})}b(S,"switch_dashboard_section");function G(t){let e=t.overview_metrics,_=e.disputed_requests+e.pending_topup_count+e.pending_spot_suggestion_count+e.pending_load_redemption_count+(e.pending_beta_access_request_count??0),p=s("admin_dash_reports_badge");p.textContent=String(_),p.hidden=_===0;let h=e.error_logs_24h+e.warning_logs_24h,r=s("admin_dash_logs_badge");r.textContent=String(h),r.hidden=h===0,s("admin_dash_updated_at").textContent=`Updated ${t.generated_at} PHT`;let c=s("admin_dash_kpi_grid");c.innerHTML=`
      <div class="admin_kpi_card">
        <span class="admin_kpi_label">Total accounts</span>
        <strong class="admin_kpi_value">${e.total_users}</strong>
        <span class="admin_kpi_sub">${e.active_scouts_on_duty} scouts on duty \xB7 ${e.suspended_users} suspended</span>
      </div>
      <div class="admin_kpi_card">
        <span class="admin_kpi_label">Street check requests</span>
        <strong class="admin_kpi_value">${e.total_requests}</strong>
        <span class="admin_kpi_sub">${e.approval_rate_percent}% approval \xB7 ${e.open_requests} open now</span>
      </div>
      <div class="admin_kpi_card">
        <span class="admin_kpi_label">Approved top-up revenue</span>
        <strong class="admin_kpi_value">&#8369;${e.approved_topup_php_revenue.toLocaleString()}</strong>
        <span class="admin_kpi_sub">${e.total_passes_in_circulation} passes \xB7 ${e.available_voucher_count} eGCs ready</span>
      </div>
      <div class="admin_kpi_card">
        <span class="admin_kpi_label">Errors &amp; warnings (24h)</span>
        <strong class="admin_kpi_value">${e.error_logs_24h} / ${e.warning_logs_24h}</strong>
        <span class="admin_kpi_sub">${e.ai_restricted_zone_count+e.ai_private_zone_count} AI zones \xB7 DB ${e.sqlite_file_size_kb} KB</span>
      </div>
    `;let i=s("admin_dash_daily_chart"),v=Math.max(1,...t.daily_request_series.map(l=>l.total_count));i.innerHTML=t.daily_request_series.map(l=>{let y=l.total_count>0?Math.max(12,Math.round(l.total_count/v*100)):4,x=l.total_count>0?Math.round(l.approved_count/l.total_count*100):0;return`
          <div class="admin_bar_column" title="${n(l.iso_date)}: ${l.total_count} total, ${l.approved_count} approved, ${l.flagged_count} flagged">
            <span class="admin_bar_count">${l.total_count}</span>
            <div class="admin_bar_track">
              <div class="admin_bar_fill ${l.total_count===0?"is_empty":""}" style="height: ${y}%">
                <div class="admin_bar_approved_slice" style="height: ${x}%"></div>
              </div>
            </div>
            <span class="admin_bar_day">${n(l.date_label)}</span>
          </div>
        `}).join("");let a=s("admin_dash_tag_breakdown"),d=Math.max(1,...t.request_tag_breakdown.map(l=>l.count));a.innerHTML=t.request_tag_breakdown.map(l=>{let y=l.count>0?Math.max(8,Math.round(l.count/d*100)):0;return`
          <div class="admin_tag_meter_row">
            <div class="row_between">
              <span class="admin_meter_label">${n(l.tag_label)}</span>
              <strong class="admin_meter_count">${l.count}</strong>
            </div>
            <div class="admin_meter_track">
              <div class="admin_meter_fill" style="width: ${y}%"></div>
            </div>
          </div>
        `}).join("");let u=t.safety_status;s("admin_dash_typhoon_toggle_btn").textContent=u.is_typhoon_pause_enabled?"Resume service":"Pause for typhoon",s("admin_dash_typhoon_state_pill").textContent=u.is_typhoon_pause_enabled?"Paused":"Live",s("admin_dash_typhoon_state_pill").className=u.is_typhoon_pause_enabled?"status_badge is_warning":"status_badge is_accent",s("admin_dash_curfew_start").value=String(u.curfew_start_hour),s("admin_dash_curfew_end").value=String(u.curfew_end_hour),s("admin_dash_curfew_state_pill").textContent=u.is_curfew_active?"Curfew active":"Open hours",s("admin_dash_health_summary").innerHTML=`
      <div class="admin_health_pill"><span>Approved clips</span><strong>${e.approved_requests}</strong></div>
      <div class="admin_health_pill"><span>Disputed clips</span><strong>${e.disputed_requests}</strong></div>
      <div class="admin_health_pill"><span>Unsafe aborts</span><strong>${e.unsafe_cancelled_requests}</strong></div>
      <div class="admin_health_pill"><span>Active spots</span><strong>${e.active_poi_count}</strong></div>
      <div class="admin_health_pill"><span>Scout points</span><strong>${e.total_reward_points_in_circulation}</strong></div>
      <div class="admin_health_pill"><span>AI restricted</span><strong>${e.ai_restricted_zone_count+e.ai_private_zone_count}</strong></div>
    `;let m=t.beta_apk_config;if(m){s("admin_dash_invite_only_checkbox").checked=m.is_invite_only_beta_enabled,s("admin_dash_apk_url_input").value=m.apk_download_url,s("admin_dash_apk_version_input").value=m.apk_version_label,s("admin_dash_beta_email_input").value=m.beta_contact_email,s("admin_dash_apk_sha256_input").value=m.apk_sha256_checksum;let l=s("admin_dash_beta_apk_source_pill"),y=s("admin_dash_local_apk_note");m.local_apk_exists?(l.textContent=`Private APK ready (${m.local_apk_size_mb} MB)`,l.className="status_badge is_accent",y.textContent=`Serving private Railway file (${m.local_apk_size_mb} MB) from /app/private_storage/beta_apk/pacheck-ph-beta.apk`):m.apk_download_url!==""?(l.textContent=`HTTPS URL ready (${m.apk_version_label})`,l.className="status_badge is_accent",y.textContent="Gated downloads redirect approved testers to your configured HTTPS APK URL."):(l.textContent="APK not configured yet",l.className="status_badge is_warning",y.textContent="Paste a signed release HTTPS URL above or upload pacheck-ph-beta.apk into /app/private_storage/beta_apk/.")}}b(G,"render_overview_pane");function O(t){let e=t.reports_and_queues,_=e.beta_access_requests??[],p=s("admin_dash_beta_access_list");p.innerHTML=_.length===0?'<p class="admin_empty_state">No beta access or Android APK requests yet.</p>':_.map(a=>{let d=a.request_status==="approved"?"status_badge is_accent":a.request_status==="pending"?"status_badge is_warning":"status_badge",u=a.request_status==="pending"?`
                    <button type="button" class="primary_accent_button compact_pill_button" data-dash-beta-req-id="${a.request_id}" data-dash-beta-decision="approve">Approve &amp; generate APK link</button>
                    <button type="button" class="secondary_outline_button compact_pill_button" data-dash-beta-req-id="${a.request_id}" data-dash-beta-decision="reject">Reject</button>
                  `:a.request_status==="approved"?`
                    <button type="button" class="accent_outline_button compact_pill_button" data-dash-beta-req-id="${a.request_id}" data-dash-beta-decision="regenerate_apk_link">New APK link</button>
                    <button type="button" class="secondary_outline_button compact_pill_button" data-dash-beta-req-id="${a.request_id}" data-dash-beta-decision="revoke">Revoke</button>
                  `:`
                    <button type="button" class="secondary_outline_button compact_pill_button" data-dash-beta-req-id="${a.request_id}" data-dash-beta-decision="approve">Approve now</button>
                  `;return`
                <div class="admin_report_row">
                  <div class="admin_report_copy">
                    <div class="inline_group wrap_group">
                      <strong class="row_title">${n(a.requester_name)}</strong>
                      <span class="whisper_note">${n(a.mobile_number)}</span>
                      <span class="${d}">${n(a.request_status)}</span>
                    </div>
                    <p class="whisper_note">
                      ${n(a.email_address)} \xB7 Requested ${n(a.created_at)}${a.apk_download_count>0?` \xB7 ${a.apk_download_count} APK download(s)`:""}
                    </p>
                    ${a.request_note?`<p class="whisper_note">Note: ${n(a.request_note)}</p>`:""}
                  </div>
                  <div class="inline_group wrap_group">
                    ${u}
                  </div>
                </div>
              `}).join("");let h=s("admin_dash_disputes_list");h.innerHTML=e.disputed_clips.length===0?'<p class="admin_empty_state">No open clip disputes right now.</p>':e.disputed_clips.map(a=>`
                <div class="admin_report_row">
                  <div class="admin_report_copy">
                    <div class="inline_group wrap_group">
                      <strong class="row_title">${n(a.location_name)}</strong>
                      <span class="status_badge">${n(a.dispute_reason??"reported")}</span>
                    </div>
                    <p class="whisper_note">
                      Requester: ${n(a.requester_name)} \xB7 Scout: ${n(a.scout_name??"Unknown")} \xB7 ${n(a.submitted_at??"")}
                    </p>
                  </div>
                  <div class="inline_group wrap_group">
                    <button type="button" class="secondary_outline_button" data-dash-dispute-id="${a.recon_request_id}" data-dash-resolution="uphold_scout">Uphold scout</button>
                    <button type="button" class="accent_outline_button" data-dash-dispute-id="${a.recon_request_id}" data-dash-resolution="refund_requester">Refund pass</button>
                  </div>
                </div>
              `).join("");let r=s("admin_dash_unsafe_list");r.innerHTML=e.unsafe_cancelled_reports.length===0?'<p class="admin_empty_state">No guard-blocked or unsafe safety aborts recorded.</p>':e.unsafe_cancelled_reports.map(a=>`
                <div class="admin_report_row">
                  <div class="admin_report_copy">
                    <strong class="row_title">${n(a.location_name)} (${n(a.district_label)})</strong>
                    <p class="whisper_note">
                      Scout: ${n(a.scout_name??"Unknown")} \xB7 Tag: ${n(a.recon_tag)} \xB7 ${n(a.resolved_at??a.created_at)}
                    </p>
                  </div>
                  <span class="status_badge">Guard / safety abort</span>
                </div>
              `).join("");let c=s("admin_dash_topups_list");c.innerHTML=e.pending_pass_topups.length===0?'<p class="admin_empty_state">No pending GCash pass top-ups.</p>':e.pending_pass_topups.map(a=>`
                <div class="admin_report_row">
                  <div class="admin_report_copy">
                    <strong class="row_title">${n(a.requester_name)} (${n(a.mobile_number)})</strong>
                    <p class="whisper_note">${n(a.bundle_label)} \xB7 &#8369;${a.amount_php} \xB7 Ref: ${n(a.gcash_reference_number)}</p>
                  </div>
                  <div class="inline_group">
                    <button type="button" class="primary_accent_button compact_pill_button" data-dash-topup-id="${a.topup_id}" data-dash-decision="approve">Approve</button>
                    <button type="button" class="secondary_outline_button" data-dash-topup-id="${a.topup_id}" data-dash-decision="reject">Reject</button>
                  </div>
                </div>
              `).join("");let i=s("admin_dash_suggestions_list");i.innerHTML=e.pending_spot_suggestions.length===0?'<p class="admin_empty_state">No pending outdoor spot suggestions.</p>':e.pending_spot_suggestions.map(a=>`
                <div class="admin_report_row">
                  <div class="admin_report_copy">
                    <strong class="row_title">${n(a.location_name)} (${n(a.district_label)})</strong>
                    <p class="whisper_note">By ${n(a.submitted_by_name)} \xB7 ${n(a.exterior_vantage_note)}</p>
                  </div>
                  <div class="inline_group">
                    <button type="button" class="primary_accent_button compact_pill_button" data-dash-suggestion-id="${a.suggestion_id}" data-dash-decision="approve">Approve</button>
                    <button type="button" class="secondary_outline_button" data-dash-suggestion-id="${a.suggestion_id}" data-dash-decision="reject">Reject</button>
                  </div>
                </div>
              `).join("");let v=s("admin_dash_loads_list");v.innerHTML=e.pending_load_redemptions.length===0?'<p class="admin_empty_state">No pending prepaid load payouts.</p>':e.pending_load_redemptions.map(a=>`
                <div class="admin_report_row">
                  <div class="admin_report_copy">
                    <strong class="row_title">${n(a.reward_label)} &rarr; ${n(a.recipient_mobile_number)}</strong>
                    <p class="whisper_note">Scout: ${n(a.scout_name)} \xB7 ${a.point_cost} pts \xB7 ${n(a.created_at)}</p>
                  </div>
                  <div class="inline_group">
                    <input type="text" class="clean_text_input admin_load_ref_input" id="dash_load_ref_${a.redemption_id}" placeholder="Telco ref #">
                    <button type="button" class="primary_accent_button compact_pill_button" data-dash-fulfill-load-id="${a.redemption_id}">Mark sent</button>
                  </div>
                </div>
              `).join("")}b(O,"render_reports_pane");function k(){let t=s("admin_dash_logs_table_body"),e=s("admin_dash_logs_count_label"),_=E?.recent_system_logs??[],p=A.trim().toLowerCase(),h=_.filter(r=>M!=="all"&&r.severity!==M?!1:p!==""?`${r.source_component} ${r.event_summary} ${r.detail_context??""} ${r.actor_credential??""} ${r.client_ip_address??""}`.toLowerCase().includes(p):!0);if(e.textContent=`${h.length} of ${_.length} entries`,h.length===0){t.innerHTML='<p class="admin_empty_state">No system logs match the active filter.</p>';return}t.innerHTML=h.map(r=>{let c=r.severity==="error"?"is_sev_error":r.severity==="warning"?"is_sev_warning":"is_sev_info",i=r.actor_credential?`${r.actor_display_name??"User"} (${r.actor_credential})`:r.client_ip_address??"System";return`
          <div class="admin_log_row">
            <div class="admin_log_meta">
              <span class="admin_sev_pill ${c}">${n(r.severity)}</span>
              <code class="admin_log_source">${n(r.source_component)}</code>
              <span class="admin_log_time">${n(r.created_at)}</span>
            </div>
            <div class="admin_log_message">${n(r.event_summary)}</div>
            <div class="admin_log_footer">
              <span>${n(r.detail_context??"No extra detail")}</span>
              <span>Actor: ${n(i)}</span>
            </div>
          </div>
        `}).join("")}b(k,"render_logs_pane");function N(){let t=E;if(!t)return;let e=o.get_current_user_id(),_=B.trim().toLowerCase(),p=t.users_directory.filter(i=>_===""?!0:`${i.display_name} ${i.mobile_number}`.toLowerCase().includes(_)),h=s("admin_dash_users_tbody");h.innerHTML=p.length===0?'<tr><td colspan="6" class="admin_empty_cell">No matching accounts found.</td></tr>':p.map(i=>{let v=e!==null&&i.user_id===e,a=Number(i.is_account_suspended)===1,d=Number(i.is_admin)===1?'<span class="status_badge is_accent">Admin</span>':"",u=a?'<span class="admin_sev_pill is_sev_error">Suspended</span>':Number(i.is_scout_on_duty)===1?'<span class="status_badge is_accent">On duty</span>':'<span class="status_badge">Active</span>',m=v?'<span class="whisper_note">Current admin</span>':`<button type="button" class="secondary_outline_button admin_compact_btn" data-dash-suspend-user-id="${i.user_id}" data-dash-next-suspended="${a?"0":"1"}">${a?"Restore":"Suspend"}</button>`;return`
                <tr>
                  <td>
                    <div class="admin_table_primary">${n(i.display_name)} ${d}</div>
                    <div class="whisper_note">${n(i.mobile_number)}</div>
                  </td>
                  <td>${u}</td>
                  <td class="admin_num_cell">
                    <div class="admin_inline_pass_control">
                      <input type="number" class="clean_text_input admin_pass_number_input" id="dash_user_pass_input_${i.user_id}" min="0" max="10000" step="1" value="${i.check_pass_balance}" aria-label="Check passes for ${n(i.display_name)}">
                      <button type="button" class="secondary_outline_button admin_compact_btn" data-dash-set-passes-user-id="${i.user_id}">Set</button>
                    </div>
                  </td>
                  <td class="admin_num_cell">${i.earned_reward_points}</td>
                  <td class="admin_num_cell">${i.total_approved_clips} / ${i.dispute_count_last_30_days}</td>
                  <td class="admin_action_cell">${m}</td>
                </tr>
              `}).join("");let r=s("admin_dash_spots_tbody");r.innerHTML=t.points_of_interest_directory.map(i=>{let v=Number(i.is_active)===1;return`
          <tr>
            <td>
              <div class="admin_table_primary">${n(i.location_name)}</div>
              <div class="whisper_note">${n(i.district_label)}</div>
            </td>
            <td class="admin_num_cell">${i.guard_cancellation_count}</td>
            <td>${v?'<span class="status_badge is_accent">Active</span>':'<span class="status_badge">Paused</span>'}</td>
            <td class="admin_action_cell">
              <button type="button" class="secondary_outline_button admin_compact_btn" data-dash-toggle-spot-id="${i.point_of_interest_id}" data-dash-next-active="${v?"0":"1"}">
                ${v?"Pause":"Enable"}
              </button>
            </td>
          </tr>
        `}).join("");let c=s("admin_dash_ai_zones_tbody");c.innerHTML=t.ai_restricted_zones.length===0?'<tr><td colspan="4" class="admin_empty_cell">No cached Gemini + Mapbox zone verdicts yet.</td></tr>':t.ai_restricted_zones.map(i=>{let v=i.zone_kind==="restricted"?"is_sev_error":i.zone_kind==="private"?"is_sev_warning":"is_sev_info";return`
                <tr>
                  <td>
                    <div class="admin_table_primary">${n(i.zone_label)}</div>
                    <div class="whisper_note">${n(i.district_label)}</div>
                  </td>
                  <td><span class="admin_sev_pill ${v}">${n(i.zone_kind)}</span></td>
                  <td class="admin_reason_cell">${n(i.reason_text)}</td>
                  <td class="whisper_note">${n(i.cached_at)}</td>
                </tr>
              `}).join("")}b(N,"render_users_and_data_pane");function F(t){let e=t.legal_compliance_overview,_=document.getElementById("admin_dash_legal_kpi_grid"),p=document.getElementById("admin_dash_legal_versions_list"),h=document.getElementById("admin_dash_legal_agreements_tbody");if(!e||!_||!p||!h)return;_.innerHTML=`
      <div class="admin_kpi_card">
        <span class="quiet_label">Active Versions</span>
        <strong class="admin_kpi_value">T v${n(e.published_terms_version)}</strong>
        <span class="admin_kpi_sub">Privacy v${n(e.published_privacy_version)}</span>
      </div>
      <div class="admin_kpi_card is_highlight">
        <span class="quiet_label">Accepted Latest</span>
        <strong class="admin_kpi_value">${e.users_accepted_latest_count}</strong>
        <span class="admin_kpi_sub">of ${e.total_active_regular_users} active users</span>
      </div>
      <div class="admin_kpi_card">
        <span class="quiet_label">Pending Re-Accept</span>
        <strong class="admin_kpi_value">${e.users_pending_reacceptance_count}</strong>
        <span class="admin_kpi_sub">prompted on next visit</span>
      </div>
      <div class="admin_kpi_card">
        <span class="quiet_label">Heat Consent Granted</span>
        <strong class="admin_kpi_value">${e.users_granted_heat_consent_count}</strong>
        <span class="admin_kpi_sub">optional area presence</span>
      </div>
    `;let r=[...e.terms_versions.map(c=>({...c,doc_label:"Terms & Conditions",route:"/terms"})),...e.privacy_versions.map(c=>({...c,doc_label:"Privacy Policy",route:"/privacy"}))];p.innerHTML=r.map(c=>{let i=c.status==="published"?"is_accent":"";return`
          <div class="admin_queue_row">
            <div class="admin_queue_row_copy">
              <div class="inline_group wrap_group">
                <strong class="row_title">${n(c.doc_label)} v${n(c.version)}</strong>
                <span class="status_badge ${i}">${n(c.status??"published")}</span>
              </div>
              <p class="whisper_note">${n(c.summary_of_changes??"")}</p>
              <span class="whisper_note">Effective ${n(c.effective_at)} PHT</span>
            </div>
            <a href="${n(c.route)}" target="_blank" rel="noopener" class="secondary_outline_button admin_compact_btn">View</a>
          </div>
        `}).join(""),h.innerHTML=e.recent_agreements.length?e.recent_agreements.map(c=>`
              <tr>
                <td><strong>${n(c.display_name)}</strong> <span class="whisper_note">#${c.user_id}</span></td>
                <td>v${n(c.terms_version)}</td>
                <td>v${n(c.privacy_version)}</td>
                <td>${n(c.acceptance_method)} (${n(c.client_platform)})</td>
                <td>${n(c.accepted_at)}</td>
              </tr>
            `).join(""):'<tr><td colspan="5" class="whisper_note">No user agreement records yet.</td></tr>'}b(F,"render_legal_pane");async function g(){if(!H){H=!0,T.disabled=!0;try{let t=await D();E=t,G(t),O(t),k(),N(),F(t)}catch(t){o.show_toast(t instanceof Error?t.message:"Could not load admin dashboard telemetry.",!0)}finally{H=!1,T.disabled=!1}}}b(g,"load_and_render_dashboard_data");async function q(t="overview"){S(t),w.hidden=!1,document.body.classList.add("has_open_modal");let e=s("admin_dashboard_shell");R(e,P),await g()}b(q,"open_dashboard");function $(){w.hidden=!0,document.body.classList.remove("has_open_modal"),j()}b($,"close_dashboard"),I.addEventListener("click",()=>void q("overview")),U.addEventListener("click",()=>void q("overview")),P.addEventListener("click",$),K.addEventListener("click",$),T.addEventListener("click",()=>void g()),w.addEventListener("click",t=>{t.target===t.currentTarget&&$()}),document.querySelectorAll("[data-admin-dash-nav]").forEach(t=>{t.addEventListener("click",()=>{S(t.dataset.adminDashNav??"overview")})});let C=document.getElementById("admin_dash_publish_legal_form");return C&&C.addEventListener("submit",async t=>{t.preventDefault();let e=document.getElementById("admin_legal_publish_btn"),_=document.getElementById("admin_legal_doc_type_select").value,p=document.getElementById("admin_legal_version_input").value.trim(),h=document.getElementById("admin_legal_title_input").value.trim(),r=document.getElementById("admin_legal_summary_input").value.trim(),c=document.getElementById("admin_legal_content_textarea").value.trim(),i=document.getElementById("admin_legal_requires_reaccept_checkbox").checked;e&&(e.disabled=!0);try{await f({action:"publish_legal_document_version",document_type:_,version:p,title:h,summary_of_changes:r,content_text:c,requires_reacceptance:i}),C.reset(),o.show_toast(`Published ${_} v${p}`),await Promise.all([g(),o.refresh_main_app_state()])}catch(v){o.show_toast(v instanceof Error?v.message:"Could not publish legal version.",!0)}finally{e&&(e.disabled=!1)}}),document.querySelectorAll("[data-dash-log-filter]").forEach(t=>{t.addEventListener("click",()=>{let e=t.dataset.dashLogFilter??"all";M=e,document.querySelectorAll("[data-dash-log-filter]").forEach(_=>{_.classList.toggle("is_active",_.dataset.dashLogFilter===e)}),k()})}),s("admin_dash_log_search_input").addEventListener("input",t=>{A=t.currentTarget.value,k()}),s("admin_dash_user_search_input").addEventListener("input",t=>{B=t.currentTarget.value,N()}),s("admin_dash_toggle_create_password_btn").addEventListener("click",()=>{let t=s("admin_dash_create_password_input"),e=s("admin_dash_toggle_create_password_btn"),_=t.type==="password";t.type=_?"text":"password",e.textContent=_?"Hide":"Show"}),s("admin_dash_create_user_form").addEventListener("submit",async t=>{t.preventDefault();let e=s("admin_dash_create_username_input"),_=s("admin_dash_create_password_input"),p=s("admin_dash_create_display_name_input"),h=s("admin_dash_create_pass_count_input"),r=s("admin_dash_create_user_submit_btn"),c=e.value.trim(),i=_.value,v=p.value.trim(),a=Number(h.value);if(!Number.isInteger(a)||a<0||a>1e4){o.show_toast("Enter a whole number of Check Passes between 0 and 10000.",!0);return}r.disabled=!0;try{let d=await f({action:"create_user_account",username:c,password:i,display_name:v,check_pass_balance:a}),u=typeof d.username=="string"?d.username:c;e.value="",_.value="",_.type="password",s("admin_dash_toggle_create_password_btn").textContent="Show",p.value="",h.value="3",o.show_toast(`User "${u}" created with ${a} passes`),await Promise.all([g(),o.refresh_main_app_state()])}catch(d){o.show_toast(d instanceof Error?d.message:"Could not create user account.",!0)}finally{r.disabled=!1}}),s("admin_dash_typhoon_toggle_btn").addEventListener("click",async()=>{let t=E?.safety_status.is_typhoon_pause_enabled??!1;try{await f({action:"set_typhoon_pause",is_typhoon_pause_enabled:!t}),o.show_toast(t?"Service resumed":"Typhoon pause enabled"),await Promise.all([g(),o.refresh_main_app_state()])}catch(e){o.show_toast(e instanceof Error?e.message:"Could not update weather pause.",!0)}}),s("admin_dash_save_curfew_btn").addEventListener("click",async()=>{try{await f({action:"set_curfew_hours",curfew_start_hour:Number(s("admin_dash_curfew_start").value),curfew_end_hour:Number(s("admin_dash_curfew_end").value)}),o.show_toast("Curfew hours updated"),await Promise.all([g(),o.refresh_main_app_state()])}catch(t){o.show_toast(t instanceof Error?t.message:"Could not update curfew hours.",!0)}}),s("admin_dash_save_beta_settings_btn").addEventListener("click",async()=>{try{await f({action:"save_beta_access_and_apk_settings",is_invite_only_beta_enabled:s("admin_dash_invite_only_checkbox").checked,apk_download_url:s("admin_dash_apk_url_input").value.trim(),apk_version_label:s("admin_dash_apk_version_input").value.trim(),beta_contact_email:s("admin_dash_beta_email_input").value.trim(),apk_sha256_checksum:s("admin_dash_apk_sha256_input").value.trim()}),o.show_toast("Closed beta & APK settings saved"),await Promise.all([g(),o.refresh_main_app_state()])}catch(t){o.show_toast(t instanceof Error?t.message:"Could not save beta settings.",!0)}}),s("admin_dash_copy_invite_btn").addEventListener("click",async()=>{let t=s("admin_dash_beta_invite_message");try{await navigator.clipboard.writeText(t.value),o.show_toast("Approval message & APK link copied")}catch{t.select(),o.show_toast("Text selected \u2014 press Ctrl+C to copy")}}),s("admin_dash_clear_logs_btn").addEventListener("click",async()=>{try{await f({action:"clear_system_logs"}),o.show_toast("Historical system logs cleared"),await g()}catch(t){o.show_toast(t instanceof Error?t.message:"Could not clear logs.",!0)}}),w.addEventListener("click",async t=>{let e=t.target,_=e.closest("[data-dash-beta-req-id]");if(_){let d=_.dataset.dashBetaDecision??"";try{let u=await f({action:"review_beta_access_request",request_id:Number(_.dataset.dashBetaReqId),decision:d});if(d==="approve"||d==="regenerate_apk_link"){let m=typeof u.apk_download_path=="string"?u.apk_download_path:"",l=typeof u.requester_name=="string"?u.requester_name:"Tester",y=typeof u.mobile_number=="string"?u.mobile_number:"",x=`${window.location.origin}${m}`,V=[`Hi ${l}! Your PaCheck PH closed-beta access is approved.`,`1) Download Android APK (private 14-day link): ${x}`,`2) Create your account using your approved mobile number (${y}) at ${window.location.origin}`].join(`
`);s("admin_dash_beta_approval_heading").textContent=`Invite ready for ${l} (${y})`,s("admin_dash_beta_invite_message").value=V,s("admin_dash_beta_approval_callout").hidden=!1,o.show_toast("Tester approved \u2014 copy & send their private APK link")}else o.show_toast(d==="reject"?"Beta request rejected":"Beta access revoked");await g()}catch(u){o.show_toast(u instanceof Error?u.message:"Could not update beta access request.",!0)}return}let p=e.closest("[data-dash-dispute-id]");if(p){try{await f({action:"resolve_dispute",recon_request_id:Number(p.dataset.dashDisputeId),resolution:p.dataset.dashResolution}),o.show_toast("Dispute resolved"),await Promise.all([g(),o.refresh_main_app_state()])}catch(d){o.show_toast(d instanceof Error?d.message:"Could not resolve dispute.",!0)}return}let h=e.closest("[data-dash-topup-id]");if(h){try{await f({action:"review_pass_topup",topup_id:Number(h.dataset.dashTopupId),decision:h.dataset.dashDecision}),o.show_toast(h.dataset.dashDecision==="approve"?"GCash top-up approved":"Top-up rejected"),await Promise.all([g(),o.refresh_main_app_state()])}catch(d){o.show_toast(d instanceof Error?d.message:"Could not review top-up.",!0)}return}let r=e.closest("[data-dash-suggestion-id]");if(r){try{await f({action:"review_spot_suggestion",suggestion_id:Number(r.dataset.dashSuggestionId),decision:r.dataset.dashDecision}),o.show_toast(r.dataset.dashDecision==="approve"?"Outdoor spot approved":"Suggestion rejected"),await Promise.all([g(),o.refresh_main_app_state()])}catch(d){o.show_toast(d instanceof Error?d.message:"Could not review spot.",!0)}return}let c=e.closest("[data-dash-fulfill-load-id]");if(c){let d=Number(c.dataset.dashFulfillLoadId),m=document.getElementById(`dash_load_ref_${d}`)?.value.trim()??"";if(!m){o.show_toast("Enter the telco load reference first.",!0);return}try{await f({action:"fulfill_load_redemption",redemption_id:d,external_fulfillment_reference:m}),o.show_toast("Load payout marked fulfilled"),await Promise.all([g(),o.refresh_main_app_state()])}catch(l){o.show_toast(l instanceof Error?l.message:"Could not fulfill load payout.",!0)}return}let i=e.closest("[data-dash-set-passes-user-id]");if(i){let d=Number(i.dataset.dashSetPassesUserId),u=document.getElementById(`dash_user_pass_input_${d}`),m=Number(u?.value??"");if(!Number.isInteger(m)||m<0||m>1e4){o.show_toast("Enter a whole number of Check Passes between 0 and 10000.",!0);return}i.disabled=!0;try{await f({action:"set_user_check_pass_balance",target_user_id:d,check_pass_balance:m}),o.show_toast(`Check Passes updated to ${m}`),await Promise.all([g(),o.refresh_main_app_state()])}catch(l){o.show_toast(l instanceof Error?l.message:"Could not update Check Pass balance.",!0)}finally{i.disabled=!1}return}let v=e.closest("[data-dash-suspend-user-id]");if(v){let d=v.dataset.dashNextSuspended==="1";try{await f({action:"toggle_user_suspension",target_user_id:Number(v.dataset.dashSuspendUserId),is_suspended:d}),o.show_toast(d?"User account suspended":"User account restored"),await g()}catch(u){o.show_toast(u instanceof Error?u.message:"Could not update account status.",!0)}return}let a=e.closest("[data-dash-toggle-spot-id]");if(a){let d=a.dataset.dashNextActive==="1";try{await f({action:"toggle_spot_active",point_of_interest_id:Number(a.dataset.dashToggleSpotId),is_active:d}),o.show_toast(d?"Outdoor spot enabled":"Outdoor spot paused"),await Promise.all([g(),o.refresh_main_app_state()])}catch(u){o.show_toast(u instanceof Error?u.message:"Could not update spot status.",!0)}}}),{open_dashboard:q,close_dashboard:$,is_dashboard_open:b(()=>!w.hidden,"is_dashboard_open"),set_admin_access_visible:b(t=>{I.hidden=!t,!t&&!w.hidden&&$()},"set_admin_access_visible"),refresh_if_open:b(async()=>{w.hidden||await g()},"refresh_if_open")}}b(J,"initialize_admin_dashboard_controller");export{J as initialize_admin_dashboard_controller};
