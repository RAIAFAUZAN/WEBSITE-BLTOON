<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/author/_common.php';

author_ensure_manga_table($mysqli);
author_ensure_chapter_table($mysqli);
author_ensure_chapter_pages_table($mysqli);

$mangaId = (int)($_GET['manga_id'] ?? 0);
$chapterId = (int)($_GET['chapter_id'] ?? 0);

if ($mangaId <= 0 || $chapterId <= 0) {
    http_response_code(404);
    echo 'Chapter tidak ditemukan';
    exit;
}

$stmtManga = $mysqli->prepare('SELECT id, title FROM mangas WHERE id=? LIMIT 1');
$stmtManga->bind_param('i', $mangaId);
$stmtManga->execute();
$manga = $stmtManga->get_result()->fetch_assoc();
if (!$manga) {
    http_response_code(404);
    echo 'Manga tidak ditemukan';
    exit;
}

$stmtChapter = $mysqli->prepare('SELECT id, manga_id, chapter_number, chapter_title, published_at, views_count FROM manga_chapters WHERE id=? AND manga_id=? LIMIT 1');
$stmtChapter->bind_param('ii', $chapterId, $mangaId);
$stmtChapter->execute();
$chapter = $stmtChapter->get_result()->fetch_assoc();
if (!$chapter) {
    http_response_code(404);
    echo 'Chapter tidak ditemukan';
    exit;
}

$stmtInc = $mysqli->prepare('UPDATE manga_chapters SET views_count=views_count+1 WHERE id=?');
$stmtInc->bind_param('i', $chapterId);
$stmtInc->execute();

$stmtPages = $mysqli->prepare('SELECT page_number, image_path FROM manga_chapter_pages WHERE chapter_id=? ORDER BY page_number ASC');
$stmtPages->bind_param('i', $chapterId);
$stmtPages->execute();
$pages = $stmtPages->get_result()->fetch_all(MYSQLI_ASSOC);

$stmtAll = $mysqli->prepare('SELECT id, chapter_number, chapter_title FROM manga_chapters WHERE manga_id=? ORDER BY published_at ASC, id ASC');
$stmtAll->bind_param('i', $mangaId);
$stmtAll->execute();
$allChapters = $stmtAll->get_result()->fetch_all(MYSQLI_ASSOC);

$prevId = 0;
$nextId = 0;
for ($i = 0; $i < count($allChapters); $i++) {
    if ((int)$allChapters[$i]['id'] === $chapterId) {
        if ($i > 0) {
            $prevId = (int)$allChapters[$i - 1]['id'];
        }
        if ($i < count($allChapters) - 1) {
            $nextId = (int)$allChapters[$i + 1]['id'];
        }
        break;
    }
}

