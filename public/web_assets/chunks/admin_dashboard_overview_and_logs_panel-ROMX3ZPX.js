import{B as D,C as R,a as g,o as w,p as N}from"./chunk-PDPOAZL2.js";var j={overview:{title:"Overview",subtitle:"Live site statistics, 7-day request activity, system health, and safety switches."},reports:{title:"Reports & queue",subtitle:"Review disputed clips, guard safety aborts, GCash top-ups, spot proposals, and load payouts."},logs:{title:"Error & event logs",subtitle:"Real-time API errors, access warnings, and admin audit events captured from SQLite."},users:{title:"Users, spots & AI zones",subtitle:"Inspect member accounts, outdoor spot health, and Gemini + Mapbox restricted zones."}};function o(n){return n.replace(/&/g,"&amp;").replace(/</g,"&lt;").replace(/>/g,"&gt;").replace(/"/g,"&quot;").replace(/'/g,"&#39;")}g(o,"escape_admin_html");function s(n){let f=document.getElementById(n);if(!f)throw new Error(`Missing admin dashboard element: ${n}`);return f}g(s,"get_required_element");function Y(n){let f=s("admin_dashboard_backdrop"),q=s("open_admin_dashboard_nav_button"),z=s("open_admin_dashboard_panel_button"),A=s("close_admin_dashboard_button"),U=s("admin_dash_back_to_map_button"),T=s("admin_dash_refresh_button"),E=null,L="overview",M="all",P="",S="",H=!1;function I(a){L=j[a]?a:"overview";let t=j[L];s("admin_dash_stage_title").textContent=t.title,s("admin_dash_stage_subtitle").textContent=t.subtitle,document.querySelectorAll("[data-admin-dash-nav]").forEach(d=>{let p=d.dataset.adminDashNav===L;d.classList.toggle("is_active",p),p?d.setAttribute("aria-current","page"):d.removeAttribute("aria-current")}),document.querySelectorAll("[data-admin-dash-pane]").forEach(d=>{d.hidden=d.dataset.adminDashPane!==L})}g(I,"switch_dashboard_section");function K(a){let t=a.overview_metrics,d=t.disputed_requests+t.pending_topup_count+t.pending_spot_suggestion_count+t.pending_load_redemption_count+(t.pending_beta_access_request_count??0),p=s("admin_dash_reports_badge");p.textContent=String(d),p.hidden=d===0;let m=t.error_logs_24h+t.warning_logs_24h,l=s("admin_dash_logs_badge");l.textContent=String(m),l.hidden=m===0,s("admin_dash_updated_at").textContent=`Updated ${a.generated_at} PHT`;let b=s("admin_dash_kpi_grid");b.innerHTML=`
      <div class="admin_kpi_card">
        <span class="admin_kpi_label">Total accounts</span>
        <strong class="admin_kpi_value">${t.total_users}</strong>
        <span class="admin_kpi_sub">${t.active_scouts_on_duty} scouts on duty \xB7 ${t.suspended_users} suspended</span>
      </div>
      <div class="admin_kpi_card">
        <span class="admin_kpi_label">Street check requests</span>
        <strong class="admin_kpi_value">${t.total_requests}</strong>
        <span class="admin_kpi_sub">${t.approval_rate_percent}% approval \xB7 ${t.open_requests} open now</span>
      </div>
      <div class="admin_kpi_card">
        <span class="admin_kpi_label">Approved top-up revenue</span>
        <strong class="admin_kpi_value">&#8369;${t.approved_topup_php_revenue.toLocaleString()}</strong>
        <span class="admin_kpi_sub">${t.total_passes_in_circulation} passes \xB7 ${t.available_voucher_count} eGCs ready</span>
      </div>
      <div class="admin_kpi_card">
        <span class="admin_kpi_label">Errors &amp; warnings (24h)</span>
        <strong class="admin_kpi_value">${t.error_logs_24h} / ${t.warning_logs_24h}</strong>
        <span class="admin_kpi_sub">${t.ai_restricted_zone_count+t.ai_private_zone_count} AI zones \xB7 DB ${t.sqlite_file_size_kb} KB</span>
      </div>
    `;let i=s("admin_dash_daily_chart"),h=Math.max(1,...a.daily_request_series.map(r=>r.total_count));i.innerHTML=a.daily_request_series.map(r=>{let y=r.total_count>0?Math.max(12,Math.round(r.total_count/h*100)):4,x=r.total_count>0?Math.round(r.approved_count/r.total_count*100):0;return`
          <div class="admin_bar_column" title="${o(r.iso_date)}: ${r.total_count} total, ${r.approved_count} approved, ${r.flagged_count} flagged">
            <span class="admin_bar_count">${r.total_count}</span>
            <div class="admin_bar_track">
              <div class="admin_bar_fill ${r.total_count===0?"is_empty":""}" style="height: ${y}%">
                <div class="admin_bar_approved_slice" style="height: ${x}%"></div>
              </div>
            </div>
            <span class="admin_bar_day">${o(r.date_label)}</span>
          </div>
        `}).join("");let e=s("admin_dash_tag_breakdown"),_=Math.max(1,...a.request_tag_breakdown.map(r=>r.count));e.innerHTML=a.request_tag_breakdown.map(r=>{let y=r.count>0?Math.max(8,Math.round(r.count/_*100)):0;return`
          <div class="admin_tag_meter_row">
            <div class="row_between">
              <span class="admin_meter_label">${o(r.tag_label)}</span>
              <strong class="admin_meter_count">${r.count}</strong>
            </div>
            <div class="admin_meter_track">
              <div class="admin_meter_fill" style="width: ${y}%"></div>
            </div>
          </div>
        `}).join("");let c=a.safety_status;s("admin_dash_typhoon_toggle_btn").textContent=c.is_typhoon_pause_enabled?"Resume service":"Pause for typhoon",s("admin_dash_typhoon_state_pill").textContent=c.is_typhoon_pause_enabled?"Paused":"Live",s("admin_dash_typhoon_state_pill").className=c.is_typhoon_pause_enabled?"status_badge is_warning":"status_badge is_accent",s("admin_dash_curfew_start").value=String(c.curfew_start_hour),s("admin_dash_curfew_end").value=String(c.curfew_end_hour),s("admin_dash_curfew_state_pill").textContent=c.is_curfew_active?"Curfew active":"Open hours",s("admin_dash_health_summary").innerHTML=`
      <div class="admin_health_pill"><span>Approved clips</span><strong>${t.approved_requests}</strong></div>
      <div class="admin_health_pill"><span>Disputed clips</span><strong>${t.disputed_requests}</strong></div>
      <div class="admin_health_pill"><span>Unsafe aborts</span><strong>${t.unsafe_cancelled_requests}</strong></div>
      <div class="admin_health_pill"><span>Active spots</span><strong>${t.active_poi_count}</strong></div>
      <div class="admin_health_pill"><span>Scout points</span><strong>${t.total_reward_points_in_circulation}</strong></div>
      <div class="admin_health_pill"><span>AI restricted</span><strong>${t.ai_restricted_zone_count+t.ai_private_zone_count}</strong></div>
    `;let u=a.beta_apk_config;if(u){s("admin_dash_invite_only_checkbox").checked=u.is_invite_only_beta_enabled,s("admin_dash_apk_url_input").value=u.apk_download_url,s("admin_dash_apk_version_input").value=u.apk_version_label,s("admin_dash_beta_email_input").value=u.beta_contact_email,s("admin_dash_apk_sha256_input").value=u.apk_sha256_checksum;let r=s("admin_dash_beta_apk_source_pill"),y=s("admin_dash_local_apk_note");u.local_apk_exists?(r.textContent=`Private APK ready (${u.local_apk_size_mb} MB)`,r.className="status_badge is_accent",y.textContent=`Serving private Railway file (${u.local_apk_size_mb} MB) from /app/private_storage/beta_apk/pacheck-ph-beta.apk`):u.apk_download_url!==""?(r.textContent=`HTTPS URL ready (${u.apk_version_label})`,r.className="status_badge is_accent",y.textContent="Gated downloads redirect approved testers to your configured HTTPS APK URL."):(r.textContent="APK not configured yet",r.className="status_badge is_warning",y.textContent="Paste a signed release HTTPS URL above or upload pacheck-ph-beta.apk into /app/private_storage/beta_apk/.")}}g(K,"render_overview_pane");function G(a){let t=a.reports_and_queues,d=t.beta_access_requests??[],p=s("admin_dash_beta_access_list");p.innerHTML=d.length===0?'<p class="admin_empty_state">No beta access or Android APK requests yet.</p>':d.map(e=>{let _=e.request_status==="approved"?"status_badge is_accent":e.request_status==="pending"?"status_badge is_warning":"status_badge",c=e.request_status==="pending"?`
                    <button type="button" class="primary_accent_button compact_pill_button" data-dash-beta-req-id="${e.request_id}" data-dash-beta-decision="approve">Approve &amp; generate APK link</button>
                    <button type="button" class="secondary_outline_button compact_pill_button" data-dash-beta-req-id="${e.request_id}" data-dash-beta-decision="reject">Reject</button>
                  `:e.request_status==="approved"?`
                    <button type="button" class="accent_outline_button compact_pill_button" data-dash-beta-req-id="${e.request_id}" data-dash-beta-decision="regenerate_apk_link">New APK link</button>
                    <button type="button" class="secondary_outline_button compact_pill_button" data-dash-beta-req-id="${e.request_id}" data-dash-beta-decision="revoke">Revoke</button>
                  `:`
                    <button type="button" class="secondary_outline_button compact_pill_button" data-dash-beta-req-id="${e.request_id}" data-dash-beta-decision="approve">Approve now</button>
                  `;return`
                <div class="admin_report_row">
                  <div class="admin_report_copy">
                    <div class="inline_group wrap_group">
                      <strong class="row_title">${o(e.requester_name)}</strong>
                      <span class="whisper_note">${o(e.mobile_number)}</span>
                      <span class="${_}">${o(e.request_status)}</span>
                    </div>
                    <p class="whisper_note">
                      ${o(e.email_address)} \xB7 Requested ${o(e.created_at)}${e.apk_download_count>0?` \xB7 ${e.apk_download_count} APK download(s)`:""}
                    </p>
                    ${e.request_note?`<p class="whisper_note">Note: ${o(e.request_note)}</p>`:""}
                  </div>
                  <div class="inline_group wrap_group">
                    ${c}
                  </div>
                </div>
              `}).join("");let m=s("admin_dash_disputes_list");m.innerHTML=t.disputed_clips.length===0?'<p class="admin_empty_state">No open clip disputes right now.</p>':t.disputed_clips.map(e=>`
                <div class="admin_report_row">
                  <div class="admin_report_copy">
                    <div class="inline_group wrap_group">
                      <strong class="row_title">${o(e.location_name)}</strong>
                      <span class="status_badge">${o(e.dispute_reason??"reported")}</span>
                    </div>
                    <p class="whisper_note">
                      Requester: ${o(e.requester_name)} \xB7 Scout: ${o(e.scout_name??"Unknown")} \xB7 ${o(e.submitted_at??"")}
                    </p>
                  </div>
                  <div class="inline_group wrap_group">
                    <button type="button" class="secondary_outline_button" data-dash-dispute-id="${e.recon_request_id}" data-dash-resolution="uphold_scout">Uphold scout</button>
                    <button type="button" class="accent_outline_button" data-dash-dispute-id="${e.recon_request_id}" data-dash-resolution="refund_requester">Refund pass</button>
                  </div>
                </div>
              `).join("");let l=s("admin_dash_unsafe_list");l.innerHTML=t.unsafe_cancelled_reports.length===0?'<p class="admin_empty_state">No guard-blocked or unsafe safety aborts recorded.</p>':t.unsafe_cancelled_reports.map(e=>`
                <div class="admin_report_row">
                  <div class="admin_report_copy">
                    <strong class="row_title">${o(e.location_name)} (${o(e.district_label)})</strong>
                    <p class="whisper_note">
                      Scout: ${o(e.scout_name??"Unknown")} \xB7 Tag: ${o(e.recon_tag)} \xB7 ${o(e.resolved_at??e.created_at)}
                    </p>
                  </div>
                  <span class="status_badge">Guard / safety abort</span>
                </div>
              `).join("");let b=s("admin_dash_topups_list");b.innerHTML=t.pending_pass_topups.length===0?'<p class="admin_empty_state">No pending GCash pass top-ups.</p>':t.pending_pass_topups.map(e=>`
                <div class="admin_report_row">
                  <div class="admin_report_copy">
                    <strong class="row_title">${o(e.requester_name)} (${o(e.mobile_number)})</strong>
                    <p class="whisper_note">${o(e.bundle_label)} \xB7 &#8369;${e.amount_php} \xB7 Ref: ${o(e.gcash_reference_number)}</p>
                  </div>
                  <div class="inline_group">
                    <button type="button" class="primary_accent_button compact_pill_button" data-dash-topup-id="${e.topup_id}" data-dash-decision="approve">Approve</button>
                    <button type="button" class="secondary_outline_button" data-dash-topup-id="${e.topup_id}" data-dash-decision="reject">Reject</button>
                  </div>
                </div>
              `).join("");let i=s("admin_dash_suggestions_list");i.innerHTML=t.pending_spot_suggestions.length===0?'<p class="admin_empty_state">No pending outdoor spot suggestions.</p>':t.pending_spot_suggestions.map(e=>`
                <div class="admin_report_row">
                  <div class="admin_report_copy">
                    <strong class="row_title">${o(e.location_name)} (${o(e.district_label)})</strong>
                    <p class="whisper_note">By ${o(e.submitted_by_name)} \xB7 ${o(e.exterior_vantage_note)}</p>
                  </div>
                  <div class="inline_group">
                    <button type="button" class="primary_accent_button compact_pill_button" data-dash-suggestion-id="${e.suggestion_id}" data-dash-decision="approve">Approve</button>
                    <button type="button" class="secondary_outline_button" data-dash-suggestion-id="${e.suggestion_id}" data-dash-decision="reject">Reject</button>
                  </div>
                </div>
              `).join("");let h=s("admin_dash_loads_list");h.innerHTML=t.pending_load_redemptions.length===0?'<p class="admin_empty_state">No pending prepaid load payouts.</p>':t.pending_load_redemptions.map(e=>`
                <div class="admin_report_row">
                  <div class="admin_report_copy">
                    <strong class="row_title">${o(e.reward_label)} &rarr; ${o(e.recipient_mobile_number)}</strong>
                    <p class="whisper_note">Scout: ${o(e.scout_name)} \xB7 ${e.point_cost} pts \xB7 ${o(e.created_at)}</p>
                  </div>
                  <div class="inline_group">
                    <input type="text" class="clean_text_input admin_load_ref_input" id="dash_load_ref_${e.redemption_id}" placeholder="Telco ref #">
                    <button type="button" class="primary_accent_button compact_pill_button" data-dash-fulfill-load-id="${e.redemption_id}">Mark sent</button>
                  </div>
                </div>
              `).join("")}g(G,"render_reports_pane");function k(){let a=s("admin_dash_logs_table_body"),t=s("admin_dash_logs_count_label"),d=E?.recent_system_logs??[],p=P.trim().toLowerCase(),m=d.filter(l=>M!=="all"&&l.severity!==M?!1:p!==""?`${l.source_component} ${l.event_summary} ${l.detail_context??""} ${l.actor_credential??""} ${l.client_ip_address??""}`.toLowerCase().includes(p):!0);if(t.textContent=`${m.length} of ${d.length} entries`,m.length===0){a.innerHTML='<p class="admin_empty_state">No system logs match the active filter.</p>';return}a.innerHTML=m.map(l=>{let b=l.severity==="error"?"is_sev_error":l.severity==="warning"?"is_sev_warning":"is_sev_info",i=l.actor_credential?`${l.actor_display_name??"User"} (${l.actor_credential})`:l.client_ip_address??"System";return`
          <div class="admin_log_row">
            <div class="admin_log_meta">
              <span class="admin_sev_pill ${b}">${o(l.severity)}</span>
              <code class="admin_log_source">${o(l.source_component)}</code>
              <span class="admin_log_time">${o(l.created_at)}</span>
            </div>
            <div class="admin_log_message">${o(l.event_summary)}</div>
            <div class="admin_log_footer">
              <span>${o(l.detail_context??"No extra detail")}</span>
              <span>Actor: ${o(i)}</span>
            </div>
          </div>
        `}).join("")}g(k,"render_logs_pane");function B(){let a=E;if(!a)return;let t=n.get_current_user_id(),d=S.trim().toLowerCase(),p=a.users_directory.filter(i=>d===""?!0:`${i.display_name} ${i.mobile_number}`.toLowerCase().includes(d)),m=s("admin_dash_users_tbody");m.innerHTML=p.length===0?'<tr><td colspan="6" class="admin_empty_cell">No matching accounts found.</td></tr>':p.map(i=>{let h=t!==null&&i.user_id===t,e=Number(i.is_account_suspended)===1,_=Number(i.is_admin)===1?'<span class="status_badge is_accent">Admin</span>':"",c=e?'<span class="admin_sev_pill is_sev_error">Suspended</span>':Number(i.is_scout_on_duty)===1?'<span class="status_badge is_accent">On duty</span>':'<span class="status_badge">Active</span>',u=h?'<span class="whisper_note">Current admin</span>':`<button type="button" class="secondary_outline_button admin_compact_btn" data-dash-suspend-user-id="${i.user_id}" data-dash-next-suspended="${e?"0":"1"}">${e?"Restore":"Suspend"}</button>`;return`
                <tr>
                  <td>
                    <div class="admin_table_primary">${o(i.display_name)} ${_}</div>
                    <div class="whisper_note">${o(i.mobile_number)}</div>
                  </td>
                  <td>${c}</td>
                  <td class="admin_num_cell">
                    <div class="admin_inline_pass_control">
                      <input type="number" class="clean_text_input admin_pass_number_input" id="dash_user_pass_input_${i.user_id}" min="0" max="10000" step="1" value="${i.check_pass_balance}" aria-label="Check passes for ${o(i.display_name)}">
                      <button type="button" class="secondary_outline_button admin_compact_btn" data-dash-set-passes-user-id="${i.user_id}">Set</button>
                    </div>
                  </td>
                  <td class="admin_num_cell">${i.earned_reward_points}</td>
                  <td class="admin_num_cell">${i.total_approved_clips} / ${i.dispute_count_last_30_days}</td>
                  <td class="admin_action_cell">${u}</td>
                </tr>
              `}).join("");let l=s("admin_dash_spots_tbody");l.innerHTML=a.points_of_interest_directory.map(i=>{let h=Number(i.is_active)===1;return`
          <tr>
            <td>
              <div class="admin_table_primary">${o(i.location_name)}</div>
              <div class="whisper_note">${o(i.district_label)}</div>
            </td>
            <td class="admin_num_cell">${i.guard_cancellation_count}</td>
            <td>${h?'<span class="status_badge is_accent">Active</span>':'<span class="status_badge">Paused</span>'}</td>
            <td class="admin_action_cell">
              <button type="button" class="secondary_outline_button admin_compact_btn" data-dash-toggle-spot-id="${i.point_of_interest_id}" data-dash-next-active="${h?"0":"1"}">
                ${h?"Pause":"Enable"}
              </button>
            </td>
          </tr>
        `}).join("");let b=s("admin_dash_ai_zones_tbody");b.innerHTML=a.ai_restricted_zones.length===0?'<tr><td colspan="4" class="admin_empty_cell">No cached Gemini + Mapbox zone verdicts yet.</td></tr>':a.ai_restricted_zones.map(i=>{let h=i.zone_kind==="restricted"?"is_sev_error":i.zone_kind==="private"?"is_sev_warning":"is_sev_info";return`
                <tr>
                  <td>
                    <div class="admin_table_primary">${o(i.zone_label)}</div>
                    <div class="whisper_note">${o(i.district_label)}</div>
                  </td>
                  <td><span class="admin_sev_pill ${h}">${o(i.zone_kind)}</span></td>
                  <td class="admin_reason_cell">${o(i.reason_text)}</td>
                  <td class="whisper_note">${o(i.cached_at)}</td>
                </tr>
              `}).join("")}g(B,"render_users_and_data_pane");async function v(){if(!H){H=!0,T.disabled=!0;try{let a=await N();E=a,K(a),G(a),k(),B()}catch(a){n.show_toast(a instanceof Error?a.message:"Could not load admin dashboard telemetry.",!0)}finally{H=!1,T.disabled=!1}}}g(v,"load_and_render_dashboard_data");async function C(a="overview"){I(a),f.hidden=!1,document.body.classList.add("has_open_modal");let t=s("admin_dashboard_shell");D(t,A),await v()}g(C,"open_dashboard");function $(){f.hidden=!0,document.body.classList.remove("has_open_modal"),R()}return g($,"close_dashboard"),q.addEventListener("click",()=>void C("overview")),z.addEventListener("click",()=>void C("overview")),A.addEventListener("click",$),U.addEventListener("click",$),T.addEventListener("click",()=>void v()),f.addEventListener("click",a=>{a.target===a.currentTarget&&$()}),document.querySelectorAll("[data-admin-dash-nav]").forEach(a=>{a.addEventListener("click",()=>{I(a.dataset.adminDashNav??"overview")})}),document.querySelectorAll("[data-dash-log-filter]").forEach(a=>{a.addEventListener("click",()=>{let t=a.dataset.dashLogFilter??"all";M=t,document.querySelectorAll("[data-dash-log-filter]").forEach(d=>{d.classList.toggle("is_active",d.dataset.dashLogFilter===t)}),k()})}),s("admin_dash_log_search_input").addEventListener("input",a=>{P=a.currentTarget.value,k()}),s("admin_dash_user_search_input").addEventListener("input",a=>{S=a.currentTarget.value,B()}),s("admin_dash_toggle_create_password_btn").addEventListener("click",()=>{let a=s("admin_dash_create_password_input"),t=s("admin_dash_toggle_create_password_btn"),d=a.type==="password";a.type=d?"text":"password",t.textContent=d?"Hide":"Show"}),s("admin_dash_create_user_form").addEventListener("submit",async a=>{a.preventDefault();let t=s("admin_dash_create_username_input"),d=s("admin_dash_create_password_input"),p=s("admin_dash_create_display_name_input"),m=s("admin_dash_create_pass_count_input"),l=s("admin_dash_create_user_submit_btn"),b=t.value.trim(),i=d.value,h=p.value.trim(),e=Number(m.value);if(!Number.isInteger(e)||e<0||e>1e4){n.show_toast("Enter a whole number of Check Passes between 0 and 10000.",!0);return}l.disabled=!0;try{let _=await w({action:"create_user_account",username:b,password:i,display_name:h,check_pass_balance:e}),c=typeof _.username=="string"?_.username:b;t.value="",d.value="",d.type="password",s("admin_dash_toggle_create_password_btn").textContent="Show",p.value="",m.value="3",n.show_toast(`User "${c}" created with ${e} passes`),await Promise.all([v(),n.refresh_main_app_state()])}catch(_){n.show_toast(_ instanceof Error?_.message:"Could not create user account.",!0)}finally{l.disabled=!1}}),s("admin_dash_typhoon_toggle_btn").addEventListener("click",async()=>{let a=E?.safety_status.is_typhoon_pause_enabled??!1;try{await w({action:"set_typhoon_pause",is_typhoon_pause_enabled:!a}),n.show_toast(a?"Service resumed":"Typhoon pause enabled"),await Promise.all([v(),n.refresh_main_app_state()])}catch(t){n.show_toast(t instanceof Error?t.message:"Could not update weather pause.",!0)}}),s("admin_dash_save_curfew_btn").addEventListener("click",async()=>{try{await w({action:"set_curfew_hours",curfew_start_hour:Number(s("admin_dash_curfew_start").value),curfew_end_hour:Number(s("admin_dash_curfew_end").value)}),n.show_toast("Curfew hours updated"),await Promise.all([v(),n.refresh_main_app_state()])}catch(a){n.show_toast(a instanceof Error?a.message:"Could not update curfew hours.",!0)}}),s("admin_dash_save_beta_settings_btn").addEventListener("click",async()=>{try{await w({action:"save_beta_access_and_apk_settings",is_invite_only_beta_enabled:s("admin_dash_invite_only_checkbox").checked,apk_download_url:s("admin_dash_apk_url_input").value.trim(),apk_version_label:s("admin_dash_apk_version_input").value.trim(),beta_contact_email:s("admin_dash_beta_email_input").value.trim(),apk_sha256_checksum:s("admin_dash_apk_sha256_input").value.trim()}),n.show_toast("Closed beta & APK settings saved"),await Promise.all([v(),n.refresh_main_app_state()])}catch(a){n.show_toast(a instanceof Error?a.message:"Could not save beta settings.",!0)}}),s("admin_dash_copy_invite_btn").addEventListener("click",async()=>{let a=s("admin_dash_beta_invite_message");try{await navigator.clipboard.writeText(a.value),n.show_toast("Approval message & APK link copied")}catch{a.select(),n.show_toast("Text selected \u2014 press Ctrl+C to copy")}}),s("admin_dash_clear_logs_btn").addEventListener("click",async()=>{try{await w({action:"clear_system_logs"}),n.show_toast("Historical system logs cleared"),await v()}catch(a){n.show_toast(a instanceof Error?a.message:"Could not clear logs.",!0)}}),f.addEventListener("click",async a=>{let t=a.target,d=t.closest("[data-dash-beta-req-id]");if(d){let _=d.dataset.dashBetaDecision??"";try{let c=await w({action:"review_beta_access_request",request_id:Number(d.dataset.dashBetaReqId),decision:_});if(_==="approve"||_==="regenerate_apk_link"){let u=typeof c.apk_download_path=="string"?c.apk_download_path:"",r=typeof c.requester_name=="string"?c.requester_name:"Tester",y=typeof c.mobile_number=="string"?c.mobile_number:"",x=`${window.location.origin}${u}`,O=[`Hi ${r}! Your PaCheck PH closed-beta access is approved.`,`1) Download Android APK (private 14-day link): ${x}`,`2) Create your account using your approved mobile number (${y}) at ${window.location.origin}`].join(`
