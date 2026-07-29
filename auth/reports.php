<?php
require_once __DIR__ . '/_reports_common.php';

bltoon_reports_ensure_tables($mysqli);
$user = bltoon_groups_current_user($mysqli);

$userId = (int)($user['id'] ?? 0);
$role = (string)($user['role'] ?? 'user');
$dashboard = bltoon_groups_dashboard_link($role);
$avatarSrc = bltoon_groups_media_src($user['avatar_url'] ?? '');
$initials = bltoon_groups_user_initials((string)($user['user_name'] ?? 'User'));

$categoryMap = bltoon_report_category_map();
$reasonMap = bltoon_report_reason_map();
$statusMap = bltoon_report_status_map();

$objectId = trim((string)($_GET['object_id'] ?? ''));
$category = bltoon_report_normalize_category((string)($_GET['category'] ?? ''));
$reason = bltoon_report_normalize_reason($category, (string)($_GET['reason'] ?? ''));
$status = bltoon_report_normalize_status((string)($_GET['status'] ?? ''));
$view = strtolower(trim((string)($_GET['view'] ?? 'list')));
if (!in_array($view, ['list', 'compact'], true)) {
    $view = 'list';
}

$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;
$filters = [
    'object_id' => $objectId,
    'category' => $category,
    'reason' => $reason,
    'status' => $status,
];

