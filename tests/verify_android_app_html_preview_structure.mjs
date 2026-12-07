import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';

const project_root = path.resolve(import.meta.dirname, '..');
const preview_html_path = path.join(project_root, 'pacheck_ph_android_app_preview.html');
const html_source = fs.readFileSync(preview_html_path, 'utf8');

// 1. Validate inline JavaScript syntax cleanly
const script_matches = [...html_source.matchAll(/<script>([\s\S]*?)<\/script>/g)];
assert.equal(script_matches.length, 1, 'Expected exactly one inline application script block.');
const inline_script_code = script_matches[0][1];
new vm.Script(inline_script_code, { filename: 'pacheck_ph_android_app_preview.inline.js' });

// 2. Verify every static DOM ID queried via getElementById exists in the HTML (excluding dynamically injected modal IDs)
const dynamic_modal_ids = new Set([
  'reset_to_public_spot_btn',
  'toggle_star_selected_spot_btn',
  'modal_edit_name_input',
  'save_display_name_modal_btn',
  'suggest_spot_name_input',
  'suggest_spot_district_input',
  'submit_suggested_spot_btn',
]);
const declared_html_ids = new Set([...html_source.matchAll(/\bid="([^"]+)"/g)].map((match) => match[1]));
const queried_js_ids = [...inline_script_code.matchAll(/getElementById\('([^']+)'\)/g)].map((match) => match[1]);

for (const queried_id of queried_js_ids) {
  if (!dynamic_modal_ids.has(queried_id)) {
    assert.ok(declared_html_ids.has(queried_id), `Missing DOM element for getElementById('${queried_id}')`);
  }
}

// 3. Verify every referenced local brand image asset exists on disk
const asset_paths = [...html_source.matchAll(/src="\.\/(brand_assets\/[^"]+)"/g)].map((match) => match[1]);
assert.ok(asset_paths.length >= 4, 'Expected PaCheck PH brand assets to be referenced.');
for (const relative_asset of asset_paths) {
  const full_asset_path = path.join(project_root, relative_asset);
  assert.ok(fs.existsSync(full_asset_path), `Referenced brand asset missing: ${full_asset_path}`);
}

// 4. Verify locked Google Play, safety, and product scope invariants
const bottom_nav_tabs = [...html_source.matchAll(/data-nav-tab="([^"]+)"/g)].map((match) => match[1]);
assert.deepEqual(bottom_nav_tabs, ['check', 'earn', 'rewards', 'account'], 'Admin tab must stay web-only.');
assert.ok(!html_source.includes('gcash_topup_form'), 'Android app must not contain an in-app GCash checkout form.');
assert.ok(!html_source.includes('topup_qr_card'), 'Android app must not render an in-app GCash QR top-up card.');
assert.ok(declared_html_ids.has('android_otp_auth_screen'), 'SMS OTP verification screen missing.');
assert.ok(declared_html_ids.has('sms_retriever_autofill_card'), 'Android SMS Retriever autofill card missing.');
assert.ok(declared_html_ids.has('location_disclosure_scrim'), 'Foreground GPS disclosure dialog missing.');
assert.ok(declared_html_ids.has('camerax_studio_overlay'), 'Native CameraX 3-second studio missing.');
assert.ok(declared_html_ids.has('block_clip_contributor_btn'), 'UGC Block Contributor button missing.');

console.log(
  `PASS: Verified Android 1:1 HTML preview (${queried_js_ids.length} DOM bindings, ${asset_paths.length} brand assets, syntax & policy invariants).`
);
