import { fetch_admin_dashboard_overview_and_logs, run_admin_operation, } from './micro_recon_api_client.js';
import { activate_modal_focus_trap, release_modal_focus_trap, } from './mobile_bottom_sheet_and_modal_focus_controller.js';
const DASHBOARD_SECTION_META = {
    overview: {
        title: 'Overview',
        subtitle: 'Live site statistics, 7-day request activity, system health, and safety switches.',
    },
    reports: {
        title: 'Reports & queue',
        subtitle: 'Review disputed clips, guard safety aborts, GCash top-ups, spot proposals, and load payouts.',
    },
    logs: {
        title: 'Error & event logs',
        subtitle: 'Real-time API errors, access warnings, and admin audit events captured from SQLite.',
    },
    users: {
        title: 'Users, spots & AI zones',
        subtitle: 'Inspect member accounts, outdoor spot health, and Gemini + Mapbox restricted zones.',
    },
};
function escape_admin_html(raw_text) {
    return raw_text
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}
function get_required_element(element_id) {
    const element = document.getElementById(element_id);
    if (!element) {
        throw new Error(`Missing admin dashboard element: ${element_id}`);
    }
    return element;
}
export function initialize_admin_dashboard_controller(callbacks) {
    const backdrop = get_required_element('admin_dashboard_backdrop');
    const nav_launch_button = get_required_element('open_admin_dashboard_nav_button');
    const panel_launch_button = get_required_element('open_admin_dashboard_panel_button');
    const close_button = get_required_element('close_admin_dashboard_button');
    const back_to_map_button = get_required_element('admin_dash_back_to_map_button');
    const refresh_button = get_required_element('admin_dash_refresh_button');
    let cached_dashboard_data = null;
    let active_section_key = 'overview';
    let active_log_severity_filter = 'all';
    let active_log_search_query = '';
    let active_user_search_query = '';
    let is_loading_dashboard = false;
    function switch_dashboard_section(section_key) {
        active_section_key = DASHBOARD_SECTION_META[section_key] ? section_key : 'overview';
        const meta = DASHBOARD_SECTION_META[active_section_key];
        get_required_element('admin_dash_stage_title').textContent = meta.title;
        get_required_element('admin_dash_stage_subtitle').textContent = meta.subtitle;
        document.querySelectorAll('[data-admin-dash-nav]').forEach((nav_button) => {
            const is_selected = nav_button.dataset.adminDashNav === active_section_key;
            nav_button.classList.toggle('is_active', is_selected);
            if (is_selected) {
                nav_button.setAttribute('aria-current', 'page');
            }
            else {
                nav_button.removeAttribute('aria-current');
            }
        });
        document.querySelectorAll('[data-admin-dash-pane]').forEach((pane) => {
            pane.hidden = pane.dataset.adminDashPane !== active_section_key;
        });
    }
    function render_overview_pane(data) {
        const metrics = data.overview_metrics;
        const total_pending_actions = metrics.disputed_requests +
            metrics.pending_topup_count +
            metrics.pending_spot_suggestion_count +
            metrics.pending_load_redemption_count;
        // Update sidebar badge counts
        const reports_badge = get_required_element('admin_dash_reports_badge');
        reports_badge.textContent = String(total_pending_actions);
        reports_badge.hidden = total_pending_actions === 0;
        const logs_alert_count = metrics.error_logs_24h + metrics.warning_logs_24h;
        const logs_badge = get_required_element('admin_dash_logs_badge');
        logs_badge.textContent = String(logs_alert_count);
        logs_badge.hidden = logs_alert_count === 0;
        get_required_element('admin_dash_updated_at').textContent = `Updated ${data.generated_at} PHT`;
        // 4 primary KPI cards
        const kpi_grid = get_required_element('admin_dash_kpi_grid');
        kpi_grid.innerHTML = `
      <div class="admin_kpi_card">
        <span class="admin_kpi_label">Total accounts</span>
        <strong class="admin_kpi_value">${metrics.total_users}</strong>
        <span class="admin_kpi_sub">${metrics.active_scouts_on_duty} scouts on duty · ${metrics.suspended_users} suspended</span>
      </div>
      <div class="admin_kpi_card">
        <span class="admin_kpi_label">Street check requests</span>
        <strong class="admin_kpi_value">${metrics.total_requests}</strong>
        <span class="admin_kpi_sub">${metrics.approval_rate_percent}% approval · ${metrics.open_requests} open now</span>
      </div>
      <div class="admin_kpi_card">
        <span class="admin_kpi_label">Approved top-up revenue</span>
        <strong class="admin_kpi_value">&#8369;${metrics.approved_topup_php_revenue.toLocaleString()}</strong>
        <span class="admin_kpi_sub">${metrics.total_passes_in_circulation} passes · ${metrics.available_voucher_count} eGCs ready</span>
      </div>
      <div class="admin_kpi_card">
        <span class="admin_kpi_label">Errors &amp; warnings (24h)</span>
        <strong class="admin_kpi_value">${metrics.error_logs_24h} / ${metrics.warning_logs_24h}</strong>
        <span class="admin_kpi_sub">${metrics.ai_restricted_zone_count + metrics.ai_private_zone_count} AI zones · DB ${metrics.sqlite_file_size_kb} KB</span>
      </div>
    `;
        // 7-day request activity chart (pure HTML/CSS bars)
        const chart_container = get_required_element('admin_dash_daily_chart');
        const max_daily_total = Math.max(1, ...data.daily_request_series.map((day) => day.total_count));
        chart_container.innerHTML = data.daily_request_series
            .map((day) => {
            const total_height_pct = day.total_count > 0 ? Math.max(12, Math.round((day.total_count / max_daily_total) * 100)) : 4;
            const approved_height_pct = day.total_count > 0 ? Math.round((day.approved_count / day.total_count) * 100) : 0;
            return `
          <div class="admin_bar_column" title="${escape_admin_html(day.iso_date)}: ${day.total_count} total, ${day.approved_count} approved, ${day.flagged_count} flagged">
            <span class="admin_bar_count">${day.total_count}</span>
            <div class="admin_bar_track">
              <div class="admin_bar_fill ${day.total_count === 0 ? 'is_empty' : ''}" style="height: ${total_height_pct}%">
                <div class="admin_bar_approved_slice" style="height: ${approved_height_pct}%"></div>
              </div>
            </div>
            <span class="admin_bar_day">${escape_admin_html(day.date_label)}</span>
          </div>
        `;
        })
            .join('');
        // Request tag breakdown horizontal bars
        const tag_container = get_required_element('admin_dash_tag_breakdown');
        const max_tag_count = Math.max(1, ...data.request_tag_breakdown.map((item) => item.count));
        tag_container.innerHTML = data.request_tag_breakdown
            .map((item) => {
            const width_pct = item.count > 0 ? Math.max(8, Math.round((item.count / max_tag_count) * 100)) : 0;
            return `
          <div class="admin_tag_meter_row">
            <div class="row_between">
              <span class="admin_meter_label">${escape_admin_html(item.tag_label)}</span>
              <strong class="admin_meter_count">${item.count}</strong>
            </div>
            <div class="admin_meter_track">
              <div class="admin_meter_fill" style="width: ${width_pct}%"></div>
            </div>
          </div>
        `;
        })
            .join('');
        // System health & safety switches
        const safety = data.safety_status;
        get_required_element('admin_dash_typhoon_toggle_btn').textContent =
            safety.is_typhoon_pause_enabled ? 'Resume service' : 'Pause for typhoon';
        get_required_element('admin_dash_typhoon_state_pill').textContent =
            safety.is_typhoon_pause_enabled ? 'Paused' : 'Live';
        get_required_element('admin_dash_typhoon_state_pill').className =
            safety.is_typhoon_pause_enabled ? 'status_badge is_warning' : 'status_badge is_accent';
        get_required_element('admin_dash_curfew_start').value = String(safety.curfew_start_hour);
        get_required_element('admin_dash_curfew_end').value = String(safety.curfew_end_hour);
        get_required_element('admin_dash_curfew_state_pill').textContent =
            safety.is_curfew_active ? 'Curfew active' : 'Open hours';
        get_required_element('admin_dash_health_summary').innerHTML = `
      <div class="admin_health_pill"><span>Approved clips</span><strong>${metrics.approved_requests}</strong></div>
      <div class="admin_health_pill"><span>Disputed clips</span><strong>${metrics.disputed_requests}</strong></div>
      <div class="admin_health_pill"><span>Unsafe aborts</span><strong>${metrics.unsafe_cancelled_requests}</strong></div>
      <div class="admin_health_pill"><span>Active spots</span><strong>${metrics.active_poi_count}</strong></div>
      <div class="admin_health_pill"><span>Scout points</span><strong>${metrics.total_reward_points_in_circulation}</strong></div>
      <div class="admin_health_pill"><span>AI restricted</span><strong>${metrics.ai_restricted_zone_count + metrics.ai_private_zone_count}</strong></div>
    `;
    }
    function render_reports_pane(data) {
        const queues = data.reports_and_queues;
        // Disputed clips
        const disputed_container = get_required_element('admin_dash_disputes_list');
        disputed_container.innerHTML =
            queues.disputed_clips.length === 0
                ? '<p class="admin_empty_state">No open clip disputes right now.</p>'
                : queues.disputed_clips
                    .map((clip) => `
                <div class="admin_report_row">
                  <div class="admin_report_copy">
                    <div class="inline_group wrap_group">
                      <strong class="row_title">${escape_admin_html(clip.location_name)}</strong>
                      <span class="status_badge">${escape_admin_html(clip.dispute_reason ?? 'reported')}</span>
                    </div>
                    <p class="whisper_note">
                      Requester: ${escape_admin_html(clip.requester_name)} · Scout: ${escape_admin_html(clip.scout_name ?? 'Unknown')} · ${escape_admin_html(clip.submitted_at ?? '')}
                    </p>
                  </div>
                  <div class="inline_group wrap_group">
                    <button type="button" class="secondary_outline_button" data-dash-dispute-id="${clip.recon_request_id}" data-dash-resolution="uphold_scout">Uphold scout</button>
                    <button type="button" class="accent_outline_button" data-dash-dispute-id="${clip.recon_request_id}" data-dash-resolution="refund_requester">Refund pass</button>
                  </div>
                </div>
              `)
                    .join('');
        // Unsafe / Guard-blocked reports
        const unsafe_container = get_required_element('admin_dash_unsafe_list');
        unsafe_container.innerHTML =
            queues.unsafe_cancelled_reports.length === 0
                ? '<p class="admin_empty_state">No guard-blocked or unsafe safety aborts recorded.</p>'
                : queues.unsafe_cancelled_reports
                    .map((report) => `
                <div class="admin_report_row">
                  <div class="admin_report_copy">
                    <strong class="row_title">${escape_admin_html(report.location_name)} (${escape_admin_html(report.district_label)})</strong>
                    <p class="whisper_note">
                      Scout: ${escape_admin_html(report.scout_name ?? 'Unknown')} · Tag: ${escape_admin_html(report.recon_tag)} · ${escape_admin_html(report.resolved_at ?? report.created_at)}
                    </p>
                  </div>
                  <span class="status_badge">Guard / safety abort</span>
                </div>
              `)
                    .join('');
        // Pending GCash top-ups
        const topups_container = get_required_element('admin_dash_topups_list');
        topups_container.innerHTML =
            queues.pending_pass_topups.length === 0
                ? '<p class="admin_empty_state">No pending GCash pass top-ups.</p>'
                : queues.pending_pass_topups
                    .map((topup) => `
                <div class="admin_report_row">
                  <div class="admin_report_copy">
                    <strong class="row_title">${escape_admin_html(topup.requester_name)} (${escape_admin_html(topup.mobile_number)})</strong>
                    <p class="whisper_note">${escape_admin_html(topup.bundle_label)} · &#8369;${topup.amount_php} · Ref: ${escape_admin_html(topup.gcash_reference_number)}</p>
                  </div>
                  <div class="inline_group">
                    <button type="button" class="primary_accent_button compact_pill_button" data-dash-topup-id="${topup.topup_id}" data-dash-decision="approve">Approve</button>
                    <button type="button" class="secondary_outline_button" data-dash-topup-id="${topup.topup_id}" data-dash-decision="reject">Reject</button>
                  </div>
                </div>
              `)
                    .join('');
        // Pending Spot Suggestions
        const suggestions_container = get_required_element('admin_dash_suggestions_list');
        suggestions_container.innerHTML =
            queues.pending_spot_suggestions.length === 0
                ? '<p class="admin_empty_state">No pending outdoor spot suggestions.</p>'
                : queues.pending_spot_suggestions
                    .map((spot) => `
                <div class="admin_report_row">
                  <div class="admin_report_copy">
                    <strong class="row_title">${escape_admin_html(spot.location_name)} (${escape_admin_html(spot.district_label)})</strong>
                    <p class="whisper_note">By ${escape_admin_html(spot.submitted_by_name)} · ${escape_admin_html(spot.exterior_vantage_note)}</p>
                  </div>
                  <div class="inline_group">
                    <button type="button" class="primary_accent_button compact_pill_button" data-dash-suggestion-id="${spot.suggestion_id}" data-dash-decision="approve">Approve</button>
                    <button type="button" class="secondary_outline_button" data-dash-suggestion-id="${spot.suggestion_id}" data-dash-decision="reject">Reject</button>
                  </div>
                </div>
              `)
                    .join('');
        // Pending Prepaid Load Redemptions
        const loads_container = get_required_element('admin_dash_loads_list');
        loads_container.innerHTML =
            queues.pending_load_redemptions.length === 0
                ? '<p class="admin_empty_state">No pending prepaid load payouts.</p>'
                : queues.pending_load_redemptions
                    .map((load) => `
                <div class="admin_report_row">
                  <div class="admin_report_copy">
                    <strong class="row_title">${escape_admin_html(load.reward_label)} &rarr; ${escape_admin_html(load.recipient_mobile_number)}</strong>
                    <p class="whisper_note">Scout: ${escape_admin_html(load.scout_name)} · ${load.point_cost} pts · ${escape_admin_html(load.created_at)}</p>
                  </div>
                  <div class="inline_group">
                    <input type="text" class="clean_text_input admin_load_ref_input" id="dash_load_ref_${load.redemption_id}" placeholder="Telco ref #">
                    <button type="button" class="primary_accent_button compact_pill_button" data-dash-fulfill-load-id="${load.redemption_id}">Mark sent</button>
                  </div>
                </div>
              `)
                    .join('');
    }
    function render_logs_pane() {
        const logs_container = get_required_element('admin_dash_logs_table_body');
        const logs_count_label = get_required_element('admin_dash_logs_count_label');
        const all_logs = cached_dashboard_data?.recent_system_logs ?? [];
        const normalized_query = active_log_search_query.trim().toLowerCase();
        const filtered_logs = all_logs.filter((entry) => {
            if (active_log_severity_filter !== 'all' && entry.severity !== active_log_severity_filter) {
                return false;
            }
            if (normalized_query !== '') {
                const haystack = `${entry.source_component} ${entry.event_summary} ${entry.detail_context ?? ''} ${entry.actor_credential ?? ''} ${entry.client_ip_address ?? ''}`.toLowerCase();
                return haystack.includes(normalized_query);
            }
            return true;
        });
        logs_count_label.textContent = `${filtered_logs.length} of ${all_logs.length} entries`;
        if (filtered_logs.length === 0) {
            logs_container.innerHTML = '<p class="admin_empty_state">No system logs match the active filter.</p>';
            return;
        }
        logs_container.innerHTML = filtered_logs
            .map((entry) => {
            const severity_class = entry.severity === 'error'
                ? 'is_sev_error'
                : entry.severity === 'warning'
                    ? 'is_sev_warning'
                    : 'is_sev_info';
            const actor_label = entry.actor_credential
                ? `${entry.actor_display_name ?? 'User'} (${entry.actor_credential})`
                : entry.client_ip_address ?? 'System';
            return `
          <div class="admin_log_row">
            <div class="admin_log_meta">
              <span class="admin_sev_pill ${severity_class}">${escape_admin_html(entry.severity)}</span>
              <code class="admin_log_source">${escape_admin_html(entry.source_component)}</code>
              <span class="admin_log_time">${escape_admin_html(entry.created_at)}</span>
            </div>
            <div class="admin_log_message">${escape_admin_html(entry.event_summary)}</div>
            <div class="admin_log_footer">
              <span>${escape_admin_html(entry.detail_context ?? 'No extra detail')}</span>
              <span>Actor: ${escape_admin_html(actor_label)}</span>
            </div>
          </div>
        `;
        })
            .join('');
    }
    function render_users_and_data_pane() {
        const data = cached_dashboard_data;
        if (!data) {
            return;
        }
        const current_admin_id = callbacks.get_current_user_id();
        const normalized_user_query = active_user_search_query.trim().toLowerCase();
        const filtered_users = data.users_directory.filter((user) => {
            if (normalized_user_query === '') {
                return true;
            }
            return `${user.display_name} ${user.mobile_number}`.toLowerCase().includes(normalized_user_query);
        });
        const users_body = get_required_element('admin_dash_users_tbody');
        users_body.innerHTML =
            filtered_users.length === 0
                ? '<tr><td colspan="6" class="admin_empty_cell">No matching accounts found.</td></tr>'
                : filtered_users
                    .map((user) => {
                    const is_self = current_admin_id !== null && user.user_id === current_admin_id;
                    const is_suspended = Number(user.is_account_suspended) === 1;
                    const role_badge = Number(user.is_admin) === 1 ? '<span class="status_badge is_accent">Admin</span>' : '';
                    const status_badge = is_suspended
                        ? '<span class="admin_sev_pill is_sev_error">Suspended</span>'
                        : Number(user.is_scout_on_duty) === 1
                            ? '<span class="status_badge is_accent">On duty</span>'
                            : '<span class="status_badge">Active</span>';
                    const action_html = is_self
                        ? '<span class="whisper_note">Current admin</span>'
                        : `<button type="button" class="secondary_outline_button admin_compact_btn" data-dash-suspend-user-id="${user.user_id}" data-dash-next-suspended="${is_suspended ? '0' : '1'}">${is_suspended ? 'Restore' : 'Suspend'}</button>`;
                    return `
                <tr>
                  <td>
                    <div class="admin_table_primary">${escape_admin_html(user.display_name)} ${role_badge}</div>
                    <div class="whisper_note">${escape_admin_html(user.mobile_number)}</div>
                  </td>
                  <td>${status_badge}</td>
                  <td class="admin_num_cell">${user.check_pass_balance}</td>
                  <td class="admin_num_cell">${user.earned_reward_points}</td>
                  <td class="admin_num_cell">${user.total_approved_clips} / ${user.dispute_count_last_30_days}</td>
                  <td class="admin_action_cell">${action_html}</td>
                </tr>
              `;
                })
                    .join('');
        // Approved Outdoor Spots
        const spots_body = get_required_element('admin_dash_spots_tbody');
        spots_body.innerHTML = data.points_of_interest_directory
            .map((spot) => {
            const is_active = Number(spot.is_active) === 1;
            return `
          <tr>
            <td>
              <div class="admin_table_primary">${escape_admin_html(spot.location_name)}</div>
              <div class="whisper_note">${escape_admin_html(spot.district_label)}</div>
            </td>
            <td class="admin_num_cell">${spot.guard_cancellation_count}</td>
            <td>${is_active ? '<span class="status_badge is_accent">Active</span>' : '<span class="status_badge">Paused</span>'}</td>
            <td class="admin_action_cell">
              <button type="button" class="secondary_outline_button admin_compact_btn" data-dash-toggle-spot-id="${spot.point_of_interest_id}" data-dash-next-active="${is_active ? '0' : '1'}">
                ${is_active ? 'Pause' : 'Enable'}
              </button>
            </td>
          </tr>
        `;
        })
            .join('');
        // Gemini + Mapbox AI Restricted Zones
        const zones_body = get_required_element('admin_dash_ai_zones_tbody');
        zones_body.innerHTML =
            data.ai_restricted_zones.length === 0
                ? '<tr><td colspan="4" class="admin_empty_cell">No cached Gemini + Mapbox zone verdicts yet.</td></tr>'
                : data.ai_restricted_zones
                    .map((zone) => {
                    const kind_class = zone.zone_kind === 'restricted'
                        ? 'is_sev_error'
                        : zone.zone_kind === 'private'
                            ? 'is_sev_warning'
                            : 'is_sev_info';
                    return `
                <tr>
                  <td>
                    <div class="admin_table_primary">${escape_admin_html(zone.zone_label)}</div>
                    <div class="whisper_note">${escape_admin_html(zone.district_label)}</div>
                  </td>
                  <td><span class="admin_sev_pill ${kind_class}">${escape_admin_html(zone.zone_kind)}</span></td>
                  <td class="admin_reason_cell">${escape_admin_html(zone.reason_text)}</td>
                  <td class="whisper_note">${escape_admin_html(zone.cached_at)}</td>
                </tr>
              `;
                })
                    .join('');
    }
    async function load_and_render_dashboard_data() {
        if (is_loading_dashboard) {
            return;
        }
        is_loading_dashboard = true;
        refresh_button.disabled = true;
        try {
            const response = await fetch_admin_dashboard_overview_and_logs();
            cached_dashboard_data = response;
            render_overview_pane(response);
            render_reports_pane(response);
            render_logs_pane();
            render_users_and_data_pane();
        }
        catch (error) {
            callbacks.show_toast(error instanceof Error ? error.message : 'Could not load admin dashboard telemetry.', true);
        }
        finally {
            is_loading_dashboard = false;
            refresh_button.disabled = false;
        }
    }
    async function open_dashboard(initial_section = 'overview') {
        switch_dashboard_section(initial_section);
        backdrop.hidden = false;
        document.body.classList.add('has_open_modal');
        const dashboard_dialog = get_required_element('admin_dashboard_shell');
        activate_modal_focus_trap(dashboard_dialog, close_button);
        await load_and_render_dashboard_data();
    }
    function close_dashboard() {
        backdrop.hidden = true;
        document.body.classList.remove('has_open_modal');
        release_modal_focus_trap();
    }
    // Navigation & Close Listeners
    nav_launch_button.addEventListener('click', () => void open_dashboard('overview'));
    panel_launch_button.addEventListener('click', () => void open_dashboard('overview'));
    close_button.addEventListener('click', close_dashboard);
    back_to_map_button.addEventListener('click', close_dashboard);
    refresh_button.addEventListener('click', () => void load_and_render_dashboard_data());
    backdrop.addEventListener('click', (click_event) => {
        if (click_event.target === click_event.currentTarget) {
            close_dashboard();
        }
    });
    document.querySelectorAll('[data-admin-dash-nav]').forEach((nav_button) => {
        nav_button.addEventListener('click', () => {
            switch_dashboard_section(nav_button.dataset.adminDashNav ?? 'overview');
        });
    });
    // Log severity filter & search
    document.querySelectorAll('[data-dash-log-filter]').forEach((filter_button) => {
        filter_button.addEventListener('click', () => {
            const next_filter = (filter_button.dataset.dashLogFilter ?? 'all');
            active_log_severity_filter = next_filter;
            document.querySelectorAll('[data-dash-log-filter]').forEach((btn) => {
                btn.classList.toggle('is_active', btn.dataset.dashLogFilter === next_filter);
            });
            render_logs_pane();
        });
    });
    get_required_element('admin_dash_log_search_input').addEventListener('input', (input_event) => {
        active_log_search_query = input_event.currentTarget.value;
        render_logs_pane();
    });
    get_required_element('admin_dash_user_search_input').addEventListener('input', (input_event) => {
        active_user_search_query = input_event.currentTarget.value;
        render_users_and_data_pane();
    });
    // Quick Safety Controls inside Overview
    get_required_element('admin_dash_typhoon_toggle_btn').addEventListener('click', async () => {
        const currently_paused = cached_dashboard_data?.safety_status.is_typhoon_pause_enabled ?? false;
        try {
            await run_admin_operation({
                action: 'set_typhoon_pause',
                is_typhoon_pause_enabled: !currently_paused,
            });
            callbacks.show_toast(!currently_paused ? 'Typhoon pause enabled' : 'Service resumed');
            await Promise.all([load_and_render_dashboard_data(), callbacks.refresh_main_app_state()]);
        }
        catch (error) {
            callbacks.show_toast(error instanceof Error ? error.message : 'Could not update weather pause.', true);
        }
    });
    get_required_element('admin_dash_save_curfew_btn').addEventListener('click', async () => {
        try {
            await run_admin_operation({
                action: 'set_curfew_hours',
                curfew_start_hour: Number(get_required_element('admin_dash_curfew_start').value),
                curfew_end_hour: Number(get_required_element('admin_dash_curfew_end').value),
            });
            callbacks.show_toast('Curfew hours updated');
            await Promise.all([load_and_render_dashboard_data(), callbacks.refresh_main_app_state()]);
        }
        catch (error) {
            callbacks.show_toast(error instanceof Error ? error.message : 'Could not update curfew hours.', true);
        }
    });
    get_required_element('admin_dash_clear_logs_btn').addEventListener('click', async () => {
        try {
            await run_admin_operation({ action: 'clear_system_logs' });
            callbacks.show_toast('Historical system logs cleared');
            await load_and_render_dashboard_data();
        }
        catch (error) {
            callbacks.show_toast(error instanceof Error ? error.message : 'Could not clear logs.', true);
        }
    });
    // Delegated moderation & user/spot toggle actions inside dashboard
    backdrop.addEventListener('click', async (click_event) => {
        const target_element = click_event.target;
        const dispute_button = target_element.closest('[data-dash-dispute-id]');
        if (dispute_button) {
            try {
                await run_admin_operation({
                    action: 'resolve_dispute',
                    recon_request_id: Number(dispute_button.dataset.dashDisputeId),
                    resolution: dispute_button.dataset.dashResolution,
                });
                callbacks.show_toast('Dispute resolved');
                await Promise.all([load_and_render_dashboard_data(), callbacks.refresh_main_app_state()]);
            }
            catch (error) {
                callbacks.show_toast(error instanceof Error ? error.message : 'Could not resolve dispute.', true);
            }
            return;
        }
        const topup_button = target_element.closest('[data-dash-topup-id]');
        if (topup_button) {
            try {
                await run_admin_operation({
                    action: 'review_pass_topup',
                    topup_id: Number(topup_button.dataset.dashTopupId),
                    decision: topup_button.dataset.dashDecision,
                });
                callbacks.show_toast(topup_button.dataset.dashDecision === 'approve' ? 'GCash top-up approved' : 'Top-up rejected');
                await Promise.all([load_and_render_dashboard_data(), callbacks.refresh_main_app_state()]);
            }
            catch (error) {
                callbacks.show_toast(error instanceof Error ? error.message : 'Could not review top-up.', true);
            }
            return;
        }
        const suggestion_button = target_element.closest('[data-dash-suggestion-id]');
        if (suggestion_button) {
            try {
                await run_admin_operation({
                    action: 'review_spot_suggestion',
                    suggestion_id: Number(suggestion_button.dataset.dashSuggestionId),
                    decision: suggestion_button.dataset.dashDecision,
                });
                callbacks.show_toast(suggestion_button.dataset.dashDecision === 'approve' ? 'Outdoor spot approved' : 'Suggestion rejected');
                await Promise.all([load_and_render_dashboard_data(), callbacks.refresh_main_app_state()]);
            }
            catch (error) {
                callbacks.show_toast(error instanceof Error ? error.message : 'Could not review spot.', true);
            }
            return;
        }
        const load_button = target_element.closest('[data-dash-fulfill-load-id]');
        if (load_button) {
            const redemption_id = Number(load_button.dataset.dashFulfillLoadId);
            const ref_input = document.getElementById(`dash_load_ref_${redemption_id}`);
            const reference_value = ref_input?.value.trim() ?? '';
            if (!reference_value) {
                callbacks.show_toast('Enter the telco load reference first.', true);
                return;
            }
            try {
                await run_admin_operation({
                    action: 'fulfill_load_redemption',
                    redemption_id,
                    external_fulfillment_reference: reference_value,
                });
                callbacks.show_toast('Load payout marked fulfilled');
                await Promise.all([load_and_render_dashboard_data(), callbacks.refresh_main_app_state()]);
            }
            catch (error) {
                callbacks.show_toast(error instanceof Error ? error.message : 'Could not fulfill load payout.', true);
            }
            return;
        }
        const suspend_button = target_element.closest('[data-dash-suspend-user-id]');
        if (suspend_button) {
            const is_suspending = suspend_button.dataset.dashNextSuspended === '1';
            try {
                await run_admin_operation({
                    action: 'toggle_user_suspension',
                    target_user_id: Number(suspend_button.dataset.dashSuspendUserId),
                    is_suspended: is_suspending,
                });
                callbacks.show_toast(is_suspending ? 'User account suspended' : 'User account restored');
                await load_and_render_dashboard_data();
            }
            catch (error) {
                callbacks.show_toast(error instanceof Error ? error.message : 'Could not update account status.', true);
            }
            return;
        }
        const spot_button = target_element.closest('[data-dash-toggle-spot-id]');
        if (spot_button) {
            const next_active = spot_button.dataset.dashNextActive === '1';
            try {
                await run_admin_operation({
                    action: 'toggle_spot_active',
                    point_of_interest_id: Number(spot_button.dataset.dashToggleSpotId),
                    is_active: next_active,
                });
                callbacks.show_toast(next_active ? 'Outdoor spot enabled' : 'Outdoor spot paused');
                await Promise.all([load_and_render_dashboard_data(), callbacks.refresh_main_app_state()]);
            }
            catch (error) {
                callbacks.show_toast(error instanceof Error ? error.message : 'Could not update spot status.', true);
            }
        }
    });
    return {
        open_dashboard,
        close_dashboard,
        is_dashboard_open: () => !backdrop.hidden,
        set_admin_access_visible: (is_admin) => {
            nav_launch_button.hidden = !is_admin;
            if (!is_admin && !backdrop.hidden) {
                close_dashboard();
            }
        },
        refresh_if_open: async () => {
            if (!backdrop.hidden) {
                await load_and_render_dashboard_data();
            }
        },
    };
}
