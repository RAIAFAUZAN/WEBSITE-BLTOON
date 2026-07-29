<?php
require_once __DIR__ . '/_groups_common.php';

bltoon_groups_ensure_tables($mysqli);
$user = bltoon_groups_current_user($mysqli);

$userId = (int)($user['id'] ?? 0);
$role = (string)($user['role'] ?? 'user');
$dashboard = bltoon_groups_dashboard_link($role);
$avatarSrc = bltoon_groups_media_src($user['avatar_url'] ?? '');
$initials = bltoon_groups_user_initials((string)($user['user_name'] ?? 'User'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string)($_POST['action'] ?? ''));
    $groupId = (int)($_POST['group_id'] ?? 0);

    if ($action === 'delete_group') {
        $deleted = bltoon_group_delete_owned($mysqli, $userId, $groupId);
        header(
            'Location: groups.php?tab=my&msg_type=' . ($deleted ? 'success' : 'danger') .
            '&msg=' . rawurlencode($deleted ? 'Group berhasil dihapus.' : 'Group gagal dihapus atau bukan milik akunmu.')
        );
        exit;
    }

    if ($action === 'unfollow_group') {
        $removed = bltoon_group_unfollow($mysqli, $userId, $groupId);
        header(
            'Location: groups.php?tab=followed&msg_type=' . ($removed ? 'success' : 'warning') .
            '&msg=' . rawurlencode($removed ? 'Group berhasil dihapus dari Followed.' : 'Group tidak ditemukan di daftar Followed kamu.')
        );
        exit;
    }
}

$tab = strtolower(trim((string)($_GET['tab'] ?? 'followed')));
if (!in_array($tab, ['followed', 'my'], true)) {
    $tab = 'followed';
}

$msg = trim((string)($_GET['msg'] ?? ''));
$msgType = strtolower(trim((string)($_GET['msg_type'] ?? 'info')));
if (!in_array($msgType, ['success', 'danger', 'warning', 'info'], true)) {
    $msgType = 'info';
}

$ownedGroups = bltoon_group_fetch_owned($mysqli, $userId);
$followedGroups = bltoon_group_fetch_followed($mysqli, $userId);
$activeGroups = $tab === 'my' ? $ownedGroups : $followedGroups;
$activeIds = [];
foreach ($activeGroups as $activeGroup) {
    $activeIds[] = (int)($activeGroup['id'] ?? 0);
}
$contactMap = bltoon_group_fetch_contacts_map($mysqli, $activeIds);