function chapter_media_src(string $path): string
{
    $path = trim($path);
    if ($path === '') return '';
    if (preg_match('#^(https?:)?//#i', $path) || strpos($path, 'data:') === 0 || strpos($path, '/') === 0) {
        return $path;
    }
    return ltrim($path, '/');
}
?>
<!doctype html>
<html lang="id">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title><?php echo htmlspecialchars((string)$manga['title']); ?> - Chapter <?php echo htmlspecialchars((string)$chapter['chapter_number']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
    <style>
      :root {
        --rd-bg: #0b1017;
        --rd-surface: #121924;
        --rd-surface-soft: #18212e;
        --rd-line: #253040;
        --rd-text: #edf2f7;
        --rd-muted: #94a3b8;
        --rd-accent: #00d883;
        --rd-accent-strong: #0f9d58;
      }
      * { box-sizing: border-box; }
      html { scroll-behavior: smooth; }
      body {
        margin: 0;
        background:
          radial-gradient(900px 460px at 0% 0%, rgba(0, 216, 131, 0.08), transparent 55%),
          radial-gradient(760px 380px at 100% 0%, rgba(59, 130, 246, 0.08), transparent 48%),
          linear-gradient(180deg, #0a0f15 0%, #0b1118 100%);
        color: var(--rd-text);
        font-family: Inter, system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif;
      }
      .rd-top {
        position: relative;
        z-index: 10;
      }
      .rd-shell {
        max-width: 1560px;
        margin: 0 auto;
        padding: 0 16px;
      }
      .rd-bar {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 10px 0;
        position: sticky;
        top: 0;
        z-index: 110;
        background: rgba(10, 15, 21, 0.94);
        border-bottom: 1px solid rgba(37, 48, 64, 0.88);
        backdrop-filter: blur(14px);
      }
      .rd-brand {
        font-weight: 900;
        color: #ffffff;
        text-decoration: none;
        letter-spacing: -0.3px;
      }
      .rd-back,
      .rd-chapter-link,
      .rd-icon-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-height: 38px;
        padding: 0 13px;
        border-radius: 999px;
        border: 1px solid #2b3544;
        background: rgba(18, 25, 36, 0.9);
        color: #e7ecf4;
        text-decoration: none;
        font-weight: 700;
        transition: transform 0.18s ease, border-color 0.18s ease, background 0.18s ease;
      }
      .rd-back:hover,
      .rd-chapter-link:hover,
      .rd-icon-btn:hover {
        transform: translateY(-1px);
        border-color: #3a4759;
        background: #1b2431;
        color: #ffffff;
      }
      .rd-icon-btn {
        min-width: 40px;
        padding: 0 12px;
        cursor: pointer;
      }
      .rd-bar-meta {
        display: inline-flex;
        flex-wrap: wrap;
        gap: 8px;
        margin-left: 4px;
      }
      .rd-pill {
        display: inline-flex;
        align-items: center;
        min-height: 32px;
        padding: 0 11px;
        border-radius: 999px;
        background: rgba(18, 25, 36, 0.9);
        border: 1px solid #2a3442;
        color: #d8e0ea;
        font-size: 13px;
        font-weight: 700;
      }
      .rd-pill strong {
        color: #ffffff;
      }
      .rd-top-actions {
        margin-left: auto;
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
      }
      .rd-head {
        padding: 12px 0 8px;
      }
      .rd-title {
        margin: 0;
        font-size: 26px;
        font-weight: 900;
        letter-spacing: -0.8px;
        line-height: 1.08;
        color: #f6f8fb;
      }
      .rd-sub {
        margin: 6px 0 0;
        color: #aab7c9;
        font-size: 13px;
        line-height: 1.5;
      }
      .rd-panel-shell {
        padding: 0 0 10px;
      }
      .rd-panel-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        margin-bottom: 8px;
      }
      .rd-panel-title {
        display: flex;
        flex-direction: column;
        gap: 4px;
      }
      .rd-panel-title strong {
        font-size: 14px;
        font-weight: 900;
        color: #f6f8fb;
        letter-spacing: -0.3px;
      }
      .rd-panel-title span {
        color: #9fb0c6;
        font-size: 12px;
      }
      .rd-collapse-btn {
        display: inline-flex;
        align-items: center;
        gap: 8px;
      }
      .rd-settings-icon {
        width: 18px;
        height: 18px;
        flex: 0 0 auto;
      }
      .rd-collapse-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 14px;
        transition: transform 0.2s ease;
      }
      .rd-panel {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 12px;
      }
      .rd-panel-collapsed-note {
        display: none;
        padding: 9px 12px;
        border-radius: 14px;
        background: rgba(18, 25, 36, 0.72);
        border: 1px dashed #2a3646;
        color: #aab7c9;
        font-size: 12px;
        line-height: 1.5;
      }
      .rd-panel-shell.is-collapsed .rd-panel {
        display: none;
      }
      .rd-panel-shell.is-collapsed .rd-panel-collapsed-note {
        display: block;
      }
      .rd-panel-shell.is-collapsed .rd-panel-title span {
        display: none;
      }
      .rd-panel-shell.is-collapsed .rd-panel-head {
        margin-bottom: 0;
      }
      .rd-panel-shell.is-collapsed .rd-collapse-icon {
        transform: rotate(-180deg);
      }
      .rd-control {
        padding: 12px;
        border-radius: 16px;
        background: rgba(18, 25, 36, 0.9);
        border: 1px solid #263141;
      }
      .rd-control-wide {
        grid-column: span 2;
      }
      .rd-label {
        display: block;
        margin-bottom: 8px;
        color: #9fb0c6;
        font-size: 12px;
        font-weight: 800;
        letter-spacing: 0.24px;
        text-transform: uppercase;
      }
      .rd-toggle {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
      }
      .rd-toggle button {
        min-height: 38px;
        padding: 0 14px;
        border: 1px solid #314050;
        border-radius: 999px;
        background: #18212e;
        color: #d9e2ee;
        font-weight: 700;
        transition: transform 0.18s ease, border-color 0.18s ease, background 0.18s ease;
        cursor: pointer;
      }
      .rd-toggle button:hover {
        transform: translateY(-1px);
        border-color: #43556a;
      }
      .rd-toggle button.is-active {
        background: linear-gradient(135deg, #00d883 0%, #0f9d58 100%);
        border-color: #00d883;
        color: #081018;
      }
      .rd-range-row,
      .rd-page-row {
        display: flex;
        align-items: center;
        gap: 10px;
      }
      .rd-range-row input[type="range"] {
        flex: 1;
        accent-color: var(--rd-accent);
      }
      .rd-value {
        min-width: 58px;
        text-align: right;
        color: #f7fbff;
        font-weight: 800;
      }
      .rd-step {
        width: 36px;
        height: 36px;
        border-radius: 12px;
        border: 1px solid #314050;
        background: #18212e;
        color: #ffffff;
        font-weight: 900;
        cursor: pointer;
      }
      .rd-step:hover {
        border-color: #465a71;
      }
      .rd-select {
        flex: 1;
        min-height: 42px;
        padding: 0 12px;
        border-radius: 12px;
        border: 1px solid #314050;
        background: #18212e;
        color: #f2f6fb;
      }
      .rd-page-row .rd-select {
        min-width: 180px;
      }
      .rd-page-meta {
        color: #c8d2df;
        font-weight: 700;
        white-space: nowrap;
      }
      .rd-main {
        max-width: 1560px;
        margin: 0 auto;
        padding: 6px 16px 28px;
      }
      .rd-viewport {
        min-height: calc(100vh - 290px);
        padding: 18px;
        border-radius: 26px;
        background: rgba(7, 11, 17, 0.82);
        border: 1px solid #1f2935;
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.02);
        overflow: auto;
      }
      .rd-pages {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 18px;
      }
      .rd-page-frame {
        flex: 0 0 auto;
        width: 100%;
        max-width: none;
        margin: 0;
        border-radius: 20px;
        overflow: hidden;
        background: #0f141c;
        box-shadow: 0 24px 48px rgba(0, 0, 0, 0.28);
        border: 1px solid #202936;
        transition: box-shadow 0.18s ease, outline-color 0.18s ease;
      }
      .rd-page-frame.is-current {
        box-shadow: 0 0 0 2px rgba(0, 216, 131, 0.22), 0 24px 48px rgba(0, 0, 0, 0.32);
      }
      .rd-page-img {
        display: block;
        width: 100%;
        height: auto;
        background: #090d13;
      }
      body.rd-mode-paged .rd-pages {
        justify-content: center;
        min-height: calc(100vh - 360px);
      }
      body.rd-mode-paged .rd-page-frame {
        display: none;
      }
      body.rd-mode-paged .rd-page-frame.is-active {
        display: block;
      }
      .rd-footer-nav {
        display: flex;
        justify-content: center;
        gap: 12px;
        margin-top: 16px;
      }
      .rd-help {
        margin: 12px auto 0;
        color: var(--rd-muted);
        font-size: 12px;
        line-height: 1.7;
      }
      .rd-empty {
        color: #8f9bad;
        text-align: center;
        padding: 80px 16px;
      }
      .rd-hidden {
        display: none !important;
      }
      @media (max-width: 1080px) {
        .rd-panel {
          grid-template-columns: 1fr;
        }
        .rd-control-wide {
          grid-column: span 1;
        }
      }
      @media (max-width: 900px) {
        .rd-bar {
          flex-wrap: wrap;
        }
        .rd-top-actions {
          margin-left: 0;
          width: 100%;
        }
        .rd-title {
          font-size: 22px;
        }
        .rd-page-row,
        .rd-range-row {
          flex-wrap: wrap;
        }
        .rd-page-row .rd-select {
          min-width: 100%;
        }
        .rd-panel-head {
          align-items: flex-start;
          flex-direction: column;
        }
        .rd-viewport {
          min-height: calc(100vh - 300px);
          padding: 14px;
        }
      }
      @media (max-width: 640px) {
        .rd-shell,
        .rd-main {
          padding-left: 12px;
          padding-right: 12px;
        }
        .rd-top-actions {
          gap: 8px;
        }
        .rd-back,
        .rd-chapter-link,
        .rd-icon-btn {
          min-height: 38px;
          padding: 0 12px;
        }
        .rd-title {
          font-size: 20px;
        }
      }

      /* Refined reader UI: keep controls useful, but let the manga page breathe. */
      body {
        min-height: 100vh;
        background:
          radial-gradient(900px 520px at 7% -10%, rgba(0, 216, 131, 0.12), transparent 58%),
          radial-gradient(760px 420px at 96% 0%, rgba(45, 122, 255, 0.1), transparent 54%),
          linear-gradient(180deg, #060a10 0%, #090f17 48%, #05080d 100%);
      }
      body::before {
        content: "";
        position: fixed;
        inset: 0;
        z-index: -1;
        pointer-events: none;
        background-image:
          linear-gradient(rgba(255,255,255,0.025) 1px, transparent 1px),
          linear-gradient(90deg, rgba(255,255,255,0.022) 1px, transparent 1px);
        background-size: 42px 42px;
        opacity: 0.36;
      }
      .rd-shell {
        max-width: 1520px;
      }
      .rd-bar {
        margin-top: 10px;
        padding: 10px 12px;
        border: 1px solid rgba(132, 156, 185, 0.16);
        border-radius: 22px;
        background: rgba(7, 11, 17, 0.82);
        box-shadow: 0 18px 48px rgba(0, 0, 0, 0.28), inset 0 1px 0 rgba(255,255,255,0.05);
      }
      .rd-brand {
        display: inline-flex;
        align-items: center;
        gap: 9px;
      }
      .rd-brand::before {
        content: "";
        width: 12px;
        height: 12px;
        border-radius: 999px;
        background: radial-gradient(circle at 35% 35%, #ffffff 0 16%, #00d883 18% 100%);
        box-shadow: 0 0 24px rgba(0, 216, 131, 0.7);
      }
      .rd-back,
      .rd-chapter-link,
      .rd-icon-btn,
      .rd-pill {
        border-color: rgba(132, 156, 185, 0.2);
        background: rgba(16, 24, 36, 0.76);
        box-shadow: inset 0 1px 0 rgba(255,255,255,0.045);
      }
      .rd-back {
        color: #d7fff0;
        border-color: rgba(0, 216, 131, 0.28);
        background: rgba(0, 216, 131, 0.09);
      }
      .rd-back:hover,
      .rd-chapter-link:hover,
      .rd-icon-btn:hover {
        border-color: rgba(0, 216, 131, 0.42);
        background: rgba(21, 32, 48, 0.95);
      }
      .rd-reading-progress {
        height: 3px;
        margin: 9px 8px 0;
        border-radius: 999px;
        background: rgba(148, 163, 184, 0.14);
        overflow: hidden;
      }
      .rd-reading-progress span {
        display: block;
        width: 0%;
        height: 100%;
        border-radius: inherit;
        background: linear-gradient(90deg, #00d883, #7cf7c6);
        box-shadow: 0 0 18px rgba(0, 216, 131, 0.5);
        transition: width 0.24s ease;
      }
      .rd-head {
        padding: clamp(18px, 2.6vw, 32px) 4px 14px;
      }
      .rd-title {
        max-width: 1040px;
        font-size: clamp(30px, 4.1vw, 56px);
        letter-spacing: -1.55px;
      }
      .rd-sub {
        max-width: 980px;
        color: #9dadc2;
        font-size: 14px;
      }
      .rd-panel-shell {
        margin: 0 0 16px;
        padding: 14px;
        border: 1px solid rgba(132, 156, 185, 0.18);
        border-radius: 26px;
        background:
          linear-gradient(135deg, rgba(18, 27, 40, 0.92), rgba(8, 13, 21, 0.82)),
          radial-gradient(520px 180px at 10% 0%, rgba(0, 216, 131, 0.08), transparent 65%);
        box-shadow: 0 22px 60px rgba(0, 0, 0, 0.26), inset 0 1px 0 rgba(255,255,255,0.045);
      }
      .rd-panel-shell.is-collapsed {
        padding: 10px 12px;
        border-radius: 22px;
        background: rgba(8, 13, 20, 0.7);
      }
      .rd-panel-head {
        margin-bottom: 12px;
      }
      .rd-panel-shell.is-collapsed .rd-panel-head {
        margin-bottom: 8px;
      }
      .rd-panel-title strong {
        font-size: 15px;
      }
      .rd-collapse-btn {
        min-height: 44px;
        padding: 0 16px;
        border-color: rgba(255, 255, 255, 0.42);
        background: rgba(255, 255, 255, 0.06);
      }
      .rd-collapse-btn:hover {
        background: rgba(255, 255, 255, 0.1);
      }
      .rd-panel-collapsed-note {
        padding: 9px 12px;
        border-color: rgba(0, 216, 131, 0.18);
        background: rgba(0, 216, 131, 0.055);
        color: #aebed2;
      }
      .rd-control {
        padding: 14px;
        border-color: rgba(132, 156, 185, 0.18);
        border-radius: 20px;
        background: rgba(7, 12, 19, 0.64);
      }
      .rd-control:hover {
        border-color: rgba(0, 216, 131, 0.24);
      }
      .rd-label {
        color: #a9b8ca;
        letter-spacing: 0.08em;
      }
      .rd-toggle button,
      .rd-step,
      .rd-select {
        border-color: rgba(132, 156, 185, 0.22);
        background: rgba(19, 29, 43, 0.82);
      }
      .rd-toggle button.is-active {
        color: #03110b;
        box-shadow: 0 12px 28px rgba(0, 216, 131, 0.18);
      }
      .rd-main {
        padding-top: 0;
        padding-bottom: 48px;
      }
      .rd-viewport {
        padding: clamp(12px, 2.1vw, 30px);
        border-radius: 32px;
        border-color: rgba(132, 156, 185, 0.16);
        background:
          radial-gradient(700px 260px at 50% 0%, rgba(0, 216, 131, 0.045), transparent 68%),
          rgba(2, 6, 10, 0.7);
        box-shadow: inset 0 1px 0 rgba(255,255,255,0.03), 0 26px 80px rgba(0, 0, 0, 0.22);
      }
      .rd-pages {
        gap: 22px;
      }
      .rd-page-frame {
        border-radius: 18px;
        border-color: rgba(226, 232, 240, 0.12);
        background: #03070d;
        box-shadow: 0 28px 72px rgba(0, 0, 0, 0.34);
      }
      .rd-page-frame.is-current {
        box-shadow: 0 0 0 1px rgba(255,255,255,0.13), 0 0 0 4px rgba(0, 216, 131, 0.08), 0 28px 72px rgba(0, 0, 0, 0.38);
      }
      .rd-page-img {
        background: #050910;
      }
      .rd-footer-nav {
        position: sticky;
        bottom: 16px;
        z-index: 80;
        width: fit-content;
        margin: 20px auto 0;
        padding: 7px;
        border: 1px solid rgba(132, 156, 185, 0.18);
        border-radius: 999px;
        background: rgba(7, 11, 17, 0.72);
        box-shadow: 0 18px 44px rgba(0, 0, 0, 0.3);
        backdrop-filter: blur(16px);
      }
      .rd-help {
        max-width: 920px;
        margin-top: 16px;
        padding: 11px 15px;
        border: 1px solid rgba(132, 156, 185, 0.14);
        border-radius: 18px;
        background: rgba(8, 13, 20, 0.52);
        color: #97a8bb;
        text-align: center;
      }
      @media (max-width: 900px) {
        .rd-bar {
          margin-top: 0;
          border-radius: 0 0 20px 20px;
        }
        .rd-head {
          padding-top: 16px;
        }
        .rd-title {
          font-size: clamp(28px, 8vw, 42px);
        }
        .rd-panel-shell,
        .rd-viewport {
          border-radius: 22px;
        }
        .rd-footer-nav {
          width: calc(100% - 24px);
          justify-content: space-between;
        }
      }
      @media (max-width: 640px) {
        .rd-brand {
          width: 100%;
        }
        .rd-bar-meta,
        .rd-top-actions {
          width: 100%;
        }
        .rd-pill,
        .rd-chapter-link {
          flex: 1;
        }
        .rd-panel-shell {
          padding: 11px;
        }
        .rd-viewport {
          padding: 8px;
          border-radius: 18px;
        }
        .rd-page-frame {
          border-radius: 12px;
        }
      }
    </style>
  </head>
  <body class="rd-mode-scroll rd-size-full">
    <header class="rd-top">
      <div class="rd-shell">
        <div class="rd-bar">
          <a class="rd-brand" href="home.html">BLToon Reader</a>
          <a class="rd-back" href="manga.php?id=<?php echo (int)$mangaId; ?>">Kembali ke Manga</a>
          <div class="rd-bar-meta">
            <span class="rd-pill">Chapter <strong style="margin-left:6px;"><?php echo htmlspecialchars((string)$chapter['chapter_number']); ?></strong></span>
            <span class="rd-pill"><?php echo count($pages); ?> halaman</span>
          </div>
          <div class="rd-top-actions">
            <?php if ($prevId > 0): ?>
              <a class="rd-chapter-link" href="chapter.php?manga_id=<?php echo (int)$mangaId; ?>&chapter_id=<?php echo $prevId; ?>">&larr; Chapter Sebelumnya</a>
            <?php endif; ?>
            <?php if ($nextId > 0): ?>
              <a class="rd-chapter-link" href="chapter.php?manga_id=<?php echo (int)$mangaId; ?>&chapter_id=<?php echo $nextId; ?>">Chapter Berikutnya &rarr;</a>
            <?php endif; ?>
          </div>
        </div>
        <div class="rd-reading-progress" aria-hidden="true"><span id="rdReadingProgress"></span></div>
        <div class="rd-head">
          <h1 class="rd-title"><?php echo htmlspecialchars((string)$chapter['chapter_title']); ?></h1>
          <p class="rd-sub"><?php echo htmlspecialchars((string)$manga['title']); ?> - Chapter <?php echo htmlspecialchars((string)$chapter['chapter_number']); ?><?php if (!empty($chapter['published_at'])): ?> - Rilis <?php echo htmlspecialchars(date('d M Y', strtotime((string)$chapter['published_at']))); ?><?php endif; ?></p>
        </div>
        <div class="rd-panel-shell" id="rdPanelShell">
          <div class="rd-panel-head">
            <div class="rd-panel-title">
              <strong>Pengaturan Baca</strong>
              <span>Atur mode, zoom, dan tampilan tanpa mengganggu halaman manga.</span>
            </div>
            <button type="button" class="rd-icon-btn rd-collapse-btn" id="rdPanelToggle" aria-expanded="true" title="Pengaturan reader">
              <svg class="rd-settings-icon" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M19.4 13.5c.1-.5.1-1 .1-1.5s0-1-.1-1.5l2-1.5-2-3.5-2.4 1a8.7 8.7 0 0 0-2.6-1.5L14 2h-4l-.4 2.5A8.7 8.7 0 0 0 7 6L4.6 5 2.6 8.5l2 1.5c-.1.5-.1 1-.1 1.5s0 1 .1 1.5l-2 1.5 2 3.5 2.4-1a8.7 8.7 0 0 0 2.6 1.5L10 22h4l.4-2.5a8.7 8.7 0 0 0 2.6-1.5l2.4 1 2-3.5-2-1.5ZM12 15.5A3.5 3.5 0 1 1 12 8a3.5 3.5 0 0 1 0 7.5Z" fill="currentColor"></path>
              </svg>
              <span class="rd-collapse-icon" aria-hidden="true">v</span>
              <span id="rdPanelToggleText">Sembunyikan Pengaturan</span>
            </button>
          </div>
          <div class="rd-panel">
            <section class="rd-control">
              <span class="rd-label">Mode baca</span>
              <div class="rd-toggle" id="rdModeToggle">
                <button type="button" data-mode="scroll" class="is-active">Scroll Panjang</button>
                <button type="button" data-mode="paged">Per Halaman</button>
              </div>
            </section>
            <section class="rd-control">
              <span class="rd-label">Tampilan halaman</span>
              <div class="rd-toggle" id="rdSizeToggle">
                <button type="button" data-size="compact">Ringkas</button>
                <button type="button" data-size="comfort">Nyaman</button>
                <button type="button" data-size="full" class="is-active">Full Page</button>
                <button type="button" data-size="custom">Custom</button>
              </div>
            </section>
            <section class="rd-control">
              <span class="rd-label">Mode layar</span>
              <div class="rd-toggle">
                <button type="button" id="rdFullscreenBtn" title="Buka mode layar penuh">Layar Penuh</button>
              </div>
            </section>
            <section class="rd-control">
              <label class="rd-label" for="rdZoomRange">Zoom</label>
              <div class="rd-range-row">
                <button type="button" class="rd-step" id="rdZoomOut" aria-label="Zoom out">-</button>
                <input type="range" id="rdZoomRange" min="60" max="220" step="5" value="100" />
                <button type="button" class="rd-step" id="rdZoomIn" aria-label="Zoom in">+</button>
                <span class="rd-value" id="rdZoomValue">100%</span>
              </div>
            </section>
            <section class="rd-control">
              <label class="rd-label" for="rdWidthRange">Lebar halaman</label>
              <div class="rd-range-row">
                <input type="range" id="rdWidthRange" min="50" max="100" step="2" value="82" />
                <span class="rd-value" id="rdWidthValue">82%</span>
              </div>
            </section>
            <section class="rd-control">
              <label class="rd-label" for="rdGapRange">Jarak antar halaman</label>
              <div class="rd-range-row">
                <input type="range" id="rdGapRange" min="0" max="40" step="2" value="18" />
                <span class="rd-value" id="rdGapValue">18px</span>
              </div>
            </section>
            <section class="rd-control rd-control-wide">
              <label class="rd-label" for="rdPageSelect">Navigasi halaman</label>
              <div class="rd-page-row">
                <button type="button" class="rd-step" id="rdPrevPage" aria-label="Halaman sebelumnya">&larr;</button>
                <select id="rdPageSelect" class="rd-select">
                  <?php foreach ($pages as $index => $page): ?>
                    <option value="<?php echo (int)$index; ?>">Halaman <?php echo (int)($page['page_number'] ?? ($index + 1)); ?></option>
                  <?php endforeach; ?>
                </select>
                <button type="button" class="rd-step" id="rdNextPage" aria-label="Halaman berikutnya">&rarr;</button>
                <span class="rd-page-meta">Pg. <span id="rdPageNow">1</span> / <span id="rdPageTotal"><?php echo count($pages); ?></span></span>
                <button type="button" class="rd-icon-btn" id="rdResetBtn">Reset</button>
              </div>
            </section>
          </div>
          <div class="rd-panel-collapsed-note">
            Panel disembunyikan supaya area baca lebih fokus. Buka lagi lewat tombol pengaturan.
          </div>
        </div>
      </div>
    </header>

    <main class="rd-main">
      <section class="rd-viewport" id="rdViewport">
        <?php if (!$pages): ?>
          <div class="rd-empty">Halaman chapter belum diupload oleh author.</div>
        <?php else: ?>
          <div class="rd-pages" id="rdPages">
            <?php foreach ($pages as $index => $page): ?>
              <?php $pageSrc = chapter_media_src((string)($page['image_path'] ?? '')); ?>
              <?php if ($pageSrc === '') continue; ?>
              <figure class="rd-page-frame<?php echo $index === 0 ? ' is-current is-active' : ''; ?>" data-page-index="<?php echo (int)$index; ?>" data-page-number="<?php echo (int)($page['page_number'] ?? ($index + 1)); ?>">
                <img
                  class="rd-page-img"
                  src="<?php echo htmlspecialchars($pageSrc); ?>"
                  alt="Page <?php echo (int)($page['page_number'] ?? ($index + 1)); ?>"
                  loading="<?php echo $index === 0 ? 'eager' : 'lazy'; ?>"
                  decoding="async"
                />
              </figure>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>
      <div class="rd-footer-nav<?php echo !$pages ? ' rd-hidden' : ''; ?>">
        <button type="button" class="rd-icon-btn" id="rdPrevPageBottom">&larr; Halaman Sebelumnya</button>
        <button type="button" class="rd-icon-btn" id="rdNextPageBottom">Halaman Berikutnya &rarr;</button>
      </div>
      <div class="rd-help">Mode scroll cocok untuk baca panjang. Mode per halaman cocok kalau kamu ingin fokus satu gambar. Lebar, zoom, dan jarak halaman bisa kamu atur sesuka hati, dan preferensi ini otomatis disimpan di browser.</div>
    </main>

    <?php if ($pages): ?>
    <script>
      (function () {
        const storageKey = "bltoon-reader-prefs";
        const body = document.body;
        const viewport = document.getElementById("rdViewport");
        const pagesWrap = document.getElementById("rdPages");
        const frames = Array.from(document.querySelectorAll(".rd-page-frame"));
        const totalPages = frames.length;
        const panelShell = document.getElementById("rdPanelShell");
        const panelToggle = document.getElementById("rdPanelToggle");
        const panelToggleText = document.getElementById("rdPanelToggleText");
        const readingProgress = document.getElementById("rdReadingProgress");
        const now = document.getElementById("rdPageNow");
        const total = document.getElementById("rdPageTotal");
        const pageSelect = document.getElementById("rdPageSelect");
        const zoomRange = document.getElementById("rdZoomRange");
        const widthRange = document.getElementById("rdWidthRange");
        const gapRange = document.getElementById("rdGapRange");
        const zoomValue = document.getElementById("rdZoomValue");
        const widthValue = document.getElementById("rdWidthValue");
        const gapValue = document.getElementById("rdGapValue");
        const prevPageBtn = document.getElementById("rdPrevPage");
        const nextPageBtn = document.getElementById("rdNextPage");
        const prevPageBottom = document.getElementById("rdPrevPageBottom");
        const nextPageBottom = document.getElementById("rdNextPageBottom");
        const zoomOut = document.getElementById("rdZoomOut");
        const zoomIn = document.getElementById("rdZoomIn");
        const resetBtn = document.getElementById("rdResetBtn");
        const fullscreenBtn = document.getElementById("rdFullscreenBtn");
        const modeButtons = Array.from(document.querySelectorAll("#rdModeToggle [data-mode]"));
        const sizeButtons = Array.from(document.querySelectorAll("#rdSizeToggle [data-size]"));

        const defaults = {
          mode: "scroll",
          size: "full",
          zoom: 100,
          width: 82,
          gap: 18,
          panelOpen: false
        };

        let prefs = Object.assign({}, defaults);
        try {
          const saved = JSON.parse(localStorage.getItem(storageKey) || "{}");
          if (saved && typeof saved === "object") {
            prefs = Object.assign({}, prefs, saved);
          }
        } catch (err) {}

        prefs.mode = prefs.mode === "paged" ? "paged" : "scroll";
        prefs.size = ["compact", "comfort", "full", "custom"].indexOf(prefs.size) >= 0 ? prefs.size : "full";
        prefs.zoom = Math.min(220, Math.max(60, parseInt(prefs.zoom, 10) || 100));
        prefs.width = Math.min(100, Math.max(50, parseInt(prefs.width, 10) || 82));
        prefs.gap = Math.min(40, Math.max(0, parseInt(prefs.gap, 10) || 18));
        prefs.panelOpen = prefs.panelOpen !== false;

        let currentIndex = 0;
        let observer = null;

        function savePrefs() {
          localStorage.setItem(storageKey, JSON.stringify(prefs));
        }

        function updatePanelState() {
          if (!panelShell || !panelToggle || !panelToggleText) return;
          panelShell.classList.toggle("is-collapsed", !prefs.panelOpen);
          panelToggle.setAttribute("aria-expanded", prefs.panelOpen ? "true" : "false");
          panelToggleText.textContent = prefs.panelOpen ? "Sembunyikan Pengaturan" : "Tampilkan Pengaturan";
        }

        function setActiveButton(buttons, value, attr) {
          buttons.forEach((button) => {
            button.classList.toggle("is-active", button.getAttribute(attr) === value);
          });
        }

        function getBaseWidth() {
          const viewportWidth = Math.max(320, viewport.clientWidth - 24);
          if (prefs.size === "compact") {
            return Math.min(viewportWidth * 0.56, 720);
          }
          if (prefs.size === "comfort") {
            return Math.min(viewportWidth * 0.72, 960);
          }
          if (prefs.size === "custom") {
            return viewportWidth * (prefs.width / 100);
          }
          return Math.min(viewportWidth * 0.94, 1440);
        }

        function updateFrameWidths() {
          const baseWidth = getBaseWidth();
          const finalWidth = Math.max(240, Math.round(baseWidth * (prefs.zoom / 100)));
          frames.forEach((frame) => {
            frame.style.width = finalWidth + "px";
          });
          pagesWrap.style.gap = prefs.gap + "px";
          zoomValue.textContent = prefs.zoom + "%";
          widthValue.textContent = prefs.width + "%";
          gapValue.textContent = prefs.gap + "px";
          widthRange.disabled = prefs.size !== "custom";
        }

        function updatePageMeta() {
          const pageNumber = currentIndex + 1;
          if (now) now.textContent = String(pageNumber);
          if (total) total.textContent = String(totalPages);
          if (readingProgress) {
            readingProgress.style.width = Math.round((pageNumber / totalPages) * 100) + "%";
          }
          if (pageSelect) pageSelect.value = String(currentIndex);
          const atStart = currentIndex <= 0;
          const atEnd = currentIndex >= totalPages - 1;
          [prevPageBtn, prevPageBottom].forEach((btn) => {
            if (btn) btn.disabled = atStart;
          });
          [nextPageBtn, nextPageBottom].forEach((btn) => {
            if (btn) btn.disabled = atEnd;
          });
        }

        function renderMode() {
          body.classList.toggle("rd-mode-scroll", prefs.mode === "scroll");
          body.classList.toggle("rd-mode-paged", prefs.mode === "paged");
          body.classList.remove("rd-size-compact", "rd-size-comfort", "rd-size-full", "rd-size-custom");
          body.classList.add("rd-size-" + prefs.size);

          setActiveButton(modeButtons, prefs.mode, "data-mode");
          setActiveButton(sizeButtons, prefs.size, "data-size");

          frames.forEach((frame, index) => {
            frame.classList.toggle("is-current", index === currentIndex);
            if (prefs.mode === "paged") {
              frame.classList.toggle("is-active", index === currentIndex);
            } else {
              frame.classList.add("is-active");
            }
          });

          updateFrameWidths();
          updatePageMeta();
          updatePanelState();
          savePrefs();
        }

        function goToPage(index, behavior) {
          const nextIndex = Math.min(totalPages - 1, Math.max(0, index));
          currentIndex = nextIndex;
          renderMode();
          if (prefs.mode === "scroll") {
            const target = frames[currentIndex];
            if (target) {
              target.scrollIntoView({ behavior: behavior || "smooth", block: "start" });
            }
          } else {
            viewport.scrollTo({ top: 0, left: 0, behavior: behavior || "smooth" });
          }
        }

        function nextPage() {
          if (currentIndex < totalPages - 1) {
            goToPage(currentIndex + 1, "smooth");
          }
        }

        function prevPage() {
          if (currentIndex > 0) {
            goToPage(currentIndex - 1, "smooth");
          }
        }

        function setupObserver() {
          if (!window.IntersectionObserver) {
            return;
          }
          if (observer) {
            observer.disconnect();
          }
          observer = new window.IntersectionObserver(
            function (entries) {
              if (prefs.mode !== "scroll") return;
              let bestEntry = null;
              entries.forEach(function (entry) {
                if (!entry.isIntersecting) return;
                if (!bestEntry || entry.intersectionRatio > bestEntry.intersectionRatio) {
                  bestEntry = entry;
                }
              });
              if (!bestEntry) return;
              const idx = parseInt(bestEntry.target.getAttribute("data-page-index") || "0", 10);
              if (!Number.isNaN(idx) && idx !== currentIndex) {
                currentIndex = idx;
                updatePageMeta();
                frames.forEach((frame, frameIndex) => {
                  frame.classList.toggle("is-current", frameIndex === currentIndex);
                });
              }
            },
            { root: viewport, threshold: [0.35, 0.55, 0.75] }
          );
          frames.forEach(function (frame) {
            observer.observe(frame);
          });
        }

        modeButtons.forEach((button) => {
          button.addEventListener("click", function () {
            prefs.mode = button.getAttribute("data-mode") || "scroll";
            renderMode();
            if (prefs.mode === "scroll") {
              goToPage(currentIndex, "auto");
            }
          });
        });

        sizeButtons.forEach((button) => {
          button.addEventListener("click", function () {
            prefs.size = button.getAttribute("data-size") || "full";
            renderMode();
          });
        });

        if (zoomRange) {
          zoomRange.value = String(prefs.zoom);
          zoomRange.addEventListener("input", function () {
            prefs.zoom = parseInt(zoomRange.value, 10) || 100;
            updateFrameWidths();
            savePrefs();
          });
        }
        if (widthRange) {
          widthRange.value = String(prefs.width);
          widthRange.addEventListener("input", function () {
            prefs.width = parseInt(widthRange.value, 10) || 82;
            updateFrameWidths();
            savePrefs();
          });
        }
        if (gapRange) {
          gapRange.value = String(prefs.gap);
          gapRange.addEventListener("input", function () {
            prefs.gap = parseInt(gapRange.value, 10) || 18;
            updateFrameWidths();
            savePrefs();
          });
        }

        if (zoomOut) {
          zoomOut.addEventListener("click", function () {
            prefs.zoom = Math.max(60, prefs.zoom - 10);
            zoomRange.value = String(prefs.zoom);
            updateFrameWidths();
            savePrefs();
          });
        }
        if (zoomIn) {
          zoomIn.addEventListener("click", function () {
            prefs.zoom = Math.min(220, prefs.zoom + 10);
            zoomRange.value = String(prefs.zoom);
            updateFrameWidths();
            savePrefs();
          });
        }
        if (resetBtn) {
          resetBtn.addEventListener("click", function () {
            prefs = Object.assign({}, defaults);
            zoomRange.value = String(prefs.zoom);
            widthRange.value = String(prefs.width);
            gapRange.value = String(prefs.gap);
            renderMode();
            goToPage(currentIndex, "auto");
          });
        }
        if (panelToggle) {
          panelToggle.addEventListener("click", function () {
            prefs.panelOpen = !prefs.panelOpen;
            updatePanelState();
            savePrefs();
          });
        }
        if (pageSelect) {
          pageSelect.addEventListener("change", function () {
            goToPage(parseInt(pageSelect.value, 10) || 0, "smooth");
          });
        }

        [prevPageBtn, prevPageBottom].forEach((btn) => {
          if (!btn) return;
          btn.addEventListener("click", prevPage);
        });
        [nextPageBtn, nextPageBottom].forEach((btn) => {
          if (!btn) return;
          btn.addEventListener("click", nextPage);
        });

        document.addEventListener("keydown", function (e) {
          if (e.target && /input|select|textarea/i.test(e.target.tagName)) {
            return;
          }
          if (e.key === "ArrowRight" || e.key === "d") {
            e.preventDefault();
            nextPage();
          } else if (e.key === "ArrowLeft" || e.key === "a") {
            e.preventDefault();
            prevPage();
          } else if (e.key === "+" || e.key === "=") {
            e.preventDefault();
            zoomIn && zoomIn.click();
          } else if (e.key === "-") {
            e.preventDefault();
            zoomOut && zoomOut.click();
          } else if (e.key === "f" && fullscreenBtn) {
            e.preventDefault();
            fullscreenBtn.click();
          } else if (e.key === "c" && panelToggle) {
            e.preventDefault();
            panelToggle.click();
          }
        });

        frames.forEach((frame, index) => {
          frame.addEventListener("click", function (e) {
            if (prefs.mode !== "paged") return;
            const rect = frame.getBoundingClientRect();
            const clickedRight = (e.clientX - rect.left) > rect.width / 2;
            if (clickedRight) {
              nextPage();
            } else {
              prevPage();
            }
          });
          frame.addEventListener("dblclick", function () {
            if (fullscreenBtn) fullscreenBtn.click();
          });
        });

        if (fullscreenBtn) {
          fullscreenBtn.addEventListener("click", function () {
            if (!document.fullscreenElement) {
              if (document.documentElement.requestFullscreen) {
                document.documentElement.requestFullscreen();
              }
            } else if (document.exitFullscreen) {
              document.exitFullscreen();
            }
          });
        }

        window.addEventListener("resize", function () {
          updateFrameWidths();
        });

        setupObserver();
        renderMode();
      })();
    </script>
    <?php endif; ?>
  </body>
</html>
