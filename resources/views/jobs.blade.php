@php
$jobs = json_decode(file_get_contents(base_path('out/all.json')), true) ?: [];
$keep = ['family', 'title', 'company', 'location', 'url', 'posted', 'source', 'level', 'region', 'regionReason', 'score', 'ageDays', 'stackFit', 'stackReason'];
$page = array_map(function ($j) use ($keep) {
    $row = array_intersect_key(is_array($j) ? $j : [], array_flip($keep));
    $url = trim((string)($row['url'] ?? ''));
    $row['url'] = preg_match('#^https?://#i', $url) ? $url : '#';
    return $row;
}, $jobs);
$famLabel = fn ($f) => match ($f) {
    'ai' => 'AI / ML',
    'fullstack' => 'Full-stack',
    'frontend' => 'Frontend',
    'backend' => 'Backend',
    'wordpress' => 'WordPress',
    default => $f,
};
$famCount = [];
foreach ($jobs as $j) {
    $famCount[$j['family'] ?? 'backend'] = ($famCount[$j['family'] ?? 'backend'] ?? 0) + 1;
}
$regCount = [];
foreach ($jobs as $j) {
    $regCount[$j['region'] ?? 'check'] = ($regCount[$j['region'] ?? 'check'] ?? 0) + 1;
}
$levelCount = [];
foreach ($jobs as $j) {
    $levelCount[$j['level'] ?? 'mid'] = ($levelCount[$j['level'] ?? 'mid'] ?? 0) + 1;
}
$levelLabel = fn ($l) => match ($l) {
    'intern' => 'Intern',
    'junior' => 'Junior',
    'mid' => 'Mid',
    'senior' => 'Senior',
    default => $l,
};
$stackCount = ['core' => 0, 'outside' => 0];
$postedCounts = [1 => 0, 3 => 0, 7 => 0, 30 => 0];
foreach ($jobs as $j) {
    $fit = $j['stackFit'] ?? 'core';
    $stackCount[$fit === 'outside' ? 'outside' : 'core']++;
    $age = $j['ageDays'] ?? null;
    if ($age !== null && $age !== '') {
        foreach ([1, 3, 7, 30] as $d) {
            if ((int)$age <= $d) $postedCounts[$d]++;
        }
    }
}
$famOrder = ['ai', 'fullstack', 'frontend', 'backend', 'wordpress'];
$regLabel = fn ($r) => match ($r) {
    'africa' => 'Africa / Nigeria eligible',
    'worldwide' => 'Worldwide',
    'check' => 'Verify region',
    'no' => 'Region locked',
    default => $r,
};
$meta = json_decode(@file_get_contents(base_path('out/meta.json')) ?: '[]', true) ?: [];
$fetched = (int)($meta['fetched'] ?? 0);
$regionLocked = (int)($meta['regionLocked'] ?? 0);
$outsideStack = (int)($meta['outsideStack'] ?? $meta['skillLocked'] ?? 0);
$reasonLine = function (array $reasons, int $limit = 5): string {
    $bits = [];
    foreach (array_slice($reasons, 0, $limit, true) as $reason => $count) {
        $bits[] = $count . ' × ' . $reason;
    }
    return implode(' · ', $bits);
};
$regionWhy = $reasonLine($meta['regionLockedReasons'] ?? []);
$skillWhy = $reasonLine($meta['outsideStackReasons'] ?? $meta['skillLockedReasons'] ?? []);
$openCount = ($regCount['africa'] ?? 0) + ($regCount['worldwide'] ?? 0);
$verifyCount = $regCount['check'] ?? 0;
$updatedAt = !empty($meta['generatedAt'])
    ? (strtotime((string)$meta['generatedAt']) ?: time())
    : (@filemtime(base_path('out/all.json')) ?: time());