`);s("admin_dash_beta_approval_heading").textContent=`Invite ready for ${r} (${y})`,s("admin_dash_beta_invite_message").value=O,s("admin_dash_beta_approval_callout").hidden=!1,n.show_toast("Tester approved \u2014 copy & send their private APK link")}else n.show_toast(_==="reject"?"Beta request rejected":"Beta access revoked");await v()}catch(c){n.show_toast(c instanceof Error?c.message:"Could not update beta access request.",!0)}return}let p=t.closest("[data-dash-dispute-id]");if(p){try{await w({action:"resolve_dispute",recon_request_id:Number(p.dataset.dashDisputeId),resolution:p.dataset.dashResolution}),n.show_toast("Dispute resolved"),await Promise.all([v(),n.refresh_main_app_state()])}catch(_){n.show_toast(_ instanceof Error?_.message:"Could not resolve dispute.",!0)}return}let m=t.closest("[data-dash-topup-id]");if(m){try{await w({action:"review_pass_topup",topup_id:Number(m.dataset.dashTopupId),decision:m.dataset.dashDecision}),n.show_toast(m.dataset.dashDecision==="approve"?"GCash top-up approved":"Top-up rejected"),await Promise.all([v(),n.refresh_main_app_state()])}catch(_){n.show_toast(_ instanceof Error?_.message:"Could not review top-up.",!0)}return}let l=t.closest("[data-dash-suggestion-id]");if(l){try{await w({action:"review_spot_suggestion",suggestion_id:Number(l.dataset.dashSuggestionId),decision:l.dataset.dashDecision}),n.show_toast(l.dataset.dashDecision==="approve"?"Outdoor spot approved":"Suggestion rejected"),await Promise.all([v(),n.refresh_main_app_state()])}catch(_){n.show_toast(_ instanceof Error?_.message:"Could not review spot.",!0)}return}let b=t.closest("[data-dash-fulfill-load-id]");if(b){let _=Number(b.dataset.dashFulfillLoadId),u=document.getElementById(`dash_load_ref_${_}`)?.value.trim()??"";if(!u){n.show_toast("Enter the telco load reference first.",!0);return}try{await w({action:"fulfill_load_redemption",redemption_id:_,external_fulfillment_reference:u}),n.show_toast("Load payout marked fulfilled"),await Promise.all([v(),n.refresh_main_app_state()])}catch(r){n.show_toast(r instanceof Error?r.message:"Could not fulfill load payout.",!0)}return}let i=t.closest("[data-dash-set-passes-user-id]");if(i){let _=Number(i.dataset.dashSetPassesUserId),c=document.getElementById(`dash_user_pass_input_${_}`),u=Number(c?.value??"");if(!Number.isInteger(u)||u<0||u>1e4){n.show_toast("Enter a whole number of Check Passes between 0 and 10000.",!0);return}i.disabled=!0;try{await w({action:"set_user_check_pass_balance",target_user_id:_,check_pass_balance:u}),n.show_toast(`Check Passes updated to ${u}`),await Promise.all([v(),n.refresh_main_app_state()])}catch(r){n.show_toast(r instanceof Error?r.message:"Could not update Check Pass balance.",!0)}finally{i.disabled=!1}return}let h=t.closest("[data-dash-suspend-user-id]");if(h){let _=h.dataset.dashNextSuspended==="1";try{await w({action:"toggle_user_suspension",target_user_id:Number(h.dataset.dashSuspendUserId),is_suspended:_}),n.show_toast(_?"User account suspended":"User account restored"),await v()}catch(c){n.show_toast(c instanceof Error?c.message:"Could not update account status.",!0)}return}let e=t.closest("[data-dash-toggle-spot-id]");if(e){let _=e.dataset.dashNextActive==="1";try{await w({action:"toggle_spot_active",point_of_interest_id:Number(e.dataset.dashToggleSpotId),is_active:_}),n.show_toast(_?"Outdoor spot enabled":"Outdoor spot paused"),await Promise.all([v(),n.refresh_main_app_state()])}catch(c){n.show_toast(c instanceof Error?c.message:"Could not update spot status.",!0)}}}),{open_dashboard:C,close_dashboard:$,is_dashboard_open:g(()=>!f.hidden,"is_dashboard_open"),set_admin_access_visible:g(a=>{q.hidden=!a,!a&&!f.hidden&&$()},"set_admin_access_visible"),refresh_if_open:g(async()=>{f.hidden||await v()},"refresh_if_open")}}g(Y,"initialize_admin_dashboard_controller");export{Y as initialize_admin_dashboard_controller};
