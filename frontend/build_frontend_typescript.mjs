import { execFileSync } from 'node:child_process';
import { copyFileSync, existsSync, mkdirSync, readdirSync, rmSync, statSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import esbuild from 'esbuild';

const frontend_directory = path.dirname(fileURLToPath(import.meta.url));
const public_directory = path.resolve(frontend_directory, '../public');
const web_assets_directory = path.join(public_directory, 'web_assets');
const chunks_directory = path.join(web_assets_directory, 'chunks');
const tsc_entry_script = path.join(frontend_directory, 'node_modules/typescript/bin/tsc');

// Always verify TypeScript types cleanly before bundling production assets.
execFileSync(process.execPath, [tsc_entry_script, '--noEmit', '-p', path.join(frontend_directory, 'tsconfig.json')], {
  stdio: 'inherit',
});

mkdirSync(web_assets_directory, { recursive: true });
rmSync(chunks_directory, { recursive: true, force: true });
for (const existing_entry of readdirSync(web_assets_directory)) {
  if (existing_entry.endsWith('.js')) {
    rmSync(path.join(web_assets_directory, existing_entry), { force: true });
  }
}

// 1. Bundle and minify main web app with dynamic code-splitting for the lazy admin dashboard chunk.
await esbuild.build({
  entryPoints: [path.join(frontend_directory, 'src/micro_recon_web_application.ts')],
  bundle: true,
  splitting: true,
  format: 'esm',
  minify: true,
  keepNames: true,
  target: ['es2020'],
  outdir: web_assets_directory,
  chunkNames: 'chunks/[name]-[hash]',
});

// 2. Emit standalone minified helper modules so direct Node verification tests keep importing them cleanly.
await esbuild.build({
  entryPoints: [
    path.join(frontend_directory, 'src/build_directions_links_and_mode_helpers.ts'),
    path.join(frontend_directory, 'src/build_live_notification_feed.ts'),
    path.join(frontend_directory, 'src/mobile_bottom_sheet_and_modal_focus_controller.ts'),
  ],
  bundle: true,
  format: 'esm',
  minify: true,
  keepNames: true,
  target: ['es2020'],
  outdir: web_assets_directory,
});

// 3. Minify stylesheet directly into public/web_assets/.
await esbuild.build({
  entryPoints: [path.join(frontend_directory, 'src/micro_recon_full_page_styles.css')],
  bundle: true,
  minify: true,
  outfile: path.join(web_assets_directory, 'micro_recon_full_page_styles.css'),
});

copyFileSync(
  path.join(frontend_directory, 'index.html'),
  path.join(public_directory, 'index.html')
);
copyFileSync(
  path.join(frontend_directory, 'static_assets/manifest.webmanifest'),
  path.join(public_directory, 'manifest.webmanifest')
);
copyFileSync(
  path.join(frontend_directory, 'static_assets/sw.js'),
  path.join(public_directory, 'sw.js')
);

const static_brand_asset_filenames = [
  'pacheck_ph_favicon_icon.png',
  'pacheck_ph_pin_mark.png',
  'pacheck_ph_logo_light_surface.png',
  'pacheck_ph_logo_dark_surface.png',
];

for (const asset_filename of static_brand_asset_filenames) {
  const source_asset_path = path.join(frontend_directory, 'static_assets', asset_filename);
  if (existsSync(source_asset_path)) {
    copyFileSync(source_asset_path, path.join(web_assets_directory, asset_filename));
  }
}

const app_js_kb = (statSync(path.join(web_assets_directory, 'micro_recon_web_application.js')).size / 1024).toFixed(1);
const styles_css_kb = (statSync(path.join(web_assets_directory, 'micro_recon_full_page_styles.css')).size / 1024).toFixed(1);
console.log(`Built PaCheck PH (PCPH) minified bundle into public/ successfully (app.js: ${app_js_kb} KB, styles.css: ${styles_css_kb} KB).`);
