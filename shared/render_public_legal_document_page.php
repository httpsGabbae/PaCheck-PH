<?php
declare(strict_types=1);

/**
 * Renders standalone mobile-responsive PaCheck PH legal pages (/terms, /privacy, /cookie-policy)
 * using the platform's existing emerald + glass typography and color system.
 */
function render_public_legal_document_page(
    string $page_title,
    string $active_route,
    string $version_label,
    string $effective_date_label,
    string $summary_of_changes,
    string $body_html,
    array $toc_links
): void {
    header('Content-Type: text/html; charset=utf-8');
    $safe_title = htmlspecialchars($page_title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safe_version = htmlspecialchars($version_label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safe_effective = htmlspecialchars($effective_date_label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safe_summary = htmlspecialchars($summary_of_changes, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    $nav_items = [
        '/terms' => 'Terms &amp; Conditions',
        '/privacy' => 'Privacy Policy',
        '/cookie-policy' => 'Cookie &amp; Storage Policy',
        '/delete-account.html' => 'Delete Account',
    ];
    $nav_html = '';
    foreach ($nav_items as $href => $label) {
        $active_class = ($href === $active_route) ? ' class="legal_nav_link is_active" aria-current="page"' : ' class="legal_nav_link"';
        $nav_html .= "<a href=\"{$href}\"{$active_class}>{$label}</a>";
    }

    $toc_html = '';
    if (!empty($toc_links)) {
        $toc_items = '';
        foreach ($toc_links as $anchor => $toc_label) {
            $safe_anchor = htmlspecialchars($anchor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $safe_toc_label = htmlspecialchars($toc_label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $toc_items .= "<li><a href=\"#{$safe_anchor}\">{$safe_toc_label}</a></li>";
        }
        $toc_html = "<nav class=\"legal_toc_card\" aria-label=\"Document sections\"><strong>On this page</strong><ul>{$toc_items}</ul></nav>";
    }

    $summary_banner = $safe_summary !== ''
        ? "<div class=\"legal_summary_banner\"><strong>Version {$safe_version} summary:</strong> {$safe_summary}</div>"
        : '';

    echo <<<HTML
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>{$safe_title} — PaCheck PH</title>
  <link rel="icon" type="image/png" href="/web_assets/pacheck_ph_favicon_icon.png" />
  <style>
    :root {
      --bg: #f4f7f5;
      --surface: #ffffff;
      --surface-soft: #eef5f1;
      --ink: #111513;
      --ink-muted: #4b5e54;
      --accent: #068457;
      --accent-dark: #056844;
      --border: #d9e4de;
    }
    * { box-sizing: border-box; }
    body {
      margin: 0;
      font-family: 'Plus Jakarta Sans', 'Inter', system-ui, -apple-system, sans-serif;
      color: var(--ink);
      background: var(--bg);
      line-height: 1.68;
      -webkit-font-smoothing: antialiased;
    }
    .legal_topbar {
      background: var(--surface);
      border-bottom: 1px solid var(--border);
      position: sticky;
      top: 0;
      z-index: 20;
    }
    .legal_topbar_inner {
      max-width: 960px;
      margin: 0 auto;
      padding: 12px 18px;
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
    }
    .legal_brand {
      display: inline-flex;
      align-items: center;
      gap: 10px;
      text-decoration: none;
      color: var(--ink);
      font-weight: 700;
      font-size: 1rem;
    }
    .legal_brand img { height: 30px; width: auto; }
    .legal_nav {
      display: flex;
      flex-wrap: wrap;
      gap: 6px;
    }
    .legal_nav_link {
      text-decoration: none;
      color: var(--ink-muted);
      font-size: 0.88rem;
      font-weight: 600;
      padding: 6px 12px;
      border-radius: 999px;
      transition: background 0.15s ease, color 0.15s ease;
    }
    .legal_nav_link:hover { background: var(--surface-soft); color: var(--accent-dark); }
    .legal_nav_link.is_active { background: var(--accent); color: #fff; }
    .legal_shell {
      max-width: 960px;
      margin: 24px auto 48px;
      padding: 0 18px;
    }
    .legal_article {
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: 20px;
      padding: 32px;
      box-shadow: 0 8px 30px rgba(17, 21, 19, 0.05);
    }
    .legal_meta_row {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 8px;
      margin-bottom: 12px;
    }
    .legal_badge {
      display: inline-block;
      background: var(--surface-soft);
      color: var(--accent-dark);
      font-size: 0.8rem;
      font-weight: 700;
      padding: 4px 10px;
      border-radius: 999px;
      border: 1px solid #c2dfd0;
    }
    h1 {
      margin: 0 0 8px;
      font-size: clamp(1.55rem, 3vw, 2.1rem);
      color: var(--accent-dark);
      line-height: 1.25;
    }
    h2 {
      margin: 28px 0 10px;
      font-size: 1.2rem;
      color: var(--accent-dark);
      padding-top: 8px;
      border-top: 1px solid var(--border);
    }
    a { color: var(--accent); }
    code {
      background: var(--surface-soft);
      padding: 2px 6px;
      border-radius: 6px;
      font-size: 0.88em;
    }
    .legal_summary_banner {
      background: var(--surface-soft);
      border-left: 4px solid var(--accent);
      padding: 12px 14px;
      border-radius: 10px;
      margin: 14px 0 18px;
      font-size: 0.93rem;
    }
    .legal_toc_card {
      background: #f9fbfa;
      border: 1px solid var(--border);
      border-radius: 14px;
      padding: 14px 18px;
      margin: 16px 0 22px;
      font-size: 0.9rem;
    }
    .legal_toc_card ul {
      margin: 8px 0 0;
      padding-left: 18px;
      columns: 2;
      column-gap: 24px;
    }
    .legal_toc_card li { margin-bottom: 4px; break-inside: avoid; }
    .legal_table_wrap {
      overflow-x: auto;
      margin: 14px 0;
      border: 1px solid var(--border);
      border-radius: 12px;
    }
    .legal_data_table {
      width: 100%;
      border-collapse: collapse;
      font-size: 0.88rem;
      min-width: 620px;
    }
    .legal_data_table th, .legal_data_table td {
      text-align: left;
      vertical-align: top;
      padding: 10px 12px;
      border-bottom: 1px solid var(--border);
    }
    .legal_data_table th {
      background: var(--surface-soft);
      color: var(--accent-dark);
      font-weight: 700;
    }
    .legal_footer {
      margin-top: 28px;
      padding-top: 18px;
      border-top: 1px solid var(--border);
      display: flex;
      flex-wrap: wrap;
      justify-content: space-between;
      gap: 10px;
      font-size: 0.88rem;
      color: var(--ink-muted);
    }
    @media (max-width: 680px) {
      .legal_article { padding: 20px 16px; border-radius: 14px; }
      .legal_toc_card ul { columns: 1; }
    }
  </style>
</head>
<body>
  <header class="legal_topbar">
    <div class="legal_topbar_inner">
      <a href="/" class="legal_brand">
        <img src="/web_assets/pacheck_ph_logo_light_surface.png" alt="PaCheck PH" />
      </a>
      <nav class="legal_nav" aria-label="Legal pages">
        {$nav_html}
      </nav>
    </div>
  </header>

  <main class="legal_shell">
    <article class="legal_article">
      <div class="legal_meta_row">
        <span class="legal_badge">Version {$safe_version}</span>
        <span class="legal_badge">Effective: {$safe_effective} (PHT)</span>
        <span class="legal_badge">Republic of the Philippines</span>
      </div>
      <h1>{$safe_title}</h1>
      {$summary_banner}
      {$toc_html}
      {$body_html}
      <footer class="legal_footer">
        <span>PaCheck PH &middot; Republic of the Philippines</span>
        <span><a href="/">Back to PaCheck PH</a> &middot; <a href="/terms">Terms</a> &middot; <a href="/privacy">Privacy</a> &middot; <a href="/cookie-policy">Cookies</a></span>
      </footer>
    </article>
  </main>
</body>
</html>
HTML;
}