function bltoon_render_group_cards(array $groups, array $contactMap, string $mode): void
{
    if (empty($groups)) {
        $title = $mode === 'my' ? 'Kamu belum punya group.' : 'Kamu belum follow group mana pun.';
        $copy = $mode === 'my'
            ? 'Buat group pertama untuk author, editor, atau circle BLToon kamu. Setelah itu group akan langsung muncul di sini.'
            : 'Saat nanti ada fitur follow group atau kamu mulai mengikuti group lain, daftarnya akan muncul di sini.';
        echo '<div class="community-empty-state">';
        echo '<strong>' . htmlspecialchars($title) . '</strong>';
        echo '<p>' . htmlspecialchars($copy) . '</p>';
        echo '</div>';
        return;
    }

    echo '<div class="group-card-grid">';
    foreach ($groups as $group) {
        $groupId = (int)($group['id'] ?? 0);
        $contacts = $contactMap[$groupId] ?? [];
        echo '<article class="group-card">';
        echo '<div class="group-card-head">';
        echo '<div>';
        echo '<div class="group-card-kicker">' . ($mode === 'my' ? 'Owned Group' : 'Followed Group') . '</div>';
        echo '<h3>' . htmlspecialchars((string)($group['group_name'] ?? 'Untitled Group')) . '</h3>';
        echo '</div>';
        echo '<span class="group-card-badge">@' . htmlspecialchars((string)($group['slug'] ?? 'group')) . '</span>';
        echo '</div>';

        $description = trim((string)($group['description'] ?? ''));
        echo '<p class="group-card-copy">';
        echo htmlspecialchars($description !== '' ? $description : 'Belum ada deskripsi group. Kamu bisa menambahkannya dari halaman create/edit group.');
        echo '</p>';

        echo '<div class="group-card-meta">';
        echo '<span>Owner: ' . htmlspecialchars((string)($group['owner_name'] ?? 'BLToon User')) . '</span>';
        echo '<span>Dibuat: ' . htmlspecialchars((string)($group['created_at'] ?? '-')) . '</span>';
        echo '</div>';

        if (!empty($contacts)) {
            echo '<div class="group-contact-chip-row">';
            foreach (array_slice($contacts, 0, 4) as $contact) {
                $label = bltoon_group_contact_label($contact);
                $value = trim((string)($contact['contact_value'] ?? ''));
                echo '<span class="group-contact-chip">' . htmlspecialchars($label . ': ' . $value) . '</span>';
            }
            echo '</div>';
        }

        echo '<div class="community-card-actions">';
        if ($mode === 'my') {
            echo '<form method="post" data-confirm="' . htmlspecialchars('Hapus group ini? Kontak, member, dan follow group ini juga akan ikut terhapus.', ENT_QUOTES, 'UTF-8') . '">';
            echo '<input type="hidden" name="action" value="delete_group" />';
            echo '<input type="hidden" name="group_id" value="' . $groupId . '" />';
            echo '<button type="submit" class="community-danger-action">Hapus Group</button>';
            echo '</form>';
        } else {
            echo '<form method="post" data-confirm="' . htmlspecialchars('Hapus group ini dari daftar Followed?', ENT_QUOTES, 'UTF-8') . '">';
            echo '<input type="hidden" name="action" value="unfollow_group" />';
            echo '<input type="hidden" name="group_id" value="' . $groupId . '" />';
            echo '<button type="submit" class="community-soft-action">Berhenti Ikuti</button>';
            echo '</form>';
        }
        echo '</div>';

        echo '</article>';
    }
    echo '</div>';
}
?>
<!doctype html>
<html lang="id">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>My Groups - BLToon</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="../style.css?v=20260406-groups-1" />
    <script src="../scripts/ui_motion.js?v=20260511-backfix-1" defer></script>
  </head>
  <body>
    <div class="k-app community-page groups-page">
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
            <a class="active" href="groups.php?tab=my">My Groups</a>
            <a href="follows.php?tab=reading">My Follows</a>
            <a href="reports.php">My Reports</a>
            <a href="profile.php#metaCard">Announcements</a>
            <?php if ($dashboard['href'] !== ''): ?>
              <a href="<?php echo htmlspecialchars($dashboard['href']); ?>"><?php echo htmlspecialchars($dashboard['label']); ?></a>
            <?php endif; ?>
          </nav>

          <a class="community-cta" href="group_create.php">+ New Group</a>
        </aside>

        <main class="community-main">
          <header class="community-topbar">
            <div>
              <a class="community-back-link" href="profile.php">Kembali ke Profil</a>
              <h1>Groups</h1>
            </div>
            <div class="community-top-actions">
              <a class="btn btn-outline-light btn-sm" href="../home.html">Beranda</a>
              <a class="btn btn-accent btn-sm" href="group_create.php">+ New Group</a>
            </div>
          </header>

          <?php if ($msg !== ''): ?>
            <div class="alert alert-<?php echo htmlspecialchars($msgType); ?> community-alert">
              <?php echo htmlspecialchars($msg); ?>
            </div>
          <?php endif; ?>

          <section class="community-hero-card">
            <div>
              <span class="community-hero-kicker">Community Hub</span>
              <h2>Kelola dan ikuti group kamu di satu tempat.</h2>
              <p>
                Group cocok untuk circle author, editor, tim upload chapter, atau komunitas pembaca. Nanti saat group
                kamu sudah aktif, daftar dan kontaknya akan tampil di sini.
              </p>
            </div>
            <div class="community-hero-metrics">
              <div>
                <strong><?php echo count($followedGroups); ?></strong>
                <span>Followed</span>
              </div>
              <div>
                <strong><?php echo count($ownedGroups); ?></strong>
                <span>My Groups</span>
              </div>
            </div>
          </section>

          <div class="community-tabs">
            <a class="<?php echo $tab === 'followed' ? 'active' : ''; ?>" href="groups.php?tab=followed">Followed</a>
            <a class="<?php echo $tab === 'my' ? 'active' : ''; ?>" href="groups.php?tab=my">My Groups</a>
          </div>

          <a class="community-outline-create" href="group_create.php">
            <span>+</span>
            <strong>New Group</strong>
          </a>

          <?php bltoon_render_group_cards($activeGroups, $contactMap, $tab === 'my' ? 'my' : 'followed'); ?>
        </main>
      </div>
    </div>
    <script>
      (function () {
        document.addEventListener("submit", function (event) {
          var form = event.target;
          if (!form || !form.getAttribute) {
            return;
          }

          var message = form.getAttribute("data-confirm");
          if (message && !window.confirm(message)) {
            event.preventDefault();
          }
        });
      })();
    </script>
  </body>
</html>