$totalReports = bltoon_reports_fetch_total($mysqli, $userId, $filters);
$totalPages = max(1, (int)ceil($totalReports / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;
$reports = bltoon_reports_fetch_items($mysqli, $userId, $filters, $perPage, $offset);

function bltoon_report_datetime(string $raw): string
{
    $raw = trim($raw);
    if ($raw === '') {
        return '-';
    }

    $ts = strtotime($raw);
    if ($ts === false) {
        return $raw;
    }

    return date('d M Y, H:i', $ts);
}

function bltoon_reports_query(array $overrides = []): string
{
    $query = array_merge($_GET, $overrides);
    foreach ($query as $key => $value) {
        if ($value === '' || $value === null) {
            unset($query[$key]);
        }
    }
    return 'reports.php' . (!empty($query) ? '?' . http_build_query($query) : '');
}
?>
<!doctype html>
<html lang="id">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>My Reports - BLToon</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="../style.css?v=20260415-reports-1" />
    <script src="../scripts/ui_motion.js?v=20260511-backfix-1" defer></script>
  </head>
  <body>
    <div class="k-app community-page reports-page">
      <div class="community-shell">
        <aside class="community-sidebar">
          <a class="community-brand" href="../home.html">BLToon</a>

          <div class="community-user-card">
            <?php if ($avatarSrc): ?>
              <img class="community-user-avatar" src="<?php echo htmlspecialchars($avatarSrc); ?>" alt="Avatar" />
            <?php else: ?>
              <div class="community-user-avatar community-user-avatar-fallback"><?php echo htmlspecialchars($initials); ?></div>
            <?php endif; ?>
            <div>
              <strong><?php echo htmlspecialchars((string)($user['user_name'] ?? 'User')); ?></strong>
              <span><?php echo htmlspecialchars(ucfirst($role)); ?></span>
            </div>
          </div>

          <nav class="community-menu">
            <a href="../home.html">Original</a>
            <a href="profile.php">My Profile</a>
            <a href="follows.php?tab=reading">My Follows</a>
            <a href="lists.php?tab=my">My Lists</a>
            <a href="groups.php?tab=my">My Groups</a>
            <a class="active" href="reports.php">My Reports</a>
            <?php if ($dashboard['href'] !== ''): ?>
              <a href="<?php echo htmlspecialchars($dashboard['href']); ?>"><?php echo htmlspecialchars($dashboard['label']); ?></a>
            <?php endif; ?>
          </nav>
        </aside>

        <main class="community-main">
          <header class="community-topbar">
            <div>
              <a class="community-back-link" href="profile.php">Kembali ke Profil</a>
              <h1>Reports</h1>
            </div>
            <div class="community-top-actions">
              <a class="btn btn-outline-light btn-sm" href="../home.html">Beranda</a>
            </div>
          </header>

          <section class="reports-filter-card">
            <div class="reports-filter-head">
              <div>
                <h2>Filter</h2>
                <p>Lihat semua laporan yang pernah kamu kirim dan saring berdasarkan objek, kategori, alasan, atau status.</p>
              </div>
              <div class="reports-view-toggle" data-reports-view-toggle>
                <a class="<?php echo $view === 'list' ? 'is-active' : ''; ?>" href="<?php echo htmlspecialchars(bltoon_reports_query(['view' => 'list', 'page' => 1])); ?>" aria-label="List view">☰</a>
                <a class="<?php echo $view === 'compact' ? 'is-active' : ''; ?>" href="<?php echo htmlspecialchars(bltoon_reports_query(['view' => 'compact', 'page' => 1])); ?>" aria-label="Compact view">▥</a>
              </div>
            </div>

            <form method="get" class="reports-filter-form">
              <div class="reports-filter-row">
                <label for="reportObjectId">Object ID</label>
                <input id="reportObjectId" type="text" name="object_id" class="form-control" placeholder="Any" value="<?php echo htmlspecialchars($objectId); ?>" />
              </div>

              <div class="reports-filter-row">
                <label for="reportCategory">Category</label>
                <select id="reportCategory" name="category" class="form-select" data-report-category>
                  <option value="">Any</option>
                  <?php foreach ($categoryMap as $key => $label): ?>
                    <option value="<?php echo htmlspecialchars($key); ?>"<?php echo $category === $key ? ' selected' : ''; ?>>
                      <?php echo htmlspecialchars($label); ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>

              <div class="reports-filter-row">
                <label for="reportReason">Reason</label>
                <select id="reportReason" name="reason" class="form-select" data-report-reason data-current-reason="<?php echo htmlspecialchars($reason); ?>"<?php echo $category === '' ? ' disabled' : ''; ?>>
                  <option value="">Any</option>
                  <?php if ($category !== '' && !empty($reasonMap[$category])): ?>
                    <?php foreach ($reasonMap[$category] as $reasonKey => $reasonLabel): ?>
                      <option value="<?php echo htmlspecialchars($reasonKey); ?>"<?php echo $reason === $reasonKey ? ' selected' : ''; ?>>
                        <?php echo htmlspecialchars($reasonLabel); ?>
                      </option>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </select>
              </div>

              <div class="reports-filter-row">
                <label for="reportStatus">Status</label>
                <select id="reportStatus" name="status" class="form-select">
                  <option value="">Any</option>
                  <?php foreach ($statusMap as $key => $label): ?>
                    <option value="<?php echo htmlspecialchars($key); ?>"<?php echo $status === $key ? ' selected' : ''; ?>>
                      <?php echo htmlspecialchars($label); ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>

              <input type="hidden" name="view" value="<?php echo htmlspecialchars($view); ?>" />

              <div class="reports-filter-actions">
                <button class="btn btn-accent" type="submit">Filter</button>
                <a class="btn btn-outline-light" href="reports.php">Clear Filter</a>
              </div>
            </form>
          </section>

          <div class="reports-summary-row">
            <div class="reports-summary-copy">
              <strong><?php echo $totalReports; ?> laporan</strong>
              <span><?php echo $totalReports > 0 ? 'Gunakan filter untuk mempersempit hasil yang kamu butuhkan.' : 'Belum ada laporan yang cocok dengan filter ini.'; ?></span>
            </div>
          </div>

          <section class="reports-results <?php echo $view === 'compact' ? 'is-compact' : 'is-list'; ?>">
            <?php if (empty($reports)): ?>
              <div class="reports-empty-state">No reports found</div>
            <?php else: ?>
              <?php foreach ($reports as $report): ?>
                <article class="report-card">
                  <div class="report-card-top">
                    <div>
                      <div class="report-card-kicker">
                        <?php echo htmlspecialchars(bltoon_report_category_label((string)$report['category'])); ?>
                        <?php if ($report['object_id'] !== ''): ?>
                          <span>Object ID: <?php echo htmlspecialchars($report['object_id']); ?></span>
                        <?php endif; ?>
                      </div>
                      <h3><?php echo htmlspecialchars(bltoon_report_reason_label((string)$report['category'], (string)$report['reason'])); ?></h3>
                    </div>
                    <span class="report-status-pill is-<?php echo htmlspecialchars((string)$report['status']); ?>">
                      <?php echo htmlspecialchars(bltoon_report_status_label((string)$report['status'])); ?>
                    </span>
                  </div>

                  <div class="report-meta-row">
                    <span>Dibuat: <?php echo htmlspecialchars(bltoon_report_datetime((string)$report['created_at'])); ?></span>
                    <span>Update: <?php echo htmlspecialchars(bltoon_report_datetime((string)$report['updated_at'])); ?></span>
                    <span>ID Report: #<?php echo (int)$report['id']; ?></span>
                  </div>

                  <p class="report-details-copy">
                    <?php echo htmlspecialchars($report['details'] !== '' ? $report['details'] : 'Belum ada catatan tambahan untuk laporan ini.'); ?>
                  </p>
                </article>
              <?php endforeach; ?>
            <?php endif; ?>
          </section>

          <div class="reports-pagination">
            <?php if ($page > 1): ?>
              <a class="reports-page-btn" href="<?php echo htmlspecialchars(bltoon_reports_query(['page' => $page - 1])); ?>" aria-label="Halaman sebelumnya">←</a>
            <?php else: ?>
              <span class="reports-page-btn is-disabled" aria-hidden="true">←</span>
            <?php endif; ?>

            <?php if ($page < $totalPages): ?>
              <a class="reports-page-btn" href="<?php echo htmlspecialchars(bltoon_reports_query(['page' => $page + 1])); ?>" aria-label="Halaman berikutnya">→</a>
            <?php else: ?>
              <span class="reports-page-btn is-disabled" aria-hidden="true">→</span>
            <?php endif; ?>
          </div>
        </main>
      </div>
    </div>

    <script>
      (function () {
        var categorySelect = document.querySelector('[data-report-category]');
        var reasonSelect = document.querySelector('[data-report-reason]');
        if (!categorySelect || !reasonSelect) return;

        var reasonMap = <?php echo json_encode($reasonMap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
        var currentReason = reasonSelect.getAttribute('data-current-reason') || '';

        function renderReasons(category, preferredReason) {
          reasonSelect.innerHTML = '';

          var anyOption = document.createElement('option');
          anyOption.value = '';
          anyOption.textContent = 'Any';
          reasonSelect.appendChild(anyOption);

          if (!category || !reasonMap[category]) {
            reasonSelect.disabled = true;
            reasonSelect.value = '';
            return;
          }

          reasonSelect.disabled = false;

          Object.keys(reasonMap[category]).forEach(function (key) {
            var option = document.createElement('option');
            option.value = key;
            option.textContent = reasonMap[category][key];
            if (preferredReason && preferredReason === key) {
              option.selected = true;
            }
            reasonSelect.appendChild(option);
          });

          if (preferredReason && reasonMap[category][preferredReason]) {
            reasonSelect.value = preferredReason;
          } else {
            reasonSelect.value = '';
          }
        }

        renderReasons(categorySelect.value, currentReason);
        categorySelect.addEventListener('change', function () {
          renderReasons(categorySelect.value, '');
        });
      })();
    </script>
  </body>
</html>