$sources = [
    ['Remotive', 'API'],
    ['RemoteOK', 'API'],
    ['Jobicy', 'API'],
    ['Working Nomads', 'API'],
    ['Himalayas', 'API'],
    ['We Work Remotely', 'RSS'],
    ['HN Who is hiring', 'Algolia'],
    ['WordPress Jobs', 'RSS'],
    ['LaraJobs', 'Feed'],
    ['Greenhouse boards', '38 company boards'],
    ['Lever boards', 'Company boards'],
    ['Ashby boards', '43 company boards'],
];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Job radar — remote jobs for Nigeria-based applicants</title>
  <meta name="description" content="A free job radar for Nigeria-based applicants: worldwide-remote roles from public APIs, filtered by location and stack. Built with PHP/Laravel.">
  <meta name="theme-color" content="#f5f5f5">
  <meta property="og:title" content="Job radar">
  <meta property="og:description" content="Worldwide-remote roles filtered for Nigeria-based applicants — location and stack. {{ count($jobs) }} active roles, updated from public APIs.">
  <meta property="og:type" content="website">
  <style>
    :root {
      color-scheme: light dark;
      --bg: #f5f5f5;
      --surface: #ffffff;
      --ink: #161616;
      --ink-2: #3f3f46;
      --muted: #686868;
      --border: #e8e8e8;
      --divider: #f0f0f0;
      --chip: #f5f5f5;
      --accent: #0972d5;
      --accent-2: #086ccc;
      --tint: #eef8ff;
      --ok: #187a42;
      --ok-bg: #edf8f1;
      --warn: #7a5a00;
      --warn-bg: #fff8db;
      --warn-bd: #f1dc8c;
      --bad: #c4381f;
      --bad-bg: #fff1ee;
      --radius: 12px;
      --mono: "SFMono-Regular", ui-monospace, "Cascadia Code", Menlo, Consolas, monospace;
      --sans: "Geist", "Inter", ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
    }

    * { box-sizing: border-box; }

    html { scroll-behavior: smooth; scroll-padding-top: 80px; }

    body {
      margin: 0;
      background: var(--bg);
      color: var(--ink);
      font-family: var(--sans);
      font-size: 16px;
      line-height: 1.5;
      -webkit-font-smoothing: antialiased;
      text-rendering: optimizeLegibility;
    }

    a { color: var(--accent); text-decoration: none; }
    a:hover { text-decoration: underline; }

    .wrap { max-width: 1140px; margin: 0 auto; padding: 0 24px 80px; }

    /* ---------- nav ---------- */

    .nav {
      position: sticky;
      top: 0;
      z-index: 50;
      background: rgba(245, 245, 245, 0.82);
      backdrop-filter: saturate(1.4) blur(10px);
      border-bottom: 1px solid var(--border);
    }
    .nav-inner {
      max-width: 1140px;
      margin: 0 auto;
      padding: 0 24px;
      height: 60px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 16px;
    }
    .brand { display: flex; align-items: center; gap: 10px; color: var(--ink); }
    .brand:hover { text-decoration: none; }
    .logo {
      width: 30px;
      height: 30px;
      border-radius: 8px;
      display: grid;
      place-items: center;
      background: var(--ink);
      color: #fff;
      font-family: var(--mono);
      font-size: 10px;
      font-weight: 700;
      letter-spacing: 0.02em;
    }
    .brand-text { font-weight: 600; letter-spacing: -0.02em; font-size: 0.95rem; }
    .nav-links { display: flex; align-items: center; gap: 4px; }
    .nav-links a {
      color: var(--muted);
      font-size: 0.86rem;
      font-weight: 500;
      padding: 7px 11px;
      border-radius: 8px;
    }
    .nav-links a:hover { color: var(--ink); background: #ececec; text-decoration: none; }
    .nav-links a.ghost {
      color: var(--ink);
      border: 1px solid var(--border);
      background: var(--surface);
    }
    .nav-links a.ghost:hover { background: #fafafa; }

    /* ---------- hero ---------- */

    .hero {
      text-align: left;
      background: var(--ink);
      color: #fff;
      border-radius: 16px;
      padding: 30px 30px 26px;
      margin-top: 26px;
    }
    .hero .eyebrow { background: rgba(255, 255, 255, 0.08); border-color: rgba(255, 255, 255, 0.18); color: #cbd5e1; }
    .hero h1 { color: #fff; }
    .hero .lede { color: #cbd5e1; margin-left: 0; }
    .hero .lede b { color: #fff; }
    .hero .btn.primary { background: #fff; border-color: #fff; color: var(--ink); }
    .hero .btn.primary:hover { background: #e2e8f0; }
    .hero .hero-proof { color: #94a3b8; }
    .eyebrow {
      display: inline-block;
      font-size: 0.68rem;
      font-weight: 600;
      letter-spacing: 0.13em;
      text-transform: uppercase;
      color: var(--muted);
      padding: 5px 11px;
      border: 1px solid var(--border);
      border-radius: 999px;
      background: var(--surface);
    }
    .hero h1 {
      margin: 20px 0 0;
      font-size: clamp(2.1rem, 5.2vw, 3.15rem);
      line-height: 1.06;
      letter-spacing: -0.045em;
      font-weight: 600;
    }
    .lede {
      max-width: 650px;
      margin: 16px auto 0;
      color: var(--muted);
      font-size: 1.03rem;
      line-height: 1.62;
    }
    .lede b { color: var(--ink); font-weight: 600; }
    .hero-actions {
      display: flex;
      justify-content: center;
      gap: 10px;
      margin-top: 26px;
      flex-wrap: wrap;
    }

    /* ---------- buttons ---------- */

    .btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 6px;
      font: inherit;
      font-size: 0.88rem;
      font-weight: 600;
      padding: 10px 16px;
      border-radius: 10px;
      border: 1px solid rgba(24, 24, 27, 0.12);
      background: var(--surface);
      color: var(--ink);
      cursor: pointer;
      transition: background 0.15s, border-color 0.15s, transform 0.06s;
    }
    .btn:hover { background: #fafafa; text-decoration: none; }
    .btn:active { transform: translateY(1px); }
    .btn.primary { background: var(--ink); border-color: var(--ink); color: #fff; }
    .btn.primary:hover { background: #000; }
    .btn.small { padding: 7px 12px; font-size: 0.82rem; border-radius: 9px; }

    /* ---------- metrics ---------- */

    .metrics {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
      gap: 12px;
      margin-top: 30px;
    }
    .metric {
      min-width: 0;
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: var(--radius);
      padding: 14px 16px;
    }
    .metric .k {
      font-size: 0.66rem;
      font-weight: 600;
      letter-spacing: 0.1em;
      text-transform: uppercase;
      color: var(--muted);
    }
    .metric .v {
      margin-top: 4px;
      font-size: 1.4rem;
      font-weight: 600;
      letter-spacing: -0.03em;
      font-variant-numeric: tabular-nums;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .metric .s { font-size: 0.76rem; color: var(--muted); margin-top: 1px; }

    /* ---------- sections ---------- */

    .section { margin-top: 56px; }
    .section-head {
      display: flex;
      align-items: baseline;
      gap: 14px;
      flex-wrap: wrap;
      margin-bottom: 16px;
    }
    .section-head h2 {
      font-size: 1.22rem;
      font-weight: 600;
      letter-spacing: -0.025em;
      margin: 0;
    }
    .section-head .eyebrow { border: 0; background: none; padding: 0; }
    .section-head .hint { font-size: 0.84rem; color: var(--muted); }

    /* ---------- panel ---------- */

    .panel {
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: 14px;
      overflow: visible;
      box-shadow: 0 1px 2px rgba(21, 18, 31, 0.04), 0 12px 40px rgba(21, 18, 31, 0.05);
    }
    .panel-head {
      position: sticky;
      top: 60px;
      z-index: 40;
      display: flex;
      align-items: center;
      gap: 10px;
      flex-wrap: wrap;
      padding: 12px 14px;
      border-bottom: 1px solid var(--divider);
      border-radius: 14px 14px 0 0;
      background: #fcfcfc;
    }
    .search { position: relative; flex: 1 1 260px; }
    .search svg {
      position: absolute;
      left: 12px;
      top: 50%;
      transform: translateY(-50%);
      color: var(--muted);
      pointer-events: none;
    }
    .search input {
      width: 100%;
      height: 38px;
      padding: 0 12px 0 36px;
      font: inherit;
      font-size: 0.86rem;
      color: var(--ink);
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: 9px;
    }
    .search input::placeholder { color: var(--muted); }

    select {
      height: 38px;
      padding: 0 30px 0 11px;
      font: inherit;
      font-size: 0.84rem;
      color: var(--ink);
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: 9px;
      min-width: 190px;
      appearance: none;
      -webkit-appearance: none;
      background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%23686868' stroke-width='2.4' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E");
      background-repeat: no-repeat;
      background-position: right 11px center;
    }

    .panel-head .btn.small { height: 38px; }
    .hero-proof { margin-top: 14px; color: var(--muted); font-size: 0.82rem; }
    .sources-line { color: var(--muted); font-size: 0.9rem; line-height: 1.7; max-width: 860px; margin: 0; }
    .chip-new { background: var(--tint); color: var(--accent-2); border-color: #b3dcfc; }
    .chip-outside { background: var(--chip); color: var(--ink-2); border-color: var(--border); }
    .active-row { display: flex; flex-wrap: wrap; gap: 7px; padding: 0 14px 11px; background: #fcfcfc; }
    .active-row[hidden] { display: none; }
    .active-pill { display: inline-flex; align-items: center; gap: 6px; font: inherit; font-size: 0.79rem; font-weight: 600; color: var(--accent-2); background: var(--tint); border: 1px solid #b3dcfc; border-radius: 999px; padding: 5px 11px; cursor: pointer; }
    .active-pill:hover { background: #dceeff; }
    .score-pill { display: inline-block; min-width: 36px; text-align: center; padding: 2px 8px; border-radius: 999px; font-weight: 700; font-size: 0.78rem; border: 1px solid; font-variant-numeric: tabular-nums; }
    .score-hi { color: #187a42; background: #edf8f1; border-color: #cfe9d9; }
    .score-mid { color: #086ccc; background: #eef8ff; border-color: #cfe6fa; }
    .score-lo { color: #7a5a00; background: #fff8db; border-color: #f1dc8c; }
    .role-wrap { display: flex; gap: 10px; align-items: flex-start; }
    .co-tile { flex: 0 0 auto; width: 34px; height: 34px; border-radius: 9px; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 0.8rem; color: #fff; background: hsl(var(--h, 210) 45% 52%); margin-top: 1px; }
    .star-btn { font: inherit; font-size: 0.95rem; line-height: 1; color: var(--muted); background: none; border: 0; padding: 2px 4px; cursor: pointer; vertical-align: middle; }
    .star-btn:hover { color: #d97706; }
    .star-btn.on { color: #d97706; }
    .star-btn:focus-visible { outline: 2px solid var(--accent); outline-offset: 1px; }
    .metric-time { font-size: 0.72rem; color: var(--muted); font-weight: 500; margin-left: 6px; white-space: nowrap; }

    .search input:focus,
    select:focus,
    button:focus-visible,
    a:focus-visible {
      outline: 2px solid var(--accent);
      outline-offset: 1px;
    }

    .chip-row {
      display: flex;
      flex-wrap: wrap;
      gap: 7px;
      padding: 11px 14px;
      border-bottom: 1px solid var(--divider);
      background: #fcfcfc;
    }
    .filter-chip {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      font: inherit;
      font-size: 0.79rem;
      font-weight: 500;
      color: var(--ink-2);
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: 999px;
      padding: 5px 11px;
      cursor: pointer;
      transition: background 0.15s, border-color 0.15s, color 0.15s;
    }
    .filter-chip span {
      font-family: var(--mono);
      font-size: 0.7rem;
      color: var(--muted);
    }
    .filter-chip:hover { background: var(--chip); }
    .filter-chip.active {
      background: var(--tint);
      border-color: #b3dcfc;
      color: var(--accent-2);
      font-weight: 600;
    }
    .filter-chip.active span { color: var(--accent-2); }

    /* ---------- table ---------- */

    .table-wrap { overflow-x: auto; -webkit-overflow-scrolling: touch; }
    table { border-collapse: collapse; width: 100%; font-size: 0.86rem; }
    th, td {
      text-align: left;
      padding: 11px 14px;
      border-bottom: 1px solid var(--divider);
      vertical-align: middle;
    }
    th {
      position: sticky;
      top: 0;
      z-index: 1;
      background: #fcfcfc;
      color: var(--muted);
      font-size: 0.68rem;
      font-weight: 600;
      letter-spacing: 0.08em;
      text-transform: uppercase;
      white-space: nowrap;
    }
    th.sortable { cursor: pointer; user-select: none; }
    th.sortable::after {
      content: "↕";
      margin-left: 5px;
      opacity: 0.25;
      font-size: 0.72rem;
    }
    th.sortable[data-dir="asc"]::after,
    th.sortable[data-dir="desc"]::after {
      opacity: 1;
      color: var(--accent);
    }
    th.sortable[data-dir="asc"]::after { content: "↑"; }
    th.sortable[data-dir="desc"]::after { content: "↓"; }

    td { color: var(--ink-2); }
    tbody tr:last-child td { border-bottom: 0; }
    tbody tr:hover td { background: #fafcff; }
    tr.appearing { animation: fadeIn 0.35s ease both; }
    @keyframes fadeIn {
      from { opacity: 0; transform: translateY(4px); }
      to { opacity: 1; transform: none; }
    }

    .role { color: var(--accent); font-weight: 600; }
    .role:hover { text-decoration: underline; }
    .role-sub { margin-top: 2px; color: var(--muted); font-size: 0.76rem; }
    .num { text-align: right; }
    .score { font-variant-numeric: tabular-nums; font-weight: 600; color: var(--ink); }
    .posted, .source { color: var(--muted); font-size: 0.8rem; white-space: nowrap; }

    /* ---------- chips ---------- */

    .chip {
      display: inline-block;
      padding: 2px 8px;
      border-radius: 999px;
      font-size: 0.7rem;
      font-weight: 600;
      border: 1px solid transparent;
      white-space: nowrap;
    }
    .chip-ai { background: #eef8ff; color: #086ccc; border-color: #cfe6fa; }
    .chip-fullstack { background: #fff8db; color: #7a5a00; border-color: #f1dc8c; }
    .chip-frontend { background: #f5f0ff; color: #5b36b0; border-color: #e2d6fb; }
    .chip-backend { background: #fff3e8; color: #8a4510; border-color: #f3d3b3; }
    .chip-wordpress { background: #f0edff; color: #5b35a5; border-color: #d9d1f7; }
    .chip-worldwide { background: var(--ok-bg); color: var(--ok); border-color: #cfe9d9; }
    .chip-africa { background: var(--tint); color: var(--accent-2); border-color: #cfe6fa; }
    .chip-check { background: var(--warn-bg); color: var(--warn); border-color: var(--warn-bd); }
    .chip-no { background: var(--bad-bg); color: var(--bad); border-color: #f7d5cd; }

    .panel-foot {
      display: flex;
      align-items: center;
      gap: 6px;
      flex-wrap: wrap;
      padding: 11px 14px;
      border-top: 1px solid var(--divider);
      border-radius: 0 0 14px 14px;
      color: var(--muted);
      font-size: 0.78rem;
      background: #fcfcfc;
    }
    .panel-foot b { color: var(--ink); }
    .panel-foot .sep { color: var(--border); }

    .empty {
      padding: 44px 20px;
      text-align: center;
      color: var(--muted);
      font-size: 0.9rem;
    }
    .empty button {
      font: inherit;
      color: var(--accent);
      background: none;
      border: 0;
      padding: 0;
      cursor: pointer;
      text-decoration: underline;
    }

    /* ---------- sources ---------- */

    .source-grid {
      display: grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      gap: 10px;
    }
    .source-card {
      min-width: 0;
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: 10px;
      padding: 12px 14px;
    }
    .source-card b { display: block; font-size: 0.86rem; font-weight: 600; }
    .source-card span {
      display: block;
      margin-top: 1px;
      font-size: 0.68rem;
      letter-spacing: 0.08em;
      text-transform: uppercase;
      color: var(--muted);
    }

    /* ---------- footer ---------- */

    .foot {
      margin-top: 64px;
      padding-top: 22px;
      border-top: 1px solid var(--border);
      display: flex;
      gap: 14px;
      flex-wrap: wrap;
      justify-content: space-between;
      color: var(--muted);
      font-size: 0.82rem;
    }

    /* ---------- dark mode (follows system) ---------- */

    @media (prefers-color-scheme: dark) {
      :root {
        --bg: #0e1116;
        --surface: #161b23;
        --ink: #e8eef7;
        --ink-2: #c3cedd;
        --muted: #8b98ab;
        --border: #26303f;
        --divider: #1e2632;
        --chip: #1b222e;
        --accent: #5ea2e6;
        --accent-2: #8fc0f5;
        --tint: #12283f;
        --ok: #4cc483;
        --ok-bg: #0f2b1b;
        --warn: #e3b341;
        --warn-bg: #2b2110;
        --warn-bd: #57431c;
        --bad: #ff8a75;
        --bad-bg: #33150f;
      }
      .panel-head, .panel-foot, .chip-row, .active-row { background: #12161e; }
      th { background: #12161e; }
      tbody tr:hover td { background: #131922; }
      .hero { background: #0b1220; border: 1px solid var(--border); }
      .hero .btn.primary { background: #e8eef7; border-color: #e8eef7; color: #0b1220; }
      .hero .btn.primary:hover { background: #cbd5e1; }
      .active-pill:hover { background: #1c3a5c; }
      .score-hi { color: #4cc483; background: #0f2b1b; border-color: #1d4a32; }
      .score-mid { color: #8fc0f5; background: #12283f; border-color: #1d4568; }
      .score-lo { color: #e3b341; background: #2b2110; border-color: #57431c; }
    }

    /* ---------- responsive ---------- */

    @media (max-width: 980px) {
      .metrics { grid-template-columns: repeat(2, minmax(0, 1fr)); }
      .source-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
      .nav-links a:not(.ghost) { display: none; }
    }
    @media (max-width: 760px) {
      .col-level, .col-posted, .col-source { display: none; }
      .hero { padding: 22px 18px 20px; }
      .hero h1 { font-size: clamp(1.9rem, 8vw, 2.4rem); }
      .lede { font-size: 0.98rem; }
      .panel-head { align-items: stretch; }
      .search { flex-basis: 100%; }
      select { flex: 1 1 auto; min-width: 0; }
      .btn.small { flex: 0 0 auto; }
      th, td { padding: 10px 11px; }
      table { font-size: 0.82rem; }
    }
    @media (max-width: 560px) {
      .wrap, .nav-inner { padding-left: 16px; padding-right: 16px; }
      .metrics { grid-template-columns: 1fr 1fr; }
      .metric .v { font-size: 1.15rem; }
      .hero-actions { flex-direction: column; align-items: stretch; }
      .foot { flex-direction: column; gap: 8px; }
    }
    @media (max-width: 420px) {
      .metrics, .source-grid { grid-template-columns: 1fr; }
    }
    @media (max-width: 640px) {
      table, tbody, tr, td { display: block; width: 100%; }
      thead { display: none; }
      tbody tr { padding: 10px 14px; border-bottom: 1px solid var(--divider); }
      tbody tr:last-child { border-bottom: 0; }
      tbody td { padding: 3px 0; border-bottom: 0; }
      .num { text-align: left; }
    }

    @media (prefers-reduced-motion: reduce) {
      * { animation: none !important; transition: none !important; scroll-behavior: auto !important; }
    }
  </style>
</head>
<body>
<header class="nav">
  <div class="nav-inner">
    <a class="brand" href="/jobs">
      <span class="logo">JR</span>
      <span class="brand-text">Job radar</span>
    </a>
    <nav class="nav-links">
      <a href="#roles">Roles</a>
      <a href="#sources">Sources</a>
    </nav>
  </div>
</header>

<main class="wrap">
  <section class="hero">
    <span class="eyebrow">PHP / Laravel · free · no keys</span>
    <h1>PHP &amp; Laravel remote jobs,<br>filtered for Nigeria.</h1>
    <p class="lede">
      PHP and Laravel roles rank first, then Node.js and TypeScript. It pulls from public job APIs,
      reads each posting, and drops only the ones a Nigeria-based applicant cannot take: roles needing
      US, Canadian or EU work authorization. Outside-stack roles are listed below, badged "Other stack".
      <b>{{ count($jobs) }} roles left</b>, last refreshed <span id="updated-at" data-ts="{{ $updatedAt }}">{{ gmdate('j M Y, H:i', $updatedAt) }} UTC</span>.
      <b><span id="lede-region-locked">{{ $regionLocked }}</span> region-locked roles were removed.</b>
    </p>
    <div class="hero-actions">
      <a class="btn primary" href="#roles">Browse {{ count($jobs) }} roles</a>
    </div>
    <p class="hero-proof"><span id="proof-scanned">{{ $fetched }}</span> roles scanned · <span id="proof-kept">{{ count($jobs) }}</span> kept · updated daily from public job boards</p>
  </section>

  <div class="metrics">
    <div class="metric">
      <div class="k">Active roles</div>
      <div class="v" id="total">{{ count($jobs) }}</div>
      <div class="s">ranked by fit and recency</div>
    </div>
    <div class="metric">
      <div class="k">Open to Nigeria</div>
      <div class="v" id="metric-open">{{ $openCount }}</div>
      <div class="s">worldwide or Africa-eligible</div>
    </div>
    <div class="metric">
      <div class="k">Last updated</div>
      <div class="v"><span id="metric-updated">{{ gmdate('j M Y', $updatedAt) }}</span><span class="metric-time" id="metric-updated-time">{{ gmdate('H:i', $updatedAt) }} UTC</span></div>
      <div class="s">fresh data every day</div>
    </div>
  </div>

  <section class="section" id="roles">
    <div class="section-head">
      <span class="eyebrow">01 — shortlist</span>
      <h2>Ranked roles</h2>
      <span class="hint">search, filter, sort</span>
    </div>

    <div class="panel">
      <div class="panel-head">
        <div class="search">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
            <circle cx="11" cy="11" r="7"></circle>
            <path d="m20 20-3.5-3.5"></path>
          </svg>
          <input id="search" type="search" placeholder="Search roles, companies, locations…  ( / )" aria-label="Search jobs">
        </div>
        <select id="region" aria-label="Filter by region">
          <option value="">All regions ({{ count($jobs) }})</option>
          @foreach (['worldwide', 'africa', 'check', 'no'] as $r)
            @if (($regCount[$r] ?? 0) > 0)
              <option value="{{ $r }}">{{ $regLabel($r) }} ({{ $regCount[$r] }})</option>
            @endif
          @endforeach
        </select>
        <select id="level" aria-label="Filter by level">
          <option value="">All levels ({{ count($jobs) }})</option>
          @foreach (['intern', 'junior', 'mid', 'senior'] as $l)
            @if (($levelCount[$l] ?? 0) > 0)
              <option value="{{ $l }}">{{ $levelLabel($l) }} ({{ $levelCount[$l] }})</option>
            @endif
          @endforeach
        </select>
        <select id="stack" aria-label="Filter by stack fit">
          <option value="">All stacks ({{ count($jobs) }})</option>
          @if (($stackCount['core'] ?? 0) > 0)
            <option value="core">Core stack ({{ $stackCount['core'] }})</option>
          @endif
          @if (($stackCount['outside'] ?? 0) > 0)
            <option value="outside">Other stack ({{ $stackCount['outside'] }})</option>
          @endif
        </select>
        <select id="posted" aria-label="Filter by posted date">
          <option value="">Any time ({{ count($jobs) }})</option>
          @foreach ([1, 3, 7, 30] as $d)
            <option value="{{ $d }}">{{ $d === 1 ? 'Today' : 'Last ' . $d . ' days' }} ({{ $postedCounts[$d] }})</option>
          @endforeach
        </select>
        <button class="btn small" id="reset" type="button">Reset</button>
      </div>

      <div class="chip-row" id="family-chips">
        <button class="filter-chip active" type="button" data-family="">All <span>{{ count($jobs) }}</span></button>
        @foreach ($famOrder as $f)
          <button class="filter-chip" type="button" data-family="{{ $f }}">{{ $famLabel($f) }} <span>{{ $famCount[$f] ?? 0 }}</span></button>
        @endforeach
        <button class="filter-chip" type="button" id="saved-chip">Saved <span id="saved-count">0</span></button>
      </div>

      <div class="active-row" id="active-filters" hidden></div>

      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th class="sortable" data-col="family" scope="col">Family</th>
              <th class="sortable" data-col="title" scope="col">Role</th>
              <th class="sortable" data-col="region" scope="col">Region</th>
              <th class="sortable col-level" data-col="level" scope="col">Level</th>
              <th class="sortable num" data-col="score" scope="col">Score</th>
              <th class="sortable col-posted" data-col="posted" scope="col">Posted</th>
              <th class="sortable col-source" data-col="source" scope="col">Source</th>
            </tr>
          </thead>
          <tbody id="jobs-tbody"></tbody>
        </table>
      </div>

      <div class="panel-foot">
        Showing <b id="shown">{{ count($jobs) }}</b> of <b>{{ count($jobs) }}</b> roles
        <span class="sep">·</span>
        <span id="refresh-status">auto-updating…</span>
        <span class="sep">·</span>
        click a column to sort
        <span class="sep">·</span>
        <span id="foot-region-locked">{{ $regionLocked }}</span> region-locked and <span id="foot-outside-stack">{{ $outsideStack }}</span> outside-core-stack roles are ranked below core matches
      </div>
    </div>
  </section>

  <section class="section" id="sources">
    <div class="section-head">
      <span class="eyebrow">02 — sources</span>
      <h2>Where the roles come from</h2>
      <span class="hint">{{ count($sources) }} public feeds, no keys</span>
    </div>
    <p class="sources-line">{{ implode(' · ', array_column($sources, 0)) }} — public feeds and company boards, no keys.</p>
  </section>

  <footer class="foot">
    <span>Free worldwide-remote roles filtered for Nigeria-based applicants. Updated daily from public job boards.</span>
  </footer>
</main>

<script>
(function () {
  'use strict';

  let jobs = {!! json_encode($page, JSON_HEX_TAG) !!};
  const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const safeUrl = (v) => { const s = String(v ?? '').trim(); return /^https?:\/\//i.test(s) ? s : '#'; };

  const FAMILY = { ai: 'AI / ML', fullstack: 'Full-stack', frontend: 'Frontend', backend: 'Backend', wordpress: 'WordPress' };
  const REGION = { worldwide: 'Worldwide', africa: 'Africa', check: 'Verify', no: 'Locked' };
  const FAMILY_KEYS = Object.keys(FAMILY);
  const REGION_KEYS = Object.keys(REGION);

  const search = document.getElementById('search');
  const region = document.getElementById('region');
  const level = document.getElementById('level');
  const stack = document.getElementById('stack');
  const posted = document.getElementById('posted');
  const tbody = document.getElementById('jobs-tbody');
  const shown = document.getElementById('shown');

  let familyFilter = '';
  let savedOnly = false;
  let savedSet = new Set();
  try {
    const rawSaved = localStorage.getItem('jr-saved');
    if (rawSaved) savedSet = new Set(JSON.parse(rawSaved));
  } catch (e) { savedSet = new Set(); }
  const persistSaved = () => {
    try { localStorage.setItem('jr-saved', JSON.stringify([...savedSet])); } catch (e) {}
  };
  let sortCol = 'score';
  let sortAsc = false;

  const filtered = () => {
    const q = search.value.trim().toLowerCase();
    const r = region.value;
    const lv = level ? level.value : '';
    const st = stack ? stack.value : '';
    const pd = posted ? posted.value : '';
    return jobs.filter((j) => {
      const ageOk = !pd || (j.ageDays !== null && j.ageDays !== undefined && j.ageDays !== '' && Number.isFinite(Number(j.ageDays)) && Number(j.ageDays) <= Number(pd));
      return (
        (!q || (j.title + ' ' + j.company + ' ' + (j.location || '')).toLowerCase().includes(q)) &&
        (!familyFilter || j.family === familyFilter) &&
        (!r || j.region === r) &&
        (!lv || j.level === lv) &&
        (!st || (j.stackFit === 'outside' ? 'outside' : 'core') === st) &&
        (!savedOnly || savedSet.has(safeUrl(j.url))) &&
        ageOk
      );
    });
  };

  const sortValue = (j, col) => {
    if (col === 'score') return Number(j.score) || 0;
    if (col === 'posted') {
      const t = Date.parse(j.posted || '');
      return Number.isNaN(t) ? 0 : t;
    }
    return String(j[col] ?? '').toLowerCase();
  };

  const ageLabel = (j) => {
    const raw = j.ageDays;
    const age = raw === null || raw === undefined || raw === '' ? NaN : Number(raw);
    if (Number.isFinite(age)) {
      if (age <= 0) return 'today';
      if (age === 1) return '1d ago';
      return `${age}d ago`;
    }
    return j.posted ? String(j.posted).slice(0, 10) : '—';
  };

  const resetFilters = () => {
    search.value = '';
    region.value = '';
    if (level) level.value = '';
    if (stack) stack.value = '';
    if (posted) posted.value = '';
    familyFilter = '';
    sortCol = 'score';
    sortAsc = false;
    document.querySelectorAll('#family-chips .filter-chip').forEach((b) => {
      b.classList.toggle('active', b.dataset.family === '');
    });
    savedOnly = false;
    const savedChipEl = document.getElementById('saved-chip');
    if (savedChipEl) savedChipEl.classList.remove('active');
    document.querySelectorAll('thead th.sortable').forEach((t) => {
      delete t.dataset.dir;
      t.removeAttribute('aria-sort');
    });
    const scoreTh = document.querySelector('th[data-col="score"]');
    if (scoreTh) {
      scoreTh.dataset.dir = 'desc';
      scoreTh.setAttribute('aria-sort', 'descending');
    }
    render();
  };

  const renderActivePills = () => {
    const wrap = document.getElementById('active-filters');
    if (!wrap) return;
    wrap.textContent = '';
    const pills = [];
    const q = search.value.trim();
    if (q) pills.push({ label: 'Search: "' + q + '"', clear: () => { search.value = ''; render(); } });
    if (region.value) pills.push({ label: region.options[region.selectedIndex].textContent.trim(), clear: () => { region.value = ''; render(); } });
    if (level && level.value) pills.push({ label: level.options[level.selectedIndex].textContent.trim(), clear: () => { level.value = ''; render(); } });
    if (stack && stack.value) pills.push({ label: stack.options[stack.selectedIndex].textContent.trim(), clear: () => { stack.value = ''; render(); } });
    if (posted && posted.value) pills.push({ label: posted.options[posted.selectedIndex].textContent.trim().replace(/\s*\(\d+\)$/, ''), clear: () => { posted.value = ''; render(); } });
    if (familyFilter) pills.push({ label: FAMILY[familyFilter] || familyFilter, clear: () => { familyFilter = ''; document.querySelectorAll('#family-chips .filter-chip').forEach((b) => b.classList.toggle('active', b.dataset.family === '')); render(); } });
    if (savedOnly) pills.push({ label: 'Saved only', clear: () => { savedOnly = false; const c = document.getElementById('saved-chip'); if (c) c.classList.remove('active'); render(); } });
    pills.forEach((p) => {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'active-pill';
      btn.textContent = p.label + ' ×';
      btn.title = 'Clear filter';
      btn.addEventListener('click', p.clear);
      wrap.appendChild(btn);
    });
    wrap.hidden = pills.length === 0;
  };

  const render = () => {
    const list = filtered().slice().sort((a, b) => {
      const A = sortValue(a, sortCol);
      const B = sortValue(b, sortCol);
      if (A === B) return 0;
      if (A < B) return sortAsc ? -1 : 1;
      return sortAsc ? 1 : -1;
    });

    if (!list.length) {
      tbody.innerHTML = '<tr><td colspan="7"><div class="empty">No roles match those filters. <button type="button" id="empty-reset">Clear filters</button></div></td></tr>';
      const emptyReset = document.getElementById('empty-reset');
      if (emptyReset) emptyReset.addEventListener('click', resetFilters);
    } else {
      tbody.innerHTML = list.map((j) => {
        const fam = FAMILY_KEYS.includes(j.family) ? j.family : 'backend';
        const reg = REGION_KEYS.includes(j.region) ? j.region : 'check';
        const posted = j.posted ? String(j.posted).slice(0, 10) : '';
        const ageNum = Number(j.ageDays);
        const isNew = j.ageDays !== null && j.ageDays !== undefined && j.ageDays !== '' && Number.isFinite(ageNum) && ageNum <= 1;
        const coName = (j.company || j.title || '?').trim();
        const initial = coName.charAt(0).toUpperCase() || '?';
        const hue = [...coName].reduce((acc, ch) => acc + ch.charCodeAt(0), 0) % 360;
        const isSaved = savedSet.has(safeUrl(j.url));
        return `
          <tr class="appearing">
            <td><span class="chip chip-${fam}">${esc(FAMILY[fam])}</span></td>
            <td>
              <div class="role-wrap">
                <span class="co-tile" style="--h:${hue}" aria-hidden="true">${esc(initial)}</span>
                <div>
                  <a class="role" href="${esc(safeUrl(j.url))}" target="_blank" rel="noopener">${esc(j.title)}</a>${isNew ? ' <span class="chip chip-new">New</span>' : ''} <button type="button" class="star-btn${isSaved ? ' on' : ''}" data-save="${esc(safeUrl(j.url))}" aria-label="Save role" title="Save role">${isSaved ? '★' : '☆'}</button>
                  <div class="role-sub">${esc(j.company)}${j.location ? ' · ' + esc(j.location) : ''}${j.stackFit === 'outside' ? ' · <span class="chip chip-outside" title="' + esc(j.stackReason || '') + '">Other stack</span>' : ''}</div>
                </div>
              </div>
            </td>
            <td><span class="chip chip-${reg}" title="${esc(j.regionReason || '')}">${esc(REGION[reg])}</span></td>
            <td class="col-level">${esc(j.level || '—')}</td>
            <td class="num"><span class="score-pill ${Number(j.score) >= 75 ? 'score-hi' : Number(j.score) >= 55 ? 'score-mid' : 'score-lo'}">${esc(j.score)}</span></td>
            <td class="col-posted posted" title="${esc(posted)}">${esc(ageLabel(j))}</td>
            <td class="col-source source">${esc(j.source || '—')}</td>
          </tr>`;
      }).join('');
    }

    renderActivePills();
    setTextById('saved-count', savedSet.size);
    shown.textContent = list.length;
  };

  document.querySelectorAll('#family-chips .filter-chip').forEach((btn) => {
    btn.addEventListener('click', () => {
      if (btn.id === 'saved-chip') return;
      familyFilter = btn.dataset.family;
      document.querySelectorAll('#family-chips .filter-chip').forEach((b) => {
        b.classList.toggle('active', b === btn);
      });
      render();
    });
  });

  const savedChip = document.getElementById('saved-chip');
  if (savedChip) {
    savedChip.addEventListener('click', () => {
      savedOnly = !savedOnly;
      savedChip.classList.toggle('active', savedOnly);
      render();
    });
  }

  tbody.addEventListener('click', (e) => {
    const btn = e.target.closest ? e.target.closest('[data-save]') : null;
    if (!btn) return;
    const url = btn.dataset.save;
    if (savedSet.has(url)) savedSet.delete(url); else savedSet.add(url);
    persistSaved();
    render();
  });

  document.querySelectorAll('thead th.sortable').forEach((th) => {
    th.addEventListener('click', () => {
      if (th.dataset.col === sortCol) {
        sortAsc = !sortAsc;
      } else {
        sortCol = th.dataset.col;
        sortAsc = ['family', 'title', 'region', 'level', 'source'].includes(sortCol);
      }
      document.querySelectorAll('thead th.sortable').forEach((t) => {
        delete t.dataset.dir;
        t.removeAttribute('aria-sort');
      });
      th.dataset.dir = sortAsc ? 'asc' : 'desc';
      th.setAttribute('aria-sort', sortAsc ? 'ascending' : 'descending');
      render();
    });
  });

  search.addEventListener('input', render);
  region.addEventListener('change', render);
  if (level) level.addEventListener('change', render);
  if (stack) stack.addEventListener('change', render);
  if (posted) posted.addEventListener('change', render);
  document.addEventListener('keydown', (e) => {
    const el = document.activeElement;
    const tag = el && el.tagName ? el.tagName : '';
    const typing = ['INPUT', 'TEXTAREA', 'SELECT'].includes(tag) || (el && el.isContentEditable);
    if (e.key === '/' && !typing) { e.preventDefault(); search.focus(); }
    if (e.key === 'Escape' && el === search) { search.value = ''; render(); search.blur(); }
  });
  document.getElementById('reset').addEventListener('click', resetFilters);

  const refreshBtn = null; // No Refresh button: latest data auto-loads on page open.
  const refreshStatus = document.getElementById('refresh-status');
  const isPages = location.hostname.endsWith('github.io');
  const DATA_BASE = isPages ? 'out/' : 'https://raw.githubusercontent.com/Aphoe4x/job-radar/main/out/';

  const setTextById = (id, v) => {
    const el = document.getElementById(id);
    if (el && v) el.textContent = v;
  };
  const fmtDay = new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
  const fmtTime = new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit' });
  const fmtTz = new Intl.DateTimeFormat('en-GB', { timeZoneName: 'short' });
  const localizeGeneratedAt = (ts) => {
    const d = new Date(ts);
    if (Number.isNaN(d.getTime())) return;
    const tzPart = fmtTz.formatToParts(d).find((p) => p.type === 'timeZoneName');
    const tz = tzPart && tzPart.value ? ' ' + tzPart.value : '';
    const day = fmtDay.format(d);
    const time = fmtTime.format(d);
    setTextById('updated-at', day + ', ' + time + tz);
    setTextById('metric-updated', day);
    setTextById('metric-updated-time', time + tz);
  };

  const refreshData = async () => {
    // Auto-load on page open (no button).
    try {
      const ts = Date.now();
      const [jobsRes, metaRes] = await Promise.all([
        fetch(DATA_BASE + 'all.json?' + ts, { cache: 'no-store' }),
        fetch(DATA_BASE + 'meta.json?' + ts, { cache: 'no-store' }).catch(() => null),
      ]);
      if (!jobsRes.ok) throw new Error('HTTP ' + jobsRes.status);
      const fresh = await jobsRes.json();
      if (!Array.isArray(fresh)) throw new Error('Unexpected data shape');
      jobs = fresh;

      const setText = (id, v) => {
        const el = document.getElementById(id);
        if (el && v !== undefined && v !== null && v !== '') el.textContent = v;
      };
      const open = fresh.filter((j) => j.region === 'africa' || j.region === 'worldwide').length;
      const verify = fresh.filter((j) => j.region === 'check').length;
      setText('total', fresh.length);
      setText('metric-open', open);
      setText('metric-verify', verify);

      let meta = null;
      if (metaRes && metaRes.ok) {
        try { meta = await metaRes.json(); } catch (e) { meta = null; }
      }
      if (meta) {
        setText('metric-region-locked', meta.regionLocked);
        setText('lede-region-locked', meta.regionLocked);
        setText('foot-region-locked', meta.regionLocked);
        setText('foot-outside-stack', meta.outsideStack);
        setText('proof-scanned', meta.fetched);
        if (meta.generatedAt) {
          localizeGeneratedAt(new Date(meta.generatedAt).getTime());
        }
      }
      setText('proof-kept', fresh.length);

      const counts = {};
      fresh.forEach((j) => { counts[j.region] = (counts[j.region] || 0) + 1; });
      const regionLabels = { worldwide: 'Worldwide', africa: 'Africa / Nigeria eligible', check: 'Verify region', no: 'Region locked' };
      const currentRegion = region.value;
      region.innerHTML = '<option value="">All regions (' + fresh.length + ')</option>' +
        ['worldwide', 'africa', 'check', 'no']
          .filter((r) => counts[r] > 0)
          .map((r) => '<option value="' + r + '">' + regionLabels[r] + ' (' + counts[r] + ')</option>')
          .join('');
      region.value = currentRegion;

      if (level) {
        const levelLabels = { intern: 'Intern', junior: 'Junior', mid: 'Mid', senior: 'Senior' };
        const levelCounts = {};
        fresh.forEach((j) => {
          if (j.level) levelCounts[j.level] = (levelCounts[j.level] || 0) + 1;
        });
        const currentLevel = level.value;
        level.innerHTML = '<option value="">All levels (' + fresh.length + ')</option>' +
          ['intern', 'junior', 'mid', 'senior']
            .filter((l) => levelCounts[l] > 0)
            .map((l) => '<option value="' + l + '">' + levelLabels[l] + ' (' + levelCounts[l] + ')</option>')
            .join('');
        level.value = currentLevel;
      }

      if (stack) {
        const sc = { core: 0, outside: 0 };
        fresh.forEach((j) => { sc[j.stackFit === 'outside' ? 'outside' : 'core']++; });
        const curStack = stack.value;
        stack.innerHTML = '<option value="">All stacks (' + fresh.length + ')</option>' +
          (sc.core ? '<option value="core">Core stack (' + sc.core + ')</option>' : '') +
          (sc.outside ? '<option value="outside">Other stack (' + sc.outside + ')</option>' : '');
        stack.value = curStack;
      }

      if (posted) {
        const pc = { 1: 0, 3: 0, 7: 0, 30: 0 };
        fresh.forEach((j) => {
          const a = Number(j.ageDays);
          if (j.ageDays === null || j.ageDays === undefined || j.ageDays === '' || !Number.isFinite(a)) return;
          [1, 3, 7, 30].forEach((d) => { if (a <= d) pc[d]++; });
        });
        const curPosted = posted.value;
        posted.innerHTML = '<option value="">Any time (' + fresh.length + ')</option>' +
          [1, 3, 7, 30].map((d) => '<option value="' + d + '">' + (d === 1 ? 'Today' : 'Last ' + d + ' days') + ' (' + pc[d] + ')</option>').join('');
        posted.value = curPosted;
      }

      document.querySelectorAll('#family-chips .filter-chip').forEach((b) => {
        const span = b.querySelector('span');
        if (!span) return;
        const f = b.dataset.family;
        span.textContent = f ? fresh.filter((j) => j.family === f).length : fresh.length;
      });

      render();
      if (refreshStatus) refreshStatus.textContent = 'refreshed ' + new Date().toLocaleTimeString();
    } catch (e) {
      if (refreshStatus) refreshStatus.textContent = 'refresh failed, showing loaded data';
    }
  };

  refreshData();

  const scoreTh = document.querySelector('th[data-col="score"]');
  if (scoreTh) {
    scoreTh.dataset.dir = 'desc';
    scoreTh.setAttribute('aria-sort', 'descending');
  }

  render();

  const updatedEl = document.getElementById('updated-at');
  if (updatedEl && updatedEl.dataset.ts) {
    localizeGeneratedAt(Number(updatedEl.dataset.ts) * 1000);
  }
})();
</script>
</body>
</html>
