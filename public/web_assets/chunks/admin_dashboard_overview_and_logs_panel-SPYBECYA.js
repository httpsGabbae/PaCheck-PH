import{A as N,B as R,a as v,o as b,p as B}from"./chunk-WJPZUAWL.js";var j={overview:{title:"Overview",subtitle:"Live site statistics, 7-day request activity, system health, and safety switches."},reports:{title:"Reports & queue",subtitle:"Review disputed clips, guard safety aborts, GCash top-ups, spot proposals, and load payouts."},logs:{title:"Error & event logs",subtitle:"Real-time API errors, access warnings, and admin audit events captured from SQLite."},users:{title:"Users, spots & AI zones",subtitle:"Inspect member accounts, outdoor spot health, and Gemini + Mapbox restricted zones."}};function n(o){return o.replace(/&/g,"&amp;").replace(/</g,"&lt;").replace(/>/g,"&gt;").replace(/"/g,"&quot;").replace(/'/g,"&#39;")}v(n,"escape_admin_html");function s(o){let w=document.getElementById(o);if(!w)throw new Error(`Missing admin dashboard element: ${o}`);return w}v(s,"get_required_element");function Q(o){let w=s("admin_dashboard_backdrop"),A=s("open_admin_dashboard_nav_button"),z=s("open_admin_dashboard_panel_button"),C=s("close_admin_dashboard_button"),U=s("admin_dash_back_to_map_button"),E=s("admin_dash_refresh_button"),L=null,T="overview",M="all",S="",P="",H=!1;function D(e){T=j[e]?e:"overview";let a=j[T];s("admin_dash_stage_title").textContent=a.title,s("admin_dash_stage_subtitle").textContent=a.subtitle,document.querySelectorAll("[data-admin-dash-nav]").forEach(r=>{let p=r.dataset.adminDashNav===T;r.classList.toggle("is_active",p),p?r.setAttribute("aria-current","page"):r.removeAttribute("aria-current")}),document.querySelectorAll("[data-admin-dash-pane]").forEach(r=>{r.hidden=r.dataset.adminDashPane!==T})}v(D,"switch_dashboard_section");function K(e){let a=e.overview_metrics,r=a.disputed_requests+a.pending_topup_count+a.pending_spot_suggestion_count+a.pending_load_redemption_count+(a.pending_beta_access_request_count??0),p=s("admin_dash_reports_badge");p.textContent=String(r),p.hidden=r===0;let u=a.error_logs_24h+a.warning_logs_24h,d=s("admin_dash_logs_badge");d.textContent=String(u),d.hidden=u===0,s("admin_dash_updated_at").textContent=`Updated ${e.generated_at} PHT`;let f=s("admin_dash_kpi_grid");f.innerHTML=`
      <div class="admin_kpi_card">
        <span class="admin_kpi_label">Total accounts</span>
        <strong class="admin_kpi_value">${a.total_users}</strong>
        <span class="admin_kpi_sub">${a.active_scouts_on_duty} scouts on duty \xB7 ${a.suspended_users} suspended</span>
      </div>
      <div class="admin_kpi_card">
        <span class="admin_kpi_label">Street check requests</span>
        <strong class="admin_kpi_value">${a.total_requests}</strong>
        <span class="admin_kpi_sub">${a.approval_rate_percent}% approval \xB7 ${a.open_requests} open now</span>
      </div>
      <div class="admin_kpi_card">
        <span class="admin_kpi_label">Approved top-up revenue</span>
        <strong class="admin_kpi_value">&#8369;${a.approved_topup_php_revenue.toLocaleString()}</strong>
        <span class="admin_kpi_sub">${a.total_passes_in_circulation} passes \xB7 ${a.available_voucher_count} eGCs ready</span>
      </div>
      <div class="admin_kpi_card">
        <span class="admin_kpi_label">Errors &amp; warnings (24h)</span>
        <strong class="admin_kpi_value">${a.error_logs_24h} / ${a.warning_logs_24h}</strong>
        <span class="admin_kpi_sub">${a.ai_restricted_zone_count+a.ai_private_zone_count} AI zones \xB7 DB ${a.sqlite_file_size_kb} KB</span>
      </div>
    `;let i=s("admin_dash_daily_chart"),m=Math.max(1,...e.daily_request_series.map(_=>_.total_count));i.innerHTML=e.daily_request_series.map(_=>{let y=_.total_count>0?Math.max(12,Math.round(_.total_count/m*100)):4,x=_.total_count>0?Math.round(_.approved_count/_.total_count*100):0;return`
          <div class="admin_bar_column" title="${n(_.iso_date)}: ${_.total_count} total, ${_.approved_count} approved, ${_.flagged_count} flagged">
            <span class="admin_bar_count">${_.total_count}</span>
            <div class="admin_bar_track">
              <div class="admin_bar_fill ${_.total_count===0?"is_empty":""}" style="height: ${y}%">
                <div class="admin_bar_approved_slice" style="height: ${x}%"></div>
              </div>
            </div>
            <span class="admin_bar_day">${n(_.date_label)}</span>
          </div>
        `}).join("");let t=s("admin_dash_tag_breakdown"),l=Math.max(1,...e.request_tag_breakdown.map(_=>_.count));t.innerHTML=e.request_tag_breakdown.map(_=>{let y=_.count>0?Math.max(8,Math.round(_.count/l*100)):0;return`
          <div class="admin_tag_meter_row">
            <div class="row_between">
              <span class="admin_meter_label">${n(_.tag_label)}</span>
              <strong class="admin_meter_count">${_.count}</strong>
            </div>
            <div class="admin_meter_track">
              <div class="admin_meter_fill" style="width: ${y}%"></div>
            </div>
          </div>
        `}).join("");let h=e.safety_status;s("admin_dash_typhoon_toggle_btn").textContent=h.is_typhoon_pause_enabled?"Resume service":"Pause for typhoon",s("admin_dash_typhoon_state_pill").textContent=h.is_typhoon_pause_enabled?"Paused":"Live",s("admin_dash_typhoon_state_pill").className=h.is_typhoon_pause_enabled?"status_badge is_warning":"status_badge is_accent",s("admin_dash_curfew_start").value=String(h.curfew_start_hour),s("admin_dash_curfew_end").value=String(h.curfew_end_hour),s("admin_dash_curfew_state_pill").textContent=h.is_curfew_active?"Curfew active":"Open hours",s("admin_dash_health_summary").innerHTML=`
      <div class="admin_health_pill"><span>Approved clips</span><strong>${a.approved_requests}</strong></div>
      <div class="admin_health_pill"><span>Disputed clips</span><strong>${a.disputed_requests}</strong></div>
      <div class="admin_health_pill"><span>Unsafe aborts</span><strong>${a.unsafe_cancelled_requests}</strong></div>
      <div class="admin_health_pill"><span>Active spots</span><strong>${a.active_poi_count}</strong></div>
      <div class="admin_health_pill"><span>Scout points</span><strong>${a.total_reward_points_in_circulation}</strong></div>
      <div class="admin_health_pill"><span>AI restricted</span><strong>${a.ai_restricted_zone_count+a.ai_private_zone_count}</strong></div>
    `;let c=e.beta_apk_config;if(c){s("admin_dash_invite_only_checkbox").checked=c.is_invite_only_beta_enabled,s("admin_dash_apk_url_input").value=c.apk_download_url,s("admin_dash_apk_version_input").value=c.apk_version_label,s("admin_dash_beta_email_input").value=c.beta_contact_email,s("admin_dash_apk_sha256_input").value=c.apk_sha256_checksum;let _=s("admin_dash_beta_apk_source_pill"),y=s("admin_dash_local_apk_note");c.local_apk_exists?(_.textContent=`Private APK ready (${c.local_apk_size_mb} MB)`,_.className="status_badge is_accent",y.textContent=`Serving private Railway file (${c.local_apk_size_mb} MB) from /app/private_storage/beta_apk/pacheck-ph-beta.apk`):c.apk_download_url!==""?(_.textContent=`HTTPS URL ready (${c.apk_version_label})`,_.className="status_badge is_accent",y.textContent="Gated downloads redirect approved testers to your configured HTTPS APK URL."):(_.textContent="APK not configured yet",_.className="status_badge is_warning",y.textContent="Paste a signed release HTTPS URL above or upload pacheck-ph-beta.apk into /app/private_storage/beta_apk/.")}}v(K,"render_overview_pane");function G(e){let a=e.reports_and_queues,r=a.beta_access_requests??[],p=s("admin_dash_beta_access_list");p.innerHTML=r.length===0?'<p class="admin_empty_state">No beta access or Android APK requests yet.</p>':r.map(t=>{let l=t.request_status==="approved"?"status_badge is_accent":t.request_status==="pending"?"status_badge is_warning":"status_badge",h=t.request_status==="pending"?`
                    <button type="button" class="primary_accent_button compact_pill_button" data-dash-beta-req-id="${t.request_id}" data-dash-beta-decision="approve">Approve &amp; generate APK link</button>
                    <button type="button" class="secondary_outline_button compact_pill_button" data-dash-beta-req-id="${t.request_id}" data-dash-beta-decision="reject">Reject</button>
                  `:t.request_status==="approved"?`
                    <button type="button" class="accent_outline_button compact_pill_button" data-dash-beta-req-id="${t.request_id}" data-dash-beta-decision="regenerate_apk_link">New APK link</button>
                    <button type="button" class="secondary_outline_button compact_pill_button" data-dash-beta-req-id="${t.request_id}" data-dash-beta-decision="revoke">Revoke</button>
                  `:`
                    <button type="button" class="secondary_outline_button compact_pill_button" data-dash-beta-req-id="${t.request_id}" data-dash-beta-decision="approve">Approve now</button>
                  `;return`
                <div class="admin_report_row">
                  <div class="admin_report_copy">
                    <div class="inline_group wrap_group">
                      <strong class="row_title">${n(t.requester_name)}</strong>
                      <span class="whisper_note">${n(t.mobile_number)}</span>
                      <span class="${l}">${n(t.request_status)}</span>
                    </div>
                    <p class="whisper_note">
                      ${n(t.email_address)} \xB7 Requested ${n(t.created_at)}${t.apk_download_count>0?` \xB7 ${t.apk_download_count} APK download(s)`:""}
                    </p>
                    ${t.request_note?`<p class="whisper_note">Note: ${n(t.request_note)}</p>`:""}
                  </div>
                  <div class="inline_group wrap_group">
                    ${h}
                  </div>
                </div>
              `}).join("");let u=s("admin_dash_disputes_list");u.innerHTML=a.disputed_clips.length===0?'<p class="admin_empty_state">No open clip disputes right now.</p>':a.disputed_clips.map(t=>`
                <div class="admin_report_row">
                  <div class="admin_report_copy">
                    <div class="inline_group wrap_group">
                      <strong class="row_title">${n(t.location_name)}</strong>
                      <span class="status_badge">${n(t.dispute_reason??"reported")}</span>
                    </div>
                    <p class="whisper_note">
                      Requester: ${n(t.requester_name)} \xB7 Scout: ${n(t.scout_name??"Unknown")} \xB7 ${n(t.submitted_at??"")}
                    </p>
                  </div>
                  <div class="inline_group wrap_group">
                    <button type="button" class="secondary_outline_button" data-dash-dispute-id="${t.recon_request_id}" data-dash-resolution="uphold_scout">Uphold scout</button>
                    <button type="button" class="accent_outline_button" data-dash-dispute-id="${t.recon_request_id}" data-dash-resolution="refund_requester">Refund pass</button>
                  </div>
                </div>
              `).join("");let d=s("admin_dash_unsafe_list");d.innerHTML=a.unsafe_cancelled_reports.length===0?'<p class="admin_empty_state">No guard-blocked or unsafe safety aborts recorded.</p>':a.unsafe_cancelled_reports.map(t=>`
                <div class="admin_report_row">
                  <div class="admin_report_copy">
                    <strong class="row_title">${n(t.location_name)} (${n(t.district_label)})</strong>
                    <p class="whisper_note">
                      Scout: ${n(t.scout_name??"Unknown")} \xB7 Tag: ${n(t.recon_tag)} \xB7 ${n(t.resolved_at??t.created_at)}
                    </p>
                  </div>
                  <span class="status_badge">Guard / safety abort</span>
                </div>
              `).join("");let f=s("admin_dash_topups_list");f.innerHTML=a.pending_pass_topups.length===0?'<p class="admin_empty_state">No pending GCash pass top-ups.</p>':a.pending_pass_topups.map(t=>`
                <div class="admin_report_row">
                  <div class="admin_report_copy">
                    <strong class="row_title">${n(t.requester_name)} (${n(t.mobile_number)})</strong>
                    <p class="whisper_note">${n(t.bundle_label)} \xB7 &#8369;${t.amount_php} \xB7 Ref: ${n(t.gcash_reference_number)}</p>
                  </div>
                  <div class="inline_group">
                    <button type="button" class="primary_accent_button compact_pill_button" data-dash-topup-id="${t.topup_id}" data-dash-decision="approve">Approve</button>
                    <button type="button" class="secondary_outline_button" data-dash-topup-id="${t.topup_id}" data-dash-decision="reject">Reject</button>
                  </div>
                </div>
              `).join("");let i=s("admin_dash_suggestions_list");i.innerHTML=a.pending_spot_suggestions.length===0?'<p class="admin_empty_state">No pending outdoor spot suggestions.</p>':a.pending_spot_suggestions.map(t=>`
                <div class="admin_report_row">
                  <div class="admin_report_copy">
                    <strong class="row_title">${n(t.location_name)} (${n(t.district_label)})</strong>
                    <p class="whisper_note">By ${n(t.submitted_by_name)} \xB7 ${n(t.exterior_vantage_note)}</p>
                  </div>
                  <div class="inline_group">
                    <button type="button" class="primary_accent_button compact_pill_button" data-dash-suggestion-id="${t.suggestion_id}" data-dash-decision="approve">Approve</button>
                    <button type="button" class="secondary_outline_button" data-dash-suggestion-id="${t.suggestion_id}" data-dash-decision="reject">Reject</button>
                  </div>
                </div>
              `).join("");let m=s("admin_dash_loads_list");m.innerHTML=a.pending_load_redemptions.length===0?'<p class="admin_empty_state">No pending prepaid load payouts.</p>':a.pending_load_redemptions.map(t=>`
                <div class="admin_report_row">
                  <div class="admin_report_copy">
                    <strong class="row_title">${n(t.reward_label)} &rarr; ${n(t.recipient_mobile_number)}</strong>
                    <p class="whisper_note">Scout: ${n(t.scout_name)} \xB7 ${t.point_cost} pts \xB7 ${n(t.created_at)}</p>
                  </div>
                  <div class="inline_group">
                    <input type="text" class="clean_text_input admin_load_ref_input" id="dash_load_ref_${t.redemption_id}" placeholder="Telco ref #">
                    <button type="button" class="primary_accent_button compact_pill_button" data-dash-fulfill-load-id="${t.redemption_id}">Mark sent</button>
                  </div>
                </div>
              `).join("")}v(G,"render_reports_pane");function k(){let e=s("admin_dash_logs_table_body"),a=s("admin_dash_logs_count_label"),r=L?.recent_system_logs??[],p=S.trim().toLowerCase(),u=r.filter(d=>M!=="all"&&d.severity!==M?!1:p!==""?`${d.source_component} ${d.event_summary} ${d.detail_context??""} ${d.actor_credential??""} ${d.client_ip_address??""}`.toLowerCase().includes(p):!0);if(a.textContent=`${u.length} of ${r.length} entries`,u.length===0){e.innerHTML='<p class="admin_empty_state">No system logs match the active filter.</p>';return}e.innerHTML=u.map(d=>{let f=d.severity==="error"?"is_sev_error":d.severity==="warning"?"is_sev_warning":"is_sev_info",i=d.actor_credential?`${d.actor_display_name??"User"} (${d.actor_credential})`:d.client_ip_address??"System";return`
          <div class="admin_log_row">
            <div class="admin_log_meta">
              <span class="admin_sev_pill ${f}">${n(d.severity)}</span>
              <code class="admin_log_source">${n(d.source_component)}</code>
              <span class="admin_log_time">${n(d.created_at)}</span>
            </div>
            <div class="admin_log_message">${n(d.event_summary)}</div>
            <div class="admin_log_footer">
              <span>${n(d.detail_context??"No extra detail")}</span>
              <span>Actor: ${n(i)}</span>
            </div>
          </div>
        `}).join("")}v(k,"render_logs_pane");function I(){let e=L;if(!e)return;let a=o.get_current_user_id(),r=P.trim().toLowerCase(),p=e.users_directory.filter(i=>r===""?!0:`${i.display_name} ${i.mobile_number}`.toLowerCase().includes(r)),u=s("admin_dash_users_tbody");u.innerHTML=p.length===0?'<tr><td colspan="6" class="admin_empty_cell">No matching accounts found.</td></tr>':p.map(i=>{let m=a!==null&&i.user_id===a,t=Number(i.is_account_suspended)===1,l=Number(i.is_admin)===1?'<span class="status_badge is_accent">Admin</span>':"",h=t?'<span class="admin_sev_pill is_sev_error">Suspended</span>':Number(i.is_scout_on_duty)===1?'<span class="status_badge is_accent">On duty</span>':'<span class="status_badge">Active</span>',c=m?'<span class="whisper_note">Current admin</span>':`<button type="button" class="secondary_outline_button admin_compact_btn" data-dash-suspend-user-id="${i.user_id}" data-dash-next-suspended="${t?"0":"1"}">${t?"Restore":"Suspend"}</button>`;return`
                <tr>
                  <td>
                    <div class="admin_table_primary">${n(i.display_name)} ${l}</div>
                    <div class="whisper_note">${n(i.mobile_number)}</div>
                  </td>
                  <td>${h}</td>
                  <td class="admin_num_cell">${i.check_pass_balance}</td>
                  <td class="admin_num_cell">${i.earned_reward_points}</td>
                  <td class="admin_num_cell">${i.total_approved_clips} / ${i.dispute_count_last_30_days}</td>
                  <td class="admin_action_cell">${c}</td>
                </tr>
              `}).join("");let d=s("admin_dash_spots_tbody");d.innerHTML=e.points_of_interest_directory.map(i=>{let m=Number(i.is_active)===1;return`
          <tr>
            <td>
              <div class="admin_table_primary">${n(i.location_name)}</div>
              <div class="whisper_note">${n(i.district_label)}</div>
            </td>
            <td class="admin_num_cell">${i.guard_cancellation_count}</td>
            <td>${m?'<span class="status_badge is_accent">Active</span>':'<span class="status_badge">Paused</span>'}</td>
            <td class="admin_action_cell">
              <button type="button" class="secondary_outline_button admin_compact_btn" data-dash-toggle-spot-id="${i.point_of_interest_id}" data-dash-next-active="${m?"0":"1"}">
                ${m?"Pause":"Enable"}
              </button>
            </td>
          </tr>
        `}).join("");let f=s("admin_dash_ai_zones_tbody");f.innerHTML=e.ai_restricted_zones.length===0?'<tr><td colspan="4" class="admin_empty_cell">No cached Gemini + Mapbox zone verdicts yet.</td></tr>':e.ai_restricted_zones.map(i=>{let m=i.zone_kind==="restricted"?"is_sev_error":i.zone_kind==="private"?"is_sev_warning":"is_sev_info";return`
                <tr>
                  <td>
                    <div class="admin_table_primary">${n(i.zone_label)}</div>
                    <div class="whisper_note">${n(i.district_label)}</div>
                  </td>
                  <td><span class="admin_sev_pill ${m}">${n(i.zone_kind)}</span></td>
                  <td class="admin_reason_cell">${n(i.reason_text)}</td>
                  <td class="whisper_note">${n(i.cached_at)}</td>
                </tr>
              `}).join("")}v(I,"render_users_and_data_pane");async function g(){if(!H){H=!0,E.disabled=!0;try{let e=await B();L=e,K(e),G(e),k(),I()}catch(e){o.show_toast(e instanceof Error?e.message:"Could not load admin dashboard telemetry.",!0)}finally{H=!1,E.disabled=!1}}}v(g,"load_and_render_dashboard_data");async function q(e="overview"){D(e),w.hidden=!1,document.body.classList.add("has_open_modal");let a=s("admin_dashboard_shell");N(a,C),await g()}v(q,"open_dashboard");function $(){w.hidden=!0,document.body.classList.remove("has_open_modal"),R()}return v($,"close_dashboard"),A.addEventListener("click",()=>void q("overview")),z.addEventListener("click",()=>void q("overview")),C.addEventListener("click",$),U.addEventListener("click",$),E.addEventListener("click",()=>void g()),w.addEventListener("click",e=>{e.target===e.currentTarget&&$()}),document.querySelectorAll("[data-admin-dash-nav]").forEach(e=>{e.addEventListener("click",()=>{D(e.dataset.adminDashNav??"overview")})}),document.querySelectorAll("[data-dash-log-filter]").forEach(e=>{e.addEventListener("click",()=>{let a=e.dataset.dashLogFilter??"all";M=a,document.querySelectorAll("[data-dash-log-filter]").forEach(r=>{r.classList.toggle("is_active",r.dataset.dashLogFilter===a)}),k()})}),s("admin_dash_log_search_input").addEventListener("input",e=>{S=e.currentTarget.value,k()}),s("admin_dash_user_search_input").addEventListener("input",e=>{P=e.currentTarget.value,I()}),s("admin_dash_typhoon_toggle_btn").addEventListener("click",async()=>{let e=L?.safety_status.is_typhoon_pause_enabled??!1;try{await b({action:"set_typhoon_pause",is_typhoon_pause_enabled:!e}),o.show_toast(e?"Service resumed":"Typhoon pause enabled"),await Promise.all([g(),o.refresh_main_app_state()])}catch(a){o.show_toast(a instanceof Error?a.message:"Could not update weather pause.",!0)}}),s("admin_dash_save_curfew_btn").addEventListener("click",async()=>{try{await b({action:"set_curfew_hours",curfew_start_hour:Number(s("admin_dash_curfew_start").value),curfew_end_hour:Number(s("admin_dash_curfew_end").value)}),o.show_toast("Curfew hours updated"),await Promise.all([g(),o.refresh_main_app_state()])}catch(e){o.show_toast(e instanceof Error?e.message:"Could not update curfew hours.",!0)}}),s("admin_dash_save_beta_settings_btn").addEventListener("click",async()=>{try{await b({action:"save_beta_access_and_apk_settings",is_invite_only_beta_enabled:s("admin_dash_invite_only_checkbox").checked,apk_download_url:s("admin_dash_apk_url_input").value.trim(),apk_version_label:s("admin_dash_apk_version_input").value.trim(),beta_contact_email:s("admin_dash_beta_email_input").value.trim(),apk_sha256_checksum:s("admin_dash_apk_sha256_input").value.trim()}),o.show_toast("Closed beta & APK settings saved"),await Promise.all([g(),o.refresh_main_app_state()])}catch(e){o.show_toast(e instanceof Error?e.message:"Could not save beta settings.",!0)}}),s("admin_dash_copy_invite_btn").addEventListener("click",async()=>{let e=s("admin_dash_beta_invite_message");try{await navigator.clipboard.writeText(e.value),o.show_toast("Approval message & APK link copied")}catch{e.select(),o.show_toast("Text selected \u2014 press Ctrl+C to copy")}}),s("admin_dash_clear_logs_btn").addEventListener("click",async()=>{try{await b({action:"clear_system_logs"}),o.show_toast("Historical system logs cleared"),await g()}catch(e){o.show_toast(e instanceof Error?e.message:"Could not clear logs.",!0)}}),w.addEventListener("click",async e=>{let a=e.target,r=a.closest("[data-dash-beta-req-id]");if(r){let t=r.dataset.dashBetaDecision??"";try{let l=await b({action:"review_beta_access_request",request_id:Number(r.dataset.dashBetaReqId),decision:t});if(t==="approve"||t==="regenerate_apk_link"){let h=typeof l.apk_download_path=="string"?l.apk_download_path:"",c=typeof l.requester_name=="string"?l.requester_name:"Tester",_=typeof l.mobile_number=="string"?l.mobile_number:"",y=`${window.location.origin}${h}`,x=[`Hi ${c}! Your PaCheck PH closed-beta access is approved.`,`1) Download Android APK (private 14-day link): ${y}`,`2) Create your account using your approved mobile number (${_}) at ${window.location.origin}`].join(`
