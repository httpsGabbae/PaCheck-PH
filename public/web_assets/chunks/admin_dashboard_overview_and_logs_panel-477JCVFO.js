import{A as I,a as u,o as b,p as N,z as B}from"./chunk-OLJVCQ7V.js";var P={overview:{title:"Overview",subtitle:"Live site statistics, 7-day request activity, system health, and safety switches."},reports:{title:"Reports & queue",subtitle:"Review disputed clips, guard safety aborts, GCash top-ups, spot proposals, and load payouts."},logs:{title:"Error & event logs",subtitle:"Real-time API errors, access warnings, and admin audit events captured from SQLite."},users:{title:"Users, spots & AI zones",subtitle:"Inspect member accounts, outdoor spot health, and Gemini + Mapbox restricted zones."}};function a(o){return o.replace(/&/g,"&amp;").replace(/</g,"&lt;").replace(/>/g,"&gt;").replace(/"/g,"&quot;").replace(/'/g,"&#39;")}u(a,"escape_admin_html");function n(o){let g=document.getElementById(o);if(!g)throw new Error(`Missing admin dashboard element: ${o}`);return g}u(n,"get_required_element");function K(o){let g=n("admin_dashboard_backdrop"),x=n("open_admin_dashboard_nav_button"),j=n("open_admin_dashboard_panel_button"),C=n("close_admin_dashboard_button"),R=n("admin_dash_back_to_map_button"),L=n("admin_dash_refresh_button"),y=null,$="overview",E="all",q="",A="",T=!1;function D(s){$=P[s]?s:"overview";let e=P[$];n("admin_dash_stage_title").textContent=e.title,n("admin_dash_stage_subtitle").textContent=e.subtitle,document.querySelectorAll("[data-admin-dash-nav]").forEach(r=>{let l=r.dataset.adminDashNav===$;r.classList.toggle("is_active",l),l?r.setAttribute("aria-current","page"):r.removeAttribute("aria-current")}),document.querySelectorAll("[data-admin-dash-pane]").forEach(r=>{r.hidden=r.dataset.adminDashPane!==$})}u(D,"switch_dashboard_section");function z(s){let e=s.overview_metrics,r=e.disputed_requests+e.pending_topup_count+e.pending_spot_suggestion_count+e.pending_load_redemption_count,l=n("admin_dash_reports_badge");l.textContent=String(r),l.hidden=r===0;let c=e.error_logs_24h+e.warning_logs_24h,i=n("admin_dash_logs_badge");i.textContent=String(c),i.hidden=c===0,n("admin_dash_updated_at").textContent=`Updated ${s.generated_at} PHT`;let m=n("admin_dash_kpi_grid");m.innerHTML=`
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
    `;let t=n("admin_dash_daily_chart"),d=Math.max(1,...s.daily_request_series.map(_=>_.total_count));t.innerHTML=s.daily_request_series.map(_=>{let S=_.total_count>0?Math.max(12,Math.round(_.total_count/d*100)):4,O=_.total_count>0?Math.round(_.approved_count/_.total_count*100):0;return`
          <div class="admin_bar_column" title="${a(_.iso_date)}: ${_.total_count} total, ${_.approved_count} approved, ${_.flagged_count} flagged">
            <span class="admin_bar_count">${_.total_count}</span>
            <div class="admin_bar_track">
              <div class="admin_bar_fill ${_.total_count===0?"is_empty":""}" style="height: ${S}%">
                <div class="admin_bar_approved_slice" style="height: ${O}%"></div>
              </div>
            </div>
            <span class="admin_bar_day">${a(_.date_label)}</span>
          </div>
        `}).join("");let h=n("admin_dash_tag_breakdown"),f=Math.max(1,...s.request_tag_breakdown.map(_=>_.count));h.innerHTML=s.request_tag_breakdown.map(_=>{let S=_.count>0?Math.max(8,Math.round(_.count/f*100)):0;return`
          <div class="admin_tag_meter_row">
            <div class="row_between">
              <span class="admin_meter_label">${a(_.tag_label)}</span>
              <strong class="admin_meter_count">${_.count}</strong>
            </div>
            <div class="admin_meter_track">
              <div class="admin_meter_fill" style="width: ${S}%"></div>
            </div>
          </div>
        `}).join("");let v=s.safety_status;n("admin_dash_typhoon_toggle_btn").textContent=v.is_typhoon_pause_enabled?"Resume service":"Pause for typhoon",n("admin_dash_typhoon_state_pill").textContent=v.is_typhoon_pause_enabled?"Paused":"Live",n("admin_dash_typhoon_state_pill").className=v.is_typhoon_pause_enabled?"status_badge is_warning":"status_badge is_accent",n("admin_dash_curfew_start").value=String(v.curfew_start_hour),n("admin_dash_curfew_end").value=String(v.curfew_end_hour),n("admin_dash_curfew_state_pill").textContent=v.is_curfew_active?"Curfew active":"Open hours",n("admin_dash_health_summary").innerHTML=`
      <div class="admin_health_pill"><span>Approved clips</span><strong>${e.approved_requests}</strong></div>
      <div class="admin_health_pill"><span>Disputed clips</span><strong>${e.disputed_requests}</strong></div>
      <div class="admin_health_pill"><span>Unsafe aborts</span><strong>${e.unsafe_cancelled_requests}</strong></div>
      <div class="admin_health_pill"><span>Active spots</span><strong>${e.active_poi_count}</strong></div>
      <div class="admin_health_pill"><span>Scout points</span><strong>${e.total_reward_points_in_circulation}</strong></div>
      <div class="admin_health_pill"><span>AI restricted</span><strong>${e.ai_restricted_zone_count+e.ai_private_zone_count}</strong></div>
    `}u(z,"render_overview_pane");function U(s){let e=s.reports_and_queues,r=n("admin_dash_disputes_list");r.innerHTML=e.disputed_clips.length===0?'<p class="admin_empty_state">No open clip disputes right now.</p>':e.disputed_clips.map(t=>`
                <div class="admin_report_row">
                  <div class="admin_report_copy">
                    <div class="inline_group wrap_group">
                      <strong class="row_title">${a(t.location_name)}</strong>
                      <span class="status_badge">${a(t.dispute_reason??"reported")}</span>
                    </div>
                    <p class="whisper_note">
                      Requester: ${a(t.requester_name)} \xB7 Scout: ${a(t.scout_name??"Unknown")} \xB7 ${a(t.submitted_at??"")}
                    </p>
                  </div>
                  <div class="inline_group wrap_group">
                    <button type="button" class="secondary_outline_button" data-dash-dispute-id="${t.recon_request_id}" data-dash-resolution="uphold_scout">Uphold scout</button>
                    <button type="button" class="accent_outline_button" data-dash-dispute-id="${t.recon_request_id}" data-dash-resolution="refund_requester">Refund pass</button>
                  </div>
                </div>
              `).join("");let l=n("admin_dash_unsafe_list");l.innerHTML=e.unsafe_cancelled_reports.length===0?'<p class="admin_empty_state">No guard-blocked or unsafe safety aborts recorded.</p>':e.unsafe_cancelled_reports.map(t=>`
                <div class="admin_report_row">
                  <div class="admin_report_copy">
                    <strong class="row_title">${a(t.location_name)} (${a(t.district_label)})</strong>
                    <p class="whisper_note">
                      Scout: ${a(t.scout_name??"Unknown")} \xB7 Tag: ${a(t.recon_tag)} \xB7 ${a(t.resolved_at??t.created_at)}
                    </p>
                  </div>
                  <span class="status_badge">Guard / safety abort</span>
                </div>
              `).join("");let c=n("admin_dash_topups_list");c.innerHTML=e.pending_pass_topups.length===0?'<p class="admin_empty_state">No pending GCash pass top-ups.</p>':e.pending_pass_topups.map(t=>`
                <div class="admin_report_row">
                  <div class="admin_report_copy">
                    <strong class="row_title">${a(t.requester_name)} (${a(t.mobile_number)})</strong>
                    <p class="whisper_note">${a(t.bundle_label)} \xB7 &#8369;${t.amount_php} \xB7 Ref: ${a(t.gcash_reference_number)}</p>
                  </div>
                  <div class="inline_group">
                    <button type="button" class="primary_accent_button compact_pill_button" data-dash-topup-id="${t.topup_id}" data-dash-decision="approve">Approve</button>
                    <button type="button" class="secondary_outline_button" data-dash-topup-id="${t.topup_id}" data-dash-decision="reject">Reject</button>
                  </div>
                </div>
              `).join("");let i=n("admin_dash_suggestions_list");i.innerHTML=e.pending_spot_suggestions.length===0?'<p class="admin_empty_state">No pending outdoor spot suggestions.</p>':e.pending_spot_suggestions.map(t=>`
                <div class="admin_report_row">
                  <div class="admin_report_copy">
                    <strong class="row_title">${a(t.location_name)} (${a(t.district_label)})</strong>
                    <p class="whisper_note">By ${a(t.submitted_by_name)} \xB7 ${a(t.exterior_vantage_note)}</p>
                  </div>
                  <div class="inline_group">
                    <button type="button" class="primary_accent_button compact_pill_button" data-dash-suggestion-id="${t.suggestion_id}" data-dash-decision="approve">Approve</button>
                    <button type="button" class="secondary_outline_button" data-dash-suggestion-id="${t.suggestion_id}" data-dash-decision="reject">Reject</button>
                  </div>
                </div>
              `).join("");let m=n("admin_dash_loads_list");m.innerHTML=e.pending_load_redemptions.length===0?'<p class="admin_empty_state">No pending prepaid load payouts.</p>':e.pending_load_redemptions.map(t=>`
                <div class="admin_report_row">
                  <div class="admin_report_copy">
                    <strong class="row_title">${a(t.reward_label)} &rarr; ${a(t.recipient_mobile_number)}</strong>
                    <p class="whisper_note">Scout: ${a(t.scout_name)} \xB7 ${t.point_cost} pts \xB7 ${a(t.created_at)}</p>
                  </div>
                  <div class="inline_group">
                    <input type="text" class="clean_text_input admin_load_ref_input" id="dash_load_ref_${t.redemption_id}" placeholder="Telco ref #">
                    <button type="button" class="primary_accent_button compact_pill_button" data-dash-fulfill-load-id="${t.redemption_id}">Mark sent</button>
                  </div>
                </div>
              `).join("")}u(U,"render_reports_pane");function M(){let s=n("admin_dash_logs_table_body"),e=n("admin_dash_logs_count_label"),r=y?.recent_system_logs??[],l=q.trim().toLowerCase(),c=r.filter(i=>E!=="all"&&i.severity!==E?!1:l!==""?`${i.source_component} ${i.event_summary} ${i.detail_context??""} ${i.actor_credential??""} ${i.client_ip_address??""}`.toLowerCase().includes(l):!0);if(e.textContent=`${c.length} of ${r.length} entries`,c.length===0){s.innerHTML='<p class="admin_empty_state">No system logs match the active filter.</p>';return}s.innerHTML=c.map(i=>{let m=i.severity==="error"?"is_sev_error":i.severity==="warning"?"is_sev_warning":"is_sev_info",t=i.actor_credential?`${i.actor_display_name??"User"} (${i.actor_credential})`:i.client_ip_address??"System";return`
          <div class="admin_log_row">
            <div class="admin_log_meta">
              <span class="admin_sev_pill ${m}">${a(i.severity)}</span>
              <code class="admin_log_source">${a(i.source_component)}</code>
              <span class="admin_log_time">${a(i.created_at)}</span>
            </div>
            <div class="admin_log_message">${a(i.event_summary)}</div>
            <div class="admin_log_footer">
              <span>${a(i.detail_context??"No extra detail")}</span>
              <span>Actor: ${a(t)}</span>
            </div>
          </div>
        `}).join("")}u(M,"render_logs_pane");function k(){let s=y;if(!s)return;let e=o.get_current_user_id(),r=A.trim().toLowerCase(),l=s.users_directory.filter(t=>r===""?!0:`${t.display_name} ${t.mobile_number}`.toLowerCase().includes(r)),c=n("admin_dash_users_tbody");c.innerHTML=l.length===0?'<tr><td colspan="6" class="admin_empty_cell">No matching accounts found.</td></tr>':l.map(t=>{let d=e!==null&&t.user_id===e,h=Number(t.is_account_suspended)===1,f=Number(t.is_admin)===1?'<span class="status_badge is_accent">Admin</span>':"",v=h?'<span class="admin_sev_pill is_sev_error">Suspended</span>':Number(t.is_scout_on_duty)===1?'<span class="status_badge is_accent">On duty</span>':'<span class="status_badge">Active</span>',_=d?'<span class="whisper_note">Current admin</span>':`<button type="button" class="secondary_outline_button admin_compact_btn" data-dash-suspend-user-id="${t.user_id}" data-dash-next-suspended="${h?"0":"1"}">${h?"Restore":"Suspend"}</button>`;return`
                <tr>
                  <td>
                    <div class="admin_table_primary">${a(t.display_name)} ${f}</div>
                    <div class="whisper_note">${a(t.mobile_number)}</div>
                  </td>
                  <td>${v}</td>
                  <td class="admin_num_cell">${t.check_pass_balance}</td>
                  <td class="admin_num_cell">${t.earned_reward_points}</td>
                  <td class="admin_num_cell">${t.total_approved_clips} / ${t.dispute_count_last_30_days}</td>
                  <td class="admin_action_cell">${_}</td>
                </tr>
              `}).join("");let i=n("admin_dash_spots_tbody");i.innerHTML=s.points_of_interest_directory.map(t=>{let d=Number(t.is_active)===1;return`
          <tr>
            <td>
              <div class="admin_table_primary">${a(t.location_name)}</div>
              <div class="whisper_note">${a(t.district_label)}</div>
            </td>
            <td class="admin_num_cell">${t.guard_cancellation_count}</td>
            <td>${d?'<span class="status_badge is_accent">Active</span>':'<span class="status_badge">Paused</span>'}</td>
            <td class="admin_action_cell">
              <button type="button" class="secondary_outline_button admin_compact_btn" data-dash-toggle-spot-id="${t.point_of_interest_id}" data-dash-next-active="${d?"0":"1"}">
                ${d?"Pause":"Enable"}
              </button>
            </td>
          </tr>
        `}).join("");let m=n("admin_dash_ai_zones_tbody");m.innerHTML=s.ai_restricted_zones.length===0?'<tr><td colspan="4" class="admin_empty_cell">No cached Gemini + Mapbox zone verdicts yet.</td></tr>':s.ai_restricted_zones.map(t=>{let d=t.zone_kind==="restricted"?"is_sev_error":t.zone_kind==="private"?"is_sev_warning":"is_sev_info";return`
                <tr>
                  <td>
                    <div class="admin_table_primary">${a(t.zone_label)}</div>
                    <div class="whisper_note">${a(t.district_label)}</div>
                  </td>
                  <td><span class="admin_sev_pill ${d}">${a(t.zone_kind)}</span></td>
                  <td class="admin_reason_cell">${a(t.reason_text)}</td>
                  <td class="whisper_note">${a(t.cached_at)}</td>
                </tr>
              `}).join("")}u(k,"render_users_and_data_pane");async function p(){if(!T){T=!0,L.disabled=!0;try{let s=await N();y=s,z(s),U(s),M(),k()}catch(s){o.show_toast(s instanceof Error?s.message:"Could not load admin dashboard telemetry.",!0)}finally{T=!1,L.disabled=!1}}}u(p,"load_and_render_dashboard_data");async function H(s="overview"){D(s),g.hidden=!1,document.body.classList.add("has_open_modal");let e=n("admin_dashboard_shell");B(e,C),await p()}u(H,"open_dashboard");function w(){g.hidden=!0,document.body.classList.remove("has_open_modal"),I()}return u(w,"close_dashboard"),x.addEventListener("click",()=>void H("overview")),j.addEventListener("click",()=>void H("overview")),C.addEventListener("click",w),R.addEventListener("click",w),L.addEventListener("click",()=>void p()),g.addEventListener("click",s=>{s.target===s.currentTarget&&w()}),document.querySelectorAll("[data-admin-dash-nav]").forEach(s=>{s.addEventListener("click",()=>{D(s.dataset.adminDashNav??"overview")})}),document.querySelectorAll("[data-dash-log-filter]").forEach(s=>{s.addEventListener("click",()=>{let e=s.dataset.dashLogFilter??"all";E=e,document.querySelectorAll("[data-dash-log-filter]").forEach(r=>{r.classList.toggle("is_active",r.dataset.dashLogFilter===e)}),M()})}),n("admin_dash_log_search_input").addEventListener("input",s=>{q=s.currentTarget.value,M()}),n("admin_dash_user_search_input").addEventListener("input",s=>{A=s.currentTarget.value,k()}),n("admin_dash_typhoon_toggle_btn").addEventListener("click",async()=>{let s=y?.safety_status.is_typhoon_pause_enabled??!1;try{await b({action:"set_typhoon_pause",is_typhoon_pause_enabled:!s}),o.show_toast(s?"Service resumed":"Typhoon pause enabled"),await Promise.all([p(),o.refresh_main_app_state()])}catch(e){o.show_toast(e instanceof Error?e.message:"Could not update weather pause.",!0)}}),n("admin_dash_save_curfew_btn").addEventListener("click",async()=>{try{await b({action:"set_curfew_hours",curfew_start_hour:Number(n("admin_dash_curfew_start").value),curfew_end_hour:Number(n("admin_dash_curfew_end").value)}),o.show_toast("Curfew hours updated"),await Promise.all([p(),o.refresh_main_app_state()])}catch(s){o.show_toast(s instanceof Error?s.message:"Could not update curfew hours.",!0)}}),n("admin_dash_clear_logs_btn").addEventListener("click",async()=>{try{await b({action:"clear_system_logs"}),o.show_toast("Historical system logs cleared"),await p()}catch(s){o.show_toast(s instanceof Error?s.message:"Could not clear logs.",!0)}}),g.addEventListener("click",async s=>{let e=s.target,r=e.closest("[data-dash-dispute-id]");if(r){try{await b({action:"resolve_dispute",recon_request_id:Number(r.dataset.dashDisputeId),resolution:r.dataset.dashResolution}),o.show_toast("Dispute resolved"),await Promise.all([p(),o.refresh_main_app_state()])}catch(d){o.show_toast(d instanceof Error?d.message:"Could not resolve dispute.",!0)}return}let l=e.closest("[data-dash-topup-id]");if(l){try{await b({action:"review_pass_topup",topup_id:Number(l.dataset.dashTopupId),decision:l.dataset.dashDecision}),o.show_toast(l.dataset.dashDecision==="approve"?"GCash top-up approved":"Top-up rejected"),await Promise.all([p(),o.refresh_main_app_state()])}catch(d){o.show_toast(d instanceof Error?d.message:"Could not review top-up.",!0)}return}let c=e.closest("[data-dash-suggestion-id]");if(c){try{await b({action:"review_spot_suggestion",suggestion_id:Number(c.dataset.dashSuggestionId),decision:c.dataset.dashDecision}),o.show_toast(c.dataset.dashDecision==="approve"?"Outdoor spot approved":"Suggestion rejected"),await Promise.all([p(),o.refresh_main_app_state()])}catch(d){o.show_toast(d instanceof Error?d.message:"Could not review spot.",!0)}return}let i=e.closest("[data-dash-fulfill-load-id]");if(i){let d=Number(i.dataset.dashFulfillLoadId),f=document.getElementById(`dash_load_ref_${d}`)?.value.trim()??"";if(!f){o.show_toast("Enter the telco load reference first.",!0);return}try{await b({action:"fulfill_load_redemption",redemption_id:d,external_fulfillment_reference:f}),o.show_toast("Load payout marked fulfilled"),await Promise.all([p(),o.refresh_main_app_state()])}catch(v){o.show_toast(v instanceof Error?v.message:"Could not fulfill load payout.",!0)}return}let m=e.closest("[data-dash-suspend-user-id]");if(m){let d=m.dataset.dashNextSuspended==="1";try{await b({action:"toggle_user_suspension",target_user_id:Number(m.dataset.dashSuspendUserId),is_suspended:d}),o.show_toast(d?"User account suspended":"User account restored"),await p()}catch(h){o.show_toast(h instanceof Error?h.message:"Could not update account status.",!0)}return}let t=e.closest("[data-dash-toggle-spot-id]");if(t){let d=t.dataset.dashNextActive==="1";try{await b({action:"toggle_spot_active",point_of_interest_id:Number(t.dataset.dashToggleSpotId),is_active:d}),o.show_toast(d?"Outdoor spot enabled":"Outdoor spot paused"),await Promise.all([p(),o.refresh_main_app_state()])}catch(h){o.show_toast(h instanceof Error?h.message:"Could not update spot status.",!0)}}}),{open_dashboard:H,close_dashboard:w,is_dashboard_open:u(()=>!g.hidden,"is_dashboard_open"),set_admin_access_visible:u(s=>{x.hidden=!s,!s&&!g.hidden&&w()},"set_admin_access_visible"),refresh_if_open:u(async()=>{g.hidden||await p()},"refresh_if_open")}}u(K,"initialize_admin_dashboard_controller");export{K as initialize_admin_dashboard_controller};
