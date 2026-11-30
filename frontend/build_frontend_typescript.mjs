import { execFileSync } from 'node:child_process';
import { copyFileSync, existsSync, mkdirSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const frontend_directory = path.dirname(fileURLToPath(import.meta.url));
const public_directory = path.resolve(frontend_directory, '../public');
const web_assets_directory = path.join(public_directory, 'web_assets');
const tsc_entry_script = path.join(frontend_directory, 'node_modules/typescript/bin/tsc');

mkdirSync(web_assets_directory, { recursive: true });

execFileSync(process.execPath, [tsc_entry_script, '-p', path.join(frontend_directory, 'tsconfig.json')], {
  stdio: 'inherit',
});

copyFileSync(
  path.join(frontend_directory, 'index.html'),
  path.join(public_directory, 'index.html')
);
copyFileSync(
  path.join(frontend_directory, 'src/micro_recon_full_page_styles.css'),
  path.join(web_assets_directory, 'micro_recon_full_page_styles.css')
);
copyFileSync(
  path.join(frontend_directory, 'static_assets/manifest.webmanifest'),
  path.join(public_directory, 'manifest.webmanifest')
);

const static_brand_asset_filenames = [
  'pacheck_ph_favicon_icon.png',
  'pacheck_ph_pin_mark.png',
  'pacheck_ph_logo_light_surface.png',
  'pacheck_ph_logo_dark_surface.png',
  'philippines_interactive_landing_map.jpg',
];

for (const asset_filename of static_brand_asset_filenames) {
  const source_asset_path = path.join(frontend_directory, 'static_assets', asset_filename);
  if (existsSync(source_asset_path)) {
    copyFileSync(source_asset_path, path.join(web_assets_directory, asset_filename));
  }
}

console.log('Built PaCheck PH (PCPH) TypeScript web application into public/ successfully.');