`);s("admin_dash_beta_approval_heading").textContent=`Invite ready for ${c} (${_})`,s("admin_dash_beta_invite_message").value=x,s("admin_dash_beta_approval_callout").hidden=!1,o.show_toast("Tester approved \u2014 copy & send their private APK link")}else o.show_toast(t==="reject"?"Beta request rejected":"Beta access revoked");await g()}catch(l){o.show_toast(l instanceof Error?l.message:"Could not update beta access request.",!0)}return}let p=a.closest("[data-dash-dispute-id]");if(p){try{await b({action:"resolve_dispute",recon_request_id:Number(p.dataset.dashDisputeId),resolution:p.dataset.dashResolution}),o.show_toast("Dispute resolved"),await Promise.all([g(),o.refresh_main_app_state()])}catch(t){o.show_toast(t instanceof Error?t.message:"Could not resolve dispute.",!0)}return}let u=a.closest("[data-dash-topup-id]");if(u){try{await b({action:"review_pass_topup",topup_id:Number(u.dataset.dashTopupId),decision:u.dataset.dashDecision}),o.show_toast(u.dataset.dashDecision==="approve"?"GCash top-up approved":"Top-up rejected"),await Promise.all([g(),o.refresh_main_app_state()])}catch(t){o.show_toast(t instanceof Error?t.message:"Could not review top-up.",!0)}return}let d=a.closest("[data-dash-suggestion-id]");if(d){try{await b({action:"review_spot_suggestion",suggestion_id:Number(d.dataset.dashSuggestionId),decision:d.dataset.dashDecision}),o.show_toast(d.dataset.dashDecision==="approve"?"Outdoor spot approved":"Suggestion rejected"),await Promise.all([g(),o.refresh_main_app_state()])}catch(t){o.show_toast(t instanceof Error?t.message:"Could not review spot.",!0)}return}let f=a.closest("[data-dash-fulfill-load-id]");if(f){let t=Number(f.dataset.dashFulfillLoadId),h=document.getElementById(`dash_load_ref_${t}`)?.value.trim()??"";if(!h){o.show_toast("Enter the telco load reference first.",!0);return}try{await b({action:"fulfill_load_redemption",redemption_id:t,external_fulfillment_reference:h}),o.show_toast("Load payout marked fulfilled"),await Promise.all([g(),o.refresh_main_app_state()])}catch(c){o.show_toast(c instanceof Error?c.message:"Could not fulfill load payout.",!0)}return}let i=a.closest("[data-dash-suspend-user-id]");if(i){let t=i.dataset.dashNextSuspended==="1";try{await b({action:"toggle_user_suspension",target_user_id:Number(i.dataset.dashSuspendUserId),is_suspended:t}),o.show_toast(t?"User account suspended":"User account restored"),await g()}catch(l){o.show_toast(l instanceof Error?l.message:"Could not update account status.",!0)}return}let m=a.closest("[data-dash-toggle-spot-id]");if(m){let t=m.dataset.dashNextActive==="1";try{await b({action:"toggle_spot_active",point_of_interest_id:Number(m.dataset.dashToggleSpotId),is_active:t}),o.show_toast(t?"Outdoor spot enabled":"Outdoor spot paused"),await Promise.all([g(),o.refresh_main_app_state()])}catch(l){o.show_toast(l instanceof Error?l.message:"Could not update spot status.",!0)}}}),{open_dashboard:q,close_dashboard:$,is_dashboard_open:v(()=>!w.hidden,"is_dashboard_open"),set_admin_access_visible:v(e=>{A.hidden=!e,!e&&!w.hidden&&$()},"set_admin_access_visible"),refresh_if_open:v(async()=>{w.hidden||await g()},"refresh_if_open")}}v(Q,"initialize_admin_dashboard_controller");export{Q as initialize_admin_dashboard_controller};
